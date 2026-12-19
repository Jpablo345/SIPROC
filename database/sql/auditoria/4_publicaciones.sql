-- Auditoría de la pestaña Publicaciones: funciones y triggers vigentes.
--
-- Este archivo es la única versión que vale. App\Database\AuditSql lo aplica completo al final de cada
-- `php artisan migrate`, también cuando no hay migraciones pendientes. Para cambiar la auditoría se edita
-- aquí y se corre migrate; las tablas audi_* sí cambian con migraciones.
--
-- Un movimiento junta la publicación, los datos de su tipo (artículo, libro o trabajo dirigido)
-- y sus autores.
-- Etiquetas: App\Support\Audit\PublicationSource.

-- Datos de cada parte. Con NULL devuelven las mismas claves vacías: así se ve qué se perdió o se agregó.
CREATE OR REPLACE FUNCTION public.audi_publication_datos(p publication) RETURNS jsonb LANGUAGE sql STABLE AS $$
    SELECT jsonb_build_object(
        'title', p.title,
        'type', (SELECT t.type_name FROM public.publication_type t WHERE t.type_id = p.type_id),
        'publication_year', p.publication_year,
        'scope', p.scope,
        'country_publication', p.country_publication,
        'url', p.url,
        'extra', p.extra_attributes
    );
$$;

CREATE OR REPLACE FUNCTION public.audi_article_datos(a article) RETURNS jsonb LANGUAGE sql STABLE AS $$
    SELECT jsonb_build_object(
        'journal', (SELECT j.journal_name || ' (' || j.journal_issn || ')' FROM public.journal j WHERE j.journal_issn = a.journal_issn),
        'doi', a.doi
    );
$$;

CREATE OR REPLACE FUNCTION public.audi_book_datos(b book) RETURNS jsonb LANGUAGE sql STABLE AS $$
    SELECT jsonb_build_object(
        'book_isbn', b.book_isbn,
        'book_type', (SELECT t.type_name FROM public.book_type t WHERE t.book_type_id = b.book_type_id),
        'editorial', b.editorial,
        'means_of_dissemination', b.means_of_dissemination
    );
$$;

CREATE OR REPLACE FUNCTION public.audi_supervised_work_datos(w supervised_work) RETURNS jsonb LANGUAGE sql STABLE AS $$
    SELECT jsonb_build_object(
        'students', w.students,
        'institution', (SELECT i.institution_name FROM public.institution i WHERE i.institution_id = w.institution_id),
        'program', w.program,
        'start_date', to_char(w.start_date, 'DD/MM/YYYY'),
        'graduation_date', to_char(w.graduation_date, 'DD/MM/YYYY'),
        'distinction', w.distinction
    );
$$;

-- Autores en orden, con su papel si dirigen un trabajo.
CREATE OR REPLACE FUNCTION public.audi_publication_autores(id bigint) RETURNS jsonb LANGUAGE sql STABLE AS $$
    SELECT jsonb_agg(public.audi_researcher_nombre(rp.researcher_id) || COALESCE(' (' || rp.role || ')', '') ORDER BY rp.author_order NULLS LAST, rp.researcher_id)
    FROM public.researcher_publication rp
    WHERE rp.publication_id = id;
$$;

-- Escribe un movimiento o lo suma al que ya hizo la misma operación sobre la publicación.
CREATE OR REPLACE FUNCTION public.audi_publication_registrar(p publication, movimiento character, antes jsonb, despues jsonb) RETURNS void LANGUAGE plpgsql AS $$
    DECLARE
        id_operacion text := NULLIF(current_setting('app.audit_operation', true), '');
        previo       public.audi_publication;
        tipo         jsonb;
    BEGIN
        IF (antes IS NOT DISTINCT FROM despues) THEN
            RETURN;
        END IF;

        IF (movimiento = 'U' AND id_operacion IS NOT NULL) THEN
            SELECT * INTO previo FROM public.audi_publication
            WHERE publication_id = p.publication_id AND operacion = id_operacion
            ORDER BY consecutivo DESC LIMIT 1;

            IF (FOUND) THEN
                -- De "antes" vale lo primero que se vio; de "después", lo último.
                antes := antes || previo.datos_antes;
                despues := previo.datos_despues || despues;

                IF (antes IS NOT DISTINCT FROM despues) THEN
                    DELETE FROM public.audi_publication WHERE consecutivo = previo.consecutivo;
                ELSE
                    UPDATE public.audi_publication SET datos_antes = antes, datos_despues = despues WHERE consecutivo = previo.consecutivo;
                END IF;
                RETURN;
            END IF;
        END IF;

        -- El artículo, el libro y los autores no traen el tipo: se agrega igual en los dos
        -- lados para saber cuál era aunque después se borre la publicación.
        SELECT jsonb_build_object('type', t.type_name) INTO tipo FROM public.publication_type t WHERE t.type_id = p.type_id;
        antes := COALESCE(tipo, '{}'::jsonb) || antes;
        despues := COALESCE(tipo, '{}'::jsonb) || despues;

        INSERT INTO public.audi_publication (publication_id, title, publication_year, extra_attributes, fecha_registro, usuario, accion, app_user_id, datos_antes, datos_despues, operacion)
        VALUES (p.publication_id, p.title, p.publication_year, p.extra_attributes, CURRENT_TIMESTAMP(0), CURRENT_USER, movimiento,
                NULLIF(current_setting('app.user_id', true), '')::bigint, antes, despues, id_operacion);
    END;
$$;

-- Publicación ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.audi_publication_func() RETURNS trigger LANGUAGE plpgsql AS $$
    BEGIN
        IF (TG_OP = 'INSERT') THEN
            PERFORM public.audi_publication_registrar(NEW, 'I', NULL, public.audi_publication_datos(NEW));
        ELSIF (TG_OP = 'UPDATE') THEN
            PERFORM public.audi_publication_registrar(OLD, 'U', public.audi_publication_datos(OLD), public.audi_publication_datos(NEW));
        ELSE
            -- Copia completa, antes de que la cascada borre los datos del tipo y los autores.
            PERFORM public.audi_publication_registrar(OLD, 'D',
                public.audi_publication_datos(OLD)
                || COALESCE((SELECT public.audi_article_datos(a) FROM public.article a WHERE a.publication_id = OLD.publication_id), '{}'::jsonb)
                || COALESCE((SELECT public.audi_book_datos(b) FROM public.book b WHERE b.publication_id = OLD.publication_id), '{}'::jsonb)
                || COALESCE((SELECT public.audi_supervised_work_datos(w) FROM public.supervised_work w WHERE w.publication_id = OLD.publication_id), '{}'::jsonb)
                || jsonb_build_object('authors', public.audi_publication_autores(OLD.publication_id)),
                NULL);
            RETURN OLD;
        END IF;
        RETURN NULL;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_publication AFTER INSERT OR UPDATE
    ON public.publication
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_publication_func();

CREATE OR REPLACE TRIGGER trg_grabar_audi_publication_del BEFORE DELETE
    ON public.publication
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_publication_func();

-- Artículo, libro y trabajo dirigido ---------------------------------------------------
CREATE OR REPLACE FUNCTION public.audi_article_func() RETURNS trigger LANGUAGE plpgsql AS $$
    DECLARE
        p       public.publication;
        antes   jsonb := public.audi_article_datos(NULL);
        despues jsonb := public.audi_article_datos(NULL);
    BEGIN
        SELECT * INTO p FROM public.publication WHERE publication_id = COALESCE(NEW.publication_id, OLD.publication_id);
        -- Si se borró la publicación, su movimiento ya trae estos datos.
        IF (NOT FOUND) THEN
            RETURN NULL;
        END IF;
        IF (TG_OP <> 'INSERT') THEN
            antes := public.audi_article_datos(OLD);
        END IF;
        IF (TG_OP <> 'DELETE') THEN
            despues := public.audi_article_datos(NEW);
        END IF;
        PERFORM public.audi_publication_registrar(p, 'U', antes, despues);
        RETURN NULL;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_article AFTER INSERT OR DELETE OR UPDATE
    ON public.article
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_article_func();

CREATE OR REPLACE FUNCTION public.audi_book_func() RETURNS trigger LANGUAGE plpgsql AS $$
    DECLARE
        p       public.publication;
        antes   jsonb := public.audi_book_datos(NULL);
        despues jsonb := public.audi_book_datos(NULL);
    BEGIN
        SELECT * INTO p FROM public.publication WHERE publication_id = COALESCE(NEW.publication_id, OLD.publication_id);
        IF (NOT FOUND) THEN
            RETURN NULL;
        END IF;
        IF (TG_OP <> 'INSERT') THEN
            antes := public.audi_book_datos(OLD);
        END IF;
        IF (TG_OP <> 'DELETE') THEN
            despues := public.audi_book_datos(NEW);
        END IF;
        PERFORM public.audi_publication_registrar(p, 'U', antes, despues);
        RETURN NULL;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_book AFTER INSERT OR DELETE OR UPDATE
    ON public.book
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_book_func();

CREATE OR REPLACE FUNCTION public.audi_supervised_work_func() RETURNS trigger LANGUAGE plpgsql AS $$
    DECLARE
        p       public.publication;
        antes   jsonb := public.audi_supervised_work_datos(NULL);
        despues jsonb := public.audi_supervised_work_datos(NULL);
    BEGIN
        SELECT * INTO p FROM public.publication WHERE publication_id = COALESCE(NEW.publication_id, OLD.publication_id);
        -- Si se borró la publicación, su movimiento ya trae estos datos.
        IF (NOT FOUND) THEN
            RETURN NULL;
        END IF;
        IF (TG_OP <> 'INSERT') THEN
            antes := public.audi_supervised_work_datos(OLD);
        END IF;
        IF (TG_OP <> 'DELETE') THEN
            despues := public.audi_supervised_work_datos(NEW);
        END IF;
        PERFORM public.audi_publication_registrar(p, 'U', antes, despues);
        RETURN NULL;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_trabajo AFTER INSERT OR DELETE OR UPDATE
    ON public.supervised_work
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_supervised_work_func();

-- Autores: se compara la lista completa antes y después de cada sentencia ----------
-- PostgreSQL exige un trigger por evento para leer las filas de la sentencia.
CREATE OR REPLACE FUNCTION public.audi_researcher_publication_func() RETURNS trigger LANGUAGE plpgsql AS $$
    DECLARE
        fila   record;
        viejas public.researcher_publication[];
        nuevas public.researcher_publication[];
    BEGIN
        -- viejas: filas como estaban antes de la sentencia; nuevas: como quedaron.
        IF (TG_OP <> 'INSERT') THEN
            SELECT array_agg(v) INTO viejas FROM filas_viejas v;
        END IF;
        IF (TG_OP <> 'DELETE') THEN
            SELECT array_agg(n) INTO nuevas FROM filas_nuevas n;
        END IF;

        FOR fila IN
            WITH tocadas AS (
                SELECT v.publication_id FROM unnest(viejas) v UNION SELECT n.publication_id FROM unnest(nuevas) n
            ), anteriores AS (
                SELECT rp.publication_id, rp.researcher_id, rp.author_order, rp.role
                FROM public.researcher_publication rp
                JOIN tocadas t ON t.publication_id = rp.publication_id
                WHERE NOT EXISTS (SELECT 1 FROM unnest(nuevas) n WHERE n.publication_id = rp.publication_id AND n.researcher_id = rp.researcher_id)
                UNION ALL
                SELECT v.publication_id, v.researcher_id, v.author_order, v.role FROM unnest(viejas) v
            ), listas AS (
                SELECT publication_id, jsonb_agg(public.audi_researcher_nombre(researcher_id) || COALESCE(' (' || role || ')', '') ORDER BY author_order NULLS LAST, researcher_id) AS autores
                FROM anteriores GROUP BY publication_id
            )
            -- Si se borró la publicación no hay fila: su movimiento ya trae los autores.
            SELECT p AS publicacion, l.autores
            FROM tocadas t
            JOIN public.publication p ON p.publication_id = t.publication_id
            LEFT JOIN listas l ON l.publication_id = t.publication_id
        LOOP
            PERFORM public.audi_publication_registrar(fila.publicacion, 'U',
                jsonb_build_object('authors', fila.autores),
                jsonb_build_object('authors', public.audi_publication_autores((fila.publicacion).publication_id)));
        END LOOP;
        RETURN NULL;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_autores_ins AFTER INSERT
    ON public.researcher_publication
    REFERENCING NEW TABLE AS filas_nuevas
    FOR EACH STATEMENT
    EXECUTE FUNCTION public.audi_researcher_publication_func();

CREATE OR REPLACE TRIGGER trg_grabar_audi_autores_upd AFTER UPDATE
    ON public.researcher_publication
    REFERENCING OLD TABLE AS filas_viejas NEW TABLE AS filas_nuevas
    FOR EACH STATEMENT
    EXECUTE FUNCTION public.audi_researcher_publication_func();

CREATE OR REPLACE TRIGGER trg_grabar_audi_autores_del AFTER DELETE
    ON public.researcher_publication
    REFERENCING OLD TABLE AS filas_viejas
    FOR EACH STATEMENT
    EXECUTE FUNCTION public.audi_researcher_publication_func();

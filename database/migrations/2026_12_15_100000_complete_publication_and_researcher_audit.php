<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * audi_publication y audi_researcher guardaban pocas columnas y solo el valor anterior.
 * Ahora guardan todos los datos antes y después (datos_antes, datos_despues), también al
 * crear, e incluyen lo que vive en otras tablas: revista, DOI, libro y autores.
 *
 * Guardar una publicación toca varias tablas. SavePublicationAction publica un identificador
 * en app.audit_operation y los triggers juntan en una sola fila todo lo que lo comparte.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE public.audi_publication ADD COLUMN datos_antes jsonb NULL;
            ALTER TABLE public.audi_publication ADD COLUMN datos_despues jsonb NULL;
            ALTER TABLE public.audi_publication ADD COLUMN operacion varchar(36) NULL;
            ALTER TABLE public.audi_researcher ADD COLUMN datos_antes jsonb NULL;
            ALTER TABLE public.audi_researcher ADD COLUMN datos_despues jsonb NULL;
        SQL);

        $this->fillPreviousRows();

        DB::unprepared(<<<'SQL'
            -- Investigadores -------------------------------------------------------------

            CREATE OR REPLACE FUNCTION public.audi_researcher_datos(r public.researcher) RETURNS jsonb AS $DATOS$
                SELECT jsonb_build_object(
                    'name_1', r.name_1,
                    'name_2', r.name_2,
                    'last_name_1', r.last_name_1,
                    'last_name_2', r.last_name_2,
                    'document', r.document,
                    'email', r.email,
                    'phone', r.phone,
                    'group', COALESCE((SELECT g.group_name FROM public.research_group g WHERE g.cod_minciencias = r.cod_minciencias), r.cod_minciencias)
                );
            $DATOS$ LANGUAGE SQL STABLE;

            CREATE OR REPLACE FUNCTION public.audi_researcher_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_RESEARCHER$
            DECLARE
                fila    public.researcher;
                antes   jsonb;
                despues jsonb;
            BEGIN
                IF (TG_OP <> 'INSERT') THEN
                    fila := OLD;
                    antes := public.audi_researcher_datos(OLD);
                ELSE
                    fila := NEW;
                END IF;
                IF (TG_OP <> 'DELETE') THEN
                    despues := public.audi_researcher_datos(NEW);
                END IF;

                IF (antes IS DISTINCT FROM despues) THEN
                    INSERT INTO public.audi_researcher (researcher_id, name_1, last_name_1, cod_minciencias, fecha_registro, usuario, accion, app_user_id, datos_antes, datos_despues)
                    VALUES (fila.researcher_id, fila.name_1, fila.last_name_1, fila.cod_minciencias, CURRENT_TIMESTAMP(0), CURRENT_USER, left(TG_OP, 1),
                            NULLIF(current_setting('app.user_id', true), '')::bigint, antes, despues);
                END IF;

                IF (TG_OP = 'DELETE') THEN
                    RETURN OLD;
                END IF;
                RETURN NULL;
            END;
            $TRG_GRABAR_AUDI_RESEARCHER$ LANGUAGE PLPGSQL;

            -- El borrado se registra antes de que la cascada quite al investigador de sus
            -- publicaciones: audi_researcher_nombre busca ahí el nombre de quien ya no existe.
            DROP TRIGGER TRG_GRABAR_AUDI_RESEARCHER ON public.researcher;
            CREATE TRIGGER TRG_GRABAR_AUDI_RESEARCHER
            AFTER INSERT OR UPDATE ON public.researcher
            FOR EACH ROW EXECUTE FUNCTION public.audi_researcher_func();
            CREATE TRIGGER TRG_GRABAR_AUDI_RESEARCHER_DEL
            BEFORE DELETE ON public.researcher
            FOR EACH ROW EXECUTE FUNCTION public.audi_researcher_func();

            CREATE OR REPLACE FUNCTION public.audi_researcher_nombre(id bigint) RETURNS text AS $NOMBRE$
                SELECT concat_ws(' ', NULLIF(d->>'name_1', ''), NULLIF(d->>'name_2', ''), NULLIF(d->>'last_name_1', ''), NULLIF(d->>'last_name_2', ''))
                FROM (
                    SELECT COALESCE(
                        (SELECT to_jsonb(r) FROM public.researcher r WHERE r.researcher_id = id),
                        (SELECT a.datos_antes FROM public.audi_researcher a WHERE a.researcher_id = id AND a.accion = 'D' ORDER BY a.consecutivo DESC LIMIT 1)
                    ) AS d
                ) persona;
            $NOMBRE$ LANGUAGE SQL STABLE;

            -- Publicaciones --------------------------------------------------------------

            CREATE OR REPLACE FUNCTION public.audi_publication_datos(p public.publication) RETURNS jsonb AS $DATOS$
                SELECT jsonb_build_object(
                    'title', p.title,
                    'type', (SELECT t.type_name FROM public.publication_type t WHERE t.type_id = p.type_id),
                    'publication_year', p.publication_year,
                    'scope', p.scope,
                    'country_publication', p.country_publication,
                    'url', p.url,
                    'extra', p.extra_attributes
                );
            $DATOS$ LANGUAGE SQL STABLE;

            -- Con NULL devuelven las mismas claves vacías: así se ve qué se perdió o se agregó.
            CREATE OR REPLACE FUNCTION public.audi_article_datos(a public.article) RETURNS jsonb AS $DATOS$
                SELECT jsonb_build_object(
                    'journal', (SELECT j.journal_name || ' (' || j.journal_issn || ')' FROM public.journal j WHERE j.journal_issn = a.journal_issn),
                    'doi', a.doi
                );
            $DATOS$ LANGUAGE SQL STABLE;

            CREATE OR REPLACE FUNCTION public.audi_book_datos(b public.book) RETURNS jsonb AS $DATOS$
                SELECT jsonb_build_object(
                    'book_isbn', b.book_isbn,
                    'book_type', (SELECT t.type_name FROM public.book_type t WHERE t.book_type_id = b.book_type_id),
                    'editorial', b.editorial,
                    'means_of_dissemination', b.means_of_dissemination
                );
            $DATOS$ LANGUAGE SQL STABLE;

            CREATE OR REPLACE FUNCTION public.audi_publication_autores(id bigint) RETURNS jsonb AS $AUTORES$
                SELECT jsonb_agg(public.audi_researcher_nombre(rp.researcher_id) ORDER BY rp.author_order NULLS LAST, rp.researcher_id)
                FROM public.researcher_publication rp
                WHERE rp.publication_id = id;
            $AUTORES$ LANGUAGE SQL STABLE;

            -- Escribe un movimiento o lo suma al que ya hizo la misma operación sobre la publicación.
            CREATE OR REPLACE FUNCTION public.audi_publication_registrar(p public.publication, movimiento char, antes jsonb, despues jsonb) RETURNS void AS $REGISTRAR$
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
            $REGISTRAR$ LANGUAGE PLPGSQL;

            CREATE OR REPLACE FUNCTION public.audi_publication_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_PUBLICATION$
            BEGIN
                IF (TG_OP = 'INSERT') THEN
                    PERFORM public.audi_publication_registrar(NEW, 'I', NULL, public.audi_publication_datos(NEW));
                ELSIF (TG_OP = 'UPDATE') THEN
                    PERFORM public.audi_publication_registrar(OLD, 'U', public.audi_publication_datos(OLD), public.audi_publication_datos(NEW));
                ELSE
                    -- Copia completa, antes de que la cascada borre el artículo, el libro y los autores.
                    PERFORM public.audi_publication_registrar(OLD, 'D',
                        public.audi_publication_datos(OLD)
                        || COALESCE((SELECT public.audi_article_datos(a) FROM public.article a WHERE a.publication_id = OLD.publication_id), '{}'::jsonb)
                        || COALESCE((SELECT public.audi_book_datos(b) FROM public.book b WHERE b.publication_id = OLD.publication_id), '{}'::jsonb)
                        || jsonb_build_object('authors', public.audi_publication_autores(OLD.publication_id)),
                        NULL);
                    RETURN OLD;
                END IF;
                RETURN NULL;
            END;
            $TRG_GRABAR_AUDI_PUBLICATION$ LANGUAGE PLPGSQL;

            DROP TRIGGER TRG_GRABAR_AUDI_PUBLICATION ON public.publication;
            CREATE TRIGGER TRG_GRABAR_AUDI_PUBLICATION
            AFTER INSERT OR UPDATE ON public.publication
            FOR EACH ROW EXECUTE FUNCTION public.audi_publication_func();
            CREATE TRIGGER TRG_GRABAR_AUDI_PUBLICATION_DEL
            BEFORE DELETE ON public.publication
            FOR EACH ROW EXECUTE FUNCTION public.audi_publication_func();

            -- Artículo y libro -----------------------------------------------------------

            CREATE OR REPLACE FUNCTION public.audi_article_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_ARTICLE$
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
            $TRG_GRABAR_AUDI_ARTICLE$ LANGUAGE PLPGSQL;

            CREATE TRIGGER TRG_GRABAR_AUDI_ARTICLE
            AFTER INSERT OR UPDATE OR DELETE ON public.article
            FOR EACH ROW EXECUTE FUNCTION public.audi_article_func();

            CREATE OR REPLACE FUNCTION public.audi_book_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_BOOK$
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
            $TRG_GRABAR_AUDI_BOOK$ LANGUAGE PLPGSQL;

            CREATE TRIGGER TRG_GRABAR_AUDI_BOOK
            AFTER INSERT OR UPDATE OR DELETE ON public.book
            FOR EACH ROW EXECUTE FUNCTION public.audi_book_func();

            -- Autores: se compara la lista completa antes y después de cada sentencia ------

            CREATE OR REPLACE FUNCTION public.audi_researcher_publication_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_AUTORES$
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
                        SELECT rp.publication_id, rp.researcher_id, rp.author_order
                        FROM public.researcher_publication rp
                        JOIN tocadas t ON t.publication_id = rp.publication_id
                        WHERE NOT EXISTS (SELECT 1 FROM unnest(nuevas) n WHERE n.publication_id = rp.publication_id AND n.researcher_id = rp.researcher_id)
                        UNION ALL
                        SELECT v.publication_id, v.researcher_id, v.author_order FROM unnest(viejas) v
                    ), listas AS (
                        SELECT publication_id, jsonb_agg(public.audi_researcher_nombre(researcher_id) ORDER BY author_order NULLS LAST, researcher_id) AS autores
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
            $TRG_GRABAR_AUDI_AUTORES$ LANGUAGE PLPGSQL;

            -- PostgreSQL exige un trigger por evento para leer las filas de la sentencia.
            CREATE TRIGGER TRG_GRABAR_AUDI_AUTORES_INS
            AFTER INSERT ON public.researcher_publication
            REFERENCING NEW TABLE AS filas_nuevas
            FOR EACH STATEMENT EXECUTE FUNCTION public.audi_researcher_publication_func();
            CREATE TRIGGER TRG_GRABAR_AUDI_AUTORES_UPD
            AFTER UPDATE ON public.researcher_publication
            REFERENCING OLD TABLE AS filas_viejas NEW TABLE AS filas_nuevas
            FOR EACH STATEMENT EXECUTE FUNCTION public.audi_researcher_publication_func();
            CREATE TRIGGER TRG_GRABAR_AUDI_AUTORES_DEL
            AFTER DELETE ON public.researcher_publication
            REFERENCING OLD TABLE AS filas_viejas
            FOR EACH STATEMENT EXECUTE FUNCTION public.audi_researcher_publication_func();
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_AUTORES_INS ON public.researcher_publication;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_AUTORES_UPD ON public.researcher_publication;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_AUTORES_DEL ON public.researcher_publication;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_BOOK ON public.book;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_ARTICLE ON public.article;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_PUBLICATION_DEL ON public.publication;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_PUBLICATION ON public.publication;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_RESEARCHER_DEL ON public.researcher;
            DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_RESEARCHER ON public.researcher;

            DROP FUNCTION IF EXISTS public.audi_researcher_publication_func();
            DROP FUNCTION IF EXISTS public.audi_book_func();
            DROP FUNCTION IF EXISTS public.audi_article_func();
            DROP FUNCTION IF EXISTS public.audi_publication_registrar(public.publication, char, jsonb, jsonb);
            DROP FUNCTION IF EXISTS public.audi_publication_autores(bigint);
            DROP FUNCTION IF EXISTS public.audi_book_datos(public.book);
            DROP FUNCTION IF EXISTS public.audi_article_datos(public.article);
            DROP FUNCTION IF EXISTS public.audi_publication_datos(public.publication);
            DROP FUNCTION IF EXISTS public.audi_researcher_nombre(bigint);
            DROP FUNCTION IF EXISTS public.audi_researcher_datos(public.researcher);

            CREATE OR REPLACE FUNCTION public.audi_researcher_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_RESEARCHER$
            BEGIN
                INSERT INTO public.audi_researcher (researcher_id, name_1, last_name_1, cod_minciencias, fecha_registro, usuario, accion, app_user_id)
                VALUES (OLD.researcher_id, OLD.name_1, OLD.last_name_1, OLD.cod_minciencias, CURRENT_TIMESTAMP(0), CURRENT_USER, left(TG_OP, 1),
                        NULLIF(current_setting('app.user_id', true), '')::bigint);
                IF (TG_OP = 'DELETE') THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $TRG_GRABAR_AUDI_RESEARCHER$ LANGUAGE PLPGSQL;

            CREATE OR REPLACE FUNCTION public.audi_publication_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_PUBLICATION$
            BEGIN
                INSERT INTO public.audi_publication (publication_id, title, publication_year, fecha_registro, usuario, accion, app_user_id, extra_attributes)
                VALUES (OLD.publication_id, OLD.title, OLD.publication_year, CURRENT_TIMESTAMP(0), CURRENT_USER, left(TG_OP, 1),
                        NULLIF(current_setting('app.user_id', true), '')::bigint, OLD.extra_attributes);
                IF (TG_OP = 'DELETE') THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $TRG_GRABAR_AUDI_PUBLICATION$ LANGUAGE PLPGSQL;

            CREATE TRIGGER TRG_GRABAR_AUDI_RESEARCHER
            BEFORE UPDATE OR DELETE ON public.researcher
            FOR EACH ROW EXECUTE FUNCTION public.audi_researcher_func();
            CREATE TRIGGER TRG_GRABAR_AUDI_PUBLICATION
            BEFORE UPDATE OR DELETE ON public.publication
            FOR EACH ROW EXECUTE FUNCTION public.audi_publication_func();

            ALTER TABLE public.audi_publication DROP COLUMN datos_antes, DROP COLUMN datos_despues, DROP COLUMN operacion;
            ALTER TABLE public.audi_researcher DROP COLUMN datos_antes, DROP COLUMN datos_despues;
        SQL);
    }

    /**
     * Pasa los movimientos ya guardados al formato nuevo. El valor nuevo de un cambio es el
     * que tenía el registro en su siguiente movimiento o, si no hubo más, el actual. Si el
     * registro ya no existe y no quedó otro movimiento, datos_despues queda nulo.
     */
    private function fillPreviousRows(): void
    {
        DB::unprepared(<<<'SQL'
            WITH orden AS (
                SELECT consecutivo, lead(consecutivo) OVER (PARTITION BY publication_id ORDER BY consecutivo) AS siguiente
                FROM public.audi_publication
            )
            UPDATE public.audi_publication a SET
                datos_antes = jsonb_build_object('title', a.title, 'publication_year', a.publication_year, 'extra', a.extra_attributes),
                datos_despues = CASE
                    WHEN a.accion = 'D' THEN NULL
                    WHEN s.consecutivo IS NOT NULL THEN jsonb_build_object('title', s.title, 'publication_year', s.publication_year, 'extra', s.extra_attributes)
                    WHEN p.publication_id IS NOT NULL THEN jsonb_build_object('title', p.title, 'publication_year', p.publication_year, 'extra', p.extra_attributes)
                END
            FROM orden o
            LEFT JOIN public.audi_publication s ON s.consecutivo = o.siguiente
            JOIN public.audi_publication propia ON propia.consecutivo = o.consecutivo
            LEFT JOIN public.publication p ON p.publication_id = propia.publication_id
            WHERE o.consecutivo = a.consecutivo;

            WITH orden AS (
                SELECT consecutivo, lead(consecutivo) OVER (PARTITION BY researcher_id ORDER BY consecutivo) AS siguiente
                FROM public.audi_researcher
            ), versiones AS (
                SELECT a.consecutivo, a.accion,
                       jsonb_build_object('name_1', a.name_1, 'last_name_1', a.last_name_1, 'group', COALESCE(ga.group_name, a.cod_minciencias)) AS antes,
                       CASE
                           WHEN s.consecutivo IS NOT NULL THEN jsonb_build_object('name_1', s.name_1, 'last_name_1', s.last_name_1, 'group', COALESCE(gs.group_name, s.cod_minciencias))
                           WHEN r.researcher_id IS NOT NULL THEN jsonb_build_object('name_1', r.name_1, 'last_name_1', r.last_name_1, 'group', COALESCE(gr.group_name, r.cod_minciencias))
                       END AS despues
                FROM public.audi_researcher a
                JOIN orden o ON o.consecutivo = a.consecutivo
                LEFT JOIN public.audi_researcher s ON s.consecutivo = o.siguiente
                LEFT JOIN public.researcher r ON r.researcher_id = a.researcher_id
                LEFT JOIN public.research_group ga ON ga.cod_minciencias = a.cod_minciencias
                LEFT JOIN public.research_group gs ON gs.cod_minciencias = s.cod_minciencias
                LEFT JOIN public.research_group gr ON gr.cod_minciencias = r.cod_minciencias
            )
            UPDATE public.audi_researcher a SET
                datos_antes = v.antes,
                datos_despues = CASE WHEN v.accion = 'D' THEN NULL ELSE v.despues END
            FROM versiones v
            WHERE v.consecutivo = a.consecutivo;
        SQL);
    }
};

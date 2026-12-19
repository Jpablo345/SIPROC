-- Auditoría de la pestaña Investigadores: funciones y triggers vigentes.
--
-- Este archivo es la única versión que vale. App\Database\AuditSql lo aplica completo al final de cada
-- `php artisan migrate`, también cuando no hay migraciones pendientes. Para cambiar la auditoría se edita
-- aquí y se corre migrate; las tablas audi_* sí cambian con migraciones.
--
-- Va antes de publicaciones, que usa audi_researcher_nombre.
-- Etiquetas: App\Support\Audit\ResearcherSource.

CREATE OR REPLACE FUNCTION public.audi_researcher_datos(r researcher) RETURNS jsonb LANGUAGE sql STABLE AS $$
    SELECT jsonb_build_object(
        'name_1', r.name_1,
        'name_2', r.name_2,
        'last_name_1', r.last_name_1,
        'last_name_2', r.last_name_2,
        'document', r.document,
        'email', r.email,
        'phone', r.phone,
        'group', COALESCE((SELECT g.group_name FROM public.research_group g WHERE g.cod_minciencias = r.cod_minciencias), r.cod_minciencias),
        'institution', COALESCE((SELECT i.institution_name FROM public.institution i WHERE i.institution_id = r.institution_id), 'Institución eliminada n.º ' || r.institution_id)
    );
$$;

-- Nombre de un investigador, aunque ya lo hayan borrado: lo toma de su último movimiento.
CREATE OR REPLACE FUNCTION public.audi_researcher_nombre(id bigint) RETURNS text LANGUAGE sql STABLE AS $$
    SELECT concat_ws(' ', NULLIF(d->>'name_1', ''), NULLIF(d->>'name_2', ''), NULLIF(d->>'last_name_1', ''), NULLIF(d->>'last_name_2', ''))
    FROM (
        SELECT COALESCE(
            (SELECT to_jsonb(r) FROM public.researcher r WHERE r.researcher_id = id),
            (SELECT a.datos_antes FROM public.audi_researcher a WHERE a.researcher_id = id AND a.accion = 'D' ORDER BY a.consecutivo DESC LIMIT 1)
        ) AS d
    ) persona;
$$;

CREATE OR REPLACE FUNCTION public.audi_researcher_func() RETURNS trigger LANGUAGE plpgsql AS $$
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
$$;

-- El borrado se registra antes de que la cascada quite al investigador de sus
-- publicaciones: audi_researcher_nombre busca ahí el nombre de quien ya no existe.
CREATE OR REPLACE TRIGGER trg_grabar_audi_researcher AFTER INSERT OR UPDATE
    ON public.researcher
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_researcher_func();

CREATE OR REPLACE TRIGGER trg_grabar_audi_researcher_del BEFORE DELETE
    ON public.researcher
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_researcher_func();

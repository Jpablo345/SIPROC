-- Auditoría de la pestaña Campos de los tipos: funciones y triggers vigentes.
--
-- Este archivo es la única versión que vale. App\Database\AuditSql lo aplica completo al final de cada
-- `php artisan migrate`, también cuando no hay migraciones pendientes. Para cambiar la auditoría se edita
-- aquí y se corre migrate; las tablas audi_* sí cambian con migraciones.
--
-- Guarda la fila completa; la pantalla descarta las columnas técnicas.
-- Etiquetas: App\Support\Audit\TypeFieldSource.

CREATE OR REPLACE FUNCTION public.audi_publication_type_field_func() RETURNS trigger LANGUAGE plpgsql AS $$
    BEGIN
        IF (TG_OP = 'INSERT') THEN
            INSERT INTO public.audi_publication_type_field (field_id, type_id, datos_antes, datos_despues, fecha_registro, usuario, accion, app_user_id)
            VALUES (NEW.field_id, NEW.type_id, NULL, to_jsonb(NEW), CURRENT_TIMESTAMP(0), CURRENT_USER, 'I',
                    NULLIF(current_setting('app.user_id', true), '')::bigint);
            RETURN NEW;
        ELSIF (TG_OP = 'UPDATE') THEN
            INSERT INTO public.audi_publication_type_field (field_id, type_id, datos_antes, datos_despues, fecha_registro, usuario, accion, app_user_id)
            VALUES (OLD.field_id, OLD.type_id, to_jsonb(OLD), to_jsonb(NEW), CURRENT_TIMESTAMP(0), CURRENT_USER, 'U',
                    NULLIF(current_setting('app.user_id', true), '')::bigint);
            RETURN NEW;
        ELSIF (TG_OP = 'DELETE') THEN
            INSERT INTO public.audi_publication_type_field (field_id, type_id, datos_antes, datos_despues, fecha_registro, usuario, accion, app_user_id)
            VALUES (OLD.field_id, OLD.type_id, to_jsonb(OLD), NULL, CURRENT_TIMESTAMP(0), CURRENT_USER, 'D',
                    NULLIF(current_setting('app.user_id', true), '')::bigint);
            RETURN OLD;
        END IF;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_type_field AFTER INSERT OR DELETE OR UPDATE
    ON public.publication_type_field
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_publication_type_field_func();

-- Auditoría de la pestaña Usuarios: funciones y triggers vigentes.
--
-- Este archivo es la única versión que vale. App\Database\AuditSql lo aplica completo al final de cada
-- `php artisan migrate`, también cuando no hay migraciones pendientes. Para cambiar la auditoría se edita
-- aquí y se corre migrate; las tablas audi_* sí cambian con migraciones.
--
-- Etiquetas: App\Support\Audit\UserSource.

-- Columnas de users que se auditan. Es una lista cerrada: una columna nueva no se copia sola.
CREATE OR REPLACE FUNCTION public.audi_users_datos(u users) RETURNS jsonb LANGUAGE sql STABLE AS $$
    SELECT jsonb_build_object(
        'name', u.name,
        'email', u.email,
        'user_type', u.user_type,
        'code', u.code,
        'email_verified_at', u.email_verified_at,
        'deactivated_at', u.deactivated_at
    );
$$;

CREATE OR REPLACE FUNCTION public.audi_users_func() RETURNS trigger LANGUAGE plpgsql AS $$
    DECLARE
        antes   jsonb;
        despues jsonb;
    BEGIN
        IF (TG_OP <> 'INSERT') THEN
            antes := public.audi_users_datos(OLD);
        END IF;
        IF (TG_OP <> 'DELETE') THEN
            despues := public.audi_users_datos(NEW);
        END IF;

        IF (TG_OP = 'UPDATE') THEN
            IF (OLD.password IS DISTINCT FROM NEW.password) THEN
                despues := despues || '{"password_changed": true}'::jsonb;
            END IF;
            -- Iniciar sesión solo cambia remember_token: no es un cambio de la cuenta.
            IF (antes = despues) THEN
                RETURN NULL;
            END IF;
        END IF;

        INSERT INTO public.audi_users (user_id, datos_antes, datos_despues, fecha_registro, usuario, accion, app_user_id)
        VALUES (COALESCE(NEW.id, OLD.id), antes, despues, CURRENT_TIMESTAMP(0), CURRENT_USER, left(TG_OP, 1),
                NULLIF(current_setting('app.user_id', true), '')::bigint);
        RETURN NULL;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_users AFTER INSERT OR DELETE OR UPDATE
    ON public.users
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_users_func();

-- El rol vive en model_has_roles. Todo cambio de rol se guarda como modificación de la cuenta.
CREATE OR REPLACE FUNCTION public.audi_user_role_func() RETURNS trigger LANGUAGE plpgsql AS $$
    DECLARE
        cuenta      bigint;
        persona     jsonb;
        rol_antes   text;
        rol_despues text;
    BEGIN
        IF (TG_OP <> 'INSERT') THEN
            IF (OLD.model_type <> 'App\Models\User') THEN
                RETURN NULL;
            END IF;
            cuenta := OLD.model_id;
            SELECT name INTO rol_antes FROM public.roles WHERE id = OLD.role_id;
        END IF;
        IF (TG_OP <> 'DELETE') THEN
            IF (NEW.model_type <> 'App\Models\User') THEN
                RETURN NULL;
            END IF;
            cuenta := NEW.model_id;
            SELECT name INTO rol_despues FROM public.roles WHERE id = NEW.role_id;
        END IF;

        SELECT jsonb_build_object('name', name, 'email', email) INTO persona FROM public.users WHERE id = cuenta;
        persona := COALESCE(persona, '{}'::jsonb);

        INSERT INTO public.audi_users (user_id, datos_antes, datos_despues, fecha_registro, usuario, accion, app_user_id)
        VALUES (cuenta, persona || jsonb_build_object('role', rol_antes), persona || jsonb_build_object('role', rol_despues),
                CURRENT_TIMESTAMP(0), CURRENT_USER, 'U', NULLIF(current_setting('app.user_id', true), '')::bigint);
        RETURN NULL;
    END;
$$;

CREATE OR REPLACE TRIGGER trg_grabar_audi_user_role AFTER INSERT OR DELETE OR UPDATE
    ON public.model_has_roles
    FOR EACH ROW
    EXECUTE FUNCTION public.audi_user_role_func();

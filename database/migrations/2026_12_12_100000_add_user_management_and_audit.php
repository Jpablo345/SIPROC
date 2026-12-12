<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gestión de usuarios: las cuentas se desactivan (no se borran) y audi_users registra
 * altas, cambios de datos, de rol y de estado. La contraseña nunca se guarda en la
 * auditoría: solo queda la marca password_changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable();
        });

        $this->givePermissionToSeeAudit();

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TABLE public.audi_users (
                consecutivo     bigserial PRIMARY KEY,
                user_id         bigint NULL,
                datos_antes     jsonb NULL,
                datos_despues   jsonb NULL,
                fecha_registro  timestamp NULL,
                usuario         varchar(20) NULL,
                accion          char(1) NULL,
                app_user_id     bigint NULL
            );
            CREATE INDEX audi_users_user_id_index ON public.audi_users (user_id);
            CREATE INDEX audi_publication_publication_id_index ON public.audi_publication (publication_id);
            CREATE INDEX audi_researcher_researcher_id_index ON public.audi_researcher (researcher_id);

            -- Columnas de users que se auditan. Es una lista cerrada: una columna nueva no se copia sola.
            CREATE OR REPLACE FUNCTION public.audi_users_datos(u public.users) RETURNS jsonb AS $DATOS$
                SELECT jsonb_build_object(
                    'name', u.name,
                    'email', u.email,
                    'user_type', u.user_type,
                    'code', u.code,
                    'email_verified_at', u.email_verified_at,
                    'deactivated_at', u.deactivated_at
                );
            $DATOS$ LANGUAGE SQL STABLE;

            CREATE OR REPLACE FUNCTION public.audi_users_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_USERS$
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
            $TRG_GRABAR_AUDI_USERS$ LANGUAGE PLPGSQL;

            CREATE TRIGGER TRG_GRABAR_AUDI_USERS
            AFTER INSERT OR UPDATE OR DELETE ON public.users
            FOR EACH ROW EXECUTE FUNCTION public.audi_users_func();

            -- El rol vive en model_has_roles. Todo cambio de rol se guarda como modificación de la cuenta.
            CREATE OR REPLACE FUNCTION public.audi_user_role_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_USER_ROLE$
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
            $TRG_GRABAR_AUDI_USER_ROLE$ LANGUAGE PLPGSQL;

            CREATE TRIGGER TRG_GRABAR_AUDI_USER_ROLE
            AFTER INSERT OR UPDATE OR DELETE ON public.model_has_roles
            FOR EACH ROW EXECUTE FUNCTION public.audi_user_role_func();
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_USER_ROLE ON public.model_has_roles;
                DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_USERS ON public.users;
                DROP FUNCTION IF EXISTS public.audi_user_role_func();
                DROP FUNCTION IF EXISTS public.audi_users_func();
                DROP FUNCTION IF EXISTS public.audi_users_datos(public.users);
                DROP TABLE IF EXISTS public.audi_users;
                DROP INDEX IF EXISTS public.audi_publication_publication_id_index;
                DROP INDEX IF EXISTS public.audi_researcher_researcher_id_index;
            SQL);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('deactivated_at');
        });

        Permission::where('name', 'ver-auditoria')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Permiso para ver la auditoría: solo Administrador. También está en RoleSeeder
     * para instalaciones nuevas.
     */
    private function givePermissionToSeeAudit(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'ver-auditoria', 'guard_name' => 'web']);
        Role::where('name', 'Administrador')->where('guard_name', 'web')->first()?->givePermissionTo('ver-auditoria');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

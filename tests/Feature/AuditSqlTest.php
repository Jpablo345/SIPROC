<?php

namespace Tests\Feature;

use App\Database\AuditSql;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AuditSqlTest extends TestCase
{
    use RefreshDatabase;

    /** Deja audi_users_datos como si alguien la hubiera cambiado a mano. */
    private function breakUsersAudit(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.audi_users_datos(u users) RETURNS jsonb LANGUAGE sql STABLE AS $$ SELECT '{}'::jsonb $$
            SQL);
    }

    private function usersAuditFromFile(): bool
    {
        return str_contains(
            DB::scalar("select pg_get_functiondef('public.audi_users_datos(users)'::regprocedure)"),
            "'user_type', u.user_type",
        );
    }

    public function test_the_files_are_applied_in_order(): void
    {
        $this->assertSame(
            ['1_usuarios.sql', '2_investigadores.sql', '3_campos.sql', '4_publicaciones.sql'],
            array_map('basename', app(AuditSql::class)->files()),
        );
    }

    public function test_every_audit_function_and_trigger_comes_from_the_files(): void
    {
        $files = collect(app(AuditSql::class)->files())->map(fn (string $file) => File::get($file))->implode("\n");
        $functions = DB::table('pg_proc')->where('proname', 'like', 'audi\_%')->pluck('proname');
        $triggers = DB::table('pg_trigger')->where('tgname', 'like', 'trg\_grabar\_audi\_%')->pluck('tgname');

        $this->assertCount(18, $functions);
        $this->assertCount(13, $triggers);

        foreach ($functions as $function) {
            $this->assertStringContainsString("FUNCTION public.{$function}(", $files, "{$function} no está en database/sql/auditoria.");
        }
        foreach ($triggers as $trigger) {
            $this->assertStringContainsString("TRIGGER {$trigger} ", $files, "{$trigger} no está en database/sql/auditoria.");
        }
    }

    public function test_migrate_applies_the_files_even_with_nothing_to_migrate(): void
    {
        $this->breakUsersAudit();

        $this->artisan('migrate')->expectsOutputToContain('Nothing to migrate')->assertSuccessful();

        $this->assertTrue($this->usersAuditFromFile());
    }

    public function test_rolling_back_or_pretending_does_not_touch_the_audit(): void
    {
        $this->breakUsersAudit();

        event(new MigrationsEnded('down'));
        event(new NoPendingMigrations('down'));
        event(new MigrationsEnded('up', ['pretend' => true]));

        $this->assertFalse($this->usersAuditFromFile());

        event(new MigrationsEnded('up'));

        $this->assertTrue($this->usersAuditFromFile());
    }
}

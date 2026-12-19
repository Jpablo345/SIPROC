<?php

namespace App\Listeners;

use App\Database\AuditSql;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Migrations\Migrator;

/**
 * Deja la auditoría como dicen los archivos de database/sql/auditoria después de cada migrate, haya o
 * no migraciones pendientes: editar un archivo y correr migrate basta.
 *
 * Al deshacer migraciones no hace nada: las funciones no vuelven a una versión anterior, porque esa
 * versión ya no existe en ningún archivo. Tampoco cuando --pretend muestra migraciones pendientes. Sin
 * pendientes Laravel no dice si se pidió --pretend, y aplica los archivos igual.
 */
class ApplyAuditSql
{
    public function __construct(private AuditSql $auditSql, private Migrator $migrator) {}

    public function handle(MigrationsEnded|NoPendingMigrations $event): void
    {
        $pretending = $event instanceof MigrationsEnded && ($event->options['pretend'] ?? false);

        if ($event->method !== 'up' || $pretending) {
            return;
        }

        // La conexión con la que corre migrate, también si se pidió otra con --database.
        $this->auditSql->apply($this->migrator->resolveConnection($this->migrator->getConnection()));
    }
}

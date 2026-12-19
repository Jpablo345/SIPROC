<?php

namespace App\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\File;

/**
 * Funciones y triggers de la auditoría, en database/sql/auditoria: un archivo por pestaña de la pantalla
 * de Auditoría. Esos archivos son la única versión vigente. Las migraciones viejas crearon versiones
 * anteriores; ApplyAuditSql los vuelve a aplicar al final de cada migrate, así que siempre ganan.
 *
 * Las tablas audi_* no están aquí: guardan el historial y cambian con migraciones.
 */
final class AuditSql
{
    /**
     * Los archivos en el orden en que se aplican: el número del nombre lo decide. Publicaciones va
     * después de investigadores porque usa audi_researcher_nombre.
     *
     * @return list<string> rutas absolutas
     */
    public function files(): array
    {
        return collect(File::glob(database_path('sql/auditoria/*.sql')))
            ->sort(fn (string $a, string $b) => strnatcmp(basename($a), basename($b)))
            ->values()
            ->all();
    }

    /**
     * Aplica todos los archivos en una transacción: o quedan todos o ninguno. Cada archivo usa
     * CREATE OR REPLACE, así que aplicarlos de nuevo no cambia nada. Solo existe en PostgreSQL.
     */
    public function apply(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $connection->transaction(function () use ($connection): void {
            foreach ($this->files() as $file) {
                $connection->unprepared(File::get($file));
            }
        });
    }
}

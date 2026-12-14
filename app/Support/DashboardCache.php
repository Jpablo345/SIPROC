<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Caché de los datos del panel general. Cuando la aplicación escribe en una tabla del panel cambia la
 * versión y las entradas viejas dejan de usarse, así que el panel no muestra datos atrasados.
 * El vencimiento cubre lo que se cambie por fuera de la aplicación, directamente en la base de datos.
 */
class DashboardCache
{
    private const VERSION_KEY = 'dashboard:version';

    private const TTL_SECONDS = 300;

    /** Tablas de las que salen los datos del panel. */
    private const TABLES = [
        'publication', 'publication_type', 'article', 'book', 'journal',
        'researcher', 'researcher_publication', 'research_group', 'event', 'researcher_event',
    ];

    /**
     * Revisa las consultas y no los eventos de los modelos porque varias pantallas
     * guardan con where()->update(), que no dispara eventos.
     */
    public static function invalidateOnWrites(): void
    {
        $writes = '/^\s*(?:insert into|update|delete from)\s+"(?:'.implode('|', self::TABLES).')"/i';

        DB::listen(function (QueryExecuted $query) use ($writes): void {
            if (preg_match($writes, $query->sql) === 1) {
                self::flush();
            }
        });
    }

    public static function remember(string $year, string $group, Closure $callback): array
    {
        // El mes cuenta por "Registros de este mes".
        $version = Cache::get(self::VERSION_KEY, 'inicial').'|'.now()->format('Y-m');
        // La versión va dentro de la entrada y no en la clave, para reemplazar la vieja en lugar de acumularlas.
        $key = 'dashboard:datos:'.sha1("$year|$group");
        $entry = Cache::get($key);

        if (($entry['version'] ?? null) === $version) {
            return $entry['data'];
        }

        $data = $callback();
        Cache::put($key, ['version' => $version, 'data' => $data], self::TTL_SECONDS);

        return $data;
    }

    /** Espera a que se confirme la transacción: antes, otra petición podría volver a guardar los datos viejos. */
    public static function flush(): void
    {
        DB::afterCommit(fn () => Cache::forever(self::VERSION_KEY, (string) Str::uuid()));
    }
}

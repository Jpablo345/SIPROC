<?php

namespace App\Support;

/**
 * Qué permite cada permiso, en palabras de quien administra las cuentas.
 */
class PermissionLabels
{
    private const LABELS = [
        'consultar' => 'Consultar publicaciones, investigadores y grupos',
        'agregar' => 'Registrar información nueva',
        'editar-propios' => 'Editar lo que registró',
        'eliminar-propios' => 'Eliminar lo que registró',
        'gestionar-tipos' => 'Crear y configurar tipos de publicación',
        'editar-todos' => 'Editar lo que registraron otras personas',
        'eliminar-todos' => 'Eliminar lo que registraron otras personas',
        'gestionar-usuarios' => 'Cambiar roles y desactivar cuentas',
        'ver-auditoria' => 'Ver la auditoría',
    ];

    /**
     * @param  iterable<string>  $permissions
     * @return list<string> en el orden de la lista de arriba
     */
    public static function describe(iterable $permissions): array
    {
        $permissions = collect($permissions);

        return [
            ...array_values(array_intersect_key(self::LABELS, $permissions->flip()->all())),
            ...$permissions->reject(fn (string $name) => isset(self::LABELS[$name]))->values()->all(),
        ];
    }
}

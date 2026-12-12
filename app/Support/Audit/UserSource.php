<?php

namespace App\Support\Audit;

use App\Models\AudiUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class UserSource extends AuditSource
{
    private const LABELS = [
        'name' => 'Nombre',
        'email' => 'Correo',
        'user_type' => 'Tipo de usuario',
        'code' => 'Código',
        'email_verified_at' => 'Correo verificado',
        'password_changed' => 'Contraseña',
        'deactivated_at' => 'Estado',
        'role' => 'Rol',
    ];

    public function label(): string
    {
        return 'Usuarios';
    }

    public function searchPlaceholder(): string
    {
        return 'Buscar por nombre o correo';
    }

    public function query(): Builder
    {
        return AudiUser::query();
    }

    public function search(Builder $query, string $term): void
    {
        $query->where(function (Builder $inner) use ($term): void {
            foreach (['datos_antes->name', 'datos_antes->email', 'datos_despues->name', 'datos_despues->email'] as $column) {
                $inner->orWhere($column, 'ilike', "%{$term}%");
            }
        });
    }

    public function entries(Collection $rows, callable $actorName): Collection
    {
        $existing = User::whereIn('id', $rows->pluck('user_id'))->pluck('email', 'id');

        return $rows->map(function (AudiUser $row) use ($existing, $actorName) {
            $before = $row->datos_antes ?? [];
            $after = $row->datos_despues ?? [];
            $person = $after ?: $before;

            return new AuditEntry(
                id: $row->consecutivo,
                date: $row->fecha_registro,
                action: $row->accion,
                actor: $actorName($row->app_user_id),
                subject: $person['name'] ?? "Cuenta {$row->user_id}",
                detail: $person['email'] ?? null,
                url: $existing->has($row->user_id) ? route('administracion.usuarios', ['buscar' => $existing[$row->user_id]]) : null,
                changes: $this->diff($before, $after, self::LABELS, fn (string $field, mixed $value) => $this->format($field, $value, $row)),
            );
        });
    }

    private function format(string $field, mixed $value, AudiUser $row): ?string
    {
        return match ($field) {
            'user_type' => match ($value) {
                'student' => 'Estudiante',
                'teacher' => 'Docente o investigador',
                default => self::text($value),
            },
            'email_verified_at' => self::date($value),
            'password_changed' => $value ? 'Cambiada' : null,
            // Solo tiene sentido al modificar: una cuenta nueva siempre nace activa.
            'deactivated_at' => $row->accion === 'U' ? ($value ? 'Desactivada' : 'Activa') : null,
            // Solo los movimientos de rol traen la clave: en los demás no hay nada que decir del rol.
            'role' => $value ?? (array_key_exists('role', $row->datos_despues ?? []) ? 'Sin rol' : null),
            default => self::text($value),
        };
    }
}

<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Una tabla de auditoría: cómo se busca en ella y cómo se convierte cada fila en un AuditEntry.
 */
abstract class AuditSource
{
    /** Movimientos de antes de 2026-12-15, cuando la auditoría guardaba menos datos. */
    private const UNKNOWN = 'El registro ya no existe, así que no se conoce el valor nuevo.';

    private const NOT_RECORDED = 'Es un movimiento antiguo: la auditoría no guardaba todavía el dato que cambió.';

    /** Nombre de la pestaña. */
    abstract public function label(): string;

    abstract public function searchPlaceholder(): string;

    abstract public function query(): Builder;

    abstract public function search(Builder $query, string $term): void;

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Model>  $rows  filas de la página actual
     * @param  callable(?int): ?string  $actorName
     * @return Collection<int, AuditEntry>
     */
    abstract public function entries(Collection $rows, callable $actorName): Collection;

    /**
     * Compara los valores campo por campo y deja solo los que cambiaron. En un alta o un
     * borrado quedan los que tenían valor.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, string>  $labels  campo => etiqueta, en el orden en que se muestran
     * @param  (callable(string, mixed): ?string)|null  $format
     * @return list<array{label: string, before: ?string, after: ?string}>
     */
    protected function diff(array $before, array $after, array $labels, ?callable $format = null): array
    {
        $format ??= fn (string $field, mixed $value) => self::text($value);
        $changes = [];

        foreach ($labels as $field => $label) {
            $old = $format($field, $before[$field] ?? null);
            $new = $format($field, $after[$field] ?? null);

            if ($old !== $new) {
                $changes[] = ['label' => $label, 'before' => $old, 'after' => $new];
            }
        }

        return $changes;
    }

    /**
     * Aclaración para los movimientos antiguos que no tienen qué mostrar.
     *
     * @param  list<array{label: string, before: ?string, after: ?string}>  $changes
     */
    protected function noteFor(Model $row, array $changes): ?string
    {
        return match (true) {
            $row->accion !== 'U' => null,
            $row->datos_despues === null => self::UNKNOWN,
            $changes === [] => self::NOT_RECORDED,
            default => null,
        };
    }

    public static function text(mixed $value): ?string
    {
        return match (true) {
            $value === null, $value === '', $value === [] => null,
            is_bool($value) => $value ? 'Sí' : 'No',
            is_array($value) => collect($value)
                ->map(fn (mixed $item, int|string $key) => (is_string($key) ? "{$key}: " : '').(self::text($item) ?? 'vacío'))
                ->implode(', '),
            default => (string) $value,
        };
    }

    protected static function date(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->translatedFormat('j M Y, H:i') : null;
    }
}

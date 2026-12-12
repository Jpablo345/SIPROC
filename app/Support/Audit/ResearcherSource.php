<?php

namespace App\Support\Audit;

use App\Models\AudiResearcher;
use App\Models\Researcher;
use App\Models\ResearchGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ResearcherSource extends AuditSource
{
    use ComparesWithNextRow;

    private const LABELS = [
        'name_1' => 'Primer nombre',
        'last_name_1' => 'Primer apellido',
        'cod_minciencias' => 'Grupo',
    ];

    public function label(): string
    {
        return 'Investigadores';
    }

    public function searchPlaceholder(): string
    {
        return 'Buscar por nombre o apellido';
    }

    public function query(): Builder
    {
        return AudiResearcher::query();
    }

    public function search(Builder $query, string $term): void
    {
        $query->whereRaw("concat_ws(' ', name_1, last_name_1) ilike ?", ["%{$term}%"]);
    }

    public function entries(Collection $rows, callable $actorName): Collection
    {
        $current = Researcher::whereIn('researcher_id', $rows->pluck('researcher_id'))->get()->keyBy('researcher_id');
        $next = $this->nextVersions($rows, 'researcher_id', $current);
        $groups = ResearchGroup::whereIn('cod_minciencias', $rows->concat($next->filter())->pluck('cod_minciencias')->filter())
            ->pluck('group_name', 'cod_minciencias');

        $format = fn (string $field, mixed $value) => $field === 'cod_minciencias' && $value
            ? ($groups[$value] ?? $value)
            : self::text($value);

        return $rows->map(function (AudiResearcher $row) use ($current, $next, $format, $actorName) {
            $after = $row->accion === 'D' ? null : $next->get($row->consecutivo);
            $unknown = $row->accion === 'U' && ! $after;
            $changes = $unknown ? [] : $this->diff(
                $row->only(array_keys(self::LABELS)),
                $after?->only(array_keys(self::LABELS)) ?? [],
                self::LABELS,
                $format,
            );

            return new AuditEntry(
                id: $row->consecutivo,
                date: $row->fecha_registro,
                action: $row->accion,
                actor: $actorName($row->app_user_id),
                subject: trim("{$row->name_1} {$row->last_name_1}") ?: "Investigador {$row->researcher_id}",
                detail: null,
                url: $current->has($row->researcher_id) ? route('investigadores.show', $row->researcher_id) : null,
                changes: $changes,
                note: match (true) {
                    $unknown => self::UNKNOWN,
                    $row->accion === 'U' && $changes === [] => 'Cambió un dato que esta tabla no guarda: segundo nombre o apellido, documento, correo o teléfono.',
                    default => null,
                },
            );
        });
    }
}

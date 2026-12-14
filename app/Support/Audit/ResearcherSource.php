<?php

namespace App\Support\Audit;

use App\Models\AudiResearcher;
use App\Models\Researcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ResearcherSource extends AuditSource
{
    private const LABELS = [
        'name_1' => 'Primer nombre',
        'name_2' => 'Segundo nombre',
        'last_name_1' => 'Primer apellido',
        'last_name_2' => 'Segundo apellido',
        'document' => 'Documento',
        'email' => 'Correo',
        'phone' => 'Teléfono',
        'group' => 'Grupo',
        'institution' => 'Institución propia',
    ];

    public function label(): string
    {
        return 'Investigadores';
    }

    public function searchPlaceholder(): string
    {
        return 'Buscar por nombre, documento o correo';
    }

    public function query(): Builder
    {
        return AudiResearcher::query();
    }

    public function search(Builder $query, string $term): void
    {
        $query->whereRaw(<<<'SQL'
            concat_ws(' ', name_1, last_name_1,
                datos_antes->>'name_1', datos_antes->>'name_2', datos_antes->>'last_name_1', datos_antes->>'last_name_2', datos_antes->>'document', datos_antes->>'email',
                datos_despues->>'name_1', datos_despues->>'name_2', datos_despues->>'last_name_1', datos_despues->>'last_name_2', datos_despues->>'document', datos_despues->>'email') ilike ?
            SQL, ["%{$term}%"]);
    }

    public function entries(Collection $rows, callable $actorName): Collection
    {
        $existing = Researcher::whereIn('researcher_id', $rows->pluck('researcher_id'))->pluck('researcher_id')->flip();

        return $rows->map(function (AudiResearcher $row) use ($existing, $actorName) {
            $changes = $row->accion === 'U' && $row->datos_despues === null
                ? []
                : $this->diff($row->datos_antes ?? [], $row->datos_despues ?? [], self::LABELS);

            return new AuditEntry(
                id: $row->consecutivo,
                date: $row->fecha_registro,
                action: $row->accion,
                actor: $actorName($row->app_user_id),
                subject: trim("{$row->name_1} {$row->last_name_1}") ?: "Investigador {$row->researcher_id}",
                detail: null,
                url: $existing->has($row->researcher_id) ? route('investigadores.show', $row->researcher_id) : null,
                changes: $changes,
                note: $this->noteFor($row, $changes),
            );
        });
    }
}

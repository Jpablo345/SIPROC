<?php

namespace App\Support\Audit;

use App\Models\AudiPublicationTypeField;
use App\Models\PublicationType;
use App\Models\PublicationTypeField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TypeFieldSource extends AuditSource
{
    private const LABELS = [
        'label' => 'Nombre del campo',
        'key' => 'Clave',
        'field_type' => 'Tipo de dato',
        'required' => 'Obligatorio',
        'multiple' => 'Varias opciones',
        'options' => 'Opciones',
        'rules' => 'Validaciones',
        'help_text' => 'Texto de ayuda',
        'error_message' => 'Mensaje de error',
        'sort_order' => 'Orden',
        'active' => 'Activo',
    ];

    public function label(): string
    {
        return 'Campos de los tipos';
    }

    public function searchPlaceholder(): string
    {
        return 'Buscar por campo o tipo de publicación';
    }

    public function query(): Builder
    {
        return AudiPublicationTypeField::query();
    }

    public function search(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner
            ->where('datos_antes->label', 'ilike', "%{$term}%")
            ->orWhere('datos_despues->label', 'ilike', "%{$term}%")
            ->orWhereIn('type_id', PublicationType::where('type_name', 'ilike', "%{$term}%")->select('type_id')));
    }

    public function entries(Collection $rows, callable $actorName): Collection
    {
        $types = PublicationType::whereIn('type_id', $rows->pluck('type_id'))->pluck('type_name', 'type_id');

        $format = fn (string $field, mixed $value) => $field === 'field_type' && $value
            ? (PublicationTypeField::TYPES[$value] ?? $value)
            : self::text($value);

        return $rows->map(fn (AudiPublicationTypeField $row) => new AuditEntry(
            id: $row->consecutivo,
            date: $row->fecha_registro,
            action: $row->accion,
            actor: $actorName($row->app_user_id),
            subject: ($row->datos_despues ?? $row->datos_antes)['label'] ?? "Campo {$row->field_id}",
            detail: isset($types[$row->type_id]) ? "En {$types[$row->type_id]}" : 'En un tipo eliminado',
            url: isset($types[$row->type_id]) ? route('publicaciones.tipos.campos', $row->type_id) : null,
            changes: $this->diff($row->datos_antes ?? [], $row->datos_despues ?? [], self::LABELS, $format),
        ));
    }
}

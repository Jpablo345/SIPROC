<?php

namespace App\Support\Audit;

use App\Models\AudiPublication;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\PublicationTypeField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PublicationSource extends AuditSource
{
    private const LABELS = [
        'title' => 'Título',
        'type' => 'Tipo',
        'publication_year' => 'Año',
        'scope' => 'Ámbito',
        'country_publication' => 'País',
        'url' => 'Enlace',
        'journal' => 'Revista',
        'doi' => 'DOI',
        'book_isbn' => 'ISBN',
        'book_type' => 'Tipo de libro',
        'editorial' => 'Editorial',
        'means_of_dissemination' => 'Medio de difusión',
        'students' => 'Estudiantes',
        'program' => 'Programa académico',
        'institution' => 'Institución',
        'start_date' => 'Inicio de la dirección',
        'graduation_date' => 'Fecha de grado',
        'distinction' => 'Distinción',
    ];

    public function label(): string
    {
        return 'Publicaciones';
    }

    public function searchPlaceholder(): string
    {
        return 'Buscar por título, autor, estudiante, DOI o ISBN';
    }

    public function query(): Builder
    {
        return AudiPublication::query();
    }

    public function search(Builder $query, string $term): void
    {
        $query->whereRaw(<<<'SQL'
            concat_ws(' ', title,
                datos_antes->>'title', datos_antes->>'authors', datos_antes->>'students', datos_antes->>'doi', datos_antes->>'book_isbn',
                datos_despues->>'title', datos_despues->>'authors', datos_despues->>'students', datos_despues->>'doi', datos_despues->>'book_isbn') ilike ?
            SQL, ["%{$term}%"]);
    }

    public function entries(Collection $rows, callable $actorName): Collection
    {
        $current = Publication::with('type')->whereIn('publication_id', $rows->pluck('publication_id'))->get()->keyBy('publication_id');
        $fields = PublicationTypeField::with('type')->get();

        return $rows->map(function (AudiPublication $row) use ($current, $fields, $actorName) {
            $publication = $current->get($row->publication_id);
            $before = $row->datos_antes ?? [];
            $after = $row->datos_despues ?? [];
            // Un movimiento que solo tocó el artículo, el libro, el trabajo dirigido o los autores no trae el tipo.
            $type = $after['type'] ?? $before['type'] ?? $publication?->type?->type_name;
            $changes = $row->accion === 'U' && $row->datos_despues === null
                ? []
                : $this->changes($before, $after, $fields, $type);

            return new AuditEntry(
                id: $row->consecutivo,
                date: $row->fecha_registro,
                action: $row->accion,
                actor: $actorName($row->app_user_id),
                subject: $row->title ?? "Publicación {$row->publication_id}",
                detail: $type,
                url: $publication ? route('publicaciones.show', $publication) : null,
                changes: $changes,
                note: $this->noteFor($row, $changes),
            );
        });
    }

    /** Los campos del tipo van entre los datos fijos y los autores. */
    private function changes(array $before, array $after, Collection $fields, ?string $type): array
    {
        $old = $before['extra'] ?? [];
        $new = $after['extra'] ?? [];
        $labels = [];
        $definitions = [];
        $people = (new PublicationType(['type_name' => $type ?? '']))->isSupervisedWork() ? 'Dirección' : 'Autores';

        foreach (array_keys($old + $new) as $key) {
            // La misma clave puede existir en varios tipos: primero se busca en el de la publicación.
            $matches = $fields->where('key', $key);
            $definitions[$key] = $matches->first(fn (PublicationTypeField $field) => $field->type?->type_name === $type) ?? $matches->first();
            $labels[$key] = $definitions[$key]?->label ?? $key;
        }

        return [
            ...$this->diff($before, $after, self::LABELS),
            ...$this->diff($old, $new, $labels, fn (string $key, mixed $value) => $definitions[$key]?->display($value) ?? self::text($value)),
            ...$this->diff($before, $after, ['authors' => $people]),
        ];
    }
}

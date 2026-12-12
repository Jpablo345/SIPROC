<?php

namespace App\Support\Audit;

use App\Models\AudiPublication;
use App\Models\Publication;
use App\Models\PublicationTypeField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PublicationSource extends AuditSource
{
    use ComparesWithNextRow;

    public function label(): string
    {
        return 'Publicaciones';
    }

    public function searchPlaceholder(): string
    {
        return 'Buscar por título';
    }

    public function query(): Builder
    {
        return AudiPublication::query();
    }

    public function search(Builder $query, string $term): void
    {
        $query->where('title', 'ilike', "%{$term}%");
    }

    public function entries(Collection $rows, callable $actorName): Collection
    {
        $current = Publication::whereIn('publication_id', $rows->pluck('publication_id'))->get()->keyBy('publication_id');
        $next = $this->nextVersions($rows, 'publication_id', $current);
        $fields = PublicationTypeField::get(['type_id', 'key', 'label']);

        return $rows->map(function (AudiPublication $row) use ($current, $next, $fields, $actorName) {
            $publication = $current->get($row->publication_id);
            $after = $row->accion === 'D' ? null : $next->get($row->consecutivo);
            $old = $this->values($row);
            $new = $after ? $this->values($after) : [];
            $unknown = $row->accion === 'U' && ! $after;
            $changes = $unknown ? [] : $this->diff($old, $new, $this->labels($old + $new, $fields, $publication?->type_id));

            return new AuditEntry(
                id: $row->consecutivo,
                date: $row->fecha_registro,
                action: $row->accion,
                actor: $actorName($row->app_user_id),
                subject: $row->title ?? "Publicación {$row->publication_id}",
                detail: null,
                url: $publication ? route('publicaciones.show', $publication) : null,
                changes: $changes,
                note: match (true) {
                    $unknown => self::UNKNOWN,
                    $row->accion === 'U' && $changes === [] => 'Cambió un dato que esta tabla no guarda: ámbito, país, enlace o tipo.',
                    default => null,
                },
            );
        });
    }

    /** @return array<string, mixed> los campos del tipo quedan como extra.clave */
    private function values(AudiPublication|Publication $version): array
    {
        return [
            'title' => $version->title,
            'publication_year' => $version->publication_year,
            ...collect($version->extra_attributes ?? [])->mapWithKeys(fn (mixed $value, string $key) => ["extra.{$key}" => $value]),
        ];
    }

    private function labels(array $values, Collection $fields, ?int $typeId): array
    {
        $labels = ['title' => 'Título', 'publication_year' => 'Año'];

        foreach (array_keys($values) as $name) {
            if (str_starts_with($name, 'extra.')) {
                $key = substr($name, 6);
                // La misma clave puede existir en varios tipos: primero se busca en el de la publicación.
                $matches = $fields->where('key', $key);
                $labels[$name] = ($matches->firstWhere('type_id', $typeId) ?? $matches->first())?->label ?? $key;
            }
        }

        return $labels;
    }
}

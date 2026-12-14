<?php

namespace App\Support;

use App\Models\Publication;
use App\Models\PublicationType;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Reparte las publicaciones de un reporte: artículos, libros y un grupo por cada tipo restante.
 * Lo usan el Excel (una hoja por grupo) y el PDF (una sección por grupo).
 * Espera las publicaciones con article, book y type.fields cargados.
 */
final readonly class PublicationsByType
{
    /**
     * @param  Collection<int, Publication>  $articles
     * @param  Collection<int, Publication>  $books
     * @param  Collection<int, array{name: string, type: ?PublicationType, publications: Collection<int, Publication>}>  $types
     */
    private function __construct(
        public Collection $articles,
        public Collection $books,
        public Collection $types,
    ) {}

    public static function from(Collection $publications): self
    {
        [$articles, $rest] = $publications->partition(fn (Publication $p) => $p->article !== null);
        [$books, $rest] = $rest->partition(fn (Publication $p) => $p->book !== null);

        return new self(
            $articles->values(),
            $books->values(),
            $rest->groupBy(fn (Publication $p) => $p->type_id ?? 0)
                ->map(fn (Collection $group) => [
                    'name' => Str::ucfirst($group->first()->type?->type_name ?? 'Sin tipo'),
                    'type' => $group->first()->type,
                    'publications' => $group->values(),
                ])
                ->sortBy(fn (array $group) => Str::lower(Str::ascii($group['name'])))
                ->values(),
        );
    }

    /**
     * Total de cada grupo con publicaciones, para el resumen del reporte.
     *
     * @return Collection<int, array{name: string, total: int}>
     */
    public function totals(): Collection
    {
        return collect([
            ['name' => 'Artículos', 'total' => $this->articles->count()],
            ['name' => 'Libros', 'total' => $this->books->count()],
            ...$this->types->map(fn (array $group) => ['name' => $group['name'], 'total' => $group['publications']->count()]),
        ])->where('total', '>', 0)->values();
    }
}

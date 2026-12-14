<?php

namespace App\Queries\Publicaciones;

use App\Models\Publication;
use App\Models\PublicationType;
use Illuminate\Database\Eloquent\Builder;

class PublicationIndexQuery
{
    /**
     * Busca el texto en los valores (no en las claves) de los campos dinámicos.
     */
    public const EXTRA_VALUES_LIKE = "EXISTS (SELECT 1 FROM jsonb_each_text(COALESCE(publication.extra_attributes, '{}'::jsonb)) AS extra(key, value) WHERE extra.value ILIKE ?)";

    public function build(array $filters)
    {
        $term = trim($filters['search'] ?? '');
        $year = trim($filters['year'] ?? '');
        $type = trim($filters['type'] ?? '');
        $group = trim($filters['group'] ?? '');
        $author = trim($filters['author'] ?? '');

        return Publication::query()
            ->with([
                'type.fields',
                'researchers.researchGroup.institution',
                'researchers.institution',
                'article.journal',
                'book.bookType',
            ])
            ->when($term !== '', fn (Builder $query) => $query->whereIn('publication.publication_id', $this->matches($term)))
            ->when($year !== '', fn (Builder $query) => $query->where('publication_year', $year))
            ->when($type !== '', fn (Builder $query) => $query->where('type_id', $type))
            ->when($group !== '', function (Builder $query) use ($group): void {
                $query->whereHas('researchers.researchGroup', function (Builder $groupQuery) use ($group): void {
                    $groupQuery->where('cod_minciencias', $group);
                });
            })
            ->when($author !== '', function (Builder $query) use ($author): void {
                $like = "%{$author}%";

                $query->whereHas('researchers', function (Builder $authorQuery) use ($like): void {
                    $authorQuery->where(fn (Builder $names) => $names
                        ->where('name_1', 'ilike', $like)
                        ->orWhere('name_2', 'ilike', $like)
                        ->orWhere('last_name_1', 'ilike', $like)
                        ->orWhere('last_name_2', 'ilike', $like));
                });
            })
            ->orderByDesc('publication_id');
    }

    /**
     * Ids de las publicaciones que contienen el texto. Cada criterio va en su propia consulta unida con UNION:
     * en un solo WHERE con OR, PostgreSQL no usa los índices de trigramas y recorre la tabla completa.
     */
    private function matches(string $term): Builder
    {
        $like = "%{$term}%";
        $ids = fn (): Builder => Publication::query()->select('publication.publication_id');

        return $ids()->where('title', 'ilike', $like)
            ->union($ids()->where('scope', 'ilike', $like))
            ->union($ids()->whereIn('type_id', PublicationType::where('type_name', 'ilike', $like)->select('type_id')))
            ->union($ids()->whereHas('researchers', fn (Builder $query) => $query->where(
                fn (Builder $names) => $names->where('name_1', 'ilike', $like)->orWhere('last_name_1', 'ilike', $like)
            )))
            ->union($ids()
                // Filtro previo que sí usa el índice. Las comillas y barras van escapadas en el JSON, así que con ellas se omite.
                ->when(strpbrk($term, '"\\') === false, fn (Builder $query) => $query->whereRaw('extra_attributes::text ILIKE ?', [$like]))
                ->whereNotNull('extra_attributes')
                ->whereRaw(self::EXTRA_VALUES_LIKE, [$like]))
            ->when(ctype_digit($term), fn (Builder $query) => $query->union(
                $ids()->whereRaw('CAST(publication_year AS TEXT) LIKE ?', [$like])
            ));
    }
}

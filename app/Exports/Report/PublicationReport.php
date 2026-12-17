<?php

namespace App\Exports\Report;

use App\Models\Publication;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Reporte de publicaciones, igual para el Excel (una hoja por sección) y el PDF (una tabla por sección):
 * artículos, libros, trabajos dirigidos y una sección por cada tipo restante. Los tipos sin publicaciones no aparecen.
 */
final readonly class PublicationReport
{
    /** @param  Collection<int, ReportSection>  $sections */
    private function __construct(public Collection $sections) {}

    /**
     * @param  Collection<int, Publication>  $publications  Como las entrega PublicationIndexQuery: con article.journal, book.bookType,
     *                                                      supervisedWork.institution, type.fields, researchers.institution y researchers.researchGroup.institution.
     */
    public static function from(Collection $publications): self
    {
        [$articles, $rest] = $publications->partition(fn (Publication $p) => $p->article !== null);
        [$books, $rest] = $rest->partition(fn (Publication $p) => $p->book !== null);
        [$works, $rest] = $rest->partition(fn (Publication $p) => $p->supervisedWork !== null);

        $types = $rest->groupBy(fn (Publication $p) => $p->type_id ?? 0)
            ->map(fn (Collection $group) => ReportSection::ofType(Str::ucfirst($group->first()->type?->type_name ?? 'Sin tipo'), $group->values()))
            ->sortBy(fn (ReportSection $section) => Str::lower(Str::ascii($section->name)));

        return new self(
            collect([
                ReportSection::articles($articles->values()),
                ReportSection::books($books->values()),
                ReportSection::supervisedWorks($works->values()),
                ...$types->values(),
            ])
                ->filter(fn (ReportSection $section) => $section->publications->isNotEmpty())
                ->values()
        );
    }

    public function total(): int
    {
        return $this->sections->sum(fn (ReportSection $section) => $section->publications->count());
    }
}

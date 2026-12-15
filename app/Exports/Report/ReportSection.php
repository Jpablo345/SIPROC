<?php

namespace App\Exports\Report;

use App\Models\Publication;
use App\Models\PublicationTypeField;
use App\Models\Researcher;
use Illuminate\Support\Collection;

/**
 * Las publicaciones de un mismo tipo y los datos que se reportan de ellas.
 * Aquí se decide qué columnas hay y de dónde sale cada valor; el Excel y el PDF solo les dan forma.
 *
 * Los autores van entre $before y $after, con su grupo y su filiación (ver authors()).
 */
final readonly class ReportSection
{
    /**
     * @param  string  $name  Nombre corto, para el resumen.
     * @param  array{string, string}  $unit  Cómo se llama cada publicación: [singular, plural].
     * @param  Collection<int, Publication>  $publications
     * @param  list<ReportColumn>  $before
     * @param  list<ReportColumn>  $after
     * @param  array{authors: int, groups: int, details: int|null}  $pdfWidths  Con details, los campos del tipo van en su
     *                                                                         propia columna del PDF; sin él, debajo del título.
     */
    private function __construct(
        public string $title,
        public string $name,
        public array $unit,
        public Collection $publications,
        public array $before,
        public array $after,
        public array $pdfWidths,
    ) {}

    /** @param  Collection<int, Publication>  $publications */
    public static function articles(Collection $publications): self
    {
        return new self(
            title: 'Artículos Científicos',
            name: 'Artículos',
            unit: ['artículo', 'artículos'],
            publications: $publications,
            before: [
                new ReportColumn('TÍTULO', fn (Publication $p) => $p->title, 45, 18),
                new ReportColumn('REVISTA', fn (Publication $p) => $p->article->journal?->journal_name, 20, 11),
                new ReportColumn('ISSN', fn (Publication $p) => $p->article->journal_issn, 14, 6),
                new ReportColumn('CATEGORÍA REVISTA', fn (Publication $p) => $p->article->journal?->category, 22, 7),
                new ReportColumn('DOI', fn (Publication $p) => $p->article->doi, 25, 11),
                ...self::fields($publications),
                new ReportColumn('AÑO', fn (Publication $p) => $p->publication_year, 8, 4),
                new ReportColumn('ÁMBITO', fn (Publication $p) => $p->scope, 15, 7),
            ],
            after: self::location(),
            pdfWidths: ['authors' => 15, 'groups' => 11, 'details' => null],
        );
    }

    /** @param  Collection<int, Publication>  $publications */
    public static function books(Collection $publications): self
    {
        return new self(
            title: 'Libros de Investigación',
            name: 'Libros',
            unit: ['libro', 'libros'],
            publications: $publications,
            before: [
                new ReportColumn('TÍTULO', fn (Publication $p) => $p->title, 45, 18),
                new ReportColumn('ISBN', fn (Publication $p) => $p->book->book_isbn, 20, 9),
                ...self::fields($publications),
                new ReportColumn('TIPO DE LIBRO', fn (Publication $p) => $p->book->bookType?->type_name, 20, 8),
                new ReportColumn('EDITORIAL', fn (Publication $p) => $p->book->editorial, 22, 10),
                new ReportColumn('MEDIO DE DIFUSIÓN', fn (Publication $p) => $p->book->means_of_dissemination, 20, 8),
                new ReportColumn('AÑO', fn (Publication $p) => $p->publication_year, 8, 4),
                new ReportColumn('ÁMBITO', fn (Publication $p) => $p->scope, 15, 7),
            ],
            after: self::location(),
            pdfWidths: ['authors' => 15, 'groups' => 11, 'details' => null],
        );
    }

    /**
     * Publicaciones de un tipo creado por los usuarios (Tesis, Patente...).
     *
     * @param  Collection<int, Publication>  $publications  Todas del mismo tipo.
     */
    public static function ofType(string $name, Collection $publications): self
    {
        return new self(
            title: $name,
            name: $name,
            unit: ['publicación', 'publicaciones'],
            publications: $publications,
            before: [
                new ReportColumn('TÍTULO', fn (Publication $p) => $p->title, 45, 23),
                new ReportColumn('TIPO', fn (Publication $p) => $p->type?->type_name, 22),
                new ReportColumn('AÑO', fn (Publication $p) => $p->publication_year, 8, 4),
                new ReportColumn('ÁMBITO', fn (Publication $p) => $p->scope, 15, 7),
            ],
            after: [...self::location(), ...self::fields($publications)],
            pdfWidths: ['authors' => 18, 'groups' => 14, 'details' => 24],
        );
    }

    /**
     * Autores en orden, cada uno con su grupo y su filiación.
     *
     * @return Collection<int, array{name: ?string, group: ?string, affiliation: ?string}>
     */
    public function authors(Publication $publication): Collection
    {
        return $publication->authors->map(fn (Researcher $author) => [
            'name' => $author->full_name ?: null,
            'group' => $author->researchGroup?->group_name,
            'affiliation' => $author->affiliation,
        ]);
    }

    /** @return list<ReportColumn> */
    private static function location(): array
    {
        return [
            new ReportColumn('PAÍS', fn (Publication $p) => $p->country_publication, 15, 7),
            new ReportColumn('ENLACE', fn (Publication $p) => $p->url, 35),
        ];
    }

    /**
     * Una columna por cada campo configurable. Un campo desactivado solo tiene columna si alguna
     * publicación conserva su valor. El PDF los toma de Publication::$extra_details.
     *
     * @return list<ReportColumn>
     */
    private static function fields(Collection $publications): array
    {
        $value = fn (PublicationTypeField $field) => fn (Publication $p) => $field->display($p->extra_attributes[$field->key] ?? null);

        return $publications->pluck('type')->filter()->unique('type_id')
            ->flatMap(fn ($type) => $type->fields)
            ->unique('key')
            ->filter(fn (PublicationTypeField $field) => $field->active
                || $publications->contains(fn (Publication $p) => $value($field)($p) !== null))
            ->map(fn (PublicationTypeField $field) => new ReportColumn(mb_strtoupper($field->label), $value($field), 22))
            ->values()
            ->all();
    }
}

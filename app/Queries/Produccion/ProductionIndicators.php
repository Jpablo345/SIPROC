<?php

namespace App\Queries\Produccion;

use App\Models\Event;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\Researcher;
use App\Support\Quartile;
use App\Support\Typology;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conteos de la producción científica, de un año, de un grupo o de toda.
 *
 * Aquí se decide qué cuenta cada número, para que el panel general y las fichas digan lo mismo.
 * Los textos y los colores los pone cada pantalla.
 */
class ProductionIndicators
{
    private const WITHOUT_DOI = "coalesce(article.doi, '') = ''";

    public function __construct(
        private readonly ?int $year = null,
        private readonly ?string $group = null,
    ) {}

    public function previousYear(): ?self
    {
        return $this->year ? new self($this->year - 1, $this->group) : null;
    }

    // ─── Consultas ───────────────────────────────────────────────────────────

    public function publications(): Builder
    {
        return $this->filterPublications(Publication::query());
    }

    public function articles(): Builder
    {
        return $this->publications()->has('article');
    }

    /** Artículos en revistas Q1 y Q2. */
    public function topArticles(): Builder
    {
        return $this->articlesInQuartiles(Quartile::TOP);
    }

    public function articlesWithoutDoi(): Builder
    {
        return $this->publications()->whereHas('article', fn (Builder $q) => $q->whereRaw(self::WITHOUT_DOI));
    }

    public function articlesWithoutQuartile(): Builder
    {
        return $this->articlesInQuartiles([Quartile::NONE]);
    }

    /** Con un año elegido, solo quienes tienen productos de ese año. */
    public function researchers(): Builder
    {
        return Researcher::query()
            ->when($this->group, fn (Builder $q) => $q->where('cod_minciencias', $this->group))
            ->when($this->year, fn (Builder $q) => $q->whereHas(
                'publications',
                fn (Builder $p) => $p->where('publication_year', $this->year)
            ));
    }

    public function events(): Builder
    {
        return $this->filterGroup(Event::query())
            ->when($this->year, fn (Builder $q) => $q->where('event_year', $this->year));
    }

    // ─── Conteos ─────────────────────────────────────────────────────────────

    /**
     * Productos por año de publicación, del más antiguo al más reciente. No usa el filtro de año.
     *
     * @return Collection<int, int>
     */
    public function byYear(): Collection
    {
        return $this->filterGroup(Publication::query())
            ->whereNotNull('publication_year')
            ->selectRaw('publication_year, count(*) as total')
            ->groupBy('publication_year')
            ->orderBy('publication_year')
            ->pluck('total', 'publication_year');
    }

    /**
     * Productos por tipo, de mayor a menor. Incluye los tipos sin publicaciones.
     *
     * @return Collection<int, array{name: string, typology: ?string, count: int, is_system: bool}>
     */
    public function byType(): Collection
    {
        return PublicationType::query()
            ->withCount(['publications' => fn (Builder $q) => $this->filterPublications($q)])
            ->orderByDesc('publications_count')
            ->orderBy('type_name')
            ->get()
            ->map(fn (PublicationType $type) => [
                'name' => $type->type_name,
                'typology' => $type->typology?->value,
                'count' => $type->publications_count,
                'is_system' => $type->is_system,
            ]);
    }

    /**
     * Productos por tipología, en el orden del menú y con los tipos que suman en cada una. La suma es el
     * total de productos: los que no tienen tipo o tipología van al final, si los hay.
     *
     * @return Collection<int, array{name: string, count: int, types: array<string, int>}>
     */
    public function byTypology(): Collection
    {
        $types = $this->byType()->where('count', '>', 0)->groupBy(fn (array $type) => $type['typology'] ?? Typology::NONE);
        $row = fn (string $name, Collection $types) => [
            'name' => $name,
            'count' => $types->sum('count'),
            'types' => $types->pluck('count', 'name')->all(),
        ];

        $pending = $types->get(Typology::NONE, collect());

        if ($withoutType = $this->publications()->whereNull('type_id')->count()) {
            $pending = $pending->concat([['name' => 'Sin tipo', 'count' => $withoutType]]);
        }

        return collect(Typology::cases())
            ->map(fn (Typology $typology) => $row($typology->label(), $types->get($typology->value, collect())))
            ->when($pending->isNotEmpty(), fn (Collection $rows) => $rows->push($row(Typology::NONE, $pending)));
    }

    /**
     * Artículos por cuartil de la revista. La suma es el total de artículos.
     *
     * @return Collection<string, int>
     */
    public function byQuartile(): Collection
    {
        return Quartile::sort(
            $this->publications()
                ->join('article', 'article.publication_id', '=', 'publication.publication_id')
                ->join('journal', 'journal.journal_issn', '=', 'article.journal_issn')
                ->selectRaw(Quartile::sql().' as quartile, count(*) as total')
                ->groupBy('quartile')
                ->pluck('total', 'quartile')
        );
    }

    /**
     * Conteos de cada grupo con producción o investigadores, por su código. Solo usa el filtro de año.
     * Un producto con autores de varios grupos cuenta en cada uno.
     *
     * @return Collection<string, array{products: int, articles: int, books: int, incomplete: int, quartiles: Collection<string, int>, researchers: int}>
     */
    public function byGroup(): Collection
    {
        $quartiles = [...Quartile::ALL, Quartile::NONE];
        $quartile = Quartile::sql();
        $count = fn (string $condition) => "count(distinct case when {$condition} then publication.publication_id end)";

        $query = DB::table('researcher_publication')
            ->join('researcher', 'researcher.researcher_id', '=', 'researcher_publication.researcher_id')
            ->join('publication', 'publication.publication_id', '=', 'researcher_publication.publication_id')
            ->leftJoin('article', 'article.publication_id', '=', 'publication.publication_id')
            ->leftJoin('journal', 'journal.journal_issn', '=', 'article.journal_issn')
            ->leftJoin('book', 'book.publication_id', '=', 'publication.publication_id')
            ->whereNotNull('researcher.cod_minciencias')
            ->when($this->year, fn ($q) => $q->where('publication.publication_year', $this->year))
            ->groupBy('researcher.cod_minciencias')
            ->selectRaw('researcher.cod_minciencias as code')
            ->selectRaw('count(distinct publication.publication_id) as products')
            ->selectRaw($count('article.publication_id is not null').' as articles')
            ->selectRaw($count('book.publication_id is not null').' as books')
            ->selectRaw($count('article.publication_id is not null and ('.self::WITHOUT_DOI." or {$quartile} = ?)").' as incomplete', [Quartile::NONE]);

        foreach ($quartiles as $i => $name) {
            $query->selectRaw($count("article.publication_id is not null and {$quartile} = ?")." as quartile_{$i}", [$name]);
        }

        $production = $query->get()->keyBy('code');
        $researchers = (new self($this->year))->researchers()
            ->whereNotNull('cod_minciencias')
            ->groupBy('cod_minciencias')
            ->selectRaw('cod_minciencias, count(*) as total')
            ->pluck('total', 'cod_minciencias');

        return $production->keys()->merge($researchers->keys())->unique()->mapWithKeys(function (string $code) use ($production, $researchers, $quartiles) {
            $row = $production[$code] ?? null;

            return [$code => [
                'products' => (int) ($row->products ?? 0),
                'articles' => (int) ($row->articles ?? 0),
                'books' => (int) ($row->books ?? 0),
                'incomplete' => (int) ($row->incomplete ?? 0),
                'quartiles' => Quartile::sort(collect($quartiles)->mapWithKeys(fn (string $name, int $i) => [$name => $row->{"quartile_{$i}"} ?? 0])),
                'researchers' => (int) ($researchers[$code] ?? 0),
            ]];
        });
    }

    // ─── Filtros ─────────────────────────────────────────────────────────────

    private function filterPublications(Builder $query): Builder
    {
        return $this->filterGroup($query)
            ->when($this->year, fn (Builder $q) => $q->where('publication_year', $this->year));
    }

    /** Un producto o un evento es del grupo si alguna de sus personas es del grupo. */
    private function filterGroup(Builder $query): Builder
    {
        return $query->when($this->group, fn (Builder $q) => $q->whereHas(
            'researchers',
            fn (Builder $r) => $r->where('researcher.cod_minciencias', $this->group)
        ));
    }

    /** @param  array<int, string>  $quartiles */
    private function articlesInQuartiles(array $quartiles): Builder
    {
        $marks = implode(', ', array_fill(0, count($quartiles), '?'));

        return $this->publications()->whereHas(
            'article.journal',
            fn (Builder $q) => $q->whereRaw(Quartile::sql()." in ({$marks})", $quartiles)
        );
    }
}

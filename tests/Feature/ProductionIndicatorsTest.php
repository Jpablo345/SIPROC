<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Fichas\FichaGrupo;
use App\Livewire\Publicaciones\Journals;
use App\Models\Article;
use App\Models\Journal;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\Researcher;
use App\Models\ResearchGroup;
use App\Models\User;
use App\Queries\Produccion\ProductionIndicators;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Conteos de producción: el panel general y las fichas salen de ProductionIndicators.
 */
class ProductionIndicatorsTest extends TestCase
{
    use RefreshDatabase;

    private ResearchGroup $software;

    private ResearchGroup $energy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withRole('Administrador')->create());

        [$this->software, $this->energy] = ResearchGroup::factory()->count(2)->create()->all();
        PublicationType::create(['type_name' => 'Articulo']);
    }

    /** Artículo de una revista con esa categoría, con un autor de cada grupo. */
    private function article(?string $category, int $year, ResearchGroup ...$groups): Publication
    {
        $journal = Journal::factory()->create(['category' => $category]);
        $publication = Publication::factory()->create(['publication_year' => $year, 'type_id' => PublicationType::idByName('articulo')]);
        Article::create(['publication_id' => $publication->publication_id, 'journal_issn' => $journal->journal_issn, 'doi' => "10.1/{$publication->publication_id}"]);

        foreach ($groups as $i => $group) {
            $author = Researcher::factory()->create(['cod_minciencias' => $group->cod_minciencias]);
            $publication->researchers()->attach($author, ['author_order' => $i + 1]);
        }

        return $publication;
    }

    public function test_a_product_shared_by_two_groups_counts_in_each_one(): void
    {
        $this->article('Q1', 2025, $this->software, $this->energy);
        $this->article('Q3', 2024, $this->software);

        $all = new ProductionIndicators;
        $groups = $all->byGroup();

        $this->assertSame(2, $all->publications()->count());
        $this->assertSame(2, $groups[$this->software->cod_minciencias]['products']);
        $this->assertSame(1, $groups[$this->energy->cod_minciencias]['products']);
        $this->assertSame(['Q1' => 1, 'Q3' => 1], $groups[$this->software->cod_minciencias]['quartiles']->all());

        Livewire::test(Dashboard::class)->assertSee('Un producto con autores de varios grupos cuenta en cada uno.');
    }

    public function test_year_and_group_filter_every_count(): void
    {
        $this->article('Q1', 2025, $this->software, $this->energy);
        $this->article('Q3', 2024, $this->software);
        $this->article('Q2', 2025, $this->energy);

        $software2025 = new ProductionIndicators(2025, $this->software->cod_minciencias);

        $this->assertSame(1, $software2025->publications()->count());
        $this->assertSame(1, $software2025->articles()->count());
        $this->assertSame(1, $software2025->topArticles()->count());
        $this->assertSame(1, $software2025->researchers()->count());
        $this->assertSame(['Q1' => 1], $software2025->byQuartile()->all());
        $this->assertSame(1, $software2025->byType()->firstWhere('name', 'Articulo')['count']);
        $this->assertSame(1, $software2025->previousYear()->publications()->count());
        // La gráfica por año es del grupo, con todos sus años.
        $this->assertSame([2024 => 1, 2025 => 1], $software2025->byYear()->all());
    }

    public function test_an_unknown_quartile_counts_as_without_category_everywhere(): void
    {
        // La base guarda el valor viejo; la aplicación ya no lo permite.
        $publication = $this->article('Q5', 2025, $this->software);
        $this->article(null, 2025, $this->software);
        $this->article(' q2 ', 2025, $this->software);
        $this->assertSame('Q5', DB::table('journal')->where('journal_issn', $publication->article->journal_issn)->value('category'));

        $indicators = new ProductionIndicators;
        $group = $indicators->byGroup()[$this->software->cod_minciencias];

        $this->assertSame(['Q2' => 1, 'Sin categoría' => 2], $indicators->byQuartile()->all());
        $this->assertSame(['Q2' => 1, 'Sin categoría' => 2], $group['quartiles']->all());
        $this->assertSame(2, $group['incomplete']);
        $this->assertSame(2, $indicators->articlesWithoutQuartile()->count());

        Livewire::test(Dashboard::class)
            ->assertViewHas('pendientes', fn ($p) => $p->firstWhere('clave', 'revista_sin_categoria')['total'] === 2)
            ->assertViewHas('cuartiles', fn ($c) => $c['total'] === 3 && $c['items']->sum('total') === 3);
        $this->get(route('publicaciones.show', $publication))->assertSee('Sin clasificación')->assertDontSee('Q5');
    }

    public function test_the_group_page_shows_the_same_numbers_as_the_dashboard(): void
    {
        $this->article('Q1', 2025, $this->software, $this->energy);
        $this->article('Q4', 2024, $this->software);

        $page = Livewire::test(FichaGrupo::class, ['group' => $this->software])->viewData('indicadores');
        $row = Livewire::test(Dashboard::class)->viewData('tablaGrupos')->firstWhere('codigo', $this->software->cod_minciencias);

        $this->assertSame(
            [$row['productos'], $row['articulos'], $row['q12']],
            array_column(array_slice($page, 1), 'valor'),
        );
        $this->assertSame([2, 2, 1], [$row['productos'], $row['articulos'], $row['q12']]);
    }

    public function test_a_journal_only_accepts_the_listed_quartiles(): void
    {
        $form = Livewire::test(Journals::class)
            ->assertDontSeeHtml('value="Q5"')
            ->set('journal_issn', '1234-5678')
            ->set('journal_name', 'Revista Ingenio')
            ->set('category', 'Q5')
            ->call('save')
            ->assertHasErrors('category')
            ->assertSee('Elige una categoría de la lista.');

        $form->set('category', 'Q4')->call('save')->assertHasNoErrors();
        $this->assertSame('Q4', Journal::sole()->category);

        // Una revista que quedó en Q5 se abre sin categoría y se puede corregir.
        DB::table('journal')->update(['category' => 'Q5']);
        Livewire::test(Journals::class)
            ->call('edit', '1234-5678')
            ->assertSet('category', '')
            ->set('category', 'Q3')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('Q3', Journal::sole()->category);
    }

    public function test_dashboard_ignores_an_impossible_year_in_the_url(): void
    {
        foreach (['99999', 'abcd', '25'] as $year) {
            Livewire::withQueryParams(['anio' => $year])->test(Dashboard::class)->assertSet('year', '');
        }
    }
}

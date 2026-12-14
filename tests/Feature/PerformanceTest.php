<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Publicaciones\AutoresSelector;
use App\Livewire\Publicaciones\FormularioPublicacion;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\ResearchGroup;
use App\Models\Researcher;
use App\Models\ResearcherPublication;
use App\Models\User;
use App\Queries\Publicaciones\PublicationIndexQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Caché del panel, catálogos bajo demanda y búsqueda con índices: que sean rápidos sin mostrar datos viejos.
 */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->teacher()->withRole('Docente')->create());
    }

    // ─── Panel general ──────────────────────────────────────────────────────

    public function test_dashboard_reuses_its_data_until_something_changes(): void
    {
        Publication::factory()->create();

        $first = $this->queriesOf(fn () => Livewire::test(Dashboard::class));
        $second = $this->queriesOf(fn () => Livewire::test(Dashboard::class));

        $this->assertNotEmpty($this->selectsFrom('publication', $first));
        $this->assertEmpty($this->selectsFrom('publication', $second));
    }

    public function test_dashboard_shows_new_and_deleted_publications_right_away(): void
    {
        $type = PublicationType::create(['type_name' => 'Tesis']);
        $count = fn () => collect(Livewire::test(Dashboard::class)->get('productionByType'))->firstWhere('name', 'Tesis')['count'];

        $this->assertSame(0, $count());

        $publication = Publication::factory()->create(['type_id' => $type->type_id]);
        $this->assertSame(1, $count());

        $publication->delete();
        $this->assertSame(0, $count());
    }

    public function test_dashboard_notices_updates_that_skip_model_events(): void
    {
        $type = PublicationType::create(['type_name' => 'Tesis']);
        $names = fn () => collect(Livewire::test(Dashboard::class)->get('productionByType'))->pluck('name');
        $this->assertContains('Tesis', $names());

        // Así guardan varias pantallas del proyecto.
        PublicationType::where('type_id', $type->type_id)->update(['type_name' => 'Tesis de maestría']);

        $this->assertContains('Tesis de maestría', $names());
    }

    public function test_dashboard_keeps_each_filter_apart(): void
    {
        $type = PublicationType::create(['type_name' => 'Tesis']);
        Publication::factory()->create(['type_id' => $type->type_id, 'publication_year' => 2024]);
        Publication::factory()->create(['type_id' => $type->type_id, 'publication_year' => 2025]);
        $count = fn ($component) => collect($component->get('productionByType'))->firstWhere('name', 'Tesis')['count'];

        $this->assertSame(2, $count(Livewire::test(Dashboard::class)));
        $this->assertSame(1, $count(Livewire::test(Dashboard::class)->set('year', '2024')));
        $this->assertSame(2, $count(Livewire::test(Dashboard::class)));
    }

    // ─── Catálogos del formulario ───────────────────────────────────────────

    public function test_publication_form_loads_catalogs_only_when_needed(): void
    {
        ResearchGroup::factory()->create(['group_name' => 'Grupo de prueba']);
        $book = PublicationType::firstOrCreate(['type_name' => 'Libro']);
        $form = null;
        $opening = $this->queriesOf(function () use (&$form) {
            $form = Livewire::test(FormularioPublicacion::class);
        });

        foreach (['research_group', 'institution', 'book_type'] as $table) {
            $this->assertEmpty($this->selectsFrom($table, $opening), "Al abrir no se debe consultar $table.");
        }

        $modal = $this->queriesOf(fn () => $form->call('abrirModal')->assertSee('Grupo de prueba'));
        $this->assertNotEmpty($this->selectsFrom('research_group', $modal));
        $this->assertCount(1, $this->selectsFrom('institution', $modal));

        $form->set('type_id', $book->type_id)->assertSee('Tipo de libro');
    }

    #[DataProvider('authorSelectors')]
    public function test_creating_a_researcher_from_the_modal_adds_it_and_closes(string $component, string $modal): void
    {
        $group = ResearchGroup::factory()->create();

        Livewire::test($component)
            ->call('abrirModal')
            ->assertSee($group->group_name)
            ->set('researcherForm.name_1', 'Marta')
            ->set('researcherForm.last_name_1', 'Ruiz')
            ->set('researcherForm.cod_minciencias', $group->cod_minciencias)
            ->call('crearYSeleccionar')
            ->assertHasNoErrors()
            // El modal compara el detalle del evento con su nombre, así que va sin clave.
            ->assertDispatched('close-modal', $modal)
            ->assertSet('showResearcherForm', false)
            ->assertSet('selectedAuthors.0.name', 'Marta Ruiz');
    }

    public static function authorSelectors(): array
    {
        return [
            'formulario de publicación' => [FormularioPublicacion::class, 'crear-investigador'],
            'selector de Tipología' => [AutoresSelector::class, 'crear-investigador-modal'],
        ];
    }

    // ─── Búsqueda ───────────────────────────────────────────────────────────

    public function test_search_finds_text_in_every_place_it_covers(): void
    {
        $type = PublicationType::create(['type_name' => 'Tesis']);
        $type->fields()->create(['key' => 'director', 'label' => 'Director', 'field_type' => 'texto', 'sort_order' => 1]);
        $publication = Publication::factory()->create([
            'title' => 'EDUCACIÓN rural',
            'publication_year' => 1998,
            'scope' => 'Internacional',
            'type_id' => $type->type_id,
            'extra_attributes' => ['director' => 'Iván "El Profe" Ñáñez'],
        ]);
        $author = Researcher::factory()->create(['name_1' => 'Zenaida', 'last_name_1' => 'Quijano']);
        ResearcherPublication::create(['publication_id' => $publication->publication_id, 'researcher_id' => $author->researcher_id, 'author_order' => 1]);
        Publication::factory()->create(['title' => 'Otra cosa', 'publication_year' => 2020, 'scope' => 'Nacional']);

        foreach (['educación', 'EDUCACIÓN', 'internac', 'tesis', 'zenai', 'QUIJ', 'ñáñez', 'ÑÁÑEZ', '"el profe"', '199'] as $term) {
            $found = app(PublicationIndexQuery::class)->build(['search' => $term])->pluck('publication_id')->all();
            $this->assertSame([$publication->publication_id], $found, "Al buscar: $term");
        }

        $this->assertSame(0, app(PublicationIndexQuery::class)->build(['search' => 'director'])->count());
    }

    public function test_author_filter_does_not_bring_publications_of_other_authors(): void
    {
        [$mine, $other] = Publication::factory()->count(2)->create();
        foreach ([[$mine, 'Zenaida'], [$other, 'Pedro']] as [$publication, $name]) {
            ResearcherPublication::create([
                'publication_id' => $publication->publication_id,
                'researcher_id' => Researcher::factory()->create(['name_1' => $name, 'name_2' => null, 'last_name_1' => 'Uno', 'last_name_2' => null])->researcher_id,
                'author_order' => 1,
            ]);
        }

        $this->assertSame([$mine->publication_id], app(PublicationIndexQuery::class)->build(['author' => 'zena'])->pluck('publication_id')->all());
    }

    // ─── Ayudas ─────────────────────────────────────────────────────────────

    /** @return array<int, string> */
    private function queriesOf(callable $callback): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    /** @return array<int, string> */
    private function selectsFrom(string $table, array $queries): array
    {
        return array_values(array_filter($queries, fn (string $sql) => str_contains($sql, "from \"$table\"")));
    }
}

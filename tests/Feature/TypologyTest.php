<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Publicaciones\FormularioPublicacion;
use App\Livewire\Publicaciones\IndexPublicaciones;
use App\Livewire\Publicaciones\TiposPublicacion;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\User;
use App\Queries\Produccion\ProductionIndicators;
use App\Support\Typology;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tipología del producto: cada tipo de publicación pertenece a una, y de ahí salen el menú,
 * el filtro del registro general y la gráfica del panel.
 */
class TypologyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withRole('Administrador')->create());
    }

    private function type(string $name, ?Typology $typology): PublicationType
    {
        return PublicationType::create(['type_name' => $name, 'typology' => $typology]);
    }

    private function publication(string $title, ?PublicationType $type): Publication
    {
        return Publication::factory()->create(['title' => $title, 'type_id' => $type?->type_id, 'publication_year' => 2025]);
    }

    // ─── Pantalla de tipos ───────────────────────────────────────────────────

    public function test_a_type_needs_a_typology_from_the_list(): void
    {
        $form = Livewire::test(TiposPublicacion::class)->set('type_name', 'Software');

        $form->call('save')->assertHasErrors('typology')->assertSee('Elige la tipología del producto.');
        $form->set('typology', 'inventada')->call('save')->assertHasErrors('typology')->assertSee('Elige una tipología de la lista.');
        $this->assertDatabaseMissing('publication_type', ['type_name' => 'Software']);

        $form->set('typology', 'desarrollo')->call('save')->assertHasNoErrors();
        $this->assertSame(Typology::Desarrollo, PublicationType::where('type_name', 'Software')->sole()->typology);
    }

    public function test_an_unclassified_type_can_be_classified_later(): void
    {
        $type = $this->type('Proyecto', null);

        Livewire::test(TiposPublicacion::class)
            ->assertSee(Typology::NONE)
            ->call('edit', $type->type_id)
            ->assertSet('typology', '')
            ->call('save')->assertHasErrors('typology')
            ->set('typology', 'formacion')
            ->call('save')->assertHasNoErrors()
            ->assertRedirect(route('publicaciones.tipos'));

        $this->assertSame(Typology::Formacion, $type->fresh()->typology);
    }

    public function test_article_and_book_always_belong_to_new_knowledge(): void
    {
        foreach (['Artículo', 'Libro'] as $name) {
            $this->assertSame(Typology::Generacion, $this->type($name, Typology::Formacion)->fresh()->typology);
        }
    }

    public function test_the_database_rejects_an_unknown_typology(): void
    {
        $this->expectException(QueryException::class);

        DB::table('publication_type')->insert(['type_name' => 'Software', 'typology' => 'otra']);
    }

    // ─── Menú y página de cada tipo ──────────────────────────────────────────

    public function test_the_menu_shows_each_type_inside_its_typology(): void
    {
        $software = $this->type('Software', Typology::Desarrollo);
        $this->type('Tipo por revisar', null);
        $this->type('Articulo', null);

        $html = $this->get('/investigadores')->assertOk()
            ->assertSee(route('tipologia.tipo', $software->type_id))
            ->assertDontSee('Tipo por revisar')
            ->assertDontSee('Contenido pendiente')
            ->getContent();

        $inOrder = ['Artículos científicos', 'Libros de investigación', Typology::Desarrollo->label(), 'Software', Typology::Apropiacion->label(), 'Sin tipos todavía', 'Eventos', Typology::Formacion->label()];
        $position = 0;
        foreach ($inOrder as $text) {
            $next = strpos($html, $text, $position);
            $this->assertNotFalse($next, "«{$text}» no está en su lugar del menú.");
            $position = $next;
        }

        // Articulo ya tiene su enlace propio: no se repite como un tipo más.
        $this->assertStringNotContainsString(route('tipologia.tipo', PublicationType::idByName('articulo')), $html);
    }

    public function test_the_page_of_a_type_lists_only_its_publications(): void
    {
        $software = $this->type('Software', Typology::Desarrollo);
        $this->publication('Aplicación de riego', $software);
        $this->publication('Guía de campo', $this->type('Cartilla', Typology::Apropiacion));

        $this->get(route('tipologia.tipo', $software->type_id))->assertOk()
            ->assertSee('Aplicación de riego')
            ->assertDontSee('Guía de campo')
            ->assertSee('aria-current="page"', false);

        // El tipo de la página no es un filtro: limpiar los filtros no lo quita.
        Livewire::test(IndexPublicaciones::class, ['type' => $software->type_id])
            ->assertSet('hasActiveFilters', false)
            ->set('search', 'riego')
            ->call('clearFilters')
            ->assertSee('Aplicación de riego')
            ->assertDontSee('Guía de campo');

        $this->get(route('tipologia.tipo', 999999))->assertNotFound();
    }

    public function test_registering_from_the_page_of_a_type_starts_with_that_type(): void
    {
        $software = $this->type('Software', Typology::Desarrollo);
        $software->fields()->create(['key' => 'lenguaje', 'label' => 'Lenguaje', 'field_type' => 'texto']);

        Livewire::test(FormularioPublicacion::class, ['typeId' => $software->type_id])
            ->assertSet('type_id', $software->type_id)
            ->assertSee('Lenguaje')
            ->set('title', 'Aplicación de riego')
            ->set('extra.lenguaje', 'PHP')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(['lenguaje' => 'PHP'], Publication::sole()->extra_attributes);
    }

    // ─── Filtro del registro general ─────────────────────────────────────────

    public function test_the_general_list_filters_by_typology(): void
    {
        $software = $this->type('Software', Typology::Desarrollo);
        $booklet = $this->type('Cartilla', Typology::Apropiacion);
        $this->publication('Aplicación de riego', $software);
        $this->publication('Guía de campo', $booklet);
        $this->publication('Producto viejo', $this->type('Otro', null));
        $this->publication('Producto sin tipo', null);

        Livewire::test(IndexPublicaciones::class)
            ->set('filterType', (string) $booklet->type_id)
            ->set('filterTypology', 'desarrollo')
            // Cartilla no es de Desarrollo: el filtro de tipo se quita en lugar de dejar la lista vacía.
            ->assertSet('filterType', '')
            ->assertSee('Aplicación de riego')
            ->assertDontSee('Guía de campo')
            ->assertSee('Tipología: '.Typology::Desarrollo->label())
            ->set('filterType', (string) $software->type_id)
            ->set('filterTypology', '')
            ->assertSet('filterType', (string) $software->type_id)
            ->call('clearFilters')
            ->set('filterTypology', Typology::NONE)
            ->assertSee('Producto viejo')
            ->assertSee('Producto sin tipo')
            ->assertDontSee('Aplicación de riego');
    }

    // ─── Panel ───────────────────────────────────────────────────────────────

    public function test_the_dashboard_counts_every_product_in_one_typology(): void
    {
        $software = $this->type('Software', Typology::Desarrollo);
        $this->publication('Uno', $software);
        $this->publication('Dos', $software);
        $this->publication('Tres', $this->type('Patente', Typology::Desarrollo));

        $rows = (new ProductionIndicators)->byTypology();
        $this->assertSame(array_map(fn (Typology $t) => $t->label(), Typology::cases()), $rows->pluck('name')->all());
        $this->assertSame(['name' => Typology::Desarrollo->label(), 'count' => 3, 'types' => ['Software' => 2, 'Patente' => 1]], $rows[1]);

        $this->publication('Cuatro', $this->type('Otro', null));
        $this->publication('Cinco', null);

        $rows = (new ProductionIndicators)->byTypology();
        $this->assertSame(['name' => Typology::NONE, 'count' => 2, 'types' => ['Otro' => 1, 'Sin tipo' => 1]], $rows->last());
        $this->assertSame(Publication::count(), $rows->sum('count'));
        $this->assertSame(0, (new ProductionIndicators(2020))->byTypology()->sum('count'));

        Livewire::test(Dashboard::class)->assertSee('Producción por tipología')->assertSee('Software: 2 · Patente: 1');
    }
}

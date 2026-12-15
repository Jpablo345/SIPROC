<?php

namespace Tests\Feature;

use App\Livewire\BusquedaGlobal;
use App\Livewire\Publicaciones\FormularioPublicacion;
use App\Livewire\Publicaciones\IndexPublicaciones;
use App\Livewire\ResearcherSelector;
use App\Models\Event;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\Researcher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Buscar personas por nombre en todas las pantallas, y el selector de autores y conferencistas.
 */
class ResearcherSearchTest extends TestCase
{
    use RefreshDatabase;

    private Researcher $ana;

    private Researcher $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withRole('Administrador')->create());

        $this->ana = $this->person('Ana', 'María', 'García', 'Peñaranda', '1094202455');
        $this->luis = $this->person('Luis', null, 'Garcia', null, '88');
    }

    private function person(string $name1, ?string $name2, string $last1, ?string $last2, string $document): Researcher
    {
        return Researcher::factory()->create([
            'name_1' => $name1, 'name_2' => $name2, 'last_name_1' => $last1, 'last_name_2' => $last2, 'document' => $document,
        ]);
    }

    public function test_names_match_by_words_in_any_order_and_without_accents(): void
    {
        $found = fn (string $term) => Researcher::query()->named($term)->orderBy('name_1')->pluck('name_1')->all();

        $this->assertSame(['Ana'], $found('Ana García'));
        $this->assertSame(['Ana'], $found('  garcia   ana '));
        $this->assertSame(['Ana'], $found('MARIA PENARANDA'));
        $this->assertSame(['Ana', 'Luis'], $found('García'));
        $this->assertSame(['Ana', 'Luis'], $found('garcia'));
        $this->assertSame([], $found('Ana Luis'));
        // % y _ son texto, no comodines.
        $this->assertSame([], $found('%'));
        $this->assertSame([], $found('A_a'));
        // El documento no es parte del nombre.
        $this->assertSame([], $found('1094'));
        $this->assertSame(['Ana'], Researcher::query()->search('1094')->pluck('name_1')->all());
    }

    public function test_every_screen_finds_a_person_by_full_name(): void
    {
        $publication = Publication::factory()->create(['title' => 'Redes rurales']);
        $publication->researchers()->attach($this->ana, ['author_order' => 1]);
        $other = Publication::factory()->create(['title' => 'Suelos del Catatumbo', 'publication_year' => 2020]);
        $other->researchers()->attach($this->luis, ['author_order' => 1]);
        $event = Event::factory()->create(['event_name' => 'Congreso de redes']);
        $event->researchers()->attach($this->ana);
        Event::factory()->create(['event_name' => 'Foro de suelos']);

        foreach (['search', 'filterAuthor'] as $filter) {
            Livewire::test(IndexPublicaciones::class)->set($filter, 'ana garcia')
                ->assertSee('Redes rurales')->assertDontSee('Suelos del Catatumbo');
        }

        Volt::test('tipologia.generacion.eventos')->set('search', 'ana garcia')
            ->assertSee('Congreso de redes')->assertDontSee('Foro de suelos');
        Volt::test('investigadores')->set('search', 'ana garcia')
            ->assertSee('1094202455')->assertDontSee('Luis');
        Livewire::test(BusquedaGlobal::class)->set('q', 'ana garcia')
            ->assertSee('Ana María García Peñaranda')->assertDontSee('Luis Garcia');
        Livewire::test(ResearcherSelector::class)->set('search', 'ana garcia')
            ->assertCount('results', 1)->assertSet('results.0.researcher_id', $this->ana->researcher_id);
    }

    /** Buscar un año en publicaciones no trae a quien tenga ese número en el documento. */
    public function test_searching_a_year_does_not_match_author_documents(): void
    {
        $publication = Publication::factory()->create(['title' => 'Redes rurales', 'publication_year' => 2020, 'extra_attributes' => null]);
        $publication->researchers()->attach($this->person('Eva', null, 'Ruiz', null, '1094202499'), ['author_order' => 1]);

        Livewire::test(IndexPublicaciones::class)->set('search', '2024')->assertDontSee('Redes rurales');
    }

    public function test_authors_can_be_moved_up_and_down(): void
    {
        $eva = $this->person('Eva', null, 'Ruiz', null, '99');
        $names = fn ($test) => array_column($test->get('selected'), 'researcher_id');
        [$a, $l, $e] = [$this->ana->researcher_id, $this->luis->researcher_id, $eva->researcher_id];

        $selector = Livewire::test(ResearcherSelector::class)->call('add', $a);
        $selector->assertDontSeeHtml('wire:click="move(0, -1)"'); // con una sola persona no hay qué ordenar
        $selector->call('add', $l)->call('add', $e);

        $this->assertSame([$e, $a, $l], $names($selector->call('move', 2, -1)->call('move', 1, -1)));
        $this->assertSame([$a, $e, $l], $names($selector->call('move', 0, 1)));
        // En los extremos no pasa nada.
        $this->assertSame([$a, $e, $l], $names($selector->call('move', 0, -1)->call('move', 2, 1)->call('move', 9, 1)));

        Livewire::test(FormularioPublicacion::class)
            ->set('type_id', PublicationType::create(['type_name' => 'Tesis'])->type_id)
            ->set('title', 'Redes rurales')
            ->set('publication_year', '2025')
            ->set('selectedAuthors', $selector->get('selected'))
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame([$a, $e, $l], Publication::sole()->authors->pluck('researcher_id')->all());
    }

    public function test_speakers_have_participation_and_no_signing_order(): void
    {
        Livewire::test(ResearcherSelector::class, ['forEvent' => true])
            ->call('add', $this->ana->researcher_id)
            ->call('add', $this->luis->researcher_id)
            ->assertSee('Conferencistas')
            ->assertSee('Título de la ponencia')
            ->assertDontSeeHtml('title="Subir"');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(ResearcherSelector::class)->set('forEvent', true);
    }

    public function test_author_errors_are_shown_in_the_form(): void
    {
        $deleted = $this->luis->toOption();
        $this->luis->delete();

        Livewire::test(FormularioPublicacion::class)
            ->set('type_id', PublicationType::create(['type_name' => 'Tesis'])->type_id)
            ->set('title', 'Redes rurales')
            ->set('selectedAuthors', [$deleted])
            ->call('guardar')
            ->assertSee('Uno de los autores ya no existe.');

        foreach (['articulos-cientificos', 'libros-investigacion'] as $screen) {
            Volt::test("tipologia.generacion.{$screen}")
                ->set('selectedAuthors', [$deleted])
                ->call('save')
                ->assertSee('Uno de los autores ya no existe.');
        }

        $this->assertDatabaseCount('publication', 0);
    }
}

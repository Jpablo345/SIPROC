<?php

namespace Tests\Feature;

use App\Livewire\Eventos\ConferencistaSelector;
use App\Models\Event;
use App\Models\Researcher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Eventos: cada persona tiene su tipo de participación y, si es ponente, el título de su ponencia.
 */
class EventFormTest extends TestCase
{
    use RefreshDatabase;

    private Researcher $ana;

    private Researcher $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withRole('Administrador')->create());

        $this->ana = Researcher::factory()->create(['name_1' => 'Ana', 'name_2' => null, 'last_name_1' => 'Díaz', 'last_name_2' => null]);
        $this->luis = Researcher::factory()->create(['name_1' => 'Luis', 'name_2' => null, 'last_name_1' => 'Peña', 'last_name_2' => null]);
    }

    private function speaker(Researcher $researcher, ?string $type = 'Ponente', ?string $title = null): array
    {
        return [...$researcher->toOption(), 'participation_type' => $type, 'presentation_title' => $title];
    }

    /** Evento con Ana de ponente y Luis de organizador. */
    private function savedEvent(): Event
    {
        $event = Event::factory()->create(['event_name' => 'Congreso', 'event_year' => 2025, 'event_scope' => 'Nacional']);
        $event->researchers()->attach($this->ana, ['participation_type' => 'Ponente', 'presentation_title' => 'Redes en Ocaña']);
        $event->researchers()->attach($this->luis, ['participation_type' => 'Organizador']);

        return $event;
    }

    /** @return array<int, array> Participaciones del evento, en orden, con su id. */
    private function participations(Event $event): array
    {
        return $event->researcherEvents()->orderBy('event_part_id')->get()->toArray();
    }

    public function test_each_person_is_saved_with_their_own_type_and_title(): void
    {
        Volt::test('tipologia.generacion.eventos')
            ->set('event_name', ' Congreso de prueba ')
            ->set('event_year', '2025')
            ->set('selectedSpeakers', [
                $this->speaker($this->luis, 'Organizador', 'Un organizador no tiene ponencia'),
                $this->speaker($this->ana, 'Ponente', ' Redes en Ocaña '),
            ])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('selectedSpeakers', []);

        $event = Event::sole();
        $this->assertSame('Congreso de prueba', $event->event_name);
        $this->assertSame(2025, $event->event_year);
        $this->assertSame(
            [[$this->luis->researcher_id, 'Organizador', null], [$this->ana->researcher_id, 'Ponente', 'Redes en Ocaña']],
            array_map(fn (array $p) => [$p['researcher_id'], $p['participation_type'], $p['presentation_title']], $this->participations($event)),
        );
    }

    public function test_editing_the_event_keeps_the_participations(): void
    {
        $event = $this->savedEvent();
        $before = $this->participations($event);

        Volt::test('tipologia.generacion.eventos')
            ->call('edit', $event->event_id)
            ->assertSet('selectedSpeakers.0.presentation_title', 'Redes en Ocaña')
            ->assertSet('selectedSpeakers.1.participation_type', 'Organizador')
            ->set('event_name', 'Congreso internacional')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Congreso internacional', $event->fresh()->event_name);
        $this->assertSame($before, $this->participations($event));
    }

    public function test_only_the_changed_participations_change(): void
    {
        $event = $this->savedEvent();
        [$first] = $this->participations($event);
        $eva = Researcher::factory()->create();

        Volt::test('tipologia.generacion.eventos')
            ->call('edit', $event->event_id)
            ->set('selectedSpeakers', [$this->speaker($this->ana, 'Asistente', 'Redes en Ocaña'), $this->speaker($eva)])
            ->call('save')
            ->assertHasNoErrors();

        [$ana, $new] = $this->participations($event);
        // Al dejar de ser ponente pierde la ponencia, pero es la misma participación.
        $this->assertSame([...$first, 'participation_type' => 'Asistente', 'presentation_title' => null], $ana);
        $this->assertSame([$eva->researcher_id, 'Ponente'], [$new['researcher_id'], $new['participation_type']]);
        $this->assertSame(2, $event->researcherEvents()->count());
    }

    public function test_year_month_scope_and_url_can_be_cleared(): void
    {
        $event = $this->savedEvent();

        Volt::test('tipologia.generacion.eventos')
            ->call('edit', $event->event_id)
            ->set(['event_year' => '', 'event_month' => '', 'event_scope' => '', 'event_url' => ''])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            ['event_year' => null, 'event_month' => null, 'event_scope' => null, 'event_url' => null],
            $event->fresh()->only(['event_year', 'event_month', 'event_scope', 'event_url']),
        );
    }

    public function test_invalid_participations_are_rejected_and_explained(): void
    {
        $save = fn (array ...$speakers) => Volt::test('tipologia.generacion.eventos')
            ->set('event_name', 'Congreso')
            ->set('selectedSpeakers', $speakers)
            ->call('save');

        // El tipo debe ser uno de los que acepta la base.
        $save($this->speaker($this->ana, 'Panelista'))->assertHasErrors('selectedSpeakers.0.participation_type');
        $save($this->speaker($this->ana), $this->speaker($this->luis, null))
            ->assertHasErrors('selectedSpeakers.1.participation_type')
            ->assertSee('Selecciona el tipo de participación de cada persona.');
        $save([...$this->speaker($this->ana), 'researcher_id' => 999999])
            ->assertHasErrors('selectedSpeakers.0.researcher_id')
            ->assertSee('Una de las personas ya no existe.');

        $this->assertDatabaseCount('event', 0);
    }

    public function test_the_selector_adds_people_as_speakers_only_once(): void
    {
        Livewire::test(ConferencistaSelector::class)
            ->call('agregar', $this->ana->researcher_id)
            ->call('agregar', $this->ana->researcher_id)
            ->assertSet('selectedSpeakers', [$this->speaker($this->ana)])
            ->assertSee('Título de la ponencia');
    }

    public function test_the_table_and_the_researcher_page_show_each_participation(): void
    {
        $this->savedEvent();

        Volt::test('tipologia.generacion.eventos')
            ->assertSee('Ana Díaz (Ponente)')
            ->assertSee('Luis Peña (Organizador)');

        $this->get(route('investigadores.show', $this->ana))->assertSee('Ponencia: Redes en Ocaña');
        $this->get(route('investigadores.show', $this->luis))->assertSee('Organizador')->assertDontSee('Ponencia:');
    }
}

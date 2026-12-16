<?php

namespace Tests\Feature;

use App\Livewire\ResearcherSelector;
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
        Livewire::test(ResearcherSelector::class, ['forEvent' => true])
            ->call('add', $this->ana->researcher_id)
            ->call('add', $this->ana->researcher_id)
            ->assertSet('selected', [$this->speaker($this->ana)])
            ->assertSee('Título de la ponencia');
    }

    /**
     * El navegador envía el formulario y el selector en la misma petición, cada uno con los cambios sin guardar.
     * Lo que decide el formulario (vaciarse o abrir otro evento) gana sobre esos cambios.
     */
    public function test_unsaved_changes_do_not_leak_when_the_form_is_emptied_or_changed(): void
    {
        $event = $this->savedEvent();
        $other = Event::factory()->create();
        $eva = Researcher::factory()->create();
        $other->researchers()->attach($eva, ['participation_type' => 'Ponente', 'presentation_title' => 'Suelos']);
        $changes = ['0.participation_type' => 'Asistente', '0.presentation_title' => 'Otro título', '1.participation_type' => 'Asistente'];

        $this->assertSame([[], []], $this->speakersAfter($event, $changes, 'cancelEdit'));

        $expected = [$other->researcherEvents()->with('researcher.researchGroup')->sole()->toOption()];
        $this->assertSame([$expected, $expected], $this->speakersAfter($event, $changes, 'edit', $other->event_id));

        // Guardar va al final: cambia el evento.
        $this->assertSame([[], []], $this->speakersAfter($event, $changes, 'save'));
        $this->assertSame(['Asistente', 'Asistente'], array_column($this->participations($event), 'participation_type'));
    }

    /**
     * Abre el evento, cambia datos de los conferencistas y llama a un método del formulario.
     *
     * @return array{array, array} Conferencistas que quedan en el formulario y en el selector.
     */
    private function speakersAfter(Event $event, array $changes, string $method, mixed ...$params): array
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $this->get('/tipologia/divulgacion-publica')->assertOk()->getContent(), $matches);
        $snapshots = collect($matches[1])
            ->map(fn (string $snapshot) => html_entity_decode($snapshot, ENT_QUOTES))
            ->keyBy(fn (string $snapshot) => json_decode($snapshot, true)['memo']['name']);
        $form = $snapshots['tipologia.generacion.eventos'];
        $selector = $snapshots['researcher-selector'];

        $send = function (array $changes, string $method, array $params) use (&$form, &$selector): void {
            $updates = fn (string $property) => (object) collect($changes)->mapWithKeys(fn ($value, $path) => ["{$property}.{$path}" => $value])->all();

            [$form, $selector] = $this->withHeader('X-Livewire', '')->postJson(app('livewire')->getUpdateUri(), ['components' => [
                ['snapshot' => $form, 'updates' => $updates('selectedSpeakers'), 'calls' => [['path' => '', 'method' => $method, 'params' => $params]]],
                ['snapshot' => $selector, 'updates' => $updates('selected'), 'calls' => []],
            ]])->assertOk()->json('components.*.snapshot');
        };

        $send([], 'edit', [$event->event_id]);
        $send($changes, $method, $params);

        // Livewire guarda cada lista como [valor, metadatos].
        $plain = fn (string $snapshot, string $property) => array_map(
            fn (array $row) => $row[0],
            json_decode($snapshot, true)['data'][$property][0],
        );

        return [$plain($form, 'selectedSpeakers'), $plain($selector, 'selected')];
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

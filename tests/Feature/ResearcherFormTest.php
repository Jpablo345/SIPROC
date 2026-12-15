<?php

namespace Tests\Feature;

use App\Livewire\ResearcherSelector;
use App\Models\Institution;
use App\Models\ResearchGroup;
use App\Models\Researcher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * El modal "crear investigador" (ResearcherForm) del selector de investigadores, para autores y para conferencistas.
 */
class ResearcherFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withRole('Estudiante')->create());
    }

    public function test_researcher_is_created_in_an_existing_group_and_selected(): void
    {
        $group = ResearchGroup::factory()->create();

        foreach (['Ana' => false, 'Eva' => true] as $name => $forEvent) {
            Livewire::test(ResearcherSelector::class, ['forEvent' => $forEvent])
                ->set('researcherForm.name_1', $name)
                ->set('researcherForm.last_name_1', 'Paz')
                ->set('researcherForm.cod_minciencias', $group->cod_minciencias)
                ->call('createResearcher')
                ->assertHasNoErrors()
                ->assertSet('selected.0.name', "{$name} Paz")
                ->assertSet('researcherForm.name_1', '');

            $this->assertDatabaseHas('researcher', ['name_1' => $name, 'cod_minciencias' => $group->cod_minciencias]);
        }
    }

    public function test_new_group_and_institution_are_created_together(): void
    {
        Livewire::test(ResearcherSelector::class, ['forEvent' => true])
            ->set('researcherForm.name_1', 'Luis')
            ->set('researcherForm.last_name_1', 'Mora')
            ->set('researcherForm.create_group', true)
            ->set('researcherForm.group_code', 'COL123')
            ->set('researcherForm.group_name', 'Grupo Nuevo')
            ->set('researcherForm.group_classification', 'Categoría A')
            ->set('researcherForm.create_institution', true)
            ->set('researcherForm.institution_name', 'Universidad Nueva')
            ->set('researcherForm.institution_website', 'https://nueva.edu.co')
            ->call('createResearcher')
            ->assertHasNoErrors()
            ->assertSet('showResearcherForm', false);

        $institution = Institution::where('institution_name', 'Universidad Nueva')->firstOrFail();
        $group = ResearchGroup::findOrFail('COL123');

        $this->assertSame('Categoría A', $group->group_classification);
        $this->assertSame($institution->institution_id, $group->institution_id);
        $this->assertSame('COL123', Researcher::where('name_1', 'Luis')->value('cod_minciencias'));
    }

    public function test_an_existing_group_is_required_when_not_creating_one(): void
    {
        Livewire::test(ResearcherSelector::class)
            ->set('researcherForm.name_1', 'Ana')
            ->set('researcherForm.last_name_1', 'Paz')
            ->call('createResearcher')
            ->assertHasErrors(['researcherForm.cod_minciencias' => 'required']);

        $this->assertDatabaseCount('researcher', 0);
    }

    public function test_duplicates_are_reported_as_validation_errors(): void
    {
        $group = ResearchGroup::factory()->create();
        Researcher::factory()->create(['document' => '123']);
        Institution::factory()->create(['institution_name' => 'Existente']);

        Livewire::test(ResearcherSelector::class)
            ->set('researcherForm.document', '123')
            ->set('researcherForm.name_1', 'Ana')
            ->set('researcherForm.last_name_1', 'Paz')
            ->set('researcherForm.create_group', true)
            ->set('researcherForm.group_code', $group->cod_minciencias)
            ->set('researcherForm.group_name', 'Otro')
            ->set('researcherForm.create_institution', true)
            ->set('researcherForm.institution_name', 'Existente')
            ->call('createResearcher')
            ->assertHasErrors([
                'researcherForm.document' => 'unique',
                'researcherForm.group_code' => 'unique',
                'researcherForm.institution_name' => 'unique',
            ]);
    }

    public function test_the_modal_fields_are_rendered_when_it_opens(): void
    {
        Livewire::test(ResearcherSelector::class)
            ->assertDontSeeHtml('wire:model="researcherForm.name_1"')
            ->call('openResearcherForm')
            ->assertSeeHtml('wire:model="researcherForm.name_1"');
    }

    public function test_full_name_skips_missing_parts(): void
    {
        $researcher = Researcher::factory()->make(['name_1' => 'Ana', 'name_2' => null, 'last_name_1' => 'Paz', 'last_name_2' => '']);

        $this->assertSame('Ana Paz', $researcher->full_name);
    }

    public function test_affiliation_is_the_own_institution_or_the_one_of_the_group(): void
    {
        $ufpso = Institution::factory()->create(['institution_name' => 'UFPSO']);
        $uptc = Institution::factory()->create(['institution_name' => 'UPTC']);
        $group = ResearchGroup::factory()->create(['institution_id' => $ufpso->institution_id]);

        Livewire::test(ResearcherSelector::class)
            ->set('researcherForm.name_1', 'Hugo')
            ->set('researcherForm.last_name_1', 'Castro')
            ->set('researcherForm.cod_minciencias', $group->cod_minciencias)
            ->set('researcherForm.affiliation_id', $uptc->institution_id)
            ->call('createResearcher')
            ->assertHasNoErrors();

        $hugo = Researcher::where('name_1', 'Hugo')->sole();
        $this->assertSame('UPTC', $hugo->affiliation);
        $this->get(route('investigadores.show', $hugo))->assertSee('UPTC');

        // En la pantalla de investigadores se puede volver a la del grupo.
        Volt::test('investigadores')
            ->call('edit', $hugo->researcher_id)
            ->assertSet('institution_id', $uptc->institution_id)
            ->set('institution_id', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($hugo->fresh()->institution_id);
        $this->assertSame('UFPSO', $hugo->fresh()->affiliation);
    }
}

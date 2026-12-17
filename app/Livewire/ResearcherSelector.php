<?php

namespace App\Livewire;

use App\Livewire\Attributes\ModelableRows;
use App\Livewire\Forms\ResearcherForm;
use App\Models\Institution;
use App\Models\Researcher;
use App\Models\ResearcherEvent;
use App\Models\ResearcherPublication;
use App\Models\ResearchGroup;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Busca investigadores, los agrega a una lista o crea los que falten.
 *
 *   <livewire:researcher-selector wire:model="selectedAuthors" />
 *   <livewire:researcher-selector wire:model="selectedSpeakers" :for-event="true" />
 *   <livewire:researcher-selector wire:model="selectedAuthors" :directing="true" />
 *
 * En una publicación son autores y su orden es el de firma. En un evento son conferencistas, y cada
 * uno lleva su tipo de participación y el título de su ponencia. En un trabajo dirigido son quienes lo
 * dirigen, y cada uno lleva su papel.
 */
class ResearcherSelector extends Component
{
    /** @var list<array<string, mixed>> Filas de Researcher::toOption() o, en un evento, de ResearcherEvent::toOption(). */
    #[ModelableRows]
    public array $selected = [];

    #[Locked]
    public bool $forEvent = false;

    #[Locked]
    public bool $directing = false;

    public string $search = '';

    public array $results = [];

    // Modal "crear investigador"
    public ResearcherForm $researcherForm;

    public bool $showResearcherForm = false;

    public function updatedSearch(): void
    {
        $this->results = trim($this->search) === '' ? [] : Researcher::query()
            ->with('researchGroup')
            ->search($this->search)
            ->orderBy('last_name_1')
            ->limit(8)
            ->get()
            ->map(fn (Researcher $researcher) => $researcher->toOption())
            ->all();
    }

    public function add(int $researcherId): void
    {
        if (collect($this->selected)->contains('researcher_id', $researcherId)) {
            return;
        }

        if ($researcher = Researcher::with('researchGroup')->find($researcherId)) {
            $this->selected[] = $this->option($researcher);
            $this->reset(['search', 'results']);
        }
    }

    public function remove(int $index): void
    {
        unset($this->selected[$index]);
        $this->selected = array_values($this->selected);
    }

    /** Cambia el orden de firma: -1 sube a la persona un puesto y 1 la baja. */
    public function move(int $index, int $step): void
    {
        $target = $index + $step;

        if (isset($this->selected[$index], $this->selected[$target])) {
            [$this->selected[$index], $this->selected[$target]] = [$this->selected[$target], $this->selected[$index]];
        }
    }

    public function openResearcherForm(): void
    {
        $this->researcherForm->reset();
        $this->researcherForm->resetValidation();
        $this->showResearcherForm = true;
    }

    public function createResearcher(): void
    {
        $researcher = $this->researcherForm->store();

        $this->add($researcher->researcher_id);

        $this->showResearcherForm = false;
        $this->dispatch('close-modal', 'crear-investigador');
    }

    /** Los catálogos solo se consultan con el modal abierto, que es cuando la vista los pide. */
    #[Computed]
    public function groups(): Collection
    {
        return $this->researcherForm->create_group
            ? collect()
            : ResearchGroup::orderBy('group_name')->get(['cod_minciencias', 'group_name']);
    }

    #[Computed]
    public function institutions(): Collection
    {
        return Institution::orderBy('institution_name')->get(['institution_id', 'institution_name']);
    }

    public function render()
    {
        return view('livewire.researcher-selector');
    }

    private function option(Researcher $researcher): array
    {
        return match (true) {
            $this->forEvent => (new ResearcherEvent(['participation_type' => 'Ponente']))->setRelation('researcher', $researcher)->toOption(),
            // Lo usual es un director; quien se agrega después lo acompaña. Se puede cambiar.
            $this->directing => [
                ...$researcher->toOption(),
                'role' => ResearcherPublication::ROLES[collect($this->selected)->contains('role', 'Director') ? 1 : 0],
            ],
            default => $researcher->toOption(),
        };
    }

    /** @return array{title: string, help: string, empty: string} */
    #[Computed]
    public function texts(): array
    {
        return match (true) {
            $this->forEvent => [
                'title' => 'Conferencistas',
                'help' => 'Busca por nombre o documento.',
                'empty' => 'No has agregado conferencistas todavía.',
            ],
            $this->directing => [
                'title' => 'Dirección del trabajo',
                'help' => 'Busca por nombre o documento a quienes lo dirigieron y elige el papel de cada uno.',
                'empty' => 'No has agregado a nadie todavía.',
            ],
            default => [
                'title' => 'Autores',
                'help' => 'Busca por nombre o documento. El orden de la lista es el de firma.',
                'empty' => 'No has agregado autores todavía.',
            ],
        };
    }
}

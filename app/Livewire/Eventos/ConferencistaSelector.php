<?php

namespace App\Livewire\Eventos;

use App\Livewire\Concerns\HasResearcherCatalogs;
use App\Livewire\Forms\ResearcherForm;
use App\Models\Researcher;
use App\Models\ResearcherEvent;
use Livewire\Attributes\Modelable;
use Livewire\Component;


class ConferencistaSelector extends Component
{
    use HasResearcherCatalogs;

    public string $speakerSearch = '';
    public array $speakerResults = [];

    // #[Modelable] permite que el padre use wire:model="selectedSpeakers"
    #[Modelable]
    public array $selectedSpeakers = [];

    // ─── Modal para crear investigador ─────────────────────────────────────────
    public bool $showResearcherModal = false;

    public ResearcherForm $researcherForm;

    // ─── Búsqueda ─────────────────────────────────────────────────────────────

    public function updatedSpeakerSearch(): void
    {
        $term = trim($this->speakerSearch);

        if ($term === '') {
            $this->speakerResults = [];
            return;
        }

        $this->speakerResults = Researcher::query()
            ->with('researchGroup')
            ->search($term)
            ->orderBy('last_name_1')
            ->limit(8)
            ->get()
            ->map(fn (Researcher $r) => $r->toOption())
            ->toArray();
    }

    public function agregar(int $researcherId): void
    {
        foreach ($this->selectedSpeakers as $s) {
            if ((int) $s['researcher_id'] === $researcherId)
                return;
        }

        $researcher = Researcher::with('researchGroup')->find($researcherId);
        if (!$researcher)
            return;

        $participation = new ResearcherEvent(['participation_type' => 'Ponente']);
        $this->selectedSpeakers[] = $participation->setRelation('researcher', $researcher)->toOption();

        $this->speakerSearch = '';
        $this->speakerResults = [];
    }

    public function quitar(int $index): void
    {
        unset($this->selectedSpeakers[$index]);
        $this->selectedSpeakers = array_values($this->selectedSpeakers);
    }

    // ─── Modal para crear investigador ────────────────────────────────────────

    public function openResearcherModal(): void
    {
        $this->researcherForm->reset();
        $this->researcherForm->resetValidation();
        $this->showResearcherModal = true;
    }

    public function crearYSeleccionar(): void
    {
        $researcher = $this->researcherForm->store();

        $this->agregar($researcher->researcher_id);

        $this->showResearcherModal = false;
    }

    public function render()
    {
        return view('livewire.eventos.conferencista-selector');
    }
}

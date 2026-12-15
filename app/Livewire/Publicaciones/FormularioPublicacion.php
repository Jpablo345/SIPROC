<?php

namespace App\Livewire\Publicaciones;

use App\Livewire\Concerns\EditsPublication;
use App\Livewire\Concerns\HasResearcherCatalogs;
use App\Livewire\Forms\ResearcherForm;
use App\Models\BookType;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\Researcher;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

class FormularioPublicacion extends Component
{
    use EditsPublication, HasResearcherCatalogs;

    public ?int $publicationId = null;

    public ?int $type_id = null;

    public string $authorSearch = '';
    public array $authorResults = [];

    // Modal "crear investigador"
    public ResearcherForm $researcherForm;
    public bool $showResearcherForm = false;

    public function mount(?int $publicationId = null): void
    {
        $this->publicationId = $publicationId;

        if ($publicationId) {
            $this->cargarPublicacion($publicationId);
        }
    }

    public function updatedTypeId(): void
    {
        $publication = $this->publicationId ? Publication::find($this->publicationId) : null;

        // Si vuelve al tipo con el que está guardada, recupera los datos de ese tipo.
        $publication && $publication->type_id === $this->type_id
            ? $this->fillTypeData($publication)
            : $this->clearTypeData();
    }

    public function updatedAuthorSearch(): void
    {
        $this->buscarInvestigador();
    }

    public function buscarInvestigador(): void
    {
        $term = trim($this->authorSearch);

        if ($term === '') {
            $this->authorResults = [];
            return;
        }

        $this->authorResults = Researcher::query()
            ->with('researchGroup')
            ->search($term)
            ->orderBy('last_name_1')
            ->limit(8)
            ->get()
            ->map(fn (Researcher $researcher) => $researcher->toOption())
            ->toArray();
    }

    public function agregarAutor(string $researcherId): void
    {
        foreach ($this->selectedAuthors as $author) {
            if ((string) $author['researcher_id'] === $researcherId) {
                return;
            }
        }

        $researcher = Researcher::with('researchGroup')->find($researcherId);

        if (!$researcher) {
            return;
        }

        $this->selectedAuthors[] = $researcher->toOption();

        $this->authorSearch = '';
        $this->authorResults = [];
    }

    public function eliminarAutor(int $index): void
    {
        unset($this->selectedAuthors[$index]);
        $this->selectedAuthors = array_values($this->selectedAuthors);
    }

    public function abrirModal(): void
    {
        $this->researcherForm->reset();
        $this->researcherForm->resetValidation();
        $this->showResearcherForm = true;
    }

    public function crearYSeleccionar(): void
    {
        $researcher = $this->researcherForm->store();

        $this->agregarAutor((string) $researcher->researcher_id);

        $this->showResearcherForm = false;
        $this->dispatch('close-modal', 'crear-investigador');
    }

    public function guardar(bool $acceptDataLoss = false): void
    {
        if (! $this->savePublication($this->publicationId, $acceptDataLoss, 'guardar')) {
            return;
        }

        $this->resetForm();
        session()->flash('status', 'Publicación guardada.');
        $this->dispatch('publicacionGuardada');
    }

    public function cargarPublicacion(int $publicationId): void
    {
        $publication = Publication::findOrFail($publicationId);

        $this->publicationId = $publication->publication_id;
        $this->type_id = $publication->type_id;
        $this->fillPublication($publication);
    }

    public function render()
    {
        return view('livewire.publicaciones.formulario-publicacion');
    }

    #[Computed]
    public function types(): Collection
    {
        return PublicationType::orderBy('type_name')->get(['type_id', 'type_name']);
    }

    /** Solo se consulta cuando el tipo elegido es Libro, que es cuando la vista muestra la lista. */
    #[Computed]
    public function bookTypes(): Collection
    {
        return BookType::orderBy('type_name')->get(['book_type_id', 'type_name']);
    }

    public function isArticleType(): bool
    {
        return (bool) $this->selectedDynamicType()?->isArticle();
    }

    public function isBookType(): bool
    {
        return (bool) $this->selectedDynamicType()?->isBook();
    }

    private function resetForm(): void
    {
        $this->reset(['publicationId', 'type_id', 'authorSearch', 'authorResults']);
        $this->clearPublication();
    }
}

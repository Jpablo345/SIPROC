<?php

namespace App\Livewire\Publicaciones;

use App\Livewire\Concerns\EditsPublication;
use App\Models\BookType;
use App\Models\Publication;
use App\Models\PublicationType;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

class FormularioPublicacion extends Component
{
    use EditsPublication;

    public ?int $publicationId = null;

    public ?int $type_id = null;

    /** @param  int|null  $typeId  Tipo ya elegido al registrar desde la página de ese tipo. */
    public function mount(?int $publicationId = null, ?int $typeId = null): void
    {
        $this->publicationId = $publicationId;

        if ($publicationId) {
            $this->cargarPublicacion($publicationId);
        } elseif ($typeId) {
            $this->type_id = $typeId;
            $this->clearTypeData();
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
        $this->reset(['publicationId', 'type_id']);
        $this->clearPublication();
    }
}

<?php

namespace App\Livewire\Fichas;

use App\Models\Publication;
use Livewire\Component;

/** Ficha de solo lectura de una publicación: datos, autores, revista, libro o trabajo dirigido y campos del tipo. */
class FichaPublicacion extends Component
{
    public Publication $publication;

    public function mount(Publication $publication): void
    {
        $this->publication = $publication->load([
            'type.fields',
            'researchers.researchGroup.institution',
            'researchers.institution',
            'article.journal',
            'book.bookType',
            'supervisedWork.institution',
            'creator:id,name',
        ]);
    }

    public function render()
    {
        $autores = $this->publication->authors;

        return view('livewire.fichas.publicacion', [
            'autores' => $autores,
            'grupos' => $autores->pluck('researchGroup')->filter()->unique('cod_minciencias')->values(),
        ])->layout('layouts.app');
    }
}

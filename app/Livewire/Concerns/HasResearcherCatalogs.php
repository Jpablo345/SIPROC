<?php

namespace App\Livewire\Concerns;

use App\Models\Institution;
use App\Models\ResearchGroup;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Catálogos del formulario "crear investigador" (ResearcherForm).
 * Solo se consultan con el modal abierto, que es cuando la vista los pide.
 * El componente que lo usa debe tener la propiedad pública $researcherForm.
 */
trait HasResearcherCatalogs
{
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
}

<?php

namespace App\Livewire\Concerns;

use App\Models\Institution;
use App\Models\ResearchGroup;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Catálogos del formulario "crear investigador" (ResearcherForm).
 * Cada uno se consulta solo si el modal está abierto y su lista está a la vista.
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
        return $this->researcherForm->create_group && ! $this->researcherForm->create_institution
            ? Institution::orderBy('institution_name')->get(['institution_id', 'institution_name'])
            : collect();
    }
}

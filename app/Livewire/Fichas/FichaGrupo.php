<?php

namespace App\Livewire\Fichas;

use App\Livewire\Dashboard;
use App\Models\ResearchGroup;
use App\Queries\Produccion\ProductionIndicators;
use Livewire\Component;

/** Ficha de solo lectura de un grupo de investigación: integrantes, producción y evolución. */
class FichaGrupo extends Component
{
    public ResearchGroup $group;

    public function mount(ResearchGroup $group): void
    {
        $this->group = $group->load([
            'institution',
            'researchers' => fn ($q) => $q->withCount('publications')->orderByDesc('publications_count')->orderBy('last_name_1'),
        ]);
    }

    public function render()
    {
        $produccion = new ProductionIndicators(group: $this->group->cod_minciencias);
        $porAnio = $produccion->byYear();
        $porTipo = $produccion->byType()->where('count', '>', 0)->pluck('count', 'name');

        return view('livewire.fichas.grupo', [
            'indicadores' => [
                ['titulo' => 'Integrantes', 'valor' => $this->group->researchers->count()],
                ['titulo' => 'Publicaciones', 'valor' => $produccion->publications()->count()],
                ['titulo' => 'Artículos', 'valor' => $produccion->articles()->count()],
                ['titulo' => 'En revistas Q1 y Q2', 'valor' => $produccion->topArticles()->count()],
            ],
            'graficaAnios' => $porAnio->isEmpty() ? null : [
                'type' => 'bar',
                'labels' => $porAnio->keys()->map(fn ($a) => (string) $a)->values(),
                'datasets' => [['label' => 'Publicaciones', 'data' => $porAnio->values(), 'backgroundColor' => Dashboard::ROJO_OSCURO]],
            ],
            'graficaTipos' => $porTipo->isEmpty() ? null : [
                'type' => 'doughnut',
                'legend' => true,
                'labels' => $porTipo->keys()->values(),
                'datasets' => [[
                    'data' => $porTipo->values(),
                    'backgroundColor' => $porTipo->keys()->values()->map(fn ($t, $i) => Dashboard::SERIE[$i % count(Dashboard::SERIE)]),
                ]],
            ],
            'recientes' => $produccion->publications()
                ->with('type:type_id,type_name')
                ->orderByDesc('publication_year')
                ->orderByDesc('publication.publication_id')
                ->limit(8)
                ->get(),
        ])->layout('layouts.app');
    }
}

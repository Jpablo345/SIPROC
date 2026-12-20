<?php

namespace App\Livewire\Publicaciones;

use App\Models\Institution;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\ResearchGroup;
use App\Queries\Publicaciones\PublicationIndexQuery;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\PublicationsExport;
use App\Exports\Report\PublicationReport;
use Barryvdh\DomPDF\Facade\Pdf;

class IndexPublicaciones extends Component
{
    use WithPagination;

    /** Máximo de publicaciones por PDF: con 300, DomPDF tarda de 5 a 12 s según los autores. Para más, Excel. */
    public const PDF_MAX_ROWS = 300;

    /** Con 300 publicaciones de varios autores DomPDF pasa de 128 MB, el límite por defecto de PHP. */
    private const PDF_MEMORY = '256M';

    /** Tipo de la página cuando se abre desde el menú de tipologías; nulo en el registro general. */
    #[Locked]
    public ?int $typeId = null;

    // Filtros existentes
    public string $search = '';

    // Nuevos filtros
    public ?string $filterYear = '';
    public ?string $filterTypology = '';
    public ?string $filterType = '';
    public ?string $filterGroup = '';
    public ?string $filterAuthor = '';
    public ?string $filterScope = '';
    public ?string $filterInstitution = '';

    // Estado del formulario
    public bool $showForm = false;
    public ?int $editingId = null;

    protected $listeners = ['publicacionGuardada' => 'handleSaved'];

    /** Desde la ficha de una publicación se llega con ?editar=ID para abrir directamente el formulario. */
    public function mount(?int $type = null): void
    {
        $this->typeId = $type ? PublicationType::findOrFail($type)->type_id : null;

        $id = request()->integer('editar');
        $publication = $id ? Publication::find($id) : null;

        if ($publication && auth()->user()?->can('update', $publication)) {
            $this->editingId = $publication->publication_id;
            $this->showForm = true;
        }
    }

    /** Cualquier cambio en la búsqueda o en un filtro vuelve a la primera página. */
    public function updated(string $property): void
    {
        if ($property === 'search' || str_starts_with($property, 'filter')) {
            $this->resetPage();
        }
    }

    public function updatedFilterTypology(): void
    {
        // Un tipo de otra tipología dejaría la lista vacía.
        if (! $this->types->contains('type_id', (int) $this->filterType)) {
            $this->filterType = '';
        }
    }

    // Limpiar todos los filtros
    public function clearFilters(): void
    {
        $this->search = '';
        $this->filterYear = '';
        $this->filterTypology = '';
        $this->filterType = '';
        $this->filterGroup = '';
        $this->filterAuthor = '';
        $this->filterScope = '';
        $this->filterInstitution = '';
        $this->resetPage();
    }

    public function getHasActiveFiltersProperty(): bool
    {
        return !empty($this->search) ||
            !empty($this->filterYear) ||
            !empty($this->filterTypology) ||
            !empty($this->filterType) ||
            !empty($this->filterGroup) ||
            !empty($this->filterAuthor) ||
            !empty($this->filterScope) ||
            !empty($this->filterInstitution);
    }

    public function abrirFormulario(): void
    {
        $this->editingId = null;
        $this->showForm = true;
    }

    public function editar(int $publicationId): void
    {
        $this->authorize('update', Publication::findOrFail($publicationId));
        $this->editingId = $publicationId;
        $this->showForm = true;
    }

    public function cerrarFormulario(): void
    {
        $this->showForm = false;
        $this->editingId = null;
    }

    public function eliminar(int $publicationId): void
    {
        //Publication::where('publication_id', $publicationId)->delete();
        $publication = Publication::findOrFail($publicationId);
        $this->authorize('delete', $publication);
        $publication->delete();
        $this->dispatch('notify', type: 'success', message: 'Publicación eliminada.');
        $this->resetPage();
    }

    public function handleSaved(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetPage();
    }

    /**
     * Propiedad computada base encargada de procesar todos los filtros
     */
    public function getPublicationsQueryProperty()
    {
        return app(PublicationIndexQuery::class)->build([
            'search' => $this->search,
            'year' => $this->filterYear,
            'typology' => $this->filterTypology,
            'type' => (string) ($this->typeId ?? $this->filterType),
            'group' => $this->filterGroup,
            'author' => $this->filterAuthor,
            'scope' => $this->filterScope,
            'institution' => $this->filterInstitution,
        ]);
    }

    /**
     * Entrega las publicaciones paginadas para el renderizado
     */
    public function getPublicationsProperty()
    {
        return $this->getPublicationsQueryProperty()->paginate(10);
    }

    // Exportación a Excel
    public function exportExcel()
    {
        $this->authorize('viewAny', Publication::class);

        $publications = $this->getPublicationsQueryProperty()->get();

        return Excel::download(new PublicationsExport($publications), 'publicaciones_filtradas.xlsx');
    }

    // Exportación a PDF
    public function exportPdf()
    {
        $this->authorize('viewAny', Publication::class);

        $query = $this->getPublicationsQueryProperty();
        $total = (clone $query)->reorder()->count();

        if ($total > self::PDF_MAX_ROWS) {
            $this->dispatch(
                'notify',
                type: 'error',
                message: 'El PDF admite hasta ' . self::PDF_MAX_ROWS . " publicaciones y los filtros actuales dejan {$total}. Filtra un poco más o usa Exportar a Excel.",
            );

            return null;
        }

        $this->ensurePdfMemory();

        $pdf = Pdf::loadView('exports.publications-pdf', ['report' => PublicationReport::from($query->get())])
            ->setPaper('a4', 'landscape');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'publicaciones_filtradas.pdf');
    }

    /** Sube el límite de memoria solo para esta petición. Nunca lo baja. */
    private function ensurePdfMemory(): void
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));

        if ($limit !== -1 && $limit < ini_parse_quantity(self::PDF_MEMORY)) {
            ini_set('memory_limit', self::PDF_MEMORY);
        }
    }

    // Obtener datos para los selects de filtros
    public function getYearsProperty()
    {
        return Publication::select('publication_year')
            ->distinct()
            ->orderBy('publication_year', 'desc')
            ->pluck('publication_year');
    }

    /** Tipos del filtro: los de la tipología elegida, o todos. */
    public function getTypesProperty(): Collection
    {
        return PublicationType::query()
            ->ofTypology($this->filterTypology)
            ->orderBy('type_name')
            ->get();
    }

    public function getPageTypeProperty(): ?PublicationType
    {
        return $this->typeId ? PublicationType::findOrFail($this->typeId) : null;
    }

    public function getGroupsProperty()
    {
        return ResearchGroup::orderBy('group_name')->get();
    }

    public function getInstitutionsProperty(): Collection
    {
        return Institution::orderBy('institution_name')->get(['institution_id', 'institution_name']);
    }

    public function render()
    {
        return view('publicaciones.index')->layout('layouts.app');
    }
}
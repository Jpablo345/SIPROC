<?php

namespace App\Livewire\Administracion;

use App\Queries\Auditoria\AuditLogQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Consulta de las tablas de auditoría. Solo lectura y solo Administrador. */
class Auditoria extends Component
{
    use WithPagination;

    public const ACCIONES = ['I' => 'Creó', 'U' => 'Modificó', 'D' => 'Eliminó'];

    private const FILTROS = ['search', 'action', 'actor', 'from', 'to'];

    #[Url(as: 'tabla')]
    public string $table = 'publicaciones';

    #[Url(as: 'buscar', except: '')]
    public string $search = '';

    #[Url(as: 'accion', except: '')]
    public string $action = '';

    #[Url(as: 'quien', except: '')]
    public string $actor = '';

    #[Url(as: 'desde', except: '')]
    public string $from = '';

    #[Url(as: 'hasta', except: '')]
    public string $to = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('ver-auditoria'), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, self::FILTROS, true)) {
            $this->resetPage();
        }
    }

    public function showTable(string $table): void
    {
        $this->table = $table;
        // Las fechas sirven para cualquier tabla; lo demás es propio de cada una.
        $this->reset('search', 'action', 'actor');
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(...self::FILTROS);
        $this->resetPage();
    }

    public function hasFilters(): bool
    {
        return collect(self::FILTROS)->contains(fn (string $filter) => trim($this->{$filter}) !== '');
    }

    /** La tabla llega por la URL: si no existe se muestra la primera. */
    #[Computed]
    public function currentTable(): string
    {
        return AuditLogQuery::exists($this->table) ? $this->table : 'publicaciones';
    }

    #[Computed]
    public function sources(): array
    {
        return app(AuditLogQuery::class)->sources();
    }

    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        return app(AuditLogQuery::class)->paginate($this->currentTable, [
            'search' => $this->search,
            'action' => isset(self::ACCIONES[$this->action]) ? $this->action : '',
            'actor' => $this->actor,
            'from' => $this->validDate($this->from),
            'to' => $this->validDate($this->to),
        ]);
    }

    #[Computed]
    public function actors(): Collection
    {
        return app(AuditLogQuery::class)->actors($this->currentTable);
    }

    public function render()
    {
        return view('livewire.administracion.auditoria')->layout('layouts.app');
    }

    private function validDate(string $date): ?string
    {
        return Carbon::canBeCreatedFromFormat($date, 'Y-m-d') ? $date : null;
    }
}

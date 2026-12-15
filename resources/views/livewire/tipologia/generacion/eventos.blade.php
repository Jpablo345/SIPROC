<?php

use App\Models\Event;
use App\Models\ResearcherEvent;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public ?int $editingId = null;

    public ?string $event_year = null;
    public ?string $event_month = null;
    public string $event_name = '';
    public ?string $event_scope = null;
    public ?string $event_url = null;

    public ?int $host_institution_id = null;
    public ?int $origin_institution_id = null;

    // Conferencistas, cada uno con su tipo y su ponencia (sincronizado con el selector vía wire:model)
    public array $selectedSpeakers = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[On('institucion-seleccionada-host')]
    public function setHost(int $id): void
    {
        $this->host_institution_id = $id;
    }

    #[On('institucion-seleccionada-origin')]
    public function setOrigin(int $id): void
    {
        $this->origin_institution_id = $id;
    }

    public function edit(int $eventId): void
    {
        $event = Event::with(['hostInstitution', 'originInstitution', 'researcherEvents.researcher.researchGroup'])->findOrFail($eventId);
        $this->authorize('update', $event);

        $this->editingId = $event->event_id;
        $this->event_year = $event->event_year;
        $this->event_month = $event->event_month;
        $this->event_name = $event->event_name;
        $this->event_scope = $event->event_scope;
        $this->event_url = $event->event_url;
        $this->host_institution_id = $event->host_institution_id;
        $this->origin_institution_id = $event->origin_institution_id;

        $this->selectedSpeakers = $event->researcherEvents
            ->sortBy('event_part_id')
            ->map(fn (ResearcherEvent $participation) => $participation->toOption())
            ->values()
            ->toArray();

        // Los errores de lo que había antes en el formulario no son de este evento.
        $this->resetValidation();

        // Cargar instituciones
        if ($event->host_institution_id) {
            $this->dispatch(
                'cargar-institucion-host',
                id: $event->hostInstitution->institution_id,
                name: $event->hostInstitution->institution_name
            );
        }

        if ($event->origin_institution_id) {
            $this->dispatch(
                'cargar-institucion-origin',
                id: $event->originInstitution->institution_id,
                name: $event->originInstitution->institution_name
            );
        }
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        if ($this->editingId) {
            $this->authorize('update', Event::findOrFail($this->editingId));
        } else {
            $this->authorize('create', Event::class);
        }
        $this->validate([
            'event_name' => ['required', 'string', 'max:255'],
            'event_year' => ['nullable', 'regex:/^\d{4}$/'],
            'event_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'event_scope' => ['nullable', 'in:Nacional,Internacional'],
            'event_url' => ['nullable', 'url:http,https', 'max:255'],
            'host_institution_id' => ['nullable', 'integer', 'exists:institution,institution_id'],
            'origin_institution_id' => ['nullable', 'integer', 'exists:institution,institution_id'],
            'selectedSpeakers' => ['array'],
            'selectedSpeakers.*.researcher_id' => ['required', 'integer', 'distinct', 'exists:researcher,researcher_id'],
            'selectedSpeakers.*.participation_type' => ['required', Rule::in(ResearcherEvent::TYPES)],
            'selectedSpeakers.*.presentation_title' => ['nullable', 'string', 'max:500'],
        ], [
            'selectedSpeakers.*.researcher_id.distinct' => 'Hay personas repetidas.',
            'selectedSpeakers.*.researcher_id.exists' => 'Una de las personas ya no existe.',
            'selectedSpeakers.*.participation_type.required' => 'Selecciona el tipo de participación de cada persona.',
            'selectedSpeakers.*.participation_type.in' => 'El tipo de participación no es válido.',
            'selectedSpeakers.*.presentation_title.max' => 'El título de la ponencia no puede superar 500 caracteres.',
        ]);

        // Un campo que se deja vacío queda nulo: la base no acepta un año o un ámbito en blanco.
        $data = array_map(
            fn ($value) => is_string($value) && ($value = trim($value)) === '' ? null : $value,
            $this->only([
                'event_name', 'event_year', 'event_month', 'event_scope', 'event_url',
                'host_institution_id', 'origin_institution_id',
            ]),
        );

        DB::transaction(function () use ($data) {
            $event = $this->editingId ? Event::findOrFail($this->editingId) : new Event;
            $event->fill($data)->save();

            // sync() conserva a quien ya estaba, y solo agrega o quita lo que cambió.
            $event->researchers()->sync($this->participations());
        });

        session()->flash('status', $this->editingId ? 'Evento actualizado.' : 'Evento creado.');
        $this->resetForm();
    }

    /**
     * Participaciones por investigador, como las recibe sync(). Solo un ponente tiene ponencia.
     *
     * @return array<int, array{participation_type: string, presentation_title: ?string}>
     */
    private function participations(): array
    {
        return collect($this->selectedSpeakers)->mapWithKeys(fn (array $speaker) => [
            $speaker['researcher_id'] => [
                'participation_type' => $speaker['participation_type'],
                'presentation_title' => $speaker['participation_type'] === 'Ponente'
                    ? (trim($speaker['presentation_title'] ?? '') ?: null)
                    : null,
            ],
        ])->all();
    }

    public function delete(int $eventId): void
    {
        $event = Event::findOrFail($eventId);
        $this->authorize('delete', $event);
        $event->delete();

        session()->flash('status', 'Evento eliminado.');
        $this->resetPage();
    }

    public function getEventsProperty()
    {
        $term = trim($this->search);

        return Event::query()
            ->with(['hostInstitution', 'originInstitution', 'researcherEvents.researcher'])
            ->when($term !== '', function ($query) use ($term) {
                $like = '%' . $term . '%';
                $query->where('event_name', 'ilike', $like)
                    ->orWhereRaw('CAST(event_year AS TEXT) LIKE ?', [$like])
                    ->orWhere('event_scope', 'ilike', $like)
                    ->orWhereHas('hostInstitution', fn($q) => $q->where('institution_name', 'ilike', $like))
                    ->orWhereHas('originInstitution', fn($q) => $q->where('institution_name', 'ilike', $like))
                    ->orWhereHas(
                        'researchers',
                        fn($q) => $q
                            ->where('name_1', 'ilike', $like)
                            ->orWhere('last_name_1', 'ilike', $like)
                    );
            })
            ->orderByDesc('event_id')
            ->paginate(10);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->event_year = null;
        $this->event_month = null;
        $this->event_name = '';
        $this->event_scope = null;
        $this->event_url = null;
        $this->host_institution_id = null;
        $this->origin_institution_id = null;
        $this->selectedSpeakers = [];
        $this->dispatch('resetear-institucion');
        $this->resetValidation();
    }
}; ?>

<div class="space-y-6">

    {{-- Formulario --}}
    <div class="card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 class="section-title">
                    {{ $this->editingId ? 'Editar evento' : 'Nuevo evento' }}
                </h3>
                <p class="eyebrow">
                    Datos generales del evento
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($this->editingId)
                    <button type="button" wire:click="cancelEdit"
                        class="btn btn-outline">
                        Cancelar
                    </button>
                @endif
                <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
                    class="btn btn-primary"><x-spinner wire:loading wire:target="save" />
                    {{ $this->editingId ? 'Guardar cambios' : 'Crear evento' }}
                </button>
            </div>
        </div>

        <x-flash-status />

        <div class="mt-6 grid gap-4 md:grid-cols-2">
            <div>
                <x-input-label :value="'Año'" class="form-label" />
                <x-text-input wire:model.defer="event_year" type="text" class="mt-2 block w-full" placeholder="2024" />
                <x-input-error :messages="$errors->get('event_year')" class="mt-2" />
            </div>
            <div>
                <x-input-label :value="'Mes'" class="form-label" />
                <select wire:model.defer="event_month"
                    class="mt-2 block w-full field">
                    <option value="">Sin definir</option>
                    @foreach(['1' => 'Enero', '2' => 'Febrero', '3' => 'Marzo', '4' => 'Abril', '5' => 'Mayo', '6' => 'Junio', '7' => 'Julio', '8' => 'Agosto', '9' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'] as $num => $nombre)
                        <option value="{{ $num }}">{{ $nombre }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('event_month')" class="mt-2" />
            </div>
            <div class="md:col-span-2">
                <x-input-label :value="'Nombre del evento'"
                    class="form-label" />
                <x-text-input wire:model.defer="event_name" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('event_name')" class="mt-2" />
            </div>

            {{-- Institución destino --}}
            <div>
                <livewire:eventos.institucion-selector target="host" label="Institución destino" />
            </div>

            {{-- Institución origen --}}
            <div>
                <livewire:eventos.institucion-selector target="origin" label="Institución origen" />
            </div>

            <div>
                <x-input-label :value="'Ámbito'"
                    class="form-label" />
                <select wire:model.defer="event_scope"
                    class="mt-2 block w-full field">
                    <option value="">Sin definir</option>
                    <option value="Nacional">Nacional</option>
                    <option value="Internacional">Internacional</option>
                </select>
                <x-input-error :messages="$errors->get('event_scope')" class="mt-2" />
            </div>
            <div>
                <x-input-label :value="'URL'" class="form-label" />
                <x-text-input wire:model.defer="event_url" type="url" class="mt-2 block w-full"
                    placeholder="https://" />
                <x-input-error :messages="$errors->get('event_url')" class="mt-2" />
            </div>
        </div>
    </div>

    {{-- Conferencistas --}}
    <div>
        <livewire:eventos.conferencista-selector wire:model="selectedSpeakers" />
        <x-input-error :messages="collect($errors->get('selectedSpeakers.*'))->flatten()->unique()->all()" class="mt-2" />
    </div>

    {{-- Tabla --}}
    <div class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="section-title">Eventos registrados</h3>
                <p class="eyebrow">
                    {{ $this->events->total() }} registros
                </p>
            </div>
            <div class="w-full sm:w-72">
                <x-text-input wire:model.live.debounce.300ms="search" type="search" placeholder="Buscar por nombre, institución..."
                    class="w-full" />
            </div>
        </div>

        <div class="mt-6 table-wrap" wire:loading.delay.class="opacity-50">
            <table class="data-table">
                <thead class="table-head">
                    <tr>
                        <th class="px-4 py-3">Año</th>
                        <th class="px-4 py-3">Mes</th>
                        <th class="px-4 py-3">Nombre del evento</th>
                        <th class="px-4 py-3">Ámbito</th>
                        <th class="px-4 py-3">Inst. destino</th>
                        <th class="px-4 py-3">Inst. origen</th>
                        <th class="px-4 py-3">Conferencistas</th>
                        <th class="px-4 py-3">URL</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @php
                        $meses = [
                            1 => 'Enero',
                            2 => 'Febrero',
                            3 => 'Marzo',
                            4 => 'Abril',
                            5 => 'Mayo',
                            6 => 'Junio',
                            7 => 'Julio',
                            8 => 'Agosto',
                            9 => 'Septiembre',
                            10 => 'Octubre',
                            11 => 'Noviembre',
                            12 => 'Diciembre'
                        ];
                    @endphp
                    @forelse ($this->events as $event)
                        @php
                            $participaciones = $event->researcherEvents->sortBy('event_part_id');
                        @endphp
                        <tr wire:key="event-{{ $event->event_id }}" class="hover:bg-siproc-blush">
                            <td class="px-4 py-3 text-slate-600">{{ $event->event_year ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $meses[$event->event_month] ?? '—' }}</td>
                            <td class="px-4 py-3 font-semibold text-siproc-ink">{{ $event->event_name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $event->event_scope ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $event->hostInstitution?->institution_name ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $event->originInstitution?->institution_name ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                @forelse ($participaciones as $participacion)
                                    <div>{{ $participacion->researcher->full_name }}{{ $participacion->participation_type ? " ({$participacion->participation_type})" : '' }}</div>
                                @empty
                                    —
                                @endforelse
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                @if ($event->event_url)
                                    <a href="{{ $event->event_url }}" target="_blank" class="text-blue-600 hover:underline">Ver
                                        enlace</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-2">
                                    <button type="button" wire:click="edit({{ $event->event_id }})"
                                        class="btn btn-sm btn-outline">
                                        Editar
                                    </button>
                                    <button type="button" x-on:click="$dispatch('confirmar', { message: '¿Seguro que deseas eliminar este evento?', action: () => $wire.delete({{ $event->event_id }}) })"
                                        class="btn btn-sm btn-danger">
                                        Eliminar
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9"><x-empty-state icon="megaphone" message="No hay eventos registrados todavía." /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $this->events->links() }}
        </div>
    </div>

</div>
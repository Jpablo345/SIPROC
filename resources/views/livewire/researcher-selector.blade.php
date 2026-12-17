<div>
    <div class="card">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h4 class="text-sm font-semibold uppercase tracking-[0.2em] text-siproc-red">{{ $this->texts['title'] }}</h4>
                <p class="text-xs text-slate-500">{{ $this->texts['help'] }}</p>
            </div>
            <button type="button" x-on:click="$dispatch('open-modal', 'crear-investigador'); $wire.openResearcherForm()"
                class="btn btn-outline">
                + Crear investigador
            </button>
        </div>

        <div class="mt-4">
            {{-- El selector va dentro de un formulario: Enter aquí no debe enviarlo. --}}
            <x-text-input wire:model.live.debounce.300ms="search" x-on:keydown.enter.prevent="" type="search" class="w-full"
                placeholder="Buscar investigador" aria-label="Buscar investigador por nombre o documento" />
        </div>

        @if ($results)
            <div class="mt-3 space-y-2 rounded-xl border border-siproc-line bg-white p-3">
                @foreach ($results as $result)
                    <div wire:key="result-{{ $result['researcher_id'] }}" class="flex items-center justify-between rounded-lg px-3 py-2 text-sm">
                        <div>
                            <div class="font-semibold text-siproc-ink">{{ $result['name'] }}</div>
                            <div class="text-xs text-slate-500">{{ $result['group'] ?? 'Sin grupo' }}</div>
                        </div>
                        <button type="button" wire:click="add({{ (int) $result['researcher_id'] }})"
                            class="rounded-full bg-siproc-red/10 px-3 py-1 text-xs font-semibold text-siproc-red hover:bg-siproc-rose">
                            + Agregar
                        </button>
                    </div>
                @endforeach
            </div>
        @elseif (trim($search) !== '')
            <p class="mt-3 text-sm text-slate-500">No hay investigadores con ese nombre o documento.</p>
        @endif

        <div class="mt-4 space-y-2">
            @forelse ($selected as $index => $person)
                {{-- La clave lleva el índice: al quitar o mover a alguien, los campos se enlazan a su nueva posición. --}}
                <div wire:key="selected-{{ $person['researcher_id'] }}-{{ $index }}"
                    class="rounded-xl border border-siproc-line bg-white px-4 py-3 text-sm">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="font-semibold text-siproc-ink">{{ $index + 1 }}. {{ $person['name'] }}</div>
                            <div class="text-xs text-slate-500">{{ $person['group'] ?? 'Sin grupo' }}</div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            @if ($forEvent)
                                <select wire:model="selected.{{ $index }}.participation_type" class="field"
                                    aria-label="Tipo de participación de {{ $person['name'] }}">
                                    @if (! ($person['participation_type'] ?? null))
                                        <option value="">Sin definir</option>
                                    @endif
                                    @foreach (\App\Models\ResearcherEvent::TYPES as $type)
                                        <option value="{{ $type }}">{{ $type }}</option>
                                    @endforeach
                                </select>
                            @elseif ($directing)
                                <select wire:model="selected.{{ $index }}.role" class="field" aria-label="Papel de {{ $person['name'] }}">
                                    @if (! ($person['role'] ?? null))
                                        <option value="">Elige el papel</option>
                                    @endif
                                    @foreach (\App\Models\ResearcherPublication::ROLES as $role)
                                        <option value="{{ $role }}">{{ $role }}</option>
                                    @endforeach
                                </select>
                            @elseif (count($selected) > 1)
                                <button type="button" wire:click="move({{ $index }}, -1)" @disabled($loop->first)
                                    class="btn btn-sm btn-outline disabled:opacity-30" title="Subir"
                                    aria-label="Subir a {{ $person['name'] }}">↑</button>
                                <button type="button" wire:click="move({{ $index }}, 1)" @disabled($loop->last)
                                    class="btn btn-sm btn-outline disabled:opacity-30" title="Bajar"
                                    aria-label="Bajar a {{ $person['name'] }}">↓</button>
                            @endif
                            <button type="button" wire:click="remove({{ $index }})" class="btn btn-sm btn-danger"
                                aria-label="Quitar a {{ $person['name'] }}">
                                Quitar
                            </button>
                        </div>
                    </div>
                    @if ($forEvent)
                        <div x-data x-show="$wire.selected[{{ $index }}]?.participation_type === 'Ponente'" class="mt-3">
                            <x-input-label for="presentation_title_{{ $index }}" :value="'Título de la ponencia (opcional)'" class="form-label" />
                            <x-text-input id="presentation_title_{{ $index }}" type="text" maxlength="500" class="mt-2 block w-full"
                                wire:model="selected.{{ $index }}.presentation_title" />
                        </div>
                    @endif
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-siproc-line bg-white/60 table-empty">
                    {{ $this->texts['empty'] }}
                </div>
            @endforelse
        </div>
    </div>

    <x-modal name="crear-investigador" maxWidth="2xl">
        <div class="bg-white p-6"
            x-on:keydown.enter="if ($event.target.tagName === 'INPUT') { $event.preventDefault(); $wire.createResearcher() }">
            <div class="flex items-center justify-between">
                <h3 class="section-title">Crear investigador</h3>
                <button type="button" x-on:click="$dispatch('close-modal', 'crear-investigador')"
                    class="text-sm text-siproc-red">Cerrar</button>
            </div>

            @if ($showResearcherForm)
                <x-researcher-form-fields :form="$researcherForm" :groups="$this->groups" :institutions="$this->institutions"
                    :bag="$errors" />
            @else
                <div class="flex items-center gap-2 py-10 text-sm text-slate-500"><x-spinner /> Cargando formulario…</div>
            @endif

            <div class="mt-6 flex justify-end gap-2">
                <button type="button" x-on:click="$dispatch('close-modal', 'crear-investigador')"
                    class="btn btn-outline">
                    Cancelar
                </button>
                <button type="button" wire:click.prevent="createResearcher"
                    class="btn btn-primary">
                    Guardar investigador
                </button>
            </div>
        </div>
    </x-modal>
</div>

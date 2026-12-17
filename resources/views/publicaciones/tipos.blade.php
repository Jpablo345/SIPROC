<div>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="page-eyebrow">Publicaciones</p>
            <h2 class="page-title">Tipos de publicación</h2>
        </div>
    </div>

    <div class="mt-6 space-y-6">
        @if (! $this->canCreate && ! $editingId)
            <x-flash-status />
            <div class="rounded-xl border border-siproc-line bg-white/80 px-4 py-3 text-sm text-slate-600">
                Solo docentes y administradores pueden crear tipos de publicación.
            </div>
        @else
        <div class="card">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h3 class="section-title">
                        {{ $editingId ? 'Editar tipo' : 'Nuevo tipo' }}
                    </h3>
                    <p class="eyebrow">
                        {{ $editingId ? 'Cambia el nombre o la tipología del tipo' : 'Al crearlo podrás definir los campos de su formulario' }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($editingId)
                        <button type="button" wire:click="cancelEdit"
                            class="btn btn-outline">
                            Cancelar
                        </button>
                    @endif
                    <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
                        class="btn btn-primary"><x-spinner wire:loading wire:target="save" />
                        {{ $editingId ? 'Guardar cambios' : 'Crear tipo' }}
                    </button>
                </div>
            </div>

            <x-flash-status />

            <div class="mt-6 grid gap-4 md:grid-cols-2">
                <div>
                    <x-input-label for="type_name" :value="'Nombre del tipo'" class="form-label" />
                    <x-text-input id="type_name" wire:model.defer="type_name" type="text" class="mt-2 block w-full" />
                    <x-input-error :messages="$errors->get('type_name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="typology" :value="'Tipología del producto'" class="form-label" />
                    <select id="typology" wire:model.live="typology" class="mt-2 block w-full field">
                        <option value="">Elige una tipología</option>
                        @foreach (\App\Support\Typology::cases() as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">El tipo aparecerá en el menú, dentro de esta tipología.</p>
                    <x-input-error :messages="$errors->get('typology')" class="mt-2" />
                </div>
                @if ($this->offersTemplates())
                    <div class="md:col-span-2">
                        <x-input-label for="template" :value="'Plantilla de Minciencias (opcional)'" class="form-label" />
                        <select id="template" wire:model.live="template" class="mt-2 block w-full field md:max-w-md">
                            <option value="">Sin plantilla: defino los campos a mano</option>
                            @foreach (\App\Support\TypeTemplate::cases() as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">
                            @if ($chosen = \App\Support\TypeTemplate::tryFrom($template))
                                Campos: {{ implode(', ', array_column($chosen->fields(), 'label')) }}. Después puedes cambiarlos.
                            @else
                                Carga los campos que Minciencias pide para ese producto.
                            @endif
                        </p>
                        <x-input-error :messages="$errors->get('template')" class="mt-2" />
                    </div>
                @endif
            </div>
        </div>
        @endif

        <div class="card">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="section-title">Tipos registrados</h3>
                    <p class="eyebrow">{{ $this->types->total() }} registros</p>
                </div>
                <div class="w-full sm:w-72">
                    <x-text-input wire:model.live.debounce.300ms="search" type="search" placeholder="Buscar tipo" class="w-full" />
                </div>
            </div>

            <div class="mt-6 table-wrap" wire:loading.delay.class="opacity-50">
                <table class="data-table">
                    <thead class="table-head">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">Tipología</th>
                            <th class="px-4 py-3">Campos propios</th>
                            <th class="px-4 py-3">Publicaciones</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        @forelse ($this->types as $type)
                            <tr wire:key="type-{{ $type->type_id }}" class="hover:bg-siproc-blush">
                                <td class="px-4 py-3 font-semibold text-siproc-ink">
                                    {{ $type->type_name }}
                                    @if ($type->is_system)
                                        <span class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Sistema</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    @if ($type->typology)
                                        {{ $type->typology->label() }}
                                    @else
                                        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">{{ \App\Support\Typology::NONE }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $type->is_system ? ($type->fields_count ? "Fijos y {$type->fields_count} más" : 'Fijos') : $type->fields_count }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $type->publications_count }}</td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex justify-end gap-2">
                                        @can('configureFields', $type)
                                            <a href="{{ route('publicaciones.tipos.campos', $type->type_id) }}" wire:navigate
                                                class="rounded-full bg-siproc-red px-3 py-1 text-xs font-semibold text-white hover:bg-siproc-red-dark">
                                                Campos
                                            </a>
                                        @elseif ($type->is_system)
                                            <span class="text-xs text-slate-400">Tipo del sistema</span>
                                        @endcan
                                        @can('update', $type)
                                            <button type="button" wire:click="edit({{ $type->type_id }})"
                                                class="btn btn-sm btn-outline">
                                                Editar
                                            </button>
                                        @endcan
                                        @can('delete', $type)
                                            <button type="button" x-on:click="$dispatch('confirmar', { message: '¿Seguro que deseas eliminar este tipo?', action: () => $wire.delete({{ $type->type_id }}) })"
                                                class="btn btn-sm btn-danger">
                                                Eliminar
                                            </button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5"><x-empty-state icon="tag" message="No hay tipos registrados todavía." /></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $this->types->links() }}
            </div>
        </div>
    </div>
</div>

<div>
    <p class="page-eyebrow">Administración</p>
    <h2 class="page-title">Usuarios y roles</h2>
    <p class="mt-1 max-w-2xl text-sm text-slate-600">
        El rol decide qué puede hacer cada persona. Una cuenta desactivada no puede entrar, pero sus registros y su historial se conservan.
        Tu propia cuenta solo la puede cambiar otro administrador.
    </p>

    <div class="mt-6 card">
        {{-- Pestañas por rol: filtran y a la vez muestran cuántas cuentas hay --}}
        <div class="-mx-6 -mt-6 overflow-x-auto border-b border-siproc-line px-6 dark:border-gray-800" role="group" aria-label="Filtrar por rol">
            <div class="flex min-w-max gap-6">
                @foreach ($this->roleTabs as $value => $tab)
                    <button type="button" wire:click="filterByRole('{{ $value }}')" wire:key="role-tab-{{ $value ?: 'todas' }}"
                        aria-pressed="{{ $role === (string) $value ? 'true' : 'false' }}"
                        @class([
                            'flex items-baseline gap-2 border-b-2 pb-3 pt-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-siproc-red',
                            'border-siproc-red text-siproc-ink dark:text-white' => $role === (string) $value,
                            'border-transparent text-slate-500 hover:text-siproc-ink dark:text-gray-400 dark:hover:text-white' => $role !== (string) $value,
                        ])>
                        {{ $tab['label'] }}
                        <span class="text-xs font-normal tabular-nums">{{ $tab['count'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        <div class="mt-5 flex flex-col gap-3 sm:flex-row">
            <div class="relative flex-1">
                <label for="user-search" class="sr-only">Buscar usuario</label>
                <x-icon name="magnifying-glass" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                <x-text-input id="user-search" wire:model.live.debounce.300ms="search" type="search"
                    placeholder="Buscar por nombre, correo o código" class="w-full pl-10" />
            </div>
            <div class="sm:w-52">
                <label for="user-status" class="sr-only">Estado de la cuenta</label>
                <select id="user-status" wire:model.live="status" class="field w-full cursor-pointer text-sm">
                    <option value="">Todos los estados</option>
                    @foreach ($this::ESTADOS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mt-5 table-wrap" wire:loading.delay.class="opacity-50"
            wire:target="search,role,status,filterByRole,clearFilters,gotoPage,setPage,nextPage,previousPage">
            <table class="data-table">
                <thead class="table-head">
                    <tr>
                        <th scope="col" class="px-4 py-3">Persona</th>
                        <th scope="col" class="px-3 py-3">Código</th>
                        <th scope="col" class="px-3 py-3">Rol</th>
                        <th scope="col" class="px-3 py-3">Estado</th>
                        <th scope="col" class="px-3 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @forelse ($this->users as $user)
                        @php
                            $userRole = $user->roles->first()?->name;
                            $isMe = $user->is(auth()->user());
                            $verified = $user->email_verified_at !== null;
                        @endphp
                        <tr wire:key="user-{{ $user->id }}" class="hover:bg-siproc-blush">
                            <td class="px-4 py-3">
                                <div @class(['flex items-center gap-3', 'opacity-60' => $user->isDeactivated()])>
                                    <x-avatar :name="$user->name" size="sm" />
                                    <div class="min-w-0">
                                        <p class="font-semibold text-siproc-ink dark:text-white">
                                            {{ $user->name }}
                                            @if ($isMe)
                                                <span class="font-normal text-slate-500">(tú)</span>
                                            @endif
                                        </p>
                                        <p class="text-xs text-slate-500">{{ $user->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600">{{ $user->code ?? 'Sin código' }}</td>
                            <td class="px-3 py-3">
                                @if ($verified)
                                    <x-role-badge :role="$userRole" />
                                @else
                                    <span class="text-xs text-slate-500">Al verificar el correo</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-3">
                                @if ($user->isDeactivated())
                                    <p class="font-semibold text-siproc-red-dark dark:text-red-300">Desactivada</p>
                                    <p class="text-xs text-slate-500">Desde el {{ $user->deactivated_at->translatedFormat('j M Y') }}</p>
                                @elseif (! $verified)
                                    <p class="text-slate-600">Sin verificar</p>
                                    <p class="text-xs text-slate-500">Se registró {{ $user->created_at?->diffForHumans() }}</p>
                                @else
                                    <p class="text-slate-700">Activa</p>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex items-center justify-end gap-1 whitespace-nowrap">
                                    @can('manage', $user)
                                        <button type="button" wire:click="editRole({{ $user->id }})" class="btn btn-sm btn-outline"
                                            aria-label="{{ $userRole ? 'Cambiar' : 'Asignar' }} rol de {{ $user->name }}"
                                            wire:loading.attr="disabled" wire:target="editRole({{ $user->id }})">
                                            {{ $userRole ? 'Cambiar rol' : 'Asignar rol' }}
                                        </button>
                                        @if ($user->isDeactivated())
                                            <button type="button" wire:click="activate({{ $user->id }})" class="btn btn-sm btn-outline"
                                                aria-label="Activar la cuenta de {{ $user->name }}"
                                                wire:loading.attr="disabled" wire:target="activate({{ $user->id }})">
                                                Activar
                                            </button>
                                        @else
                                            @php $aviso = "{$user->name} no podrá entrar a SIPROC. Lo que registró y su historial se conservan, y puedes activar la cuenta de nuevo cuando quieras."; @endphp
                                            <button type="button" class="btn btn-sm btn-danger" aria-label="Desactivar la cuenta de {{ $user->name }}"
                                                x-on:click="$dispatch('confirmar', {
                                                    title: 'Desactivar cuenta',
                                                    message: @js($aviso),
                                                    confirmLabel: 'Desactivar',
                                                    action: () => $wire.deactivate({{ $user->id }}),
                                                })">
                                                Desactivar
                                            </button>
                                        @endif
                                    @endcan
                                    @can('ver-auditoria')
                                        <a href="{{ route('administracion.auditoria', ['tabla' => 'usuarios', 'buscar' => $user->email]) }}" wire:navigate
                                            class="rounded-lg p-1.5 text-slate-500 hover:bg-gray-100 hover:text-siproc-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-siproc-red"
                                            title="Ver historial" aria-label="Ver el historial de {{ $user->name }}">
                                            <x-icon name="clock" class="h-4 w-4" />
                                        </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-empty-state icon="users" title="Ninguna cuenta coincide" message="Prueba con otro nombre, correo o código, o quita los filtros.">
                                    <button type="button" wire:click="clearFilters" class="btn btn-outline">Limpiar filtros</button>
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $this->users->links() }}</div>
    </div>

    {{-- Cambiar rol: cada opción dice qué gana y qué pierde la persona frente a su rol actual --}}
    @if ($this->editingUser)
        {{-- z-[60]: por encima del botón de accesibilidad (z-50), que en celular tapaba "Guardar rol" --}}
        <div class="fixed inset-0 z-[60] flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="role-dialog-title"
            wire:key="role-dialog-{{ $editingId }}"
            x-data="{ role: $wire.entangle('newRole'), current: @js($this->editingUser->roles->first()?->name ?? '') }"
            x-on:keydown.escape.window="$wire.cancelEdit()">
            <div class="absolute inset-0 bg-siproc-ink/50" wire:click="cancelEdit"></div>

            <form wire:submit="saveRole" x-trap.noscroll="true"
                class="relative flex max-h-full w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl dark:bg-gray-900">
                <div class="flex shrink-0 items-center gap-3 border-b border-siproc-line px-4 py-4 sm:px-6 dark:border-gray-800">
                    <x-avatar :name="$this->editingUser->name" />
                    <div class="min-w-0">
                        <h3 id="role-dialog-title" class="section-title">Rol de {{ $this->editingUser->name }}</h3>
                        <p class="truncate text-sm text-slate-500">{{ $this->editingUser->email }}</p>
                    </div>
                </div>

                {{-- El scroll va en este div y no en el fieldset: los navegadores no dejan encoger un fieldset --}}
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-4 sm:px-6">
                    <fieldset class="min-w-0 space-y-3">
                        <legend class="sr-only">Elige un rol</legend>
                        @foreach ($this->roleOptions as $name => $option)
                            <label wire:key="role-option-{{ $name }}"
                                class="flex cursor-pointer gap-3 rounded-xl border p-3 transition sm:p-4"
                                :class="role === @js($name) ? 'border-siproc-red bg-siproc-rose/50 dark:bg-red-500/10' : 'border-siproc-line hover:bg-siproc-blush dark:border-gray-800'">
                                <input type="radio" name="newRole" value="{{ $name }}" x-model="role" class="mt-0.5 border-gray-300 text-siproc-red focus:ring-siproc-red" />
                                <span class="min-w-0 flex-1 text-sm">
                                    <span class="font-semibold text-siproc-ink dark:text-white">{{ $name }}</span>
                                    @if ($option['current'])
                                        <span class="text-slate-500">(rol actual)</span>
                                    @endif
                                    @foreach (['gains' => $this->editingUser->roles->isEmpty() ? 'Podrá' : 'Además podrá', 'loses' => 'Ya no podrá'] as $kind => $heading)
                                        @if ($option[$kind] !== [])
                                            <span class="mt-2 block font-semibold {{ $kind === 'gains' ? 'text-emerald-700' : 'text-siproc-red-dark' }}">{{ $heading }}</span>
                                            <span class="mt-0.5 block gap-x-4 text-slate-600 sm:columns-2">
                                                @foreach ($option[$kind] as $permission)
                                                    <span class="block break-inside-avoid pb-0.5">{{ $permission }}</span>
                                                @endforeach
                                            </span>
                                        @endif
                                    @endforeach
                                </span>
                            </label>
                        @endforeach
                        <x-input-error :messages="$errors->get('newRole')" />
                    </fieldset>
                </div>

                <div class="flex shrink-0 justify-end gap-2 border-t border-siproc-line px-4 py-3 sm:px-6 dark:border-gray-800">
                    <button type="button" wire:click="cancelEdit" class="btn btn-outline">Cancelar</button>
                    <button type="submit" class="btn btn-primary" x-bind:disabled="! role || role === current">
                        <x-spinner wire:loading wire:target="saveRole" />
                        Guardar rol
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>

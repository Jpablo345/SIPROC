<div>
    <p class="page-eyebrow">Administración</p>
    <h2 class="page-title">Auditoría</h2>
    <p class="mt-1 max-w-2xl text-sm text-slate-600">
        Quién cambió qué y cuándo. La base de datos guarda estos movimientos sola y desde aquí no se pueden editar ni borrar.
    </p>

    <div class="mt-6 card">
        {{-- Una pestaña por tabla de auditoría --}}
        <div class="-mx-6 -mt-6 overflow-x-auto border-b border-siproc-line px-6 dark:border-gray-800" role="group" aria-label="Tabla de auditoría">
            <div class="flex min-w-max gap-6">
                @foreach ($this->sources as $key => $source)
                    <button type="button" wire:click="showTable('{{ $key }}')" wire:key="table-{{ $key }}"
                        aria-pressed="{{ $this->currentTable === $key ? 'true' : 'false' }}"
                        @class([
                            'border-b-2 pb-3 pt-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-siproc-red',
                            'border-siproc-red text-siproc-ink dark:text-white' => $this->currentTable === $key,
                            'border-transparent text-slate-500 hover:text-siproc-ink dark:text-gray-400 dark:hover:text-white' => $this->currentTable !== $key,
                        ])>{{ $source->label() }}</button>
                @endforeach
            </div>
        </div>

        {{-- Filtros --}}
        <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
            <div class="sm:col-span-2">
                <label for="audit-search" class="mb-1 block text-xs font-semibold text-slate-600">Registro</label>
                <x-text-input id="audit-search" wire:model.live.debounce.300ms="search" type="search" class="w-full text-sm"
                    :placeholder="$this->sources[$this->currentTable]->searchPlaceholder()" />
            </div>
            <div>
                <label for="audit-actor" class="mb-1 block text-xs font-semibold text-slate-600">Quién</label>
                <select id="audit-actor" wire:model.live="actor" class="field w-full cursor-pointer text-sm">
                    <option value="">Cualquiera</option>
                    @foreach ($this->actors as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                    <option value="{{ \App\Queries\Auditoria\AuditLogQuery::SIN_USUARIO }}">Sin usuario</option>
                </select>
            </div>
            <div>
                <label for="audit-action" class="mb-1 block text-xs font-semibold text-slate-600">Acción</label>
                <select id="audit-action" wire:model.live="action" class="field w-full cursor-pointer text-sm">
                    <option value="">Todas</option>
                    @foreach ($this::ACCIONES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="audit-from" class="mb-1 block text-xs font-semibold text-slate-600">Desde</label>
                <x-text-input id="audit-from" wire:model.live="from" type="date" class="w-full text-sm" />
            </div>
            <div>
                <label for="audit-to" class="mb-1 block text-xs font-semibold text-slate-600">Hasta</label>
                <x-text-input id="audit-to" wire:model.live="to" type="date" class="w-full text-sm" />
            </div>
        </div>

        @php $total = $this->entries->total(); @endphp
        <div class="mt-5 flex min-h-8 items-center justify-between gap-3">
            <p class="text-sm text-slate-600" aria-live="polite">{{ number_format($total, 0, ',', '.') }} {{ $total === 1 ? 'movimiento' : 'movimientos' }}</p>
            @if ($this->hasFilters())
                <button type="button" wire:click="clearFilters" class="btn btn-sm btn-outline">
                    <x-icon name="x-mark" class="h-3.5 w-3.5" /> Limpiar filtros
                </button>
            @endif
        </div>

        {{-- Sin ancho para cuatro columnas (menos de xl), cada movimiento se apila para no esconder los cambios --}}
        <div class="mt-3 table-wrap" wire:loading.delay.class="opacity-50">
            <table class="min-w-full text-sm max-xl:block">
                <thead class="table-head max-xl:sr-only">
                    <tr>
                        <th scope="col" class="px-4 py-3">Hora</th>
                        <th scope="col" class="px-4 py-3">Quién</th>
                        <th scope="col" class="px-4 py-3">Qué hizo</th>
                        <th scope="col" class="px-4 py-3">Cambios</th>
                    </tr>
                </thead>

                {{-- Un bloque por día, del más reciente al más antiguo --}}
                @forelse ($this->entries->groupBy(fn ($entry) => $entry->date?->toDateString() ?? '') as $day => $dayEntries)
                    <tbody wire:key="day-{{ $this->currentTable }}-{{ $day }}"
                        class="divide-y divide-siproc-line border-t border-siproc-line bg-white first-of-type:border-t-0 dark:divide-gray-800 dark:border-gray-800 max-xl:block">
                        <tr class="max-xl:block">
                            <th scope="rowgroup" colspan="4" class="px-4 pb-2 pt-5 text-left max-xl:block font-display text-base font-bold text-siproc-ink dark:text-white">
                                {{ $day ? \Illuminate\Support\Str::ucfirst($dayEntries->first()->date->translatedFormat('l j \d\e F \d\e Y')) : 'Sin fecha' }}
                            </th>
                        </tr>
                        @foreach ($dayEntries as $entry)
                            <tr wire:key="entry-{{ $this->currentTable }}-{{ $entry->id }}" class="align-top max-xl:grid max-xl:grid-cols-[auto_1fr] max-xl:gap-x-3 max-xl:gap-y-2 max-xl:p-4">
                                <td class="whitespace-nowrap tabular-nums max-xl:pt-0.5 xl:px-4 xl:py-3 text-slate-600" title="Movimiento n.º {{ $entry->id }}">{{ $entry->date?->format('H:i') }}</td>
                                <td class="xl:min-w-[10rem] xl:px-4 xl:py-3">
                                    @if ($entry->actor)
                                        <div class="flex items-start gap-2">
                                            <x-avatar :name="$entry->actor" size="xs" />
                                            <span class="pt-0.5 text-slate-700">{{ $entry->actor }}</span>
                                        </div>
                                    @else
                                        <span class="text-slate-500" title="Se hizo sin sesión iniciada: un registro nuevo, la consola o un proceso del servidor">Sin usuario</span>
                                    @endif
                                </td>
                                <td class="min-w-0 max-xl:col-span-2 xl:min-w-[12rem] xl:max-w-sm xl:px-4 xl:py-3">
                                    <span @class([
                                        'text-emerald-700' => $entry->action === 'I',
                                        'text-slate-600' => $entry->action === 'U',
                                        'text-siproc-red-dark' => $entry->action === 'D',
                                    ])>{{ $this::ACCIONES[$entry->action] ?? $entry->action }}</span>
                                    @if ($entry->url)
                                        <a href="{{ $entry->url }}" wire:navigate class="block break-words font-semibold text-siproc-ink underline decoration-gray-300 underline-offset-4 hover:text-siproc-red-dark dark:text-white dark:decoration-gray-600 dark:hover:text-red-300">{{ $entry->subject }}</a>
                                    @else
                                        <span class="block break-words font-semibold text-siproc-ink dark:text-white">{{ $entry->subject }}</span>
                                    @endif
                                    @if ($entry->detail)
                                        <span class="mt-0.5 block break-words text-xs text-slate-500">{{ $entry->detail }}</span>
                                    @endif
                                </td>
                                <td class="min-w-0 max-xl:col-span-2 xl:min-w-[22rem] xl:px-4 xl:py-3"><x-audit-changes :entry="$entry" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody>
                        <tr>
                            <td colspan="4">
                                @if ($this->hasFilters())
                                    <x-empty-state icon="clock" title="Ningún movimiento coincide" message="Amplía las fechas o quita algún filtro.">
                                        <button type="button" wire:click="clearFilters" class="btn btn-outline">Limpiar filtros</button>
                                    </x-empty-state>
                                @else
                                    <x-empty-state icon="clock" title="Todavía no hay movimientos" message="Aparecerán aquí cuando alguien cambie o elimine un registro de esta tabla." />
                                @endif
                            </td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>

        <div class="mt-4">{{ $this->entries->links() }}</div>
    </div>
</div>

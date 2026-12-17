<div>
    {{-- Encabezado: qué es la página y la acción principal --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h1 class="page-title">Panel general</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-gray-400">Producción de los grupos de investigación de la Facultad de Ingenierías.</p>
        </div>

        <a href="{{ route('publicaciones.index') }}" wire:navigate class="btn btn-primary shrink-0 self-start">
            <x-icon name="plus" class="h-4 w-4" /> Registrar publicación
        </a>
    </div>

    {{-- Filtros, con el texto de a qué datos aplican --}}
    <div class="mt-5 flex flex-wrap items-center gap-x-3 gap-y-2" role="group" aria-label="Filtros del panel">
        <label for="filtro-anio" class="sr-only">Año</label>
        <select id="filtro-anio" wire:model.live="year" class="field py-2 text-sm">
            <option value="">Todos los años</option>
            @foreach ($anios as $anio)
                <option value="{{ $anio }}">{{ $anio }}</option>
            @endforeach
        </select>
        <label for="filtro-grupo" class="sr-only">Grupo</label>
        <select id="filtro-grupo" wire:model.live="group" class="field max-w-[18rem] py-2 text-sm">
            <option value="">Todos los grupos</option>
            @foreach ($grupos as $grupo)
                <option value="{{ $grupo->cod_minciencias }}">{{ $grupo->group_name }}</option>
            @endforeach
        </select>
        <p class="text-sm text-slate-600 dark:text-gray-400" aria-live="polite">
            @if ($alcance)
                Mostrando <b class="font-semibold text-siproc-ink dark:text-white">{{ $alcance }}</b>
                <button type="button" wire:click="limpiarFiltros" class="ml-1 font-semibold text-siproc-red-dark underline-offset-4 hover:underline dark:text-red-300">Quitar filtros</button>
            @else
                Mostrando toda la producción registrada
            @endif
        </p>
    </div>

    <div class="mt-6 space-y-6" wire:loading.class="pointer-events-none opacity-60" wire:target="year,group,limpiarFiltros">

        {{-- Resumen en una sola franja: cuatro cifras sin íconos decorativos --}}
        <section class="card p-0" aria-label="Resumen">
            <dl class="grid grid-cols-2 divide-siproc-line lg:grid-cols-4 lg:divide-x dark:divide-gray-800">
                @foreach ($indicadores as $i => $indicador)
                    <div @class([
                        'px-5 py-4 sm:px-6',
                        'border-b border-siproc-line dark:border-gray-800 lg:border-b-0' => $i < 2,
                        'border-r border-siproc-line dark:border-gray-800 lg:border-r-0' => $i % 2 === 0,
                    ])>
                        <dt class="flex items-center gap-2 text-sm font-semibold text-slate-600 dark:text-gray-400">
                            <x-icon :name="$indicador['icono']" class="h-4 w-4" /> {{ $indicador['titulo'] }}
                        </dt>
                        <dd class="mt-1 font-display text-3xl font-bold tabular-nums text-siproc-ink dark:text-white">{{ number_format($indicador['valor'], 0, ',', '.') }}</dd>
                        @if ($indicador['pie'])
                            <dd class="mt-0.5 text-sm text-slate-600 dark:text-gray-400">
                                @isset($indicador['pie']['delta'])
                                    @php $delta = $indicador['pie']['delta']; @endphp
                                    <span class="font-semibold text-siproc-ink dark:text-white">
                                        {{ $delta === 0 ? 'Igual' : ($delta > 0 ? abs($delta).' más' : abs($delta).' menos') }}
                                    </span>
                                @endisset
                                @isset($indicador['pie']['valor'])
                                    <span class="font-semibold text-siproc-ink dark:text-white">{{ $indicador['pie']['valor'] }}</span>
                                @endisset
                                {{ $indicador['pie']['texto'] }}
                            </dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        </section>

        {{-- Pendientes antes de reportar --}}
        <section class="card" aria-labelledby="titulo-pendientes">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="titulo-pendientes" class="section-title">Pendientes antes de reportar</h2>
                <p class="text-sm text-slate-600 dark:text-gray-400">Datos que faltan en lo registrado{{ $alcance ? ' para '.$alcance : '' }}.</p>
            </div>

            @if ($pendientes->isEmpty())
                <div class="mt-4 flex items-center gap-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">
                    <x-icon name="check-circle" class="h-5 w-5" />
                    No falta nada en lo registrado{{ $alcance ? ' para '.$alcance : '' }}.
                </div>
            @else
                <ul class="mt-4 divide-y divide-siproc-line dark:divide-gray-800">
                    @foreach ($pendientes as $p)
                        <li wire:key="pendiente-{{ $p['clave'] }}" x-data="{ abierto: false }" class="py-3 first:pt-0 last:pb-0">
                            <div class="grid grid-cols-[2.5rem_1fr] items-start gap-x-4 gap-y-2 sm:grid-cols-[2.5rem_1fr_auto]">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-siproc-rose text-siproc-red-dark dark:bg-red-500/15 dark:text-red-300">
                                    <x-icon :name="$p['icono']" class="h-5 w-5" />
                                </span>
                                <div class="min-w-0">
                                    <p class="text-siproc-ink dark:text-white">
                                        <span class="font-display text-xl font-bold tabular-nums text-siproc-red-dark dark:text-red-300">{{ $p['total'] }}</span>
                                        <span class="font-semibold">{{ $p['titulo'] }}</span>
                                    </p>
                                    <p class="text-sm text-slate-600 dark:text-gray-400">
                                        {{ $p['detalle'] }}
                                        @if ($p['responsables']->isNotEmpty())
                                            Registró:
                                            {{ $p['responsables']->map(fn ($r) => $r['nombre'].' ('.$r['total'].')')->implode(', ') }}.
                                        @endif
                                    </p>
                                </div>
                                <button type="button" @click="abierto = ! abierto" :aria-expanded="abierto"
                                    aria-controls="ejemplos-{{ $p['clave'] }}"
                                    class="btn btn-outline btn-sm col-start-2 justify-self-start sm:col-start-auto sm:justify-self-end">
                                    <span x-text="abierto ? 'Ocultar' : 'Ver'">Ver</span>
                                    <x-icon name="chevron-down" class="h-4 w-4 transition-transform" x-bind:class="abierto && 'rotate-180'" />
                                </button>
                            </div>
                            <ul id="ejemplos-{{ $p['clave'] }}" x-show="abierto" x-collapse x-cloak class="mt-2 space-y-1 pl-14 text-sm">
                                @foreach ($p['ejemplos'] as $ejemplo)
                                    <li>
                                        <a href="{{ $ejemplo['url'] }}" wire:navigate class="text-siproc-red-dark underline-offset-4 hover:underline dark:text-red-300">{{ \Illuminate\Support\Str::limit($ejemplo['texto'], 90) }}</a>
                                    </li>
                                @endforeach
                                @if ($p['total'] > $p['ejemplos']->count())
                                    <li class="text-slate-600 dark:text-gray-400">y {{ $p['total'] - $p['ejemplos']->count() }} más.</li>
                                @endif
                            </ul>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Tablero por grupo --}}
        <section class="card p-0" aria-labelledby="titulo-grupos">
            <div class="flex flex-wrap items-baseline justify-between gap-2 px-5 pt-5 sm:px-6">
                <h2 id="titulo-grupos" class="section-title">Grupos de investigación</h2>
                <p class="text-sm text-slate-600 dark:text-gray-400">{{ $year !== '' ? 'Producción de '.$year : 'Toda la producción registrada' }}</p>
            </div>

            @if ($tablaGrupos->isEmpty())
                <x-empty-state icon="user-group" message="Todavía no hay grupos de investigación registrados." />
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-y border-siproc-line text-xs font-semibold uppercase tracking-wide text-slate-600 dark:border-gray-800 dark:text-gray-400">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 sm:px-6">Grupo</th>
                                <th scope="col" class="hidden px-3 py-2.5 sm:table-cell">Categoría</th>
                                <th scope="col" class="px-2 py-2.5 text-right sm:px-3">Productos</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right md:table-cell">Artículos</th>
                                <th scope="col" class="hidden px-3 py-2.5 lg:table-cell">Cuartiles</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right md:table-cell">Libros</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right sm:table-cell">Investigadores</th>
                                <th scope="col" class="px-4 py-2.5 text-right sm:px-6"><span class="hidden sm:inline">Por completar</span><span class="sm:hidden">Pendientes</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-siproc-line dark:divide-gray-800">
                            @foreach ($tablaGrupos as $g)
                                <tr wire:key="grupo-{{ $g['codigo'] }}" @class(['bg-siproc-rose/60 dark:bg-red-500/10' => $g['seleccionado']])>
                                    <th scope="row" class="px-4 py-3 font-normal sm:px-6">
                                        <a href="{{ route('estructura.grupos.show', $g['codigo']) }}" wire:navigate class="font-semibold text-siproc-ink underline-offset-4 hover:text-siproc-red-dark hover:underline dark:text-white dark:hover:text-red-300">{{ $g['nombre'] }}</a>
                                        <span class="block text-xs text-slate-600 dark:text-gray-400">
                                            {{ $g['codigo'] }}
                                            @if ($g['categoria'])
                                                <span class="ml-1 inline-flex rounded px-1.5 font-semibold sm:hidden {{ $g['categoria_clase'] }}">{{ $g['categoria'] }}</span>
                                            @endif
                                        </span>
                                    </th>
                                    <td class="hidden px-3 py-3 sm:table-cell">
                                        @if ($g['categoria'])
                                            <span class="inline-flex min-w-9 justify-center rounded-md px-2 py-0.5 font-semibold tabular-nums {{ $g['categoria_clase'] }}">{{ $g['categoria'] }}</span>
                                        @else
                                            <span class="text-slate-600 dark:text-gray-400">Sin categoría</span>
                                        @endif
                                    </td>
                                    <td class="px-2 py-3 text-right font-semibold tabular-nums sm:px-3">{{ $g['productos'] }}</td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums md:table-cell">
                                        {{ $g['articulos'] }}
                                        @if ($g['q12'] > 0)
                                            <span class="block text-xs text-slate-600 dark:text-gray-400">{{ $g['q12'] }} en Q1–Q2</span>
                                        @endif
                                    </td>
                                    <td class="hidden px-3 py-3 lg:table-cell">
                                        @if ($g['cuartiles']->isNotEmpty())
                                            <div class="flex h-2.5 w-32 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" role="img"
                                                aria-label="Artículos por cuartil: {{ $g['cuartiles']->map(fn ($c) => $c['categoria'].' '.$c['total'])->implode(', ') }}"
                                                title="{{ $g['cuartiles']->map(fn ($c) => $c['categoria'].': '.$c['total'])->implode(' · ') }}">
                                                @foreach ($g['cuartiles'] as $c)
                                                    <div class="{{ $c['clase'] }}" style="width: {{ $c['porcentaje'] }}%"></div>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-slate-600 dark:text-gray-400">Sin artículos</span>
                                        @endif
                                    </td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums md:table-cell">{{ $g['libros'] }}</td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums sm:table-cell">{{ $g['investigadores'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums sm:px-6">
                                        @if ($g['por_completar'] > 0)
                                            <span class="font-semibold text-siproc-red-dark dark:text-red-300">{{ $g['por_completar'] }}</span>
                                        @else
                                            <span class="text-slate-600 dark:text-gray-400">0</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-5 py-3 text-xs text-slate-600 sm:px-6 dark:text-gray-400">
                    Un producto con autores de varios grupos cuenta en cada uno.
                    "Por completar" cuenta los artículos del grupo sin DOI o en una revista sin categoría.
                </p>
            @endif
        </section>

        {{-- Producción por año y cuartiles --}}
        <section class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <div class="card xl:col-span-2">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="section-title">Producción por año</h2>
                    <p class="text-sm text-slate-600 dark:text-gray-400">Según el año de publicación{{ $year !== '' ? '; en rojo vivo, '.$year : '' }}</p>
                </div>
                <div class="relative mt-4">
                    @if ($graficaAnios)
                        <x-chart :config="$graficaAnios" label="Gráfica de barras con los productos por año de publicación" />
                        <table class="sr-only">
                            <caption>Productos por año de publicación</caption>
                            <tr><th scope="col">Año</th><th scope="col">Productos</th></tr>
                            @foreach ($graficaAnios['labels'] as $k => $etiqueta)
                                <tr><td>{{ $etiqueta }}</td><td>{{ $graficaAnios['datasets'][0]['data'][$k] }}</td></tr>
                            @endforeach
                        </table>
                    @else
                        <x-empty-state icon="chart-bar" class="h-64"
                            :message="$alcance ? 'No hay productos con año para '.$alcance.'.' : 'Todavía no hay productos con año de publicación.'">
                            @if ($alcance)
                                <button type="button" wire:click="limpiarFiltros" class="btn btn-outline btn-sm">Quitar filtros</button>
                            @endif
                        </x-empty-state>
                    @endif
                </div>
            </div>

            <div class="card">
                <h2 class="section-title">Artículos por cuartil</h2>
                @if ($cuartiles['total'] > 0)
                    <p class="mt-1 text-sm text-slate-600 dark:text-gray-400">{{ $cuartiles['total'] }} {{ $cuartiles['total'] === 1 ? 'artículo' : 'artículos' }}, según la categoría de la revista.</p>
                    <div class="mt-4 flex h-4 overflow-hidden rounded-full" role="img"
                        aria-label="Distribución de artículos por cuartil: {{ $cuartiles['items']->map(fn ($c) => $c['categoria'].' '.$c['total'])->implode(', ') }}">
                        @foreach ($cuartiles['items'] as $c)
                            <div class="{{ $c['clase'] }}" style="width: {{ $c['porcentaje'] }}%"></div>
                        @endforeach
                    </div>
                    <ul class="mt-3 space-y-1.5 text-sm">
                        @foreach ($cuartiles['items'] as $c)
                            <li class="flex items-center gap-2 text-slate-700 dark:text-gray-300">
                                <span class="h-3 w-3 rounded-sm {{ $c['clase'] }}"></span>
                                <span class="flex-1">{{ $c['categoria'] }}</span>
                                <b class="tabular-nums">{{ $c['total'] }}</b>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-empty-state icon="newspaper" class="py-6"
                        :message="$alcance ? 'No hay artículos para '.$alcance.'.' : 'Todavía no hay artículos registrados.'" />
                @endif
            </div>
        </section>

        {{-- Producción por tipología, con los tipos que suman en cada una --}}
        <section class="card" aria-labelledby="titulo-tipologias">
            <h2 id="titulo-tipologias" class="section-title">Producción por tipología</h2>
            @if ($tipologias->sum('total') > 0)
                <p class="mt-1 text-sm text-slate-600 dark:text-gray-400">Según la tipología de Minciencias de cada tipo de publicación.</p>
                <ul class="mt-4 space-y-4 text-sm">
                    @foreach ($tipologias as $t)
                        <li>
                            <div class="flex items-baseline justify-between gap-3 text-slate-700 dark:text-gray-300">
                                <span>{{ $t['nombre'] }}</span>
                                <b class="tabular-nums">{{ $t['total'] }}</b>
                            </div>
                            <div class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" aria-hidden="true">
                                <div class="h-full rounded-full bg-siproc-red-dark dark:bg-red-400" style="width: {{ $t['ancho'] }}%"></div>
                            </div>
                            @if ($t['tipos'] !== '')
                                <p class="mt-1 text-xs text-slate-500 dark:text-gray-400">{{ $t['tipos'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty-state icon="chart-bar" class="py-6"
                    :message="$alcance ? 'No hay productos para '.$alcance.'.' : 'Todavía no hay productos registrados.'" />
            @endif
        </section>

        {{-- Registros de este mes, por persona --}}
        <section class="card p-0" aria-labelledby="titulo-registros">
            <div class="flex flex-wrap items-baseline justify-between gap-2 px-5 pt-5 sm:px-6">
                <h2 id="titulo-registros" class="section-title">Registros de este mes</h2>
                <p class="text-sm text-slate-600 dark:text-gray-400">Quién registró qué desde el 1 de {{ now()->translatedFormat('F') }}. No usa los filtros.</p>
            </div>
            @if ($registrosDelMes->isEmpty())
                <x-empty-state icon="clock" message="Nadie ha registrado nada este mes." />
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-y border-siproc-line text-xs font-semibold uppercase tracking-wide text-slate-600 dark:border-gray-800 dark:text-gray-400">
                            <tr>
                                <th scope="col" class="px-5 py-2.5 sm:px-6">Persona</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Productos</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right sm:table-cell">Investigadores</th>
                                <th scope="col" class="hidden px-3 py-2.5 text-right sm:table-cell">Eventos</th>
                                <th scope="col" class="hidden px-5 py-2.5 text-right sm:table-cell sm:px-6">Último registro</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-siproc-line dark:divide-gray-800">
                            @foreach ($registrosDelMes as $r)
                                <tr>
                                    <th scope="row" class="px-5 py-3 font-normal sm:px-6">
                                        <span class="flex items-center gap-3">
                                            <x-avatar :name="$r['nombre']" size="sm" />
                                            <span>
                                                <span class="block font-semibold text-siproc-ink dark:text-white">{{ $r['nombre'] }}</span>
                                                <span class="block text-xs text-slate-600 sm:hidden dark:text-gray-400">{{ $r['investigadores'] }} investigadores · {{ $r['eventos'] }} eventos</span>
                                            </span>
                                        </span>
                                    </th>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ $r['productos'] }}</td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums sm:table-cell">{{ $r['investigadores'] }}</td>
                                    <td class="hidden px-3 py-3 text-right tabular-nums sm:table-cell">{{ $r['eventos'] }}</td>
                                    <td class="hidden px-5 py-3 text-right text-slate-600 sm:table-cell sm:px-6 dark:text-gray-400">{{ $r['ultimo']?->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</div>

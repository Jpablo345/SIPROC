<?php

namespace App\Livewire;

use App\Models\Event;
use App\Models\Publication;
use App\Models\ResearchGroup;
use App\Models\Researcher;
use App\Models\User;
use App\Queries\Produccion\ProductionIndicators;
use App\Support\DashboardCache;
use App\Support\Quartile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Panel general, pensado para la coordinadora de producción académica:
 * primero lo que falta antes de reportar, luego cómo va cada grupo y al final la producción por año.
 * Los filtros de año y grupo quedan en la URL (?anio=2025&grupo=COL...) para poder compartir la vista.
 * Los conteos salen de ProductionIndicators; aquí se les pone texto, orden y color.
 * "Registros de este mes" no usa los filtros y la vista lo dice.
 */
class Dashboard extends Component
{
    // Colores del manual UFPSO: rojos institucionales y colores de facultad (páginas 15 y 16).
    public const ROJO = '#D21116';
    public const ROJO_OSCURO = '#801418';
    // En modo oscuro los rojos se aclaran para no perderse sobre el fondo casi negro.
    public const ROJO_EN_OSCURO = '#F26B6F';
    public const ROJO_OSCURO_EN_OSCURO = '#C24A4F';
    public const SERIE = ['#165082', '#44B86C', '#62538A', '#F69144', '#A51F22', '#0B74BB'];
    public const GRIS = '#D1D5DB';

    /** Ejemplos que se muestran al abrir un pendiente. */
    private const EJEMPLOS = 6;

    #[Url(as: 'anio', except: '')]
    public string $year = '';

    #[Url(as: 'grupo', except: '')]
    public string $group = '';

    /** Producción por tipo (incluye tipos sin publicaciones). */
    public array $productionByType = [];

    public function mount(): void
    {
        $this->validarFiltros();
    }

    public function updatedGroup(): void
    {
        $this->validarFiltros();
    }

    public function updatedYear(): void
    {
        $this->validarFiltros();
    }

    public function limpiarFiltros(): void
    {
        $this->reset('year', 'group');
    }

    public function render()
    {
        $grupos = ResearchGroup::orderBy('group_name')->get(['cod_minciencias', 'group_name', 'group_classification']);

        // Los datos son iguales para todos los usuarios: solo dependen de los filtros.
        $datos = DashboardCache::remember($this->year, $this->group, fn () => [
            'produccionPorTipo' => $this->produccion()->byType()->all(),
            'indicadores' => $this->indicadores(),
            'pendientes' => $this->pendientes(),
            'tablaGrupos' => $this->tablaGrupos($grupos),
            'graficaAnios' => $this->graficaAnios(),
            'cuartiles' => $this->cuartiles(),
            'tipologias' => $this->tipologias(),
            'registrosDelMes' => $this->registrosDelMes(),
            'anios' => $this->aniosDisponibles(),
        ]);

        $this->productionByType = $datos['produccionPorTipo'];

        return view('livewire.dashboard', [
            ...$datos,
            'alcance' => $this->alcance($grupos),
            'grupos' => $grupos,
        ])->layout('layouts.app');
    }

    /** Un año o un grupo que no existen (por ejemplo, en un enlace viejo) se descartan en lugar de dejar el panel en cero. */
    private function validarFiltros(): void
    {
        if ($this->year !== '' && ! preg_match('/^\d{4}$/', $this->year)) {
            $this->year = '';
        }

        if ($this->group !== '' && ! ResearchGroup::whereKey($this->group)->exists()) {
            $this->group = '';
        }
    }

    // ─── Consultas base ──────────────────────────────────────────────────────

    /** Conteos con los filtros activos. */
    private function produccion(): ProductionIndicators
    {
        return new ProductionIndicators($this->anio(), $this->group ?: null);
    }

    private function anio(): ?int
    {
        return $this->year !== '' ? (int) $this->year : null;
    }

    private function aniosDisponibles(): Collection
    {
        return Publication::query()
            ->whereNotNull('publication_year')
            ->distinct()
            ->orderByDesc('publication_year')
            ->pluck('publication_year');
    }

    /** Texto que dice a qué datos aplica lo que se ve, por ejemplo "2025 · Ingeniería de Software". */
    private function alcance(Collection $grupos): ?string
    {
        $partes = array_filter([
            $this->anio() ? (string) $this->anio() : null,
            $this->group !== '' ? $grupos->firstWhere('cod_minciencias', $this->group)?->group_name : null,
        ]);

        return $partes ? implode(' · ', $partes) : null;
    }

    // ─── Resumen ─────────────────────────────────────────────────────────────

    private function indicadores(): array
    {
        $anio = $this->anio();

        // Con un año elegido se compara con el anterior, pero solo si ese año tiene datos.
        $comparar = function (int $valor, int $anterior) use ($anio): ?array {
            return $anterior > 0 ? ['delta' => $valor - $anterior, 'texto' => 'frente a '.($anio - 1)] : null;
        };

        $produccion = $this->produccion();
        $anioAnterior = $produccion->previousYear();

        $publicaciones = $produccion->publications()->count();
        $eventos = $produccion->events()->count();

        return [
            [
                'titulo' => 'Productos',
                'icono' => 'document-text',
                'valor' => $publicaciones,
                'pie' => $anioAnterior ? $comparar($publicaciones, $anioAnterior->publications()->count()) : null,
            ],
            [
                'titulo' => 'Artículos',
                'icono' => 'newspaper',
                'valor' => $produccion->articles()->count(),
                'pie' => [
                    'valor' => $produccion->topArticles()->count(),
                    'texto' => 'en revistas Q1 y Q2',
                ],
            ],
            [
                'titulo' => 'Investigadores',
                'icono' => 'users',
                'valor' => $produccion->researchers()->count(),
                'pie' => ['texto' => $anio ? "con productos en $anio" : 'registrados'],
            ],
            [
                'titulo' => 'Eventos',
                'icono' => 'megaphone',
                'valor' => $eventos,
                'pie' => $anioAnterior ? $comparar($eventos, $anioAnterior->events()->count()) : null,
            ],
        ];
    }

    // ─── Pendientes antes de reportar ────────────────────────────────────────

    /**
     * Lo que falta en lo registrado, con quién lo registró y algunos ejemplos enlazados.
     * Solo se devuelven los pendientes que aplican a los filtros elegidos.
     */
    private function pendientes(): Collection
    {
        $produccion = $this->produccion();

        $lista = collect([
            [
                'clave' => 'sin_autores',
                'icono' => 'users',
                'titulo' => 'Productos sin autores',
                'detalle' => 'No se pueden atribuir a ningún grupo.',
                'consulta' => $this->group === '' ? $produccion->publications()->doesntHave('researchers') : null,
            ],
            [
                'clave' => 'sin_doi',
                'icono' => 'tag',
                'titulo' => 'Artículos sin DOI',
                'detalle' => 'Minciencias pide el DOI como soporte del artículo.',
                'consulta' => $produccion->articlesWithoutDoi(),
            ],
            [
                'clave' => 'revista_sin_categoria',
                'icono' => 'newspaper',
                'titulo' => 'Artículos en revistas sin categoría',
                'detalle' => 'Sin cuartil no entran en el conteo de Q1 a Q4.',
                'consulta' => $produccion->articlesWithoutQuartile(),
            ],
            [
                'clave' => 'sin_anio',
                'icono' => 'calendar',
                'titulo' => 'Productos sin año de publicación',
                'detalle' => 'Quedan fuera de cualquier filtro por año.',
                'consulta' => $this->anio() ? null : $produccion->publications()->whereNull('publication_year'),
            ],
            [
                'clave' => 'sin_enlace',
                'icono' => 'external',
                'titulo' => 'Productos sin enlace',
                'detalle' => 'No tienen URL para consultar el producto.',
                'consulta' => $produccion->publications()->where(fn (Builder $q) => $q->whereNull('url')->orWhere('url', '')),
            ],
            [
                'clave' => 'investigadores_sin_grupo',
                'icono' => 'user-group',
                'titulo' => 'Investigadores sin grupo',
                'detalle' => 'Su producción no suma a ningún grupo.',
                'consulta' => $this->group === '' && ! $this->anio() ? Researcher::query()->whereNull('cod_minciencias') : null,
            ],
        ]);

        return $lista
            ->filter(fn (array $p) => $p['consulta'] !== null)
            ->map(function (array $p) {
                $consulta = $p['consulta'];
                $total = (clone $consulta)->count();
                if ($total === 0) {
                    return null;
                }

                $esInvestigador = $consulta->getModel() instanceof Researcher;

                return [
                    'clave' => $p['clave'],
                    'icono' => $p['icono'],
                    'titulo' => $p['titulo'],
                    'detalle' => $p['detalle'],
                    'total' => $total,
                    'responsables' => $this->responsables(clone $consulta),
                    'ejemplos' => (clone $consulta)
                        ->latest($consulta->getModel()->getTable().'.created_at')
                        ->limit(self::EJEMPLOS)
                        ->get()
                        // Rutas sin dominio: el resultado queda en caché y sirve para cualquier dirección del sitio.
                        ->map(fn ($m) => $esInvestigador
                            ? ['texto' => $m->full_name, 'url' => route('investigadores.show', $m->researcher_id, false)]
                            : ['texto' => $m->title, 'url' => route('publicaciones.show', $m->publication_id, false)]),
                ];
            })
            ->filter()
            ->values();
    }

    /** Quién registró los elementos de una consulta, de mayor a menor. */
    private function responsables(Builder $consulta): Collection
    {
        $tabla = $consulta->getModel()->getTable();
        $porUsuario = $consulta
            ->toBase()
            ->reorder()
            ->selectRaw("$tabla.created_by as usuario, count(*) as total")
            ->groupBy("$tabla.created_by")
            ->orderByDesc('total')
            ->limit(3)
            ->pluck('total', 'usuario');

        $nombres = User::whereIn('id', $porUsuario->keys()->filter())->pluck('name', 'id');

        return $porUsuario->map(fn ($total, $usuario) => [
            'nombre' => $nombres[$usuario] ?? 'Sin registro de usuario',
            'total' => (int) $total,
        ])->values();
    }

    // ─── Tablero por grupo ───────────────────────────────────────────────────

    /** Una fila por grupo con su categoría, su producción y sus artículos por cuartil, con los filtros de año. */
    private function tablaGrupos(Collection $grupos): Collection
    {
        $produccion = $this->produccion()->byGroup();

        return $grupos
            ->map(function (ResearchGroup $g) use ($produccion) {
                $p = $produccion[$g->cod_minciencias] ?? null;
                $cuartiles = $p['quartiles'] ?? collect();

                return [
                    'codigo' => $g->cod_minciencias,
                    'nombre' => $g->group_name,
                    'categoria' => $this->categoriaCorta($g->group_classification),
                    'categoria_clase' => $this->claseCategoria($this->categoriaCorta($g->group_classification)),
                    'productos' => $p['products'] ?? 0,
                    'articulos' => $p['articles'] ?? 0,
                    'libros' => $p['books'] ?? 0,
                    'q12' => $cuartiles->only(Quartile::TOP)->sum(),
                    'cuartiles' => $this->barraCuartiles($cuartiles),
                    'investigadores' => $p['researchers'] ?? 0,
                    'por_completar' => $p['incomplete'] ?? 0,
                    'seleccionado' => $g->cod_minciencias === $this->group,
                ];
            })
            ->sortBy([['productos', 'desc'], ['nombre', 'asc']])
            ->values();
    }

    /** Color de la categoría del grupo: A1 en rojo vivo, A en rojo oscuro, B en rosado y C en gris (manual UFPSO). */
    private function claseCategoria(?string $categoria): string
    {
        return match (strtoupper((string) $categoria)) {
            'A1' => 'bg-siproc-red text-white dark:bg-red-500 dark:text-white',
            'A' => 'bg-siproc-red-deep text-white dark:bg-red-900 dark:text-red-100',
            'B' => 'bg-siproc-rose text-siproc-red-dark dark:bg-red-500/20 dark:text-red-200',
            'C' => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200',
            default => 'border border-siproc-line text-gray-700 dark:border-gray-700 dark:text-gray-300',
        };
    }

    /** "Categoría A1" se muestra como "A1"; un grupo sin categoría queda en null. */
    private function categoriaCorta(?string $clasificacion): ?string
    {
        $texto = trim(preg_replace('/^categor[ií]a\s*/iu', '', (string) $clasificacion));

        return $texto !== '' ? $texto : null;
    }

    // ─── Producción por año y por cuartil ────────────────────────────────────

    private function graficaAnios(): ?array
    {
        $porAnio = $this->produccion()->byYear()->take(-10);

        if ($porAnio->isEmpty()) {
            return null;
        }

        // Los años sin productos van en cero para que el eje no salte (2017, 2019…).
        $anios = range((int) $porAnio->keys()->min(), (int) $porAnio->keys()->max());
        $valores = collect($anios)->map(fn ($a) => (int) ($porAnio[$a] ?? 0));

        // El año elegido (o el más reciente) va en el rojo institucional; los demás en rojo oscuro.
        $resaltado = $this->anio() ?? max($anios);
        $color = fn (string $normal, string $resalte) => collect($anios)->map(fn ($a) => $a === $resaltado ? $resalte : $normal)->values();

        return [
            'type' => 'bar',
            'labels' => collect($anios)->map(fn ($a) => (string) $a)->values(),
            'datasets' => [[
                'label' => 'Productos',
                'data' => $valores->values(),
                'backgroundColor' => $color(self::ROJO_OSCURO, self::ROJO),
                'backgroundColorDark' => $color(self::ROJO_OSCURO_EN_OSCURO, self::ROJO_EN_OSCURO),
            ]],
        ];
    }

    /** Productos por tipología, con el ancho de su barra respecto a la más larga. */
    private function tipologias(): Collection
    {
        $tipologias = $this->produccion()->byTypology();
        $mayor = $tipologias->max('count');

        return $tipologias->map(fn (array $t) => [
            'nombre' => $t['name'],
            'total' => $t['count'],
            'ancho' => $mayor ? round($t['count'] * 100 / $mayor, 1) : 0,
            'tipos' => collect($t['types'])->map(fn (int $total, string $tipo) => "$tipo: $total")->implode(' · '),
        ]);
    }

    /** Artículos por cuartil de la revista (Q1 a Q4 y sin categoría). */
    private function cuartiles(): array
    {
        $conteo = $this->produccion()->byQuartile();

        return ['total' => $conteo->sum(), 'items' => $this->barraCuartiles($conteo)];
    }

    /** Conteos por cuartil con el ancho y el color de su tramo en la barra. */
    private function barraCuartiles(Collection $conteo): Collection
    {
        $total = $conteo->sum();

        return $conteo
            ->map(fn (int $cantidad, string $cuartil) => [
                'categoria' => $cuartil,
                'total' => $cantidad,
                'porcentaje' => round($cantidad * 100 / $total, 1),
                'clase' => Quartile::barClass($cuartil),
            ])
            ->values();
    }

    // ─── Registros de este mes ───────────────────────────────────────────────

    /** Cuánto registró cada persona en el mes (productos, investigadores y eventos), sin filtros. */
    private function registrosDelMes(): Collection
    {
        $inicio = now()->startOfMonth();
        $contar = fn (string $modelo) => $modelo::query()
            ->where('created_at', '>=', $inicio)
            ->groupBy('created_by')
            ->selectRaw('created_by, count(*) as total, max(created_at) as ultimo')
            ->get()
            ->keyBy('created_by');

        $productos = $contar(Publication::class);
        $investigadores = $contar(Researcher::class);
        $eventos = $contar(Event::class);

        $usuarios = $productos->keys()->concat($investigadores->keys())->concat($eventos->keys())->unique();
        $nombres = User::whereIn('id', $usuarios->filter())->pluck('name', 'id');

        return $usuarios
            ->map(function ($id) use ($productos, $investigadores, $eventos, $nombres) {
                $ultimo = collect([$productos[$id]->ultimo ?? null, $investigadores[$id]->ultimo ?? null, $eventos[$id]->ultimo ?? null])
                    ->filter()->max();

                return [
                    'nombre' => $nombres[$id] ?? 'Sin registro de usuario',
                    'productos' => (int) ($productos[$id]->total ?? 0),
                    'investigadores' => (int) ($investigadores[$id]->total ?? 0),
                    'eventos' => (int) ($eventos[$id]->total ?? 0),
                    'ultimo' => $ultimo ? \Illuminate\Support\Carbon::parse($ultimo) : null,
                ];
            })
            ->sortByDesc(fn ($r) => $r['productos'] + $r['investigadores'] + $r['eventos'])
            ->values();
    }
}

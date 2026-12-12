<?php

namespace App\Queries\Auditoria;

use App\Models\AudiUser;
use App\Models\User;
use App\Support\Audit\AuditSource;
use App\Support\Audit\PublicationSource;
use App\Support\Audit\ResearcherSource;
use App\Support\Audit\TypeFieldSource;
use App\Support\Audit\UserSource;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Lectura de las tablas audi_*: filtros, página y nombre de quien hizo cada cambio.
 */
class AuditLogQuery
{
    /** Valor del filtro "Quién" para los cambios hechos sin sesión iniciada. */
    public const SIN_USUARIO = 'ninguno';

    private const SOURCES = [
        'publicaciones' => PublicationSource::class,
        'investigadores' => ResearcherSource::class,
        'campos' => TypeFieldSource::class,
        'usuarios' => UserSource::class,
    ];

    /** @return array<string, AuditSource> */
    public function sources(): array
    {
        return array_map(fn (string $class) => new $class, self::SOURCES);
    }

    public static function exists(string $table): bool
    {
        return isset(self::SOURCES[$table]);
    }

    /**
     * @param  array{search?: string, action?: string, actor?: string, from?: ?string, to?: ?string}  $filters
     */
    public function paginate(string $table, array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $source = $this->sources()[$table];
        $term = trim($filters['search'] ?? '');
        $actor = $filters['actor'] ?? '';

        $page = $source->query()
            ->when($term !== '', fn (Builder $query) => $source->search($query, $term))
            ->when($filters['action'] ?? '', fn (Builder $query, string $action) => $query->where('accion', $action))
            ->when($actor === self::SIN_USUARIO, fn (Builder $query) => $query->whereNull('app_user_id'))
            ->when(ctype_digit($actor), fn (Builder $query) => $query->where('app_user_id', (int) $actor))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('fecha_registro', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('fecha_registro', '<=', $date))
            ->orderByDesc('consecutivo')
            ->paginate($perPage);

        $rows = collect($page->items());
        $names = $this->names($rows->pluck('app_user_id'));

        return $page->setCollection(
            $source->entries($rows, fn (?int $id) => $id === null ? null : $names[$id])
        );
    }

    /**
     * Personas que aparecen en la tabla, para el filtro "Quién".
     *
     * @return Collection<int, string> id => nombre
     */
    public function actors(string $table): Collection
    {
        return $this->names(
            $this->sources()[$table]->query()->whereNotNull('app_user_id')->distinct()->pluck('app_user_id')
        )->sort();
    }

    /** Nombre de cada cuenta; si se eliminó, el último que guardó la auditoría. */
    private function names(Collection $ids): Collection
    {
        $ids = $ids->filter()->unique();
        $names = User::whereIn('id', $ids)->pluck('name', 'id');
        $missing = $ids->diff($names->keys());

        $deleted = $missing->isEmpty() ? collect() : AudiUser::whereIn('user_id', $missing)
            ->where('accion', 'D')
            ->get(['user_id', 'datos_antes'])
            ->mapWithKeys(fn (AudiUser $row) => [$row->user_id => ($row->datos_antes['name'] ?? 'Cuenta').' (cuenta eliminada)']);

        return $ids->mapWithKeys(fn (int $id) => [$id => $names[$id] ?? $deleted[$id] ?? "Cuenta eliminada n.º {$id}"]);
    }
}

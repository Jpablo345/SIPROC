<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * audi_publication y audi_researcher solo guardan los valores anteriores. El valor nuevo
 * es el que tenía el registro en su siguiente movimiento o, si no hubo más, el actual.
 */
trait ComparesWithNextRow
{
    /**
     * @param  Collection<int, Model>  $rows
     * @param  Collection<int, Model>  $current  registros que aún existen, por id
     * @return Collection<int, ?Model> consecutivo => fila o registro con los valores nuevos
     */
    protected function nextVersions(Collection $rows, string $recordKey, Collection $current): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $history = $this->query()
            ->whereIn($recordKey, $rows->pluck($recordKey)->unique())
            ->where('consecutivo', '>', $rows->min('consecutivo'))
            ->orderBy('consecutivo')
            ->get()
            ->groupBy($recordKey);

        return $rows->mapWithKeys(fn (Model $row) => [
            $row->consecutivo => $history->get($row->{$recordKey})?->first(fn (Model $next) => $next->consecutivo > $row->consecutivo)
                ?? $current->get($row->{$recordKey}),
        ]);
    }
}

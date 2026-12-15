<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Cuartiles de revista (Q1 a Q4, los de SJR y JCR): cuáles existen, cómo se leen y de qué color van.
 * Cualquier otro valor guardado cuenta como "Sin categoría".
 *
 * Los colores son tonos del azul de la Facultad de Ingeniería del manual UFPSO: más intenso cuanto
 * mejor es el cuartil.
 */
class Quartile
{
    public const ALL = ['Q1', 'Q2', 'Q3', 'Q4'];

    /** Los que se destacan en los indicadores. */
    public const TOP = ['Q1', 'Q2'];

    public const NONE = 'Sin categoría';

    private const INSIGNIA = [
        'Q1' => 'bg-fac-ing text-white',
        'Q2' => 'bg-fac-ing-500 text-white',
        'Q3' => 'bg-fac-ing-300 text-fac-ing',
        'Q4' => 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
    ];

    private const BARRA = [
        'Q1' => 'bg-fac-ing',
        'Q2' => 'bg-fac-ing-500',
        'Q3' => 'bg-fac-ing-300',
        'Q4' => 'bg-gray-400',
    ];

    /** El cuartil escrito como en ALL, o null si no es uno de ellos. */
    public static function normalize(?string $category): ?string
    {
        $category = strtoupper(trim((string) $category));

        return in_array($category, self::ALL, true) ? $category : null;
    }

    /** Lo mismo que normalize(), en SQL: devuelve el cuartil o NONE. Necesita la tabla journal en la consulta. */
    public static function sql(): string
    {
        $all = "'".implode("', '", self::ALL)."'";

        return "case when upper(trim(journal.category)) in ({$all}) then upper(trim(journal.category)) else '".self::NONE."' end";
    }

    /**
     * Conteos por cuartil en orden (Q1 a Q4 y al final "Sin categoría"), sin los que están en cero.
     *
     * @param  iterable<string, int>  $counts
     * @return Collection<string, int>
     */
    public static function sort(iterable $counts): Collection
    {
        $counts = collect($counts);

        return collect([...self::ALL, self::NONE])
            ->mapWithKeys(fn (string $quartile) => [$quartile => (int) ($counts[$quartile] ?? 0)])
            ->filter();
    }

    public static function badgeClass(?string $category): ?string
    {
        return self::INSIGNIA[self::normalize($category)] ?? null;
    }

    public static function barClass(?string $category): string
    {
        // "Sin categoría" va rayada para no confundirse con Q4 (gris liso). Ver .cuartil-sin en app.css.
        return self::BARRA[self::normalize($category)] ?? 'cuartil-sin';
    }
}

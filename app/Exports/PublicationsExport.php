<?php

namespace App\Exports;

use App\Exports\Sheets\ArticulosSheet;
use App\Exports\Sheets\LibrosSheet;
use App\Exports\Sheets\TipoPublicacionSheet;
use App\Support\PublicationsByType;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Una hoja por tipo de publicación: artículos, libros y cada tipo creado por los usuarios.
 * Los tipos sin publicaciones no generan hoja.
 */
class PublicationsExport implements WithMultipleSheets
{
    /** Límite de Excel para el nombre de una hoja. */
    private const TITLE_MAX = 31;

    public function __construct(private Collection $publications) {}

    public function sheets(): array
    {
        $groups = PublicationsByType::from($this->publications);
        $sheets = [];

        // Un libro de Excel necesita al menos una hoja: sin resultados queda la de artículos con su cabecera.
        if ($groups->articles->isNotEmpty() || $this->publications->isEmpty()) {
            $sheets[] = new ArticulosSheet($groups->articles);
        }

        if ($groups->books->isNotEmpty()) {
            $sheets[] = new LibrosSheet($groups->books);
        }

        $titles = array_map(fn ($sheet) => Str::lower($sheet->title()), $sheets);

        foreach ($groups->types as $group) {
            $title = $this->uniqueTitle($group['name'], $titles);
            $titles[] = Str::lower($title);
            $sheets[] = new TipoPublicacionSheet($group['publications'], $group['type'], $title);
        }

        return $sheets;
    }

    /**
     * Nombre de hoja válido: Excel no admite * : / \ ? [ ], apóstrofos en los extremos,
     * más de 31 caracteres ni dos hojas con el mismo nombre.
     *
     * @param  array<int, string>  $taken  Nombres ya usados, en minúsculas.
     */
    private function uniqueTitle(string $name, array $taken): string
    {
        $clean = trim(Str::squish(str_replace(['*', ':', '/', '\\', '?', '[', ']'], ' ', $name)), "' ") ?: 'Tipo';
        $title = trim(mb_substr($clean, 0, self::TITLE_MAX), "' ");

        for ($n = 2; in_array(Str::lower($title), $taken, true); $n++) {
            $suffix = " ($n)";
            $title = rtrim(mb_substr($clean, 0, self::TITLE_MAX - mb_strlen($suffix))).$suffix;
        }

        return $title;
    }
}

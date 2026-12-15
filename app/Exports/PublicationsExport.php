<?php

namespace App\Exports;

use App\Exports\Report\PublicationReport;
use App\Exports\Report\ReportSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel del reporte de publicaciones: una hoja por sección. */
class PublicationsExport implements WithMultipleSheets
{
    /** Límite de Excel para el nombre de una hoja. */
    private const TITLE_MAX = 31;

    public function __construct(private Collection $publications) {}

    public function sheets(): array
    {
        // Un libro de Excel necesita al menos una hoja: sin resultados queda la de artículos con su cabecera.
        $sections = PublicationReport::from($this->publications)->sections
            ->whenEmpty(fn () => collect([ReportSection::articles(collect())]));
        $titles = [];

        return $sections->map(function (ReportSection $section) use (&$titles) {
            $title = $this->uniqueTitle($section->title, $titles);
            $titles[] = Str::lower($title);

            return new PublicationSheet($section, $title);
        })->all();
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

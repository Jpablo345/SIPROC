<?php

namespace App\Exports;

use App\Exports\Report\ReportColumn;
use App\Exports\Report\ReportSection;
use App\Models\Publication;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Hoja del Excel para una sección del reporte, con un autor por fila. Los datos de la publicación se combinan sobre
 * las filas de sus autores, y el grupo y la institución sobre los autores seguidos que los comparten.
 *
 * Extiende StringValueBinder para que todo texto se escriba como texto: un ISBN sin guiones no
 * pasa a notación científica y un título que empieza por "=" no se ejecuta como fórmula.
 */
class PublicationSheet extends StringValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    private const EMPTY = '—';

    private const LINE_HEIGHT = 13;

    private const MIN_ROW_HEIGHT = 22;

    private const MAX_ROW_HEIGHT = 409;

    /** @var array<string, string> rangos combinados, como los espera PhpSpreadsheet */
    private array $merges = [];

    /** @var array<int, float> fila => alto */
    private array $heights = [];

    private int $lastRow = 1;

    /** @param  string  $title  Nombre de la hoja. */
    public function __construct(private ReportSection $section, private string $title)
    {
        $this->setNumericConversion(false);
    }

    public function title(): string
    {
        return $this->title;
    }

    public function headings(): array
    {
        return array_map(fn (ReportColumn $column) => $column->heading, $this->columns());
    }

    public function columnWidths(): array
    {
        $widths = [];

        foreach ($this->columns() as $index => $column) {
            $widths[Coordinate::stringFromColumnIndex($index + 1)] = $column->width;
        }

        return $widths;
    }

    public function array(): array
    {
        $rows = [];

        foreach ($this->section->publications as $index => $publication) {
            array_push($rows, ...$this->rowsFor($publication, $index + 1));
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): void
    {
        $lastCol = Coordinate::stringFromColumnIndex(count($this->columns()));
        $all = "A1:{$lastCol}{$this->lastRow}";

        $sheet->getStyle($all)->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 10],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]],
        ]);
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE6E6E6']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        if ($this->lastRow > 1) {
            $link = Coordinate::stringFromColumnIndex(array_search('ENLACE', $this->headings(), true) + 1);
            $sheet->getStyle("B2:B{$this->lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("{$link}2:{$link}{$this->lastRow}")->applyFromArray([
                'font' => ['color' => ['argb' => 'FF0563C1'], 'underline' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
            ]);
        }

        foreach ($this->heights as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        // Las celdas tapadas conservan su valor: así el filtro muestra a todos los autores
        // de una publicación y no solo al primero. mergeCells() las vaciaría.
        $sheet->setMergeCells($this->merges);
        $sheet->setAutoFilter($all);
        $sheet->freezePane('A2');
    }

    /** @return list<ReportColumn> Las de autores y la numeración se llenan en rowsFor(). */
    private function columns(): array
    {
        $empty = fn () => null;

        return [
            new ReportColumn('N°', $empty, 6),
            ...$this->section->before,
            new ReportColumn(mb_strtoupper($this->section->people), $empty, 40),
            new ReportColumn('GRUPO DE INVESTIGACIÓN', $empty, 28),
            new ReportColumn('FILIACIÓN INSTITUCIONAL', $empty, 28),
            ...$this->section->after,
        ];
    }

    /** Filas de una publicación: una por autor, o una sola si no tiene autores. */
    private function rowsFor(Publication $publication, int $number): array
    {
        $first = $this->lastRow + 1;
        $columns = $this->columns();
        $authorColumn = count($this->section->before) + 1;
        $shared = array_map(fn (ReportColumn $column) => $column->value($publication) ?? self::EMPTY, $columns);
        $shared[0] = $number;

        $authors = $this->section->authors($publication)
            ->whenEmpty(fn ($none) => $none->push(['name' => null, 'group' => null, 'affiliation' => null, 'role' => null]))
            ->all();

        $rows = array_map(fn (array $author) => array_replace($shared, [
            $authorColumn => ($author['name'] ?? self::EMPTY).($author['role'] ? " ({$author['role']})" : ''),
            $authorColumn + 1 => $author['group'] ?? self::EMPTY,
            $authorColumn + 2 => $author['affiliation'] ?? self::EMPTY,
        ]), $authors);

        $total = count($rows);
        $this->lastRow += $total;
        $heights = array_fill($first, $total, self::MIN_ROW_HEIGHT);

        foreach ($columns as $index => $column) {
            $runs = match ($index) {
                $authorColumn => array_fill(0, $total, 1),
                $authorColumn + 1, $authorColumn + 2 => $this->runs(array_column($rows, $index)),
                default => [$total],
            };
            $row = $first;

            foreach ($runs as $length) {
                $this->merge($index, $row, $length);
                $height = $this->textHeight((string) $rows[$row - $first][$index], $column->width) / $length;

                for ($i = $row; $i < $row + $length; $i++) {
                    $heights[$i] = max($heights[$i], $height);
                }
                $row += $length;
            }
        }

        $this->heights += array_map(fn ($height) => min(self::MAX_ROW_HEIGHT, round($height, 1)), $heights);

        return $rows;
    }

    /**
     * Cuántas veces seguidas se repite cada valor: [UFPSO, UFPSO, UPTC] => [2, 1].
     *
     * @return list<int>
     */
    private function runs(array $values): array
    {
        $runs = [];

        foreach ($values as $i => $value) {
            if ($i > 0 && $value === $values[$i - 1] && $value !== self::EMPTY) {
                $runs[array_key_last($runs)]++;
            } else {
                $runs[] = 1;
            }
        }

        return $runs;
    }

    private function merge(int $columnIndex, int $row, int $length): void
    {
        if ($length > 1) {
            $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
            $range = "{$column}{$row}:{$column}".($row + $length - 1);
            $this->merges[$range] = $range;
        }
    }

    /** Alto aproximado del texto: Excel no ajusta solo las filas con celdas combinadas. */
    private function textHeight(string $text, int $width): float
    {
        $lines = array_sum(array_map(fn (string $line) => max(1, ceil(mb_strlen($line) * 1.15 / $width)), explode("\n", $text)));

        return $lines * self::LINE_HEIGHT + 6;
    }
}

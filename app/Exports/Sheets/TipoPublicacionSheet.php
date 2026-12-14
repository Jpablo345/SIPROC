<?php

namespace App\Exports\Sheets;

use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\PublicationTypeField;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Publicaciones de un tipo creado por los usuarios (Tesis, Patente...), con una columna por cada campo del tipo.
 */
class TipoPublicacionSheet implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle
{
    private const BASE_HEADINGS = ['N°', 'TÍTULO', 'TIPO', 'AÑO', 'ÁMBITO', 'AUTORES', 'GRUPO DE INVESTIGACIÓN', 'PAÍS', 'ENLACE'];

    /** @var Collection<int, PublicationTypeField> */
    private Collection $fields;

    private int $rowNumber = 0;

    /**
     * @param  Collection<int, Publication>  $publications  Todas del mismo tipo.
     * @param  PublicationType|null  $type  Con sus campos cargados.
     */
    public function __construct(private Collection $publications, ?PublicationType $type, private string $title)
    {
        // Un campo desactivado solo tiene columna si alguna publicación conserva su valor.
        $this->fields = collect($type?->fields)
            ->filter(fn (PublicationTypeField $field) => $field->active
                || $publications->contains(fn ($p) => $field->display($p->extra_attributes[$field->key] ?? null) !== null))
            ->values();
    }

    public function title(): string
    {
        return $this->title;
    }

    public function collection()
    {
        return $this->publications;
    }

    public function headings(): array
    {
        return [...self::BASE_HEADINGS, ...$this->fields->map(fn ($field) => mb_strtoupper($field->label))];
    }

    public function map($publication): array
    {
        $this->rowNumber++;

        $authors = $publication->researchers
            ->sortBy(fn ($r) => $r->pivot->author_order ?? 999)
            ->pluck('full_name')
            ->filter()
            ->implode(' - ');

        $groups = $publication->researchers->pluck('researchGroup.group_name')->filter()->unique()->implode(', ');

        $values = $publication->extra_attributes ?? [];

        return [
            $this->rowNumber,
            $publication->title,
            $publication->type?->type_name ?? '—',
            $publication->publication_year ?? '—',
            $publication->scope ?? '—',
            $authors ?: '—',
            $groups ?: '—',
            $publication->country_publication ?? '—',
            $publication->url ?? '—',
            ...$this->fields->map(fn ($field) => $field->display($values[$field->key] ?? null) ?? '—'),
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $columns = count($this->headings());
        $lastCol = Coordinate::stringFromColumnIndex($columns);
        $totalRows = $this->publications->count() + 1;

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'name' => 'Arial', 'size' => 10],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE6E6E6']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        foreach (range(1, $columns) as $index) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth(match ($index) {
                1 => 6,
                2 => 45,
                6, 7 => 30,
                default => 22,
            });
        }

        if ($totalRows > 1) {
            $sheet->getStyle("A2:{$lastCol}{$totalRows}")->applyFromArray([
                'font' => ['name' => 'Arial', 'size' => 10],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
        }

        $sheet->getStyle("A1:{$lastCol}{$totalRows}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]],
        ]);
    }
}

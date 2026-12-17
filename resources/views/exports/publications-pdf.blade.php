<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Reporte de Publicaciones</title>
    <style>
        body {
            font-family: 'Helvetica', sans-serif;
            font-size: 10px;
            color: #111827;
            margin: 15px;
            line-height: 1.4;
        }

        .header {
            color: #D21116;
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 5px;
            border-bottom: 2px solid #D21116;
            padding-bottom: 8px;
        }

        .subtitle {
            font-size: 9px;
            color: #666;
            margin-bottom: 15px;
        }

        .section-title {
            font-size: 14px;
            font-weight: bold;
            color: #D21116;
            margin-top: 20px;
            margin-bottom: 10px;
            padding-left: 5px;
            border-left: 4px solid #D21116;
        }

        .section-stats {
            font-size: 8px;
            color: #666;
            margin-bottom: 8px;
            font-style: italic;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
            font-size: 8px;
        }

        th {
            background-color: #F3F4F6;
            color: #374151;
            font-weight: bold;
            border: 1px solid #E5E7EB;
            padding: 6px 4px;
            text-align: left;
            font-size: 7px;
            text-transform: uppercase;
        }

        td {
            border: 1px solid #E5E7EB;
            padding: 5px 4px;
            vertical-align: top;
            /* Un DOI o un ISSN largo pasa a otra línea en lugar de salirse de su columna. */
            word-wrap: break-word;
        }

        td.center {
            text-align: center;
        }

        a {
            color: #0563C1;
        }

        /* El título de una sección y la cabecera de su tabla van en la misma página que la primera fila. */
        .section-title,
        .section-stats,
        thead tr {
            page-break-after: avoid;
        }

        .table-container {
            margin-top: 5px;
            margin-bottom: 20px;
        }

        .extra-info {
            font-size: 7px;
            color: #666;
            margin-top: 3px;
        }

        .footer {
            margin-top: 20px;
            font-size: 7px;
            color: #999;
            text-align: center;
            border-top: 1px solid #E5E7EB;
            padding-top: 8px;
        }
    </style>
</head>

<body>
    <div class="header">
        SIPROC - Producción Científica
    </div>
    <div class="subtitle">
        Reporte generado el {{ now()->format('d/m/Y \a \l\a\s H:i:s') }} |
        Total de publicaciones: {{ $report->total() }}
        @foreach($report->sections as $section)
            | {{ $section->name }}: {{ $section->publications->count() }}
        @endforeach
    </div>

    @php
        // Uno por línea, con viñeta si hay varios. Va con <br> porque cada <div> le cuesta memoria a DomPDF.
        $lines = fn ($items) => $items->map(fn ($item) => ($items->count() > 1 ? '• ' : '').e($item))->implode('<br>') ?: '—';
    @endphp

    {{-- Las columnas y sus valores salen de App\Exports\Report\ReportSection, igual que en el Excel. --}}
    @forelse($report->sections as $section)
        @php
            $total = $section->publications->count();
            $inTable = fn ($column) => $column->pdfWidth !== null;
            $before = array_filter($section->before, $inTable);
            $after = array_filter($section->after, $inTable);
            $widths = $section->pdfWidths;
        @endphp
        <div class="section-title">{{ mb_strtoupper($section->title) }}</div>
        <div class="section-stats">Total: {{ $total }} {{ $section->unit[$total === 1 ? 0 : 1] }}</div>

        <div class="table-container">
            {{-- Tablas de 40 filas: DomPDF guarda en memoria el mapa completo de cada tabla. --}}
            @foreach($section->publications->chunk(40) as $chunk)
            <table>
                <thead>
                    <tr>
                        <th style="width: 3%">N°</th>
                        @foreach($before as $column)
                            <th style="width: {{ $column->pdfWidth }}%">{{ $column->heading }}</th>
                        @endforeach
                        <th style="width: {{ $widths['authors'] }}%">{{ $section->people }} (filiación)</th>
                        <th style="width: {{ $widths['groups'] }}%">Grupo de investigación</th>
                        @foreach($after as $column)
                            <th style="width: {{ $column->pdfWidth }}%">{{ $column->heading }}</th>
                        @endforeach
                        @if($widths['details'])
                            <th style="width: {{ $widths['details'] }}%">Detalles</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($chunk as $index => $publication)
                        @php
                            $authors = $section->authors($publication);
                            $details = $publication->extra_details;
                        @endphp
                        <tr>
                            <td class="center">{{ $index + 1 }}</td>
                            @foreach($before as $column)
                                @if($loop->first)
                                    <td>
                                        <strong>{{ $column->value($publication) }}</strong>
                                        @if($publication->url)
                                            <div class="extra-info"><a href="{{ $publication->url }}">{{ Str::limit($publication->url, 35) }}</a></div>
                                        @endif
                                        @if(! $widths['details'])
                                            @foreach($details as $detail)
                                                <div class="extra-info">{{ $detail['label'] }}: {{ $detail['value'] }}</div>
                                            @endforeach
                                        @endif
                                    </td>
                                @else
                                    <td>{{ $column->value($publication) ?? '—' }}</td>
                                @endif
                            @endforeach
                            <td>
                                {!! $lines($authors->map(function ($a) {
                                    $notes = implode(', ', array_filter([$a['role'], $a['affiliation']]));

                                    return ($a['name'] ?? '—').($notes ? " ({$notes})" : '');
                                })) !!}
                            </td>
                            <td>
                                {!! $lines($authors->pluck('group')->filter()->unique()) !!}
                            </td>
                            @foreach($after as $column)
                                <td>{{ $column->value($publication) ?? '—' }}</td>
                            @endforeach
                            @if($widths['details'])
                                <td>
                                    @forelse($details as $detail)
                                        <div><strong>{{ $detail['label'] }}:</strong> {{ $detail['value'] }}</div>
                                    @empty
                                        —
                                    @endforelse
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @endforeach
        </div>
    @empty
        <div style="text-align: center; padding: 40px; color: #999;">
            No hay publicaciones registradas.
        </div>
    @endforelse

    <div class="footer">
        Reporte generado automáticamente por SIPROC - Sistema de Producción Científica<br>
        Universidad Francisco de Paula Santander - Ocaña
    </div>
</body>

</html>

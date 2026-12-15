<?php

namespace App\Exports\Report;

use App\Models\Publication;
use Closure;

/** Un dato de la publicación con su encabezado y el ancho que ocupa en cada formato. */
final readonly class ReportColumn
{
    /**
     * @param  Closure(Publication): mixed  $value
     * @param  int  $width  Ancho en el Excel, en caracteres.
     * @param  int|null  $pdfWidth  Ancho en el PDF, en porcentaje. Null si el PDF lo muestra fuera de la tabla o no lo muestra.
     */
    public function __construct(
        public string $heading,
        private Closure $value,
        public int $width,
        public ?int $pdfWidth = null,
    ) {}

    public function value(Publication $publication): mixed
    {
        return ($this->value)($publication);
    }
}

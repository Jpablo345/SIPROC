<?php

namespace App\Exports\Sheets;

use App\Models\Publication;
use Illuminate\Support\Collection;

/**
 * Publicaciones de un tipo creado por los usuarios (Tesis, Patente...), con una columna por cada campo del tipo.
 */
class TipoPublicacionSheet extends PublicationSheet
{
    /** @param  Collection<int, Publication>  $publications  Todas del mismo tipo. */
    public function __construct(Collection $publications, private string $title)
    {
        parent::__construct($publications);
    }

    public function title(): string
    {
        return $this->title;
    }

    protected function leadingColumns(): array
    {
        return [
            $this->column('TÍTULO', 45, fn (Publication $p) => $p->title),
            $this->column('TIPO', 22, fn (Publication $p) => $p->type?->type_name),
            $this->column('AÑO', 8, fn (Publication $p) => $p->publication_year),
            $this->column('ÁMBITO', 15, fn (Publication $p) => $p->scope),
        ];
    }

    protected function trailingColumns(): array
    {
        return [...parent::trailingColumns(), ...$this->fieldColumns()];
    }
}

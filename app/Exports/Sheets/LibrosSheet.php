<?php

namespace App\Exports\Sheets;

use App\Models\Publication;

class LibrosSheet extends PublicationSheet
{
    public function title(): string
    {
        return 'Libros de Investigación';
    }

    protected function leadingColumns(): array
    {
        return [
            $this->column('TÍTULO', 45, fn (Publication $p) => $p->title),
            $this->column('ISBN', 20, fn (Publication $p) => $p->book->book_isbn),
            ...$this->fieldColumns(),
            $this->column('TIPO DE LIBRO', 20, fn (Publication $p) => $p->book->bookType?->type_name),
            $this->column('EDITORIAL', 22, fn (Publication $p) => $p->book->editorial),
            $this->column('MEDIO DE DIFUSIÓN', 20, fn (Publication $p) => $p->book->means_of_dissemination),
            $this->column('AÑO', 8, fn (Publication $p) => $p->publication_year),
            $this->column('ÁMBITO', 15, fn (Publication $p) => $p->scope),
        ];
    }
}

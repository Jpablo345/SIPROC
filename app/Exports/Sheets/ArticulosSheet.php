<?php

namespace App\Exports\Sheets;

use App\Models\Publication;

class ArticulosSheet extends PublicationSheet
{
    public function title(): string
    {
        return 'Artículos Científicos';
    }

    protected function leadingColumns(): array
    {
        return [
            $this->column('TÍTULO', 45, fn (Publication $p) => $p->title),
            $this->column('REVISTA', 20, fn (Publication $p) => $p->article->journal?->journal_name),
            $this->column('ISSN', 14, fn (Publication $p) => $p->article->journal_issn),
            $this->column('CATEGORÍA REVISTA', 22, fn (Publication $p) => $p->article->journal?->category),
            $this->column('DOI', 25, fn (Publication $p) => $p->article->doi),
            ...$this->fieldColumns(),
            $this->column('AÑO', 8, fn (Publication $p) => $p->publication_year),
            $this->column('ÁMBITO', 15, fn (Publication $p) => $p->scope),
        ];
    }
}

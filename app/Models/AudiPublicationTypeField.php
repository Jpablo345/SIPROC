<?php

namespace App\Models;

use App\Models\Concerns\IsAuditRow;
use Illuminate\Database\Eloquent\Model;

/** Cambios en los campos de los tipos de publicación configurables. */
class AudiPublicationTypeField extends Model
{
    use IsAuditRow;

    protected $table = 'audi_publication_type_field';
    protected $primaryKey = 'consecutivo';
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'datos_antes' => 'array',
            'datos_despues' => 'array',
        ];
    }
}

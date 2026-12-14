<?php

namespace App\Models;

use App\Models\Concerns\IsAuditRow;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Movimientos de una publicación, con su artículo, su libro y sus autores. */
class AudiPublication extends Model
{
    use HasFactory, IsAuditRow;

    protected $table = 'audi_publication';
    protected $primaryKey = 'consecutivo';
    public $timestamps = false;

    protected $fillable = [
        'publication_id',
        'title',
        'publication_year',
        'fecha_registro',
        'usuario',
        'accion',
        'app_user_id',
    ];

    protected function casts(): array
    {
        return [
            'extra_attributes' => 'array',
            'datos_antes' => 'array',
            'datos_despues' => 'array',
        ];
    }
}

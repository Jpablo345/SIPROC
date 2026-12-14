<?php

namespace App\Models;

use App\Models\Concerns\IsAuditRow;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AudiResearcher extends Model
{
    use HasFactory, IsAuditRow;

    protected $table = 'audi_researcher';
    protected $primaryKey = 'consecutivo';
    public $timestamps = false;

    protected $fillable = [
        'researcher_id',
        'name_1',
        'last_name_1',
        'cod_minciencias',
        'fecha_registro',
        'usuario',
        'accion',
        'app_user_id',
    ];

    protected function casts(): array
    {
        return [
            'datos_antes' => 'array',
            'datos_despues' => 'array',
        ];
    }
}

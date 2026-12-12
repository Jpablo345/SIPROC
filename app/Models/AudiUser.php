<?php

namespace App\Models;

use App\Models\Concerns\IsAuditRow;
use Illuminate\Database\Eloquent\Model;

/** Cambios en las cuentas de usuario, incluido su rol. La contraseña no se guarda. */
class AudiUser extends Model
{
    use IsAuditRow;

    protected $table = 'audi_users';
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

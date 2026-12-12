<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fila de una tabla de auditoría (audi_*). Las escriben los triggers de PostgreSQL;
 * la aplicación solo las lee.
 */
trait IsAuditRow
{
    public function initializeIsAuditRow(): void
    {
        $this->mergeCasts(['fecha_registro' => 'datetime']);
    }

    /** Persona que hizo el cambio. Nulo si no había sesión o si su cuenta ya no existe. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'app_user_id');
    }
}

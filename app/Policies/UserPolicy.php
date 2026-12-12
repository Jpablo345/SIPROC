<?php

namespace App\Policies;

use App\Models\User;

/**
 * Cuentas de usuario: solo las administra quien tiene gestionar-usuarios (Administrador).
 * Nadie cambia su propio rol ni se desactiva, así siempre queda al menos un administrador activo.
 * Un registro sin verificar no se administra: recibe su rol al confirmar el correo.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('gestionar-usuarios');
    }

    public function manage(User $actor, User $account): bool
    {
        return $actor->can('gestionar-usuarios')
            && ! $actor->is($account)
            && $account->email_verified_at !== null;
    }
}

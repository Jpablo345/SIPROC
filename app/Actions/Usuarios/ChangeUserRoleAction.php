<?php

namespace App\Actions\Usuarios;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Deja a la cuenta con un único rol.
 */
class ChangeUserRoleAction
{
    public function handle(User $user, Role $role): void
    {
        DB::transaction(function () use ($user, $role): void {
            $current = $user->roles()->get();

            // Se cambia la fila en lugar de borrarla y crearla (lo que hace syncRoles),
            // para que la auditoría guarde un solo movimiento: "Docente → Administrador".
            if ($current->count() === 1) {
                $user->roles()->updateExistingPivot($current->first()->getKey(), ['role_id' => $role->getKey()]);
            } else {
                $user->syncRoles([$role]);
            }
        });

        $user->unsetRelation('roles')->unsetRelation('permissions');
    }
}

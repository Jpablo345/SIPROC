<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\OneTimePasswords\Models\Concerns\HasOneTimePasswords;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable,HasOneTimePasswords,HasRoles, Prunable;

    /**
     * Registros que nunca verificaron el correo con el OTP (se borran tras 24 h).
     * Las cuentas antiguas sin user_type no se tocan.
     */
    public function prunable(): Builder
    {
        return static::whereNull('email_verified_at')
            ->whereNotNull('user_type')
            ->where('created_at', '<', now()->subDay());
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'user_type',
        'code',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Una cuenta desactivada no puede entrar, pero conserva sus registros y su historial.
     */
    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    public function deactivate(): void
    {
        $this->forceFill(['deactivated_at' => now()])->save();
    }

    public function activate(): void
    {
        $this->forceFill(['deactivated_at' => null])->save();
    }

    /**
     * Si es la única cuenta activa con rol Administrador: sin ella nadie podría gestionar usuarios.
     */
    public function isLastActiveAdministrator(): bool
    {
        return $this->hasRole('Administrador')
            && static::role('Administrador')->whereNull('deactivated_at')->whereKeyNot($this->getKey())->doesntExist();
    }
}
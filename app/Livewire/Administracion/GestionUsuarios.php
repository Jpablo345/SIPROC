<?php

namespace App\Livewire\Administracion;

use App\Actions\Usuarios\ChangeUserRoleAction;
use App\Models\User;
use App\Support\PermissionLabels;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

/** Cuentas de SIPROC: buscar, cambiar el rol, desactivar y volver a activar. Solo Administrador. */
class GestionUsuarios extends Component
{
    use WithPagination;

    public const SIN_ROL = 'sin-rol';

    public const ESTADOS = [
        'activa' => 'Activas',
        'desactivada' => 'Desactivadas',
        'sin-verificar' => 'Sin verificar',
    ];

    #[Url(as: 'buscar', except: '')]
    public string $search = '';

    #[Url(as: 'rol', except: '')]
    public string $role = '';

    #[Url(as: 'estado', except: '')]
    public string $status = '';

    #[Locked]
    public ?int $editingId = null;

    public string $newRole = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('viewAny', User::class), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function filterByRole(string $role): void
    {
        $this->role = $role;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'role', 'status');
        $this->resetPage();
    }

    public function editRole(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('manage', $user);

        $this->editingId = $user->id;
        $this->newRole = (string) $user->getRoleNames()->first();
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'newRole');
        $this->resetValidation();
    }

    public function saveRole(ChangeUserRoleAction $changeRole): void
    {
        $user = User::findOrFail($this->editingId);
        $this->authorize('manage', $user);

        $this->validate(
            ['newRole' => ['required', Rule::in($this->roles->pluck('name'))]],
            ['newRole.required' => 'Elige un rol.', 'newRole.in' => 'Ese rol no existe.'],
        );

        if (! $user->hasRole($this->newRole)) {
            $changeRole->handle($user, $this->roles->firstWhere('name', $this->newRole));
            $this->dispatch('notify', type: 'success', message: "{$user->name} ahora tiene el rol {$this->newRole}.");
        }

        $this->cancelEdit();
    }

    public function deactivate(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('manage', $user);

        $user->deactivate();
        $this->dispatch('notify', type: 'success', message: "Cuenta desactivada: {$user->name} ya no puede entrar.");
    }

    public function activate(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('manage', $user);

        $user->activate();
        $this->dispatch('notify', type: 'success', message: "Cuenta activada: {$user->name} ya puede entrar.");
    }

    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $like = '%'.trim($this->search).'%';

        return User::query()
            ->with('roles:id,name')
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner
                    ->where('name', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like)
                    ->orWhere('code', 'ilike', $like)
            ))
            ->when($this->role === self::SIN_ROL, fn (Builder $query) => $this->withoutRole($query))
            ->when(
                $this->role !== '' && $this->role !== self::SIN_ROL,
                fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $this->role))
            )
            ->when($this->status === 'activa', fn (Builder $query) => $query->whereNotNull('email_verified_at')->whereNull('deactivated_at'))
            ->when($this->status === 'desactivada', fn (Builder $query) => $query->whereNotNull('deactivated_at'))
            ->when($this->status === 'sin-verificar', fn (Builder $query) => $query->whereNull('email_verified_at'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15);
    }

    /** Roles con sus permisos, del que menos puede al que más. */
    #[Computed]
    public function roles(): Collection
    {
        return Role::with('permissions:id,name')->where('guard_name', 'web')->get()
            ->sortBy(fn (Role $role) => $role->permissions->count())
            ->values();
    }

    /** Pestañas de rol con su número de cuentas: ['' => [...], 'Docente' => [...], 'sin-rol' => [...]]. */
    #[Computed]
    public function roleTabs(): array
    {
        $counts = Role::withCount('users')->where('guard_name', 'web')->pluck('users_count', 'name');

        return [
            '' => ['label' => 'Todas', 'count' => User::count()],
            ...$this->roles->mapWithKeys(fn (Role $role) => [
                $role->name => ['label' => $role->name, 'count' => $counts[$role->name] ?? 0],
            ]),
            self::SIN_ROL => ['label' => 'Sin rol', 'count' => $this->withoutRole(User::query())->count()],
        ];
    }

    #[Computed]
    public function editingUser(): ?User
    {
        return $this->editingId ? User::with('roles.permissions')->find($this->editingId) : null;
    }

    /**
     * Qué cambia para la persona si pasa de su rol actual a cada uno de los otros.
     *
     * @return array<string, array{current: bool, gains: list<string>, loses: list<string>}>
     */
    #[Computed]
    public function roleOptions(): array
    {
        $current = $this->editingUser?->roles->first();
        $has = $current?->permissions->pluck('name') ?? collect();

        return $this->roles->mapWithKeys(function (Role $role) use ($current, $has) {
            $gets = $role->permissions->pluck('name');

            return [$role->name => [
                'current' => $role->is($current),
                'gains' => PermissionLabels::describe($gets->diff($has)),
                'loses' => PermissionLabels::describe($has->diff($gets)),
            ]];
        })->all();
    }

    public function hasFilters(): bool
    {
        return trim($this->search) !== '' || $this->role !== '' || $this->status !== '';
    }

    /** Cuentas que ya podrían entrar pero no tienen rol. Las no verificadas lo reciben al confirmar el correo. */
    private function withoutRole(Builder $query): Builder
    {
        return $query->whereNotNull('email_verified_at')->doesntHave('roles');
    }

    public function render()
    {
        return view('livewire.administracion.gestion-usuarios')->layout('layouts.app');
    }
}

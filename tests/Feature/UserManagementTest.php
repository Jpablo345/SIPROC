<?php

namespace Tests\Feature;

use App\Livewire\Administracion\GestionUsuarios;
use App\Models\AudiUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->teacher()->withRole('Administrador')->create(['name' => 'Laura Sanjuán']);
    }

    // ─── Acceso ──────────────────────────────────────────────────────────────

    public function test_only_the_administrator_can_open_the_screens_and_sees_the_menu(): void
    {
        foreach (['Estudiante', 'Docente'] as $role) {
            $user = User::factory()->withRole($role)->create();

            $this->actingAs($user)->get('/administracion/usuarios')->assertForbidden();
            $this->actingAs($user)->get('/administracion/auditoria')->assertForbidden();
            $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('Usuarios y roles');
        }

        $this->actingAs($this->admin)->get('/administracion/usuarios')->assertOk()->assertSee('Laura Sanjuán');
        $this->actingAs($this->admin)->get('/administracion/auditoria')->assertOk();
        $this->actingAs($this->admin)->get('/dashboard')->assertSee('Usuarios y roles');
    }

    public function test_the_component_rejects_other_roles_even_without_the_route(): void
    {
        $this->actingAs(User::factory()->withRole('Docente')->create());

        Livewire::test(GestionUsuarios::class)->assertForbidden();
    }

    // ─── Rol ─────────────────────────────────────────────────────────────────

    public function test_changes_the_role_and_leaves_a_single_one(): void
    {
        $user = User::factory()->withRole('Estudiante')->create();

        Livewire::actingAs($this->admin)->test(GestionUsuarios::class)
            ->call('editRole', $user->id)
            ->assertSet('newRole', 'Estudiante')
            ->assertSee('Crear y configurar tipos de publicación')
            ->set('newRole', 'Docente')
            ->call('saveRole')
            ->assertHasNoErrors()
            ->assertSet('editingId', null);

        $this->assertSame(['Docente'], $user->fresh()->getRoleNames()->all());
        $this->assertTrue($user->fresh()->can('gestionar-tipos'));
    }

    public function test_assigns_a_role_to_an_account_without_one(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($this->admin)->test(GestionUsuarios::class)
            ->call('editRole', $user->id)
            ->call('saveRole')
            ->assertHasErrors('newRole')
            ->set('newRole', 'Inventado')
            ->call('saveRole')
            ->assertHasErrors('newRole')
            ->set('newRole', 'Estudiante')
            ->call('saveRole')
            ->assertHasNoErrors();

        $this->assertTrue($user->fresh()->hasRole('Estudiante'));
    }

    public function test_nobody_manages_their_own_account_nor_an_unverified_one(): void
    {
        $pending = User::factory()->unverified()->create();

        $this->assertFalse($this->admin->can('manage', $this->admin));
        $this->assertFalse($this->admin->can('manage', $pending));

        Livewire::actingAs($this->admin)->test(GestionUsuarios::class)
            ->call('deactivate', $this->admin->id)
            ->assertDispatched('permission-denied')
            ->call('editRole', $pending->id)
            ->assertDispatched('permission-denied')
            ->assertSet('editingId', null);

        $this->assertFalse($this->admin->fresh()->isDeactivated());
    }

    // ─── Desactivar y activar ────────────────────────────────────────────────

    public function test_a_deactivated_account_can_not_log_in_until_it_is_activated(): void
    {
        $user = User::factory()->withRole('Estudiante')->create();
        Livewire::actingAs($this->admin)->test(GestionUsuarios::class)->call('deactivate', $user->id);
        auth()->logout();

        $login = fn (string $password) => Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.code', $user->code)
            ->set('form.password', $password)
            ->call('login');

        $login('password')->assertHasErrors('form.acceso')->assertSee('Tu cuenta está desactivada');
        // Sin la contraseña correcta no se revela el estado de la cuenta.
        $login('otra-clave')->assertHasErrors('form.acceso')->assertDontSee('Tu cuenta está desactivada');
        $this->assertGuest();

        Livewire::actingAs($this->admin)->test(GestionUsuarios::class)->call('activate', $user->id);
        auth()->logout();

        $login('password')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_deactivated_account_can_not_enter_with_google(): void
    {
        $user = User::factory()->withRole('Docente')->create();
        $user->deactivate();

        Socialite::shouldReceive('driver->user')->andReturn((new GoogleUser)->map(['email' => $user->email]));

        $this->get(route('google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_an_open_session_ends_when_the_account_is_deactivated(): void
    {
        $user = User::factory()->withRole('Docente')->create();
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->deactivate();

        $this->get('/dashboard')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_last_administrator_can_not_delete_their_account(): void
    {
        $delete = fn () => Volt::actingAs($this->admin->fresh())->test('profile.delete-user-form')
            ->set('password', 'password')
            ->call('deleteUser');

        // Otro administrador desactivado no cuenta.
        $other = User::factory()->withRole('Administrador')->create();
        $other->deactivate();
        $delete()->assertHasErrors('password');
        $this->assertModelExists($this->admin);

        $other->activate();
        $delete()->assertHasNoErrors();
        $this->assertModelMissing($this->admin);
    }

    // ─── Listado ─────────────────────────────────────────────────────────────

    public function test_filters_by_text_role_and_status(): void
    {
        User::factory()->withRole('Estudiante')->create(['name' => 'Ana Torrado', 'code' => '1921234']);
        User::factory()->teacher()->withRole('Docente')->create(['name' => 'Luis Bayona'])->deactivate();
        User::factory()->unverified()->create(['name' => 'Pedro Pendiente']);
        User::factory()->create(['name' => 'Rosa Sin Rol']);

        $component = Livewire::actingAs($this->admin)->test(GestionUsuarios::class);
        $names = fn () => $component->instance()->users()->pluck('name')->sort()->values()->all();

        $component->set('search', '192123');
        $this->assertSame(['Ana Torrado'], $names());

        $component->call('clearFilters')->call('filterByRole', 'Docente');
        $this->assertSame(['Luis Bayona'], $names());

        $component->call('filterByRole', 'sin-rol');
        $this->assertSame(['Rosa Sin Rol'], $names());
        $this->assertSame(1, $component->instance()->roleTabs()['sin-rol']['count']);

        $component->call('clearFilters')->set('status', 'desactivada');
        $this->assertSame(['Luis Bayona'], $names());

        $component->set('status', 'sin-verificar');
        $this->assertSame(['Pedro Pendiente'], $names());

        $component->set('status', 'activa');
        $this->assertSame(['Ana Torrado', 'Laura Sanjuán', 'Rosa Sin Rol'], $names());
    }

    // ─── Auditoría de cuentas ────────────────────────────────────────────────

    public function test_account_changes_are_audited_without_the_password(): void
    {
        $user = User::factory()->withRole('Estudiante')->create();
        AudiUser::query()->delete();

        Livewire::actingAs($this->admin)->test(GestionUsuarios::class)
            ->call('editRole', $user->id)->set('newRole', 'Docente')->call('saveRole')
            ->call('deactivate', $user->id);
        $user->refresh()->update(['password' => 'clave-nueva-123']);
        // Lo que hace "Recordarme" al iniciar sesión no es un cambio de la cuenta.
        $user->forceFill(['remember_token' => 'abc'])->save();

        $rows = AudiUser::where('user_id', $user->id)->orderBy('consecutivo')->get();

        $this->assertCount(3, $rows);
        $this->assertSame(['Estudiante', 'Docente'], [$rows[0]->datos_antes['role'], $rows[0]->datos_despues['role']]);
        $this->assertNull($rows[1]->datos_antes['deactivated_at']);
        $this->assertNotNull($rows[1]->datos_despues['deactivated_at']);
        $this->assertTrue($rows[2]->datos_despues['password_changed']);
        $this->assertStringNotContainsString($user->password, $rows->toJson(JSON_UNESCAPED_SLASHES));
        $this->assertArrayNotHasKey('password', $rows[2]->datos_despues);
        $this->assertArrayNotHasKey('remember_token', $rows[2]->datos_despues);
    }

    // ─── Comando ─────────────────────────────────────────────────────────────

    public function test_the_command_gives_the_role_to_an_existing_account(): void
    {
        $user = User::factory()->withRole('Docente')->create(['email' => 'juan@ufpso.edu.co']);
        $user->deactivate();

        $this->artisan('siproc:crear-admin', ['--existente' => true, '--email' => 'Juan@ufpso.edu.co'])->assertSuccessful();

        $this->assertSame(['Administrador'], $user->fresh()->getRoleNames()->all());
        $this->assertFalse($user->fresh()->isDeactivated());

        $this->artisan('siproc:crear-admin', ['--existente' => true, '--email' => 'nadie@ufpso.edu.co'])
            ->expectsOutputToContain('No hay una cuenta verificada con ese correo.')
            ->assertFailed();
    }
}

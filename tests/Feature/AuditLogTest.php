<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Auditoria;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\PublicationTypeField;
use App\Models\Researcher;
use App\Models\ResearchGroup;
use App\Models\User;
use App\Queries\Auditoria\AuditLogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->withRole('Administrador')->create(['name' => 'Laura Sanjuán']);
        $this->actingAs($this->admin);
    }

    /** Lo que hace SetDatabaseAuditUser en cada petición. */
    private function changingAs(?User $user): void
    {
        DB::select("select set_config('app.user_id', ?, false)", [(string) $user?->id]);
    }

    private function entries(string $table, array $filters = []): array
    {
        return app(AuditLogQuery::class)->paginate($table, $filters)->items();
    }

    public function test_publication_changes_show_the_value_before_and_after_each_one(): void
    {
        $type = PublicationType::factory()->create(['type_name' => 'Software']);
        PublicationTypeField::create(['type_id' => $type->type_id, 'key' => 'licencia', 'label' => 'Licencia', 'field_type' => 'texto']);
        $publication = Publication::factory()->create(['title' => 'Uno', 'publication_year' => 2020, 'type_id' => $type->type_id, 'scope' => 'Nacional']);

        $this->changingAs($this->admin);
        $publication->update(['title' => 'Dos']);
        $publication->update(['title' => 'Tres', 'extra_attributes' => ['licencia' => 'MIT']]);
        $publication->update(['scope' => 'Internacional']);
        $publication->delete();

        [$deleted, $scope, $second, $first] = $this->entries('publicaciones');

        $this->assertSame([['label' => 'Título', 'before' => 'Uno', 'after' => 'Dos']], $first->changes);
        $this->assertSame([
            ['label' => 'Título', 'before' => 'Dos', 'after' => 'Tres'],
            ['label' => 'Licencia', 'before' => null, 'after' => 'MIT'],
        ], $second->changes);
        $this->assertSame([], $scope->changes);
        $this->assertStringContainsString('no guarda', $scope->note);
        $this->assertSame('D', $deleted->action);
        $this->assertSame('Laura Sanjuán', $deleted->actor);
        $this->assertNull($deleted->url);
    }

    public function test_the_last_change_is_compared_with_the_current_record(): void
    {
        $group = ResearchGroup::factory()->create(['group_name' => 'GRUCITE']);
        $researcher = Researcher::factory()->create(['name_1' => 'Yeimi', 'last_name_1' => 'Carrascal', 'cod_minciencias' => null]);
        $researcher->update(['name_1' => 'Yeimy', 'cod_minciencias' => $group->cod_minciencias]);

        [$entry] = $this->entries('investigadores');

        $this->assertSame([
            ['label' => 'Primer nombre', 'before' => 'Yeimi', 'after' => 'Yeimy'],
            ['label' => 'Grupo', 'before' => null, 'after' => 'GRUCITE'],
        ], $entry->changes);
        $this->assertSame(route('investigadores.show', $researcher), $entry->url);
    }

    public function test_type_field_changes_are_translated(): void
    {
        $type = PublicationType::factory()->create(['type_name' => 'Software']);
        $field = PublicationTypeField::create(['type_id' => $type->type_id, 'key' => 'version', 'label' => 'Versión', 'field_type' => 'texto', 'required' => false]);
        $field->update(['field_type' => 'lista', 'required' => true, 'options' => ['1.0', '2.0']]);

        [$updated, $created] = $this->entries('campos');

        $this->assertSame('I', $created->action);
        $this->assertSame('En Software', $updated->detail);
        $this->assertSame([
            ['label' => 'Tipo de dato', 'before' => 'Texto corto', 'after' => 'Lista de opciones'],
            ['label' => 'Obligatorio', 'before' => 'No', 'after' => 'Sí'],
            ['label' => 'Opciones', 'before' => null, 'after' => '1.0, 2.0'],
        ], $updated->changes);
    }

    public function test_user_changes_name_the_role_the_state_and_deleted_authors(): void
    {
        $other = User::factory()->withRole('Docente')->create(['name' => 'Marta Vega']);
        $this->changingAs($other);
        $this->admin->deactivate();
        $this->admin->activate();
        $this->changingAs(null);
        $other->delete();

        $entries = $this->entries('usuarios', ['search' => $this->admin->email, 'action' => 'U', 'actor' => (string) $other->id]);

        $this->assertCount(2, $entries);
        $this->assertSame([['label' => 'Estado', 'before' => 'Desactivada', 'after' => 'Activa']], $entries[0]->changes);
        $this->assertSame('Marta Vega (cuenta eliminada)', $entries[0]->actor);

        $role = collect($this->entries('usuarios', ['search' => 'Marta Vega', 'action' => 'U']))->last();
        $this->assertSame([['label' => 'Rol', 'before' => 'Sin rol', 'after' => 'Docente']], $role->changes);
        $this->assertNull($role->actor);
    }

    public function test_filters_and_tabs(): void
    {
        $publication = Publication::factory()->create(['title' => 'Plataforma de egresados']);
        $this->changingAs($this->admin);
        $publication->update(['title' => 'Plataforma nueva']);
        $this->changingAs(null);
        $publication->update(['title' => 'Plataforma final']);
        DB::table('audi_publication')->where('title', 'Plataforma de egresados')->update(['fecha_registro' => '2025-01-15 08:00:00']);

        $component = Livewire::test(Auditoria::class);
        $count = fn () => $component->instance()->entries()->total();

        $this->assertSame(2, $count());
        $component->assertSee('Plataforma final')->assertSee('Miércoles 15 de enero de 2025');

        $component->set('from', '2025-01-01')->set('to', '2025-01-31');
        $this->assertSame(1, $count());

        $component->call('clearFilters')->set('actor', (string) $this->admin->id);
        $this->assertSame(1, $count());
        $component->set('actor', AuditLogQuery::SIN_USUARIO);
        $this->assertSame(1, $count());
        $component->set('actor', '')->set('search', 'egresados');
        $this->assertSame(1, $count());
        $component->set('action', 'D');
        $this->assertSame(0, $count());
        $component->assertSee('Ningún movimiento coincide');

        $component->call('showTable', 'usuarios')->assertSet('search', '')->assertSee('Laura Sanjuán');
    }

    public function test_invalid_url_values_do_not_break_the_page(): void
    {
        $this->get('/administracion/auditoria?tabla=pg_user&desde=ayer&hasta=2025-99-99&quien=x&accion=Z')->assertOk();

        foreach (['publicaciones', 'investigadores', 'campos', 'usuarios'] as $table) {
            $this->get("/administracion/auditoria?tabla={$table}&buscar=a")->assertOk();
        }
    }
}

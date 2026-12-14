<?php

namespace Tests\Feature;

use App\Actions\Publicaciones\SavePublicationAction;
use App\Livewire\Administracion\Auditoria;
use App\Models\Book;
use App\Models\Institution;
use App\Models\Journal;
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

        [$deleted, $scope, $second, $first, $created] = $this->entries('publicaciones');

        $this->assertSame([['label' => 'Título', 'before' => 'Uno', 'after' => 'Dos']], $first->changes);
        $this->assertSame([
            ['label' => 'Título', 'before' => 'Dos', 'after' => 'Tres'],
            ['label' => 'Licencia', 'before' => null, 'after' => 'MIT'],
        ], $second->changes);
        $this->assertSame([['label' => 'Ámbito', 'before' => 'Nacional', 'after' => 'Internacional']], $scope->changes);
        $this->assertSame('D', $deleted->action);
        $this->assertSame('Laura Sanjuán', $deleted->actor);
        $this->assertNull($deleted->url);
        $this->assertSame('I', $created->action);
    }

    public function test_saving_an_article_leaves_one_movement_with_journal_doi_and_authors(): void
    {
        $type = PublicationType::create(['type_name' => 'Articulo']);
        $journal = Journal::factory()->create(['journal_name' => 'Revista Ingenio']);
        [$ana, $luis] = [$this->researcher('Ana', 'Díaz'), $this->researcher('Luis', 'Peña')];
        $save = fn (?int $id, string $doi, Researcher ...$authors) => app(SavePublicationAction::class)->execute(
            publicationData: ['title' => 'Redes', 'type_id' => $type->type_id],
            articleData: ['journal_issn' => $journal->journal_issn, 'doi' => $doi],
            bookData: [],
            selectedAuthors: array_map(fn (Researcher $r) => ['researcher_id' => $r->researcher_id], $authors),
            publicationId: $id,
            isArticle: true,
            isBook: false,
        );

        $save(null, '10.1/a', $ana, $luis);
        $id = Publication::sole()->publication_id;
        $save($id, '10.1/a', $ana, $luis); // sin cambios: no deja movimiento
        $save($id, '10.1/b', $luis);
        Publication::sole()->delete();

        $entries = $this->entries('publicaciones');
        $this->assertSame(['D', 'U', 'I'], array_column($entries, 'action'));
        [$deleted, $updated, $created] = $entries;

        $this->assertSame([
            ['label' => 'Título', 'before' => null, 'after' => 'Redes'],
            ['label' => 'Tipo', 'before' => null, 'after' => 'Articulo'],
            ['label' => 'Revista', 'before' => null, 'after' => "Revista Ingenio ({$journal->journal_issn})"],
            ['label' => 'DOI', 'before' => null, 'after' => '10.1/a'],
            ['label' => 'Autores', 'before' => null, 'after' => 'Ana Díaz, Luis Peña'],
        ], $created->changes);
        $this->assertSame([
            ['label' => 'DOI', 'before' => '10.1/a', 'after' => '10.1/b'],
            ['label' => 'Autores', 'before' => 'Ana Díaz, Luis Peña', 'after' => 'Luis Peña'],
        ], $updated->changes);
        $this->assertSame('Articulo', $updated->detail);
        $this->assertContains(['label' => 'Autores', 'before' => 'Luis Peña', 'after' => null], $deleted->changes);
        $this->assertContains(['label' => 'DOI', 'before' => '10.1/b', 'after' => null], $deleted->changes);

        $this->assertCount(2, $this->entries('publicaciones', ['search' => 'ana díaz']));
        $this->assertCount(2, $this->entries('publicaciones', ['search' => '10.1/a']));
    }

    public function test_removing_a_researcher_is_recorded_in_their_publications(): void
    {
        [$ana, $luis] = [$this->researcher('Ana', 'Díaz'), $this->researcher('Luis', 'Peña')];
        $publication = Publication::factory()->create();
        $publication->researchers()->attach([$ana->researcher_id => ['author_order' => 1], $luis->researcher_id => ['author_order' => 2]]);

        $ana->delete();

        $this->assertSame(
            [['label' => 'Autores', 'before' => 'Ana Díaz, Luis Peña', 'after' => 'Luis Peña']],
            $this->entries('publicaciones')[0]->changes,
        );
    }

    public function test_book_changes_outside_the_form_are_recorded_too(): void
    {
        $book = Book::factory()->create(['editorial' => 'Ecoe']);
        Book::where('publication_id', $book->publication_id)->update(['editorial' => 'Alfaomega']);

        $this->assertSame([['label' => 'Editorial', 'before' => 'Ecoe', 'after' => 'Alfaomega']], $this->entries('publicaciones')[0]->changes);
    }

    public function test_own_institution_of_a_researcher_is_audited_even_if_it_is_deleted(): void
    {
        $ana = $this->researcher('Ana', 'Díaz');
        $uptc = Institution::factory()->create(['institution_name' => 'UPTC']);
        $ana->update(['institution_id' => $uptc->institution_id]);
        $uptc->delete();

        [$removed, $added] = $this->entries('investigadores');

        $this->assertSame([['label' => 'Institución propia', 'before' => null, 'after' => 'UPTC']], $added->changes);
        $this->assertSame("Institución eliminada n.º {$uptc->institution_id}", $removed->changes[0]['before']);
        $this->assertNull($removed->changes[0]['after']);
    }

    private function researcher(string $name, string $lastName): Researcher
    {
        return Researcher::factory()->create(['name_1' => $name, 'name_2' => null, 'last_name_1' => $lastName, 'last_name_2' => null]);
    }

    public function test_researcher_changes_include_contact_data_and_the_group_name(): void
    {
        $group = ResearchGroup::factory()->create(['group_name' => 'GRUCITE']);
        $researcher = Researcher::factory()->create(['name_1' => 'Yeimi', 'last_name_1' => 'Carrascal', 'phone' => null, 'cod_minciencias' => null]);
        $researcher->update(['name_1' => 'Yeimy', 'phone' => '3001234567', 'cod_minciencias' => $group->cod_minciencias]);

        [$entry] = $this->entries('investigadores');

        $this->assertSame([
            ['label' => 'Primer nombre', 'before' => 'Yeimi', 'after' => 'Yeimy'],
            ['label' => 'Teléfono', 'before' => null, 'after' => '3001234567'],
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

        $this->assertSame(3, $count());
        $component->assertSee('Plataforma nueva')->assertSee('Miércoles 15 de enero de 2025');

        $component->set('from', '2025-01-01')->set('to', '2025-01-31');
        $this->assertSame(2, $count());

        $component->call('clearFilters')->set('actor', (string) $this->admin->id);
        $this->assertSame(1, $count());
        $component->set('actor', AuditLogQuery::SIN_USUARIO);
        $this->assertSame(2, $count());
        $component->set('actor', '')->set('search', 'egresados');
        $this->assertSame(2, $count());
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

<?php

namespace Tests\Feature;

use App\Livewire\Publicaciones\FormularioPublicacion;
use App\Models\Article;
use App\Models\Book;
use App\Models\BookType;
use App\Models\Journal;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\Researcher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Guardado desde las pantallas de Tipología (artículos y libros): crear, editar y autores.
 */
class TipologiaFormsTest extends TestCase
{
    use RefreshDatabase;

    private PublicationType $articleType;

    private PublicationType $bookType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->teacher()->withRole('Docente')->create());

        $this->articleType = PublicationType::create(['type_name' => 'Articulo']);
        $this->bookType = PublicationType::create(['type_name' => 'Libro']);
    }

    private function authors(Researcher ...$researchers): array
    {
        return array_map(fn (Researcher $r) => $r->toOption(), $researchers);
    }

    private function kindOfBook(): int
    {
        return BookType::firstOrCreate(['type_name' => 'Investigación'])->book_type_id;
    }

    /** Artículo guardado con revista, DOI, un autor y el campo Indexación. */
    private function savedArticle(): Publication
    {
        $this->articleType->fields()->create([
            'key' => 'indexacion', 'label' => 'Indexación', 'field_type' => 'lista', 'options' => ['Indexado', 'No indexado'], 'sort_order' => 1,
        ]);
        $journal = Journal::factory()->create(['journal_issn' => '1234-5678', 'journal_name' => 'Revista Ingenio']);
        $publication = Publication::factory()->create([
            'title' => 'Redes', 'type_id' => $this->articleType->type_id, 'extra_attributes' => ['indexacion' => 'Indexado'],
        ]);
        Article::create(['publication_id' => $publication->publication_id, 'journal_issn' => $journal->journal_issn, 'doi' => '10.1/a']);
        $publication->researchers()->attach(Researcher::factory()->create()->researcher_id, ['author_order' => 1]);

        return $publication;
    }

    /** Mensaje del aviso que se le pidió mostrar a la página, si lo hay. */
    private function warning($component): ?string
    {
        return $component->effects['xjs'][0]['params'][0]['message'] ?? null;
    }

    public function test_creates_an_article_with_journal_and_ordered_authors(): void
    {
        $journal = Journal::factory()->create();
        [$first, $second] = Researcher::factory()->count(2)->create()->all();

        Volt::test('tipologia.generacion.articulos-cientificos')
            ->set('title', '  Redes neuronales en Ocaña  ')
            ->set('publication_year', '2025')
            ->set('scope', 'Nacional')
            ->set('journal_issn', $journal->journal_issn)
            ->set('doi', ' 10.1234/abc ')
            ->set('selectedAuthors', $this->authors($second, $first))
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editingId', null)
            ->assertSet('title', '');

        $publication = Publication::firstOrFail();
        $this->assertSame('Redes neuronales en Ocaña', $publication->title);
        $this->assertSame($this->articleType->type_id, $publication->type_id);

        $article = Article::findOrFail($publication->publication_id);
        $this->assertSame($journal->journal_issn, $article->journal_issn);
        $this->assertSame('10.1234/abc', $article->doi);

        $this->assertSame(
            [$second->researcher_id, $first->researcher_id],
            $publication->researchers()->orderBy('author_order')->pluck('researcher.researcher_id')->all(),
        );
    }

    public function test_edits_an_article_and_replaces_its_authors(): void
    {
        $journal = Journal::factory()->create();
        [$first, $second] = Researcher::factory()->count(2)->create()->all();

        $component = Volt::test('tipologia.generacion.articulos-cientificos')
            ->set('title', 'Versión inicial')
            ->set('journal_issn', $journal->journal_issn)
            ->set('selectedAuthors', $this->authors($first))
            ->call('save')
            ->assertHasNoErrors();

        $id = Publication::value('publication_id');

        $component->call('edit', $id)
            ->assertSet('editingId', $id)
            ->set('title', 'Versión corregida')
            ->set('selectedAuthors', $this->authors($second))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Publication::count());
        $this->assertSame(1, Article::count());
        $this->assertSame('Versión corregida', Publication::find($id)->title);
        $this->assertSame([$second->researcher_id], Publication::find($id)->researchers()->pluck('researcher.researcher_id')->all());
    }

    public function test_article_requires_a_journal(): void
    {
        Volt::test('tipologia.generacion.articulos-cientificos')
            ->set('title', 'Sin revista')
            ->call('save')
            ->assertHasErrors('journal_issn');

        $this->assertSame(0, Publication::count());
    }

    public function test_editing_another_article_clears_the_previous_errors(): void
    {
        $publication = $this->savedArticle();

        Volt::test('tipologia.generacion.articulos-cientificos')
            ->call('save')
            ->assertSee('El título es obligatorio.')
            ->call('edit', $publication->publication_id)
            ->assertDontSee('El título es obligatorio.');
    }

    public function test_journal_search_finds_by_name_and_selects(): void
    {
        $journal = Journal::factory()->create(['journal_name' => 'Revista Ingenio UFPSO']);

        Volt::test('tipologia.generacion.articulos-cientificos')
            ->set('journalSearch', 'ingenio')
            ->assertSet('journalResults', [['journal_issn' => $journal->journal_issn, 'journal_name' => 'Revista Ingenio UFPSO']])
            ->call('seleccionarRevista', $journal->journal_issn)
            ->assertSet('journal_issn', $journal->journal_issn)
            ->assertSet('journalResults', []);
    }

    public function test_creates_and_edits_a_book(): void
    {
        $author = Researcher::factory()->create();

        $component = Volt::test('tipologia.generacion.libros-investigacion')
            ->set('title', 'Historia de la ingeniería')
            ->set('book_isbn', '978-958-00-0000-1')
            ->set('book_type_id', $this->kindOfBook())
            ->set('editorial', 'Editorial UFPSO')
            ->set('selectedAuthors', $this->authors($author))
            ->call('save')
            ->assertHasNoErrors();

        $publication = Publication::firstOrFail();
        $this->assertSame($this->bookType->type_id, $publication->type_id);
        $this->assertSame('Editorial UFPSO', Book::findOrFail($publication->publication_id)->editorial);
        $this->assertSame([$author->researcher_id], $publication->researchers()->pluck('researcher.researcher_id')->all());

        $component->call('edit', $publication->publication_id)
            ->set('editorial', 'Sello Editorial UFPSO')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Book::count());
        $this->assertSame('Sello Editorial UFPSO', Book::find($publication->publication_id)->editorial);
    }

    public function test_book_isbn_must_be_unique(): void
    {
        Volt::test('tipologia.generacion.libros-investigacion')
            ->set('title', 'Primero')
            ->set('book_isbn', '978-1')
            ->set('book_type_id', $this->kindOfBook())
            ->call('save')
            ->assertHasNoErrors();

        Volt::test('tipologia.generacion.libros-investigacion')
            ->set('title', 'Segundo')
            ->set('book_isbn', '978-1')
            ->set('book_type_id', $this->kindOfBook())
            ->call('save')
            ->assertHasErrors('book_isbn');

        $this->assertSame(1, Book::count());
    }

    public function test_article_saves_the_indexing_field_in_both_forms(): void
    {
        $this->articleType->fields()->create([
            'key' => 'indexacion', 'label' => 'Indexación', 'field_type' => 'lista', 'options' => ['Indexado', 'No indexado'], 'sort_order' => 1,
        ]);
        $journal = Journal::factory()->create();

        Volt::test('tipologia.generacion.articulos-cientificos')
            ->assertSee('No indexado')
            ->set('title', 'Redes')
            ->set('journal_issn', $journal->journal_issn)
            ->set('extra.indexacion', 'Otra cosa')
            ->call('save')
            ->assertHasErrors('extra.indexacion')
            ->set('extra.indexacion', 'Indexado')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('extra.indexacion', null);

        $publication = Publication::sole();
        $this->assertSame(['indexacion' => 'Indexado'], $publication->extra_attributes);

        Livewire::test(FormularioPublicacion::class, ['publicationId' => $publication->publication_id])
            ->assertSet('extra.indexacion', 'Indexado')
            ->set('extra.indexacion', 'No indexado')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(['indexacion' => 'No indexado'], $publication->fresh()->extra_attributes);
        $this->get(route('publicaciones.show', $publication))->assertSee('No indexado');
    }

    public function test_book_e_isbn_must_be_valid_and_unique(): void
    {
        $this->bookType->fields()->create([
            'key' => 'e_isbn', 'label' => 'E-ISBN', 'field_type' => 'texto', 'rules' => ['format' => 'isbn', 'unique' => true], 'sort_order' => 1,
        ]);
        $save = fn (string $isbn, string $eIsbn) => Volt::test('tipologia.generacion.libros-investigacion')
            ->set('title', "Libro {$isbn}")
            ->set('book_isbn', $isbn)
            ->set('book_type_id', $this->kindOfBook())
            ->set('extra.e_isbn', $eIsbn)
            ->call('save');

        $save('111', 'abc')->assertHasErrors('extra.e_isbn');
        $save('111', '978-958-765-432-1')->assertHasNoErrors();
        $save('222', '978-958-765-432-1')->assertHasErrors('extra.e_isbn');

        $this->assertSame(['e_isbn' => '978-958-765-432-1'], Publication::sole()->extra_attributes);
    }

    public function test_general_form_shows_and_saves_the_doi(): void
    {
        $journal = Journal::factory()->create();
        $form = fn (string $doi) => Livewire::test(FormularioPublicacion::class)
            ->set('type_id', $this->articleType->type_id)
            ->assertSeeHtml('wire:model="doi"')
            ->set('title', 'Redes')
            ->set('journal_issn', $journal->journal_issn)
            ->set('doi', $doi)
            ->call('guardar');

        $form(' 10.1234/abc ')->assertHasNoErrors();
        $form('10.1234/abc ')->assertHasErrors(['doi' => 'unique']);
        // Vacío queda nulo: dos artículos sin DOI no chocan entre sí.
        $form('')->assertHasNoErrors();
        $form(' ')->assertHasNoErrors();

        $this->assertSame(['10.1234/abc', null, null], Article::orderBy('publication_id')->pluck('doi')->all());
    }

    public function test_a_book_needs_its_type_in_both_forms(): void
    {
        Volt::test('tipologia.generacion.libros-investigacion')
            ->set('title', 'Sin tipo')
            ->set('book_isbn', '978-1')
            ->call('save')
            ->assertHasErrors(['book_type_id' => 'required']);

        Livewire::test(FormularioPublicacion::class)
            ->set('type_id', $this->bookType->type_id)
            ->set('title', 'Sin tipo')
            ->set('book_isbn', '978-1')
            ->call('guardar')
            ->assertHasErrors(['book_type_id' => 'required']);

        $this->assertSame(0, Publication::count());
    }

    public function test_general_form_cleans_text_like_the_other_forms(): void
    {
        Livewire::test(FormularioPublicacion::class)
            ->set('type_id', $this->bookType->type_id)
            ->set('title', '  Historia  ')
            ->set('scope', '')
            ->set('book_isbn', ' 978-1 ')
            ->set('book_type_id', $this->kindOfBook())
            ->set('editorial', ' ')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('title', '')
            ->assertSet('type_id', null);

        $publication = Publication::sole();
        $this->assertSame('Historia', $publication->title);
        $this->assertNull($publication->scope);
        $this->assertSame('978-1', $publication->book->book_isbn);
        $this->assertNull($publication->book->editorial);
    }

    public function test_changing_the_type_warns_which_data_is_lost_before_saving(): void
    {
        $publication = $this->savedArticle();
        $thesis = PublicationType::create(['type_name' => 'Tesis']);

        $form = Livewire::test(FormularioPublicacion::class, ['publicationId' => $publication->publication_id])
            ->set('type_id', $thesis->type_id)
            ->call('guardar')
            ->assertNotDispatched('publicacionGuardada');

        $this->assertSame(
            "El tipo Tesis no usa estos datos de la publicación:\n• Revista: Revista Ingenio (1234-5678)\n• DOI: 10.1/a\n• Indexación: Indexado",
            $this->warning($form),
        );
        $this->assertSame($this->articleType->type_id, $publication->fresh()->type_id);
        $this->assertSame('10.1/a', Article::sole()->doi);

        $form->call('guardar', true)->assertHasNoErrors()->assertDispatched('publicacionGuardada');

        $publication = $publication->fresh();
        $this->assertSame($thesis->type_id, $publication->type_id);
        $this->assertNull($publication->extra_attributes);
        $this->assertSame(0, Article::count());
        $this->assertSame(1, $publication->researchers()->count());
    }

    public function test_the_warning_waits_until_the_form_is_valid(): void
    {
        $form = Livewire::test(FormularioPublicacion::class, ['publicationId' => $this->savedArticle()->publication_id])
            ->set('type_id', $this->bookType->type_id)
            ->call('guardar')
            ->assertHasErrors(['book_isbn', 'book_type_id']);

        $this->assertNull($this->warning($form));
    }

    public function test_there_is_no_warning_when_nothing_is_lost(): void
    {
        $publication = Publication::factory()->create(['type_id' => PublicationType::create(['type_name' => 'Tesis'])->type_id]);
        $patent = PublicationType::create(['type_name' => 'Patente']);

        Livewire::test(FormularioPublicacion::class, ['publicationId' => $publication->publication_id])
            ->set('type_id', $patent->type_id)
            ->call('guardar')
            ->assertDispatched('publicacionGuardada');

        $this->assertSame($patent->type_id, $publication->fresh()->type_id);
    }

    public function test_returning_to_the_saved_type_recovers_its_data(): void
    {
        $publication = $this->savedArticle();

        Livewire::test(FormularioPublicacion::class, ['publicationId' => $publication->publication_id])
            ->set('type_id', $this->bookType->type_id)
            ->assertSet('doi', null)
            ->assertSet('journalSearch', '')
            ->set('type_id', $this->articleType->type_id)
            ->assertSet('doi', '10.1/a')
            ->assertSet('journalSearch', 'Revista Ingenio (1234-5678)')
            ->assertSet('extra.indexacion', 'Indexado')
            ->call('guardar')
            ->assertDispatched('publicacionGuardada');

        $this->assertSame('10.1/a', Article::sole()->doi);
    }

    public function test_article_data_left_under_another_type_is_not_deleted_silently(): void
    {
        $publication = $this->savedArticle();
        $thesis = PublicationType::create(['type_name' => 'Tesis']);
        $publication->update(['type_id' => $thesis->type_id, 'extra_attributes' => null]);

        $form = Livewire::test(FormularioPublicacion::class, ['publicationId' => $publication->publication_id])->call('guardar');

        $this->assertStringContainsString('DOI: 10.1/a', $this->warning($form));
        $this->assertSame(1, Article::count());

        // Desde Artículos vuelve a ser un artículo y no se pierde nada.
        Volt::test('tipologia.generacion.articulos-cientificos')
            ->call('edit', $publication->publication_id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($this->articleType->type_id, $publication->fresh()->type_id);
        $this->assertSame('10.1/a', Article::sole()->doi);
    }

    public function test_values_of_the_old_type_do_not_pass_to_the_new_one(): void
    {
        [$old, $new] = [PublicationType::create(['type_name' => 'Software']), PublicationType::create(['type_name' => 'Patente'])];
        $old->fields()->create(['key' => 'registro', 'label' => 'Registro', 'field_type' => 'texto', 'sort_order' => 1]);
        $new->fields()->create(['key' => 'registro', 'label' => 'Registro', 'field_type' => 'texto', 'sort_order' => 1, 'active' => false]);
        $publication = Publication::factory()->create(['type_id' => $old->type_id, 'extra_attributes' => ['registro' => '123']]);

        Livewire::test(FormularioPublicacion::class, ['publicationId' => $publication->publication_id])
            ->set('type_id', $new->type_id)
            ->call('guardar', true)
            ->assertHasNoErrors();

        $this->assertNull($publication->fresh()->extra_attributes);
    }
}

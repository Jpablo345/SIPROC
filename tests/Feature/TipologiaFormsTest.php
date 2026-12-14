<?php

namespace Tests\Feature;

use App\Livewire\Publicaciones\FormularioPublicacion;
use App\Models\Article;
use App\Models\Book;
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
            ->call('save')
            ->assertHasNoErrors();

        Volt::test('tipologia.generacion.libros-investigacion')
            ->set('title', 'Segundo')
            ->set('book_isbn', '978-1')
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
}

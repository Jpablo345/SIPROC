<?php

namespace App\Livewire\Concerns;

use App\Actions\Publicaciones\SavePublicationAction;
use App\Exceptions\PublicationDataLossException;
use App\Models\Institution;
use App\Models\Publication;
use App\Models\Researcher;
use Illuminate\Support\Str;

/**
 * Formulario de una publicación: sus datos, cómo se cargan y cómo se guardan.
 * Lo usan el formulario general y las pantallas de Artículos y Libros.
 *
 * Las reglas no están aquí: las pone SavePublicationAction, igual para los tres.
 */
trait EditsPublication
{
    use HandlesDynamicFields, SearchesJournals;

    public string $title = '';
    public ?string $publication_year = null;
    public ?string $scope = null;
    public ?string $country_publication = null;
    public ?string $url = null;

    // Artículo
    public ?string $journal_issn = null;
    public ?string $doi = null;

    // Libro
    public ?string $book_isbn = null;
    public ?string $means_of_dissemination = null;
    public ?string $editorial = null;
    public ?int $book_type_id = null;

    // Trabajo dirigido
    /** @var list<string> */
    public array $students = [''];
    public ?int $institution_id = null;
    public ?string $program = null;
    public ?string $start_date = null;
    public ?string $graduation_date = null;
    public ?string $distinction = null;

    /** Autores en orden de firma. En un trabajo dirigido, quienes lo dirigen, cada uno con su role. */
    public array $selectedAuthors = [];

    protected function fillPublication(Publication $publication): void
    {
        $publication->loadMissing(['article.journal', 'book', 'supervisedWork', 'researchers.researchGroup']);

        $this->fill($publication->only(['title', 'publication_year', 'scope', 'country_publication', 'url']));
        $this->fillTypeData($publication);

        $this->selectedAuthors = $publication->authors
            ->map(fn (Researcher $researcher) => [...$researcher->toOption(), ...array_filter(['role' => $researcher->pivot->role])])
            ->all();

        // Los errores de lo que había antes en el formulario no son de esta publicación.
        $this->resetValidation();
    }

    /** Lo que depende del tipo: revista, DOI, datos del libro o del trabajo dirigido y campos propios. */
    protected function fillTypeData(Publication $publication): void
    {
        $this->clearTypeData();

        if ($article = $publication->article) {
            $this->fill($article->only(['journal_issn', 'doi']));
            $this->journalSearch = self::journalLabel($article->journal, $article->journal_issn);
        }

        if ($book = $publication->book) {
            $this->fill($book->only(['book_isbn', 'means_of_dissemination', 'editorial', 'book_type_id']));
        }

        if ($work = $publication->supervisedWork) {
            $this->fill([
                ...$work->only(['students', 'institution_id', 'program', 'distinction']),
                'start_date' => $work->start_date->toDateString(),
                'graduation_date' => $work->graduation_date->toDateString(),
            ]);
        }

        $this->resetExtra($publication->extra_attributes ?? []);
    }

    protected function clearTypeData(): void
    {
        $this->reset([
            'journal_issn', 'journalSearch', 'journalResults', 'doi',
            'book_isbn', 'means_of_dissemination', 'editorial', 'book_type_id',
            'students', 'institution_id', 'program', 'start_date', 'graduation_date', 'distinction',
        ]);
        $this->resetExtra();

        if ($this->selectedDynamicType()?->isSupervisedWork()) {
            $this->institution_id = Institution::where('institution_name', config('siproc.institucion'))->value('institution_id');
        }
    }

    protected function clearPublication(): void
    {
        $this->reset(['title', 'publication_year', 'scope', 'country_publication', 'url', 'selectedAuthors']);
        $this->clearTypeData();
        $this->resetValidation();
    }

    /**
     * Guarda el formulario. Si se perderían datos, no guarda: muestra cuáles son y, al aceptar,
     * la página vuelve a llamar a $method con true.
     *
     * @return bool Si quedó guardada.
     */
    protected function savePublication(?int $publicationId, bool $acceptDataLoss, string $method): bool
    {
        $publicationId
            ? $this->authorize('update', Publication::findOrFail($publicationId))
            : $this->authorize('create', Publication::class);

        $this->resetValidation();

        try {
            app(SavePublicationAction::class)->execute([
                ...$this->only([
                    'title', 'publication_year', 'scope', 'country_publication', 'url',
                    'journal_issn', 'doi',
                    'book_isbn', 'means_of_dissemination', 'editorial', 'book_type_id',
                    'students', 'institution_id', 'program', 'start_date', 'graduation_date', 'distinction',
                    'extra', 'selectedAuthors',
                ]),
                'type_id' => $this->dynamicTypeId(),
            ], $publicationId, $acceptDataLoss);
        } catch (PublicationDataLossException $exception) {
            $this->confirmDataLoss($exception, $method);

            return false;
        }

        return true;
    }

    private function confirmDataLoss(PublicationDataLossException $exception, string $method): void
    {
        $losses = collect($exception->losses)
            ->map(fn (array $loss) => "• {$loss['label']}: ".Str::limit($loss['value'], 80))
            ->implode("\n");

        $this->js(
            '(detail, method) => $dispatch("confirmar", { ...detail, action: () => $wire.call(method, true) })',
            [
                'title' => 'Se van a borrar datos',
                'message' => "El tipo {$exception->typeName} no usa estos datos de la publicación:\n{$losses}",
                'confirmLabel' => 'Guardar y borrar',
            ],
            $method,
        );
    }
}

<?php

namespace App\Actions\Publicaciones;

use App\Exceptions\PublicationDataLossException;
use App\Models\Article;
use App\Models\Book;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\ResearcherPublication;
use App\Models\SupervisedWork;
use App\Support\DynamicFields\FieldRuleBuilder;
use App\Support\DynamicFields\FieldValues;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Registro de una publicación de cualquier tipo: limpia, valida y guarda.
 *
 * Es el único lugar con las reglas de una publicación. Los formularios entregan lo que escribió la
 * persona y aquí se decide, según el tipo, qué es obligatorio y qué se guarda. El permiso lo revisa
 * quien llama.
 */
class SavePublicationAction
{
    public function __construct(private FieldRuleBuilder $fieldRules) {}

    /**
     * @param  array  $input  Columnas de publication, article, book y supervised_work, más `extra` (campos del
     *                        tipo) y `selectedAuthors` (en orden, cada uno con researcher_id y, si dirige un
     *                        trabajo, role). Los datos que no son del tipo elegido se ignoran.
     * @param  bool  $acceptDataLoss  La persona ya aceptó perder los datos que el tipo nuevo no usa.
     *
     * @throws ValidationException Con las mismas claves de $input.
     * @throws PublicationDataLossException Si se perderían datos y no se ha aceptado. No guarda nada.
     */
    public function execute(array $input, ?int $publicationId = null, bool $acceptDataLoss = false): void
    {
        $publication = $publicationId ? Publication::findOrFail($publicationId) : new Publication;
        $input = $this->clean($input);
        $type = PublicationType::with('fields')->find($input['type_id'] ?? null);
        $data = $this->validate($input, $type, $publicationId);

        if ($type->isSupervisedWork()) {
            // El año es el del grado. El ámbito y el país no aplican.
            $data['publication_year'] = substr($data['graduation_date'], 0, 4);
        }

        if (! $acceptDataLoss && $losses = $this->losses($publication, $type)) {
            throw new PublicationDataLossException($type->type_name, $losses);
        }

        // Los campos desactivados conservan su valor, salvo que la publicación cambie de tipo.
        $storedExtra = $publication->type_id === $type->type_id ? $publication->extra_attributes : null;

        $publication->fill([
            'title' => $data['title'],
            'publication_year' => $data['publication_year'] ?? null,
            'scope' => $data['scope'] ?? null,
            'country_publication' => $data['country_publication'] ?? null,
            'url' => $data['url'] ?? null,
            'type_id' => $type->type_id,
            'extra_attributes' => FieldValues::forStorage($type->fields, $input['extra'] ?? [], $storedExtra ?? []),
        ]);

        DB::transaction(function () use ($publication, $type, $data): void {
            // Los triggers de auditoría juntan en un solo movimiento lo que comparte este identificador.
            $this->setAuditOperation((string) Str::uuid());

            $publication->save();
            $this->saveTypeData($publication->publication_id, $type, $data);
            $this->saveAuthors($publication->publication_id, $type, $data['selectedAuthors'] ?? []);

            $this->setAuditOperation('');
        });
    }

    /** Quita espacios sobrantes. Lo vacío queda nulo: dos DOI vacíos no chocan con el índice único. */
    private function clean(array $input): array
    {
        if (is_array($input['students'] ?? null)) {
            $input['students'] = collect($input['students'])
                ->map(fn (mixed $name) => is_string($name) ? Str::squish($name) : $name)
                ->reject(fn (mixed $name) => blank($name))
                ->values()
                ->all();
        }

        return array_map(function (mixed $value) {
            $value = is_string($value) ? trim($value) : $value;

            return $value === '' ? null : $value;
        }, $input);
    }

    private function validate(array $input, ?PublicationType $type, ?int $publicationId): array
    {
        $dynamic = $this->fieldRules->build($type?->fields->where('active', true) ?? [], $publicationId);

        return Validator::make(
            $input,
            [
                'title' => ['required', 'string', 'max:255'],
                'publication_year' => ['nullable', 'regex:/^\d{4}$/'],
                'scope' => ['nullable', Rule::in(Publication::SCOPES)],
                'country_publication' => ['nullable', 'string', 'max:100'],
                'url' => ['nullable', 'string', 'max:300', 'url:http,https'],
                'type_id' => ['required', 'integer', 'exists:publication_type,type_id'],
                'selectedAuthors' => ['array'],
                'selectedAuthors.*.researcher_id' => ['required', 'integer', 'distinct', 'exists:researcher,researcher_id'],
                ...$this->typeRules($type, $publicationId),
                ...$dynamic['rules'],
            ],
            [...self::MESSAGES, ...$dynamic['messages']],
            $dynamic['attributes'],
        )->validate();
    }

    private function typeRules(?PublicationType $type, ?int $publicationId): array
    {
        return match (true) {
            $type?->isArticle() => [
                'journal_issn' => ['required', 'string', 'exists:journal,journal_issn'],
                'doi' => ['nullable', 'string', 'max:200', Rule::unique('article', 'doi')->ignore($publicationId, 'publication_id')],
            ],
            $type?->isBook() => [
                'book_isbn' => ['required', 'string', 'max:20', Rule::unique('book', 'book_isbn')->ignore($publicationId, 'publication_id')],
                'book_type_id' => ['required', 'integer', 'exists:book_type,book_type_id'],
                'means_of_dissemination' => ['nullable', 'string', 'max:100'],
                'editorial' => ['nullable', 'string', 'max:255'],
            ],
            $type?->isSupervisedWork() => [
                // No se piden: lo que traiga el formulario no cuenta.
                'publication_year' => ['exclude'],
                'scope' => ['exclude'],
                'country_publication' => ['exclude'],
                'students' => ['required', 'array', 'max:10'],
                'students.*' => ['string', 'max:150', 'distinct:ignore_case'],
                'institution_id' => ['required', 'integer', 'exists:institution,institution_id'],
                'program' => ['required', 'string', 'max:150'],
                'start_date' => ['required', 'date_format:Y-m-d'],
                'graduation_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:today'],
                'distinction' => ['required', Rule::in(SupervisedWork::distinctionsFor($type))],
                'selectedAuthors' => ['required', 'array'],
                'selectedAuthors.*.role' => ['required', Rule::in(ResearcherPublication::ROLES)],
            ],
            default => [],
        };
    }

    /**
     * Datos guardados que el tipo nuevo no usa. Mira lo que hay en la base y no el tipo anterior,
     * porque hay publicaciones antiguas con datos de artículo y otro tipo.
     *
     * @return array<int, array{label: string, value: string}>
     */
    private function losses(Publication $publication, PublicationType $type): array
    {
        $article = $type->isArticle() ? null : $publication->article;
        $book = $type->isBook() ? null : $publication->book;
        $supervised = $type->isSupervisedWork();
        $work = $supervised ? null : $publication->supervisedWork;

        $losses = [
            'Revista' => $article ? "{$article->journal?->journal_name} ({$article->journal_issn})" : null,
            'DOI' => $article?->doi,
            'ISBN' => $book?->book_isbn,
            'Tipo de libro' => $book?->bookType?->type_name,
            'Medio de difusión' => $book?->means_of_dissemination,
            'Editorial' => $book?->editorial,
            'Estudiantes' => $work ? implode(', ', $work->students) : null,
            ...$work->details ?? [],
            'Papel de quienes dirigen' => $work ? $publication->direction : null,
            'Ámbito' => $supervised ? $publication->scope : null,
            'País' => $supervised ? $publication->country_publication : null,
        ];

        return [
            ...collect($losses)->filter()->map(fn (string $value, string $label) => compact('label', 'value'))->values(),
            ...$publication->type_id === $type->type_id ? [] : $publication->extra_details,
        ];
    }

    private function saveTypeData(int $publicationId, PublicationType $type, array $data): void
    {
        if ($type->isArticle()) {
            Article::updateOrCreate(['publication_id' => $publicationId], [
                'journal_issn' => $data['journal_issn'],
                'doi' => $data['doi'] ?? null,
            ]);
        } else {
            Article::where('publication_id', $publicationId)->delete();
        }

        if ($type->isBook()) {
            Book::updateOrCreate(['publication_id' => $publicationId], [
                'book_isbn' => $data['book_isbn'],
                'book_type_id' => $data['book_type_id'],
                'means_of_dissemination' => $data['means_of_dissemination'] ?? null,
                'editorial' => $data['editorial'] ?? null,
            ]);
        } else {
            Book::where('publication_id', $publicationId)->delete();
        }

        if ($type->isSupervisedWork()) {
            SupervisedWork::updateOrCreate(['publication_id' => $publicationId], [
                'students' => $data['students'],
                'institution_id' => $data['institution_id'],
                'program' => $data['program'],
                'start_date' => $data['start_date'],
                'graduation_date' => $data['graduation_date'],
                'distinction' => $data['distinction'],
            ]);
        } else {
            SupervisedWork::where('publication_id', $publicationId)->delete();
        }
    }

    private function saveAuthors(int $publicationId, PublicationType $type, array $authors): void
    {
        ResearcherPublication::where('publication_id', $publicationId)->delete();

        foreach (array_values($authors) as $index => $author) {
            ResearcherPublication::create([
                'publication_id' => $publicationId,
                'researcher_id' => $author['researcher_id'],
                'author_order' => $index + 1,
                'role' => $type->isSupervisedWork() ? $author['role'] : null,
            ]);
        }
    }

    /** La variable solo vive dentro de la transacción: si algo falla, se descarta con ella. */
    private function setAuditOperation(string $id): void
    {
        DB::select("select set_config('app.audit_operation', ?, true)", [$id]);
    }

    private const MESSAGES = [
        'title.required' => 'El título es obligatorio.',
        'title.max' => 'El título no puede superar 255 caracteres.',
        'publication_year.regex' => 'El año debe tener 4 dígitos.',
        'scope.in' => 'El ámbito debe ser Nacional o Internacional.',
        'country_publication.max' => 'El país no puede superar 100 caracteres.',
        'url.url' => 'La URL debe ser válida y empezar con http:// o https://.',
        'url.max' => 'La URL no puede superar 300 caracteres.',
        'type_id.required' => 'Selecciona el tipo de publicación.',
        'type_id.exists' => 'El tipo de publicación no es válido.',
        'selectedAuthors.*.researcher_id.distinct' => 'Hay autores repetidos.',
        'selectedAuthors.*.researcher_id.exists' => 'Uno de los autores ya no existe.',
        'journal_issn.required' => 'Selecciona la revista del artículo.',
        'journal_issn.exists' => 'La revista seleccionada no existe.',
        'doi.unique' => 'Este DOI ya está registrado en otra publicación.',
        'doi.max' => 'El DOI no puede superar 200 caracteres.',
        'book_isbn.required' => 'El ISBN es obligatorio para libros.',
        'book_isbn.max' => 'El ISBN no puede superar 20 caracteres.',
        'book_isbn.unique' => 'Este ISBN ya está registrado en otro libro.',
        'book_type_id.required' => 'Selecciona el tipo de libro.',
        'book_type_id.exists' => 'El tipo de libro no es válido.',
        'means_of_dissemination.max' => 'El medio de difusión no puede superar 100 caracteres.',
        'students.required' => 'Escribe el nombre de al menos un estudiante.',
        'students.max' => 'Un trabajo admite hasta 10 estudiantes.',
        'students.*.max' => 'El nombre de un estudiante no puede superar 150 caracteres.',
        'students.*.distinct' => 'Hay estudiantes repetidos.',
        'institution_id.required' => 'Selecciona la institución.',
        'institution_id.exists' => 'La institución seleccionada ya no existe.',
        'program.required' => 'Escribe el programa académico.',
        'program.max' => 'El programa no puede superar 150 caracteres.',
        'start_date.required' => 'Escribe la fecha en que empezó la dirección.',
        'start_date.date_format' => 'La fecha de inicio no es válida.',
        'graduation_date.required' => 'Escribe la fecha de grado.',
        'graduation_date.date_format' => 'La fecha de grado no es válida.',
        'graduation_date.after_or_equal' => 'La fecha de grado no puede ser anterior a la de inicio.',
        'graduation_date.before_or_equal' => 'La fecha de grado no puede ser futura: solo se registran trabajos aprobados.',
        'distinction.required' => 'Elige la distinción.',
        'distinction.in' => 'Esa distinción no aplica para este tipo de trabajo.',
        'selectedAuthors.required' => 'Agrega al menos a una persona que haya dirigido el trabajo.',
        'selectedAuthors.*.role.required' => 'Elige el papel de cada persona que dirigió el trabajo.',
        'selectedAuthors.*.role.in' => 'El papel debe ser Director, Codirector o Tutor.',
        'editorial.max' => 'La editorial no puede superar 255 caracteres.',
    ];
}

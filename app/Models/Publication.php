<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use App\Models\Concerns\HasCreator;

class Publication extends Model
{
    use HasFactory, HasCreator;

    /** Valores de "Ámbito". La base los exige con el CHECK ck_scope. */
    public const SCOPES = ['Nacional', 'Internacional'];

    protected $table = 'publication';
    protected $primaryKey = 'publication_id';

    protected $fillable = [
        'title',
        'publication_year',
        'scope',
        'country_publication',
        'url',
        'type_id',
        'extra_attributes',
    ];

    protected function casts(): array
    {
        return [
            'extra_attributes' => 'array',
        ];
    }

    /**
     * Los investigadores en el orden en que firman. En un trabajo dirigido son quienes lo dirigen, con su
     * papel en pivot->role. Requiere cargar researchers.
     *
     * @return Collection<int, Researcher>
     */
    public function getAuthorsAttribute(): Collection
    {
        return $this->researchers->sortBy(fn (Researcher $author) => $author->pivot->author_order ?? PHP_INT_MAX)->values();
    }

    /**
     * Nombres de quienes hicieron la obra: los estudiantes en un trabajo dirigido y los autores en lo demás.
     * Requiere cargar supervisedWork y researchers.
     *
     * @return Collection<int, string>
     */
    public function getAuthorNamesAttribute(): Collection
    {
        return collect($this->supervisedWork?->students ?? $this->authors->pluck('full_name'))->filter()->values();
    }

    /** Quienes dirigen el trabajo: "Ana Díaz (Director), Luis Peña (Tutor)". Nulo si no es un trabajo dirigido. */
    public function getDirectionAttribute(): ?string
    {
        return $this->supervisedWork
            ? $this->authors->map(fn (Researcher $person) => $person->full_name.($person->pivot->role ? " ({$person->pivot->role})" : ''))->implode(', ')
            : null;
    }

    /**
     * Campos dinámicos con valor, en el orden del tipo: [['label' => ..., 'value' => ...], ...].
     * Incluye campos desactivados que conservan valor. Requiere cargar type.fields.
     */
    public function getExtraDetailsAttribute(): array
    {
        $values = $this->extra_attributes ?? [];

        if ($values === [] || ! $this->type) {
            return [];
        }

        return $this->type->fields
            ->map(fn (PublicationTypeField $field) => [
                'key' => $field->key,
                'label' => $field->label,
                'value' => $field->display($values[$field->key] ?? null),
            ])
            ->filter(fn (array $detail) => $detail['value'] !== null)
            ->values()
            ->all();
    }

    public function getExtraDetailsTextAttribute(): string
    {
        return collect($this->extra_details)
            ->map(fn (array $detail) => "{$detail['label']}: {$detail['value']}")
            ->implode("\n");
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PublicationType::class, 'type_id', 'type_id');
    }

    public function article(): HasOne
    {
        return $this->hasOne(Article::class, 'publication_id', 'publication_id');
    }

    public function book(): HasOne
    {
        return $this->hasOne(Book::class, 'publication_id', 'publication_id');
    }

    public function supervisedWork(): HasOne
    {
        return $this->hasOne(SupervisedWork::class, 'publication_id', 'publication_id');
    }

    public function researcherPublications(): HasMany
    {
        return $this->hasMany(ResearcherPublication::class, 'publication_id', 'publication_id');
    }

    public function researchers(): BelongsToMany
    {
        return $this->belongsToMany(Researcher::class, 'researcher_publication', 'publication_id', 'researcher_id')
            ->using(ResearcherPublication::class)
            ->withPivot('author_order', 'role');
    }
}

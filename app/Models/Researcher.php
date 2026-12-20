<?php

namespace App\Models;

use App\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\HasCreator;


class Researcher extends Model
{
    use HasFactory, HasCreator;

    protected $table = 'researcher';
    protected $primaryKey = 'researcher_id';
    public $incrementing = true;       // ahora autoincremental
    protected $keyType = 'int';

    protected $fillable = [
        'document',       // documento (cédula, pasaporte, etc.) — opcional
        'name_1',
        'name_2',
        'last_name_1',
        'last_name_2',
        'email',
        'phone',
        'cod_minciencias',
        'institution_id', // solo si su filiación no es la de su grupo
    ];

    public function researchGroup(): BelongsTo
    {
        return $this->belongsTo(ResearchGroup::class, 'cod_minciencias', 'cod_minciencias');
    }

    /** Institución propia. Para mostrar la filiación se usa $affiliation. */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id', 'institution_id');
    }

    public function publications(): BelongsToMany
    {
        return $this->belongsToMany(Publication::class, 'researcher_publication', 'researcher_id', 'publication_id')
            ->using(ResearcherPublication::class)
            ->withPivot('author_order', 'role');
    }

    public function researcherEvents(): HasMany
    {
        return $this->hasMany(ResearcherEvent::class, 'researcher_id', 'researcher_id');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'researcher_event', 'researcher_id', 'event_id')
            ->withPivot('event_part_id', 'presentation_title', 'participation_type');
    }

    // Nombre completo sin espacios dobles cuando falta el segundo nombre o apellido
    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([$this->name_1, $this->name_2, $this->last_name_1, $this->last_name_2]));
    }

    /**
     * Filiación institucional: la propia o, si no tiene, la de su grupo.
     * Requiere cargar institution y researchGroup.institution.
     */
    public function getAffiliationAttribute(): ?string
    {
        return ($this->institution ?? $this->researchGroup?->institution)?->institution_name;
    }

    /** Con esa filiación: la institución propia o, si no tiene, la de su grupo. La misma regla de $affiliation. */
    public function scopeAffiliatedWith(Builder $query, int $institutionId): Builder
    {
        return $query->where(fn (Builder $affiliation) => $affiliation
            ->where('researcher.institution_id', $institutionId)
            ->orWhere(fn (Builder $fromGroup) => $fromGroup
                ->whereNull('researcher.institution_id')
                ->whereHas('researchGroup', fn (Builder $group) => $group->where('institution_id', $institutionId))));
    }

    /** Por nombre: cada palabra debe estar en algún nombre o apellido, en cualquier orden y sin importar las tildes. */
    public function scopeNamed(Builder $query, string $term): Builder
    {
        $name = SearchText::sql("concat_ws(' ', researcher.name_1, researcher.name_2, researcher.last_name_1, researcher.last_name_2)");

        return $query->where(function (Builder $words) use ($term, $name) {
            foreach (SearchText::words($term) as $word) {
                $words->whereRaw("{$name} like ?", ["%{$word}%"]);
            }
        });
    }

    /** Por nombre, por documento o por id exacto (si es numérico). */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        return $query->where(fn (Builder $inner) => $inner
            ->named($term)
            ->orWhere('document', 'ilike', "%{$term}%")
            // researcher_id es bigint: ilike sobre él falla en PostgreSQL, se compara exacto.
            ->when(ctype_digit($term), fn (Builder $q) => $q->orWhere('researcher_id', (int) $term)));
    }

    /**
     * Forma en que los selectores guardan un autor/conferencista elegido.
     *
     * @return array{researcher_id: int, name: string, group: ?string}
     */
    public function toOption(): array
    {
        return [
            'researcher_id' => $this->researcher_id,
            'name' => $this->full_name,
            'group' => $this->researchGroup?->group_name,
        ];
    }
}
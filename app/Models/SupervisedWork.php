<?php

namespace App\Models;

use App\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datos de un trabajo dirigido: una tesis de doctorado o un trabajo de grado ya aprobado.
 * Quienes lo dirigen son los investigadores de la publicación, cada uno con su papel.
 */
class SupervisedWork extends Model
{
    public const WITHOUT_DISTINCTION = 'Sin distinción';

    private const DISTINCTIONS = [self::WITHOUT_DISTINCTION, 'Meritoria', 'Laureada'];

    /** Minciencias solo las nombra para las tesis de doctorado. */
    private const DOCTORAL_DISTINCTIONS = ['Magna cum laude', 'Summa cum laude'];

    protected $table = 'supervised_work';
    protected $primaryKey = 'publication_id';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'publication_id',
        'students',
        'institution_id',
        'program',
        'start_date',
        'graduation_date',
        'distinction',
    ];

    protected function casts(): array
    {
        return [
            'students' => 'array',
            'start_date' => 'date',
            'graduation_date' => 'date',
        ];
    }

    /** @return list<string> */
    public static function distinctionsFor(PublicationType $type): array
    {
        return $type->isDoctoralThesis()
            ? [...self::DISTINCTIONS, ...self::DOCTORAL_DISTINCTIONS]
            : self::DISTINCTIONS;
    }

    /** Calidad del producto para Minciencias: A con distinción y B si solo está aprobado. */
    public function getQualityAttribute(): string
    {
        return $this->distinction === self::WITHOUT_DISTINCTION ? 'B' : 'A';
    }

    /**
     * Sus datos, sin los estudiantes ni quienes lo dirigen. Requiere cargar institution.
     *
     * @return array<string, ?string> etiqueta => valor
     */
    public function getDetailsAttribute(): array
    {
        return [
            'Programa académico' => $this->program,
            'Institución' => $this->institution?->institution_name,
            'Inicio de la dirección' => $this->start_date->format('d/m/Y'),
            'Fecha de grado' => $this->graduation_date->format('d/m/Y'),
            'Distinción' => $this->distinction,
        ];
    }

    /** Por estudiante: todas las palabras, en cualquier orden y sin importar las tildes. */
    public function scopeByStudent(Builder $query, string $term): Builder
    {
        $students = SearchText::sql('supervised_work.students::text');

        return $query->where(function (Builder $words) use ($term, $students) {
            foreach (SearchText::words($term) as $word) {
                $words->whereRaw("{$students} like ?", ["%{$word}%"]);
            }
        });
    }

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class, 'publication_id', 'publication_id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id', 'institution_id');
    }
}

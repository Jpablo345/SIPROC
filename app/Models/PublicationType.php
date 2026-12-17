<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use App\Models\Concerns\HasCreator;
use App\Support\Typology;


class PublicationType extends Model
{
    use HasFactory, HasCreator;

    private const DOCTORAL_THESIS = 'tesis de doctorado';

    private const DEGREE_WORKS = ['trabajo de grado de maestria', 'trabajo de grado de pregrado'];

    protected $table = 'publication_type';
    protected $primaryKey = 'type_id';

    // is_system no es asignable: solo las migraciones marcan Articulo, Libro y los trabajos dirigidos.
    protected $fillable = [
        'type_name',
        'typology',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'typology' => Typology::class,
        ];
    }

    protected static function booted(): void
    {
        // Los tipos del sistema siempre son de su tipología, aunque se creen a mano en una instalación nueva.
        static::saving(function (PublicationType $type): void {
            if ($type->isArticle() || $type->isBook()) {
                $type->typology = Typology::Generacion;
            } elseif ($type->isSupervisedWork()) {
                $type->typology = Typology::Formacion;
            }
        });
    }

    /**
     * Tipos de una tipología (el valor del enum). Typology::NONE trae los que nadie ha clasificado y vacío, todos.
     */
    public function scopeOfTypology(Builder $query, ?string $typology): Builder
    {
        return match ($typology ?? '') {
            '' => $query,
            Typology::NONE => $query->whereNull('typology'),
            default => $query->where('typology', $typology),
        };
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class, 'type_id', 'type_id');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(PublicationTypeField::class, 'type_id', 'type_id')->orderBy('sort_order');
    }

    public function activeFields(): HasMany
    {
        return $this->fields()->where('active', true);
    }

    /**
     * Nombre comparable sin mayúsculas ni tildes ("Artículo" y "articulo" son el mismo tipo).
     */
    public static function normalizeName(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }

    public function isArticle(): bool
    {
        return self::normalizeName($this->type_name) === 'articulo';
    }

    public function isBook(): bool
    {
        return self::normalizeName($this->type_name) === 'libro';
    }

    /** Tesis de doctorado y trabajos de grado: tienen estudiantes, directores y los datos de SupervisedWork. */
    public function isSupervisedWork(): bool
    {
        return $this->isDoctoralThesis() || in_array(self::normalizeName($this->type_name), self::DEGREE_WORKS, true);
    }

    /** Ejemplos de los campos que ya trae su formulario. Solo tiene sentido en los tipos del sistema. */
    public function getFixedFieldsAttribute(): string
    {
        return match (true) {
            $this->isBook() => 'año, ISBN, editorial',
            $this->isSupervisedWork() => 'estudiantes, programa, fecha de grado',
            default => 'año, revista, DOI',
        };
    }

    public function isDoctoralThesis(): bool
    {
        return self::normalizeName($this->type_name) === self::DOCTORAL_THESIS;
    }

    /**
     * Id de un tipo por su nombre, sin distinguir mayúsculas ("articulo", "libro").
     * Lo usan las pantallas de Tipología para asignar el tipo del sistema que les corresponde.
     */
    public static function idByName(string $name): ?int
    {
        return static::query()
            ->whereRaw('lower(type_name) = ?', [Str::lower($name)])
            ->value('type_id');
    }
}

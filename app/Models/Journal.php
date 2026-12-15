<?php

namespace App\Models;

use App\Support\Quartile;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\HasCreator;


class Journal extends Model
{
    use HasFactory, HasCreator;

    protected $table = 'journal';
    protected $primaryKey = 'journal_issn';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'journal_issn',
        'journal_name',
        'category',
    ];

    /** Cuartil de la revista. Un valor guardado que no sea Q1 a Q4 se lee como sin categoría. */
    protected function category(): Attribute
    {
        return Attribute::get(fn (?string $value) => Quartile::normalize($value));
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'journal_issn', 'journal_issn');
    }
}

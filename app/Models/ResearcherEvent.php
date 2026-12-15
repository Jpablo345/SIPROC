<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResearcherEvent extends Model
{
    use HasFactory;

    /** Mismos valores que el CHECK ck_participation_type de la tabla. */
    public const TYPES = ['Ponente', 'Asistente', 'Organizador'];

    protected $table = 'researcher_event';
    protected $primaryKey = 'event_part_id';
    public $timestamps = false;

    protected $fillable = [
        'presentation_title',
        'participation_type',
        'event_id',
        'researcher_id',
    ];

    /**
     * Fila del selector de conferencistas: la persona, su tipo de participación y su ponencia.
     * Requiere cargar researcher.researchGroup.
     */
    public function toOption(): array
    {
        return [
            ...$this->researcher->toOption(),
            'participation_type' => $this->participation_type,
            'presentation_title' => $this->presentation_title,
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function researcher(): BelongsTo
    {
        return $this->belongsTo(Researcher::class, 'researcher_id', 'researcher_id');
    }
}

<?php

namespace App\Support;

/**
 * Tipología del producto según el modelo de medición de Minciencias. Cada tipo de publicación
 * pertenece a una. La lista es fija: un caso nuevo va también en el CHECK de publication_type.
 * El orden es el del menú y el del panel general.
 */
enum Typology: string
{
    case Generacion = 'generacion';
    case Desarrollo = 'desarrollo';
    case Apropiacion = 'apropiacion';
    case Divulgacion = 'divulgacion';
    case Formacion = 'formacion';

    /** Nombre de los tipos que nadie ha clasificado todavía. */
    public const NONE = 'Sin tipología';

    public function label(): string
    {
        return match ($this) {
            self::Generacion => 'Generación de nuevo conocimiento',
            self::Desarrollo => 'Desarrollo tecnológico e innovación',
            self::Apropiacion => 'Apropiación social del conocimiento',
            self::Divulgacion => 'Divulgación pública de la ciencia',
            self::Formacion => 'Formación de recurso humano',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Generacion => 'light-bulb',
            self::Desarrollo => 'cpu-chip',
            self::Apropiacion => 'user-group',
            self::Divulgacion => 'megaphone',
            self::Formacion => 'academic-cap',
        };
    }
}

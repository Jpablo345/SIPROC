<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Guardar la publicación con ese tipo borraría datos que ya tiene. La persona debe aceptarlo antes.
 */
class PublicationDataLossException extends RuntimeException
{
    /**
     * @param  array<int, array{label: string, value: string}>  $losses
     */
    public function __construct(public readonly string $typeName, public readonly array $losses)
    {
        parent::__construct("Guardar como {$typeName} borra datos de la publicación.");
    }
}

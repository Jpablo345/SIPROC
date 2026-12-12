<?php

namespace App\Support\Audit;

use Illuminate\Support\Carbon;

/**
 * Un movimiento de auditoría listo para mostrar, igual para las cuatro tablas.
 */
final readonly class AuditEntry
{
    /**
     * @param  string  $action  I (creó), U (modificó) o D (eliminó)
     * @param  list<array{label: string, before: ?string, after: ?string}>  $changes
     */
    public function __construct(
        public int $id,
        public ?Carbon $date,
        public string $action,
        public ?string $actor,
        public string $subject,
        public ?string $detail,
        public ?string $url,
        public array $changes,
        public ?string $note = null,
    ) {}
}

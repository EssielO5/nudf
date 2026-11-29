<?php

declare(strict_types=1);

namespace App\Payments;

use RuntimeException;

/**
 * Refus métier d'un reversement (ticket #84, ADR-019).
 */
final class SettlementRejected extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}

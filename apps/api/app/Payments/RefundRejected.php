<?php

declare(strict_types=1);

namespace App\Payments;

use RuntimeException;

/**
 * Refus métier d'un remboursement (ticket #84, ADR-019).
 *
 * Le contrôleur traduit le code et le statut dans l'enveloppe d'erreur
 * uniforme. Le service ne construit aucune réponse HTTP.
 */
final class RefundRejected extends RuntimeException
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

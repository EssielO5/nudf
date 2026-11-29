<?php

declare(strict_types=1);

namespace App\Payments;

use RuntimeException;

/**
 * Refus métier d'un paiement (ticket #82, ADR-032).
 *
 * Le contrôleur traduit le code et le statut dans l'enveloppe d'erreur
 * uniforme d'ADR-005. Le service de paiement ne construit aucune réponse HTTP.
 */
final class PaymentRejected extends RuntimeException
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

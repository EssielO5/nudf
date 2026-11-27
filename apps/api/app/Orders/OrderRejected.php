<?php

declare(strict_types=1);

namespace App\Orders;

use RuntimeException;

/**
 * Refus métier d'une commande (ticket #72, ADR-028).
 *
 * Le contrôleur traduit le code et le statut dans l'enveloppe d'erreur
 * uniforme d'ADR-005. Le service ne construit aucune réponse HTTP : les
 * règles restent testables sans framework.
 */
final class OrderRejected extends RuntimeException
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

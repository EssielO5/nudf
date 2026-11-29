<?php

declare(strict_types=1);

namespace App\Payments;

use App\Models\Payment;

/**
 * Résultat d'une relecture de statut de paiement (revue sécurité #83).
 *
 * `verified` distingue une lecture réellement confirmée par le prestataire
 * d'une panne ou d'un statut incohérent. Les chemins destructifs (expiration,
 * relance) refusent d'agir sur un résultat non vérifié ; la page de retour,
 * elle, garde le dernier statut connu et répond 200.
 */
final class PaymentRefreshResult
{
    public function __construct(
        public readonly Payment $payment,
        public readonly bool $verified,
    ) {}
}

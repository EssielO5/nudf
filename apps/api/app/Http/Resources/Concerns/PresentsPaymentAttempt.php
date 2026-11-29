<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

use App\Models\Payment;

/**
 * Résumé non sensible d'une tentative de paiement (revue sécurité #83).
 *
 * Partagé par la réponse complète de démarrage et la réponse minimale de
 * statut ou de relance, pour que les deux contrats ne divergent jamais sur le
 * statut, le montant ou le drapeau de remboursement. Aucun téléphone, aucune
 * référence prestataire brute et aucune donnée carte n'entre ici.
 *
 * @mixin Payment
 */
trait PresentsPaymentAttempt
{
    /**
     * @return array<string, mixed>
     */
    private function paymentAttemptFields(): array
    {
        return [
            'reference' => (string) $this->merchant_reference,
            'status' => (string) $this->status,
            'amount' => (int) $this->amount,
            'currency' => (string) $this->currency,
            'expires_at' => $this->expires_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'refund_required' => $this->refund_required_at !== null,
        ];
    }
}

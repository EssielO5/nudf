<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

/**
 * Résumé non sensible de la dernière tentative de paiement (ticket #82).
 *
 * Partagé par la commande publique et la commande restaurant pour que les
 * deux contrats ne divergent pas sur le statut, le montant ou le drapeau de
 * remboursement. L'URL de checkout et les URLs signées restent hors de ce
 * résumé.
 */
trait PresentsPaymentSummary
{
    /**
     * @return array<string, mixed>|null
     */
    private function paymentSummary(): ?array
    {
        if (! $this->relationLoaded('latestPayment') || $this->latestPayment === null) {
            return null;
        }

        $payment = $this->latestPayment;

        return [
            'reference' => (string) $payment->merchant_reference,
            'status' => (string) $payment->status,
            'amount' => (int) $payment->amount,
            'currency' => (string) $payment->currency,
            'expires_at' => $payment->expires_at?->toISOString(),
            'paid_at' => $payment->paid_at?->toISOString(),
            'refund_required' => $payment->requiresRefund(),
        ];
    }
}

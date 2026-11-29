<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Tentative de paiement exposée au navigateur (ticket #82, ADR-032).
 *
 * Le montant et la devise viennent du serveur. Les URLs de statut et de
 * nouvelle tentative sont signées et temporaires ; aucun téléphone, aucune
 * référence prestataire brute et aucune donnée carte n'est exposée.
 *
 * @mixin Payment
 */
final class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => (string) $this->merchant_reference,
            'status' => (string) $this->status,
            'amount' => (int) $this->amount,
            'currency' => (string) $this->currency,
            'checkout_url' => (string) $this->status === 'pending'
                ? $this->checkout_url
                : null,
            'expires_at' => $this->expires_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'refund_required' => $this->refund_required_at !== null,
            'status_url' => URL::temporarySignedRoute(
                'api.v1.payments.status',
                now()->addHours(2),
                ['payment' => (string) $this->merchant_reference],
            ),
            'retry_url' => URL::temporarySignedRoute(
                'api.v1.payments.retry',
                now()->addHours(2),
                ['payment' => (string) $this->merchant_reference],
            ),
        ];
    }
}

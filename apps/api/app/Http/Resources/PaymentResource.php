<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsPaymentAttempt;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Tentative de paiement exposée au navigateur au démarrage (ticket #82).
 *
 * Le montant et la devise viennent du serveur. Les URLs de statut et de
 * nouvelle tentative sont signées et temporaires ; aucun téléphone, aucune
 * référence prestataire brute et aucune donnée carte n'est exposée.
 *
 * @mixin Payment
 */
final class PaymentResource extends JsonResource
{
    use PresentsPaymentAttempt;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->paymentAttemptFields(),
            'checkout_url' => (string) $this->status === 'pending'
                ? $this->checkout_url
                : null,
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

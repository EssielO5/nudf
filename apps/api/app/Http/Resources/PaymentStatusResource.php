<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsPaymentAttempt;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Réponse minimale de statut ou de relance (revue sécurité #83).
 *
 * Le statut ne re-signe aucun lien : le navigateur conserve ceux reçus au
 * démarrage. Une relance renvoie seulement `checkout_url`, `status_url` et
 * `retry_url` de la nouvelle tentative, jamais le nom, l'adresse, les notes ou
 * les lignes de la commande.
 *
 * @mixin Payment
 */
final class PaymentStatusResource extends JsonResource
{
    use PresentsPaymentAttempt;

    public function __construct(
        Payment $resource,
        private readonly bool $withAttemptLinks = false,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $merchantReference = (string) $this->merchant_reference;

        return [
            ...$this->paymentAttemptFields(),
            'checkout_url' => $this->withAttemptLinks
                && (string) $this->status === 'pending'
                ? $this->checkout_url
                : null,
            'status_url' => $this->withAttemptLinks
                ? URL::temporarySignedRoute(
                    'api.v1.payments.status',
                    now()->addHours(2),
                    ['payment' => $merchantReference],
                )
                : null,
            'retry_url' => $this->withAttemptLinks
                ? URL::temporarySignedRoute(
                    'api.v1.payments.retry',
                    now()->addHours(2),
                    ['payment' => $merchantReference],
                )
                : null,
        ];
    }
}

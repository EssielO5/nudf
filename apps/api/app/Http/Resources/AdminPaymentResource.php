<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Paiement vu par le back-office admin (ticket #84).
 *
 * La ressource expose le moyen et le montant remboursable pour préparer une
 * demande. `card` est un libellé de moyen, jamais un numéro ni un CVV.
 *
 * @mixin Payment
 */
final class AdminPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Les remboursements affichés dans un paiement n'ont pas leur relation
        // inverse chargée : on la pose pour éviter une requête par ligne.
        $refunds = $this->refunds->each(
            fn ($refund) => $refund->setRelation('payment', $this->resource),
        );

        return [
            'id' => (int) $this->id,
            'reference' => (string) $this->merchant_reference,
            'status' => (string) $this->status,
            'method' => $this->method === null ? null : (string) $this->method,
            'amount' => (int) $this->amount,
            'currency' => (string) $this->currency,
            'paid_at' => $this->paid_at?->toISOString(),
            'refundable_amount' => $this->refundableAmount(),
            'refunds' => AdminRefundResource::collection($refunds),
        ];
    }
}

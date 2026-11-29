<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Remboursement vu par le back-office admin (ticket #84).
 *
 * L'admin a besoin de la référence de paiement, du canal, du statut et du
 * motif d'échec pour réconcilier. Le motif libre n'est pas recopié : il reste
 * sur la ligne `refunds`. Aucune donnée carte n'existe.
 *
 * @mixin Refund
 */
final class AdminRefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'payment_id' => (int) $this->payment_id,
            'reference' => (string) $this->reference,
            'payment_reference' => (string) $this->payment?->merchant_reference,
            'amount' => (int) $this->amount,
            'currency' => (string) $this->currency,
            'method' => (string) $this->method,
            'channel' => (string) $this->channel,
            'status' => (string) $this->status,
            'reason' => (string) $this->reason,
            'provider_reference' => $this->provider_reference,
            'failure_reason' => $this->failure_reason,
            'requested_at' => $this->created_at?->toISOString(),
            'processed_at' => $this->processed_at?->toISOString(),
        ];
    }
}

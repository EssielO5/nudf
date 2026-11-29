<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Remboursement visible par le client (ticket #84).
 *
 * Le client voit le montant, le moyen, le canal et le statut. Le motif libre,
 * l'identifiant admin, l'empreinte d'idempotence et la référence brute du
 * prestataire restent hors de cette réponse.
 *
 * @mixin Refund
 */
final class RefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => (string) $this->reference,
            'amount' => (int) $this->amount,
            'currency' => (string) $this->currency,
            'method' => (string) $this->method,
            'channel' => (string) $this->channel,
            'status' => (string) $this->status,
            'requested_at' => $this->created_at?->toISOString(),
            'processed_at' => $this->processed_at?->toISOString(),
        ];
    }
}

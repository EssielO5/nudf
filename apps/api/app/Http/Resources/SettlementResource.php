<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Settlement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Reversement restaurant exposé au back-office (ticket #84).
 *
 * Aucune coordonnée bancaire n'est stockée ni exposée. Les montants sont en
 * centimes XOF.
 *
 * @mixin Settlement
 */
final class SettlementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'reference' => (string) $this->reference,
            'restaurant' => [
                'id' => (int) $this->restaurant_id,
                'name' => (string) $this->restaurant?->name,
            ],
            'gross_amount' => (int) $this->gross_amount,
            'fee_amount' => (int) $this->fee_amount,
            'net_amount' => (int) $this->net_amount,
            'currency' => (string) $this->currency,
            'payment_count' => (int) $this->payment_count,
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'notes' => $this->notes,
            'recorded_at' => $this->created_at?->toISOString(),
        ];
    }
}

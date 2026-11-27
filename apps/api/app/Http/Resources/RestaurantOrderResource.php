<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\BuildsOrderTimeline;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Commande vue par son restaurant (ticket #73, ADR-028).
 *
 * Le restaurant a besoin de joindre le client : le téléphone est donc complet
 * et l'identifiant interne est exposé pour les routes d'action. Cette
 * ressource n'est servie que derrière la Policy et le périmètre du restaurant
 * connecté, jamais par une route publique.
 */
final class RestaurantOrderResource extends JsonResource
{
    use BuildsOrderTimeline;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $restaurant = $this->restaurant;

        return [
            'id' => (int) $this->id,
            'reference' => $this->reference,
            'status' => (string) $this->status,
            'fulfillment_type' => (string) $this->fulfillment_type,
            'payment_method' => $this->payment_method,
            'payment_status' => (string) $this->payment_status,
            'is_guest' => $this->client_id === null,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->delivery_phone,
            'delivery_address' => $this->delivery_address,
            'delivery_notes' => $this->delivery_notes,
            'cancellation_reason' => $this->cancellation_reason,
            'subtotal' => (int) $this->subtotal,
            'delivery_fee' => (int) $this->delivery_fee,
            'total' => (int) $this->total,
            'currency' => (string) $this->currency,
            'restaurant' => [
                'id' => $restaurant->id,
                'name' => $restaurant->name,
                'slug' => $restaurant->slug,
                'phone' => $restaurant->phone,
                'address' => $restaurant->address,
                'city' => $restaurant->city,
                'delivery_fee' => (int) $restaurant->delivery_fee,
            ],
            'items' => $this->items->map(static fn ($item): array => [
                'dish_id' => (int) $item->dish_id,
                'dish_name' => $item->dish_name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (int) $item->unit_price,
                'total_price' => (int) $item->total_price,
            ])->values()->all(),
            'timeline' => $this->orderTimeline($this->resource),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

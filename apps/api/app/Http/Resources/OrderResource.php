<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Commande invitée exposée par l'API publique (ticket #72, ADR-028).
 *
 * Aucun identifiant interne, aucun `client_id`, aucune clé d'idempotence et
 * aucun téléphone en clair. La référence publique suffit au client ; le
 * numéro est masqué car il a déjà été saisi.
 */
final class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $restaurant = $this->restaurant;

        return [
            'reference' => $this->reference,
            'status' => (string) $this->status,
            'fulfillment_type' => (string) $this->fulfillment_type,
            'payment_method' => $this->payment_method,
            'payment_status' => (string) $this->payment_status,
            'is_guest' => $this->client_id === null,
            'customer_name' => $this->customer_name,
            'customer_phone' => PhoneNumber::mask((string) $this->delivery_phone),
            'delivery_address' => $this->delivery_address,
            'delivery_notes' => $this->delivery_notes,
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
            'timeline' => $this->timeline(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /**
     * Jalons disponibles dans le schéma actuel (ADR-028, mapping des statuts).
     *
     * Le lot 4-2 ajoutera l'acceptation et le refus. Le suivi reste lisible
     * dès aujourd'hui pour une commande cash en attente.
     *
     * @return list<array{status: string, at: string}>
     */
    private function timeline(): array
    {
        $steps = [
            ['status' => 'pending', 'at' => $this->created_at],
            ['status' => 'confirmed', 'at' => $this->confirmed_at],
            ['status' => 'ready', 'at' => $this->prepared_at],
            ['status' => 'delivered', 'at' => $this->delivered_at],
            ['status' => 'cancelled', 'at' => $this->cancelled_at],
        ];

        $timeline = [];

        foreach ($steps as $step) {
            if ($step['at'] === null) {
                continue;
            }

            $timeline[] = [
                'status' => $step['status'],
                'at' => $step['at']->toISOString(),
            ];
        }

        return $timeline;
    }
}

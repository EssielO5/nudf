<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsOrderRestaurant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne de la liste admin des commandes (ticket #75).
 *
 * La liste sert à repérer une commande pour le support, pas à exposer le
 * dossier client : aucun nom, aucune coordonnée, aucune note, aucune ligne de
 * commande. Le détail et la révélation explicite portent les champs restants.
 */
final class AdminOrderSummaryResource extends JsonResource
{
    use PresentsOrderRestaurant;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'reference' => $this->reference,
            'status' => (string) $this->status,
            'fulfillment_type' => (string) $this->fulfillment_type,
            'payment_method' => $this->payment_method,
            'payment_status' => (string) $this->payment_status,
            'is_guest' => $this->client_id === null,
            'total' => (int) $this->total,
            'currency' => (string) $this->currency,
            'restaurant' => $this->orderRestaurant(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

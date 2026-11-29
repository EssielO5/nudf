<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\BuildsOrderTimeline;
use App\Http\Resources\Concerns\PresentsOrderItems;
use App\Http\Resources\Concerns\PresentsOrderRestaurant;
use App\Http\Resources\Concerns\PresentsPaymentSummary;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Commande invitée exposée par l'API publique (tickets #72 et #73, ADR-028).
 *
 * Aucun identifiant interne, aucun `client_id`, aucune clé d'idempotence et
 * aucun téléphone en clair. La référence publique suffit au client ; le
 * numéro est masqué car il a déjà été saisi. Le motif d'annulation est
 * affiché car il explique l'état courant au client.
 */
final class OrderResource extends JsonResource
{
    use BuildsOrderTimeline;
    use PresentsOrderItems;
    use PresentsOrderRestaurant;
    use PresentsPaymentSummary;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'status' => (string) $this->status,
            'fulfillment_type' => (string) $this->fulfillment_type,
            'payment_method' => $this->payment_method,
            'payment_status' => (string) $this->payment_status,
            'paid_at' => $this->paid_at?->toISOString(),
            'payment' => $this->paymentSummary(),
            'payment_start_url' => $this->paymentStartUrl(),
            'refunds' => RefundResource::collection($this->refunds),
            'is_guest' => $this->client_id === null,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->delivery_phone === null
                ? null
                : PhoneNumber::mask((string) $this->delivery_phone),
            'delivery_address' => $this->delivery_address,
            'delivery_notes' => $this->delivery_notes,
            'cancellation_reason' => $this->cancellation_reason,
            'subtotal' => (int) $this->subtotal,
            'delivery_fee' => (int) $this->delivery_fee,
            'total' => (int) $this->total,
            'currency' => (string) $this->currency,
            'restaurant' => $this->orderRestaurant(),
            'items' => $this->orderItems(),
            'timeline' => $this->orderTimeline($this->resource),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /**
     * URL signée et temporaire qui autorise le démarrage du paiement sans
     * exposer le téléphone. Elle n'existe que pour une commande en ligne qui
     * n'est ni payée ni annulée.
     */
    private function paymentStartUrl(): ?string
    {
        if ((string) $this->payment_method !== 'mobile_money'
            || in_array((string) $this->status, ['cancelled', 'delivered'], true)
            || $this->paid_at !== null
            || $this->isPaymentSuccessful()) {
            return null;
        }

        return URL::temporarySignedRoute(
            'api.v1.payments.start',
            now()->addHours(2),
            ['order' => (string) $this->reference],
        );
    }
}

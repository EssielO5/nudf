<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\BuildsOrderTimeline;
use App\Http\Resources\Concerns\PresentsOrderItems;
use App\Http\Resources\Concerns\PresentsOrderRestaurant;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Détail admin d'une commande (ticket #75, ADR-022).
 *
 * Les coordonnées du client sont masquées par défaut : le téléphone garde sa
 * forme masquée, l'adresse, la note et le motif d'annulation restent absents.
 * `personal_data` indique quels champs existent mais sont cachés, pour que
 * l'écran affiche « masqué » plutôt qu'une valeur inventée. La révélation passe
 * par une action explicite et auditée ; aucune valeur personnelle n'entre dans
 * le journal.
 */
final class AdminOrderResource extends JsonResource
{
    use BuildsOrderTimeline;
    use PresentsOrderItems;
    use PresentsOrderRestaurant;

    public function __construct(mixed $resource, private readonly bool $revealPersonalData = false)
    {
        parent::__construct($resource);
    }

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
            'payments' => AdminPaymentResource::collection($this->payments),
            'is_guest' => $this->client_id === null,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->delivery_phone === null
                ? null
                : ($this->revealPersonalData
                    ? $this->delivery_phone
                    : PhoneNumber::mask((string) $this->delivery_phone)),
            'delivery_address' => $this->revealPersonalData ? $this->delivery_address : null,
            'delivery_notes' => $this->revealPersonalData ? $this->delivery_notes : null,
            'cancellation_reason' => $this->revealPersonalData ? $this->cancellation_reason : null,
            'subtotal' => (int) $this->subtotal,
            'delivery_fee' => (int) $this->delivery_fee,
            'total' => (int) $this->total,
            'currency' => (string) $this->currency,
            'restaurant' => $this->orderRestaurant(),
            'items' => $this->orderItems(),
            'timeline' => $this->orderTimeline($this->resource),
            'personal_data' => [
                'revealed' => $this->revealPersonalData,
                'masked_fields' => $this->maskedFields(),
            ],
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Champs personnels réellement renseignés et encore cachés.
     *
     * @return list<string>
     */
    private function maskedFields(): array
    {
        return $this->revealPersonalData
            ? []
            : $this->resource->personalDataFields();
    }
}

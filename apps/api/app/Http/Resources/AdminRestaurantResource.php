<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche restaurant vue par un admin (ticket #60).
 *
 * Ajoute le propriétaire pour que l'admin puisse vérifier une demande et le
 * joindre. Aucune donnée de paiement ni de session n'entre ici.
 */
final class AdminRestaurantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'cuisine_type' => $this->cuisine_type,
            'price_range' => $this->price_range,
            'is_active' => (bool) $this->is_active,
            'is_verified' => (bool) $this->is_verified,
            'is_demo' => (bool) $this->is_demo,
            'onboarding_status' => $this->onboarding_status?->value ?? 'pending',
            'onboarding_reason' => $this->onboarding_reason,
            'onboarding_reviewed_at' => $this->onboarding_reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'owner' => $this->whenLoaded('owner', fn (): ?array => $this->owner === null ? null : [
                'id' => $this->owner->id,
                'name' => $this->owner->name,
                'email' => $this->owner->email,
                'phone' => $this->owner->phone,
            ]),
        ];
    }
}

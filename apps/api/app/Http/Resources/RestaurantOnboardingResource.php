<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche vue par son restaurateur pendant l'onboarding (ticket #60).
 *
 * Contrat privé : il porte le statut, le motif de refus ou de suspension et
 * la date de traitement. Il n'expose jamais l'identifiant du compte admin qui
 * a pris la décision (l'audit le garde).
 */
final class RestaurantOnboardingResource extends JsonResource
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
            'onboarding_status' => $this->onboarding_status?->value ?? 'pending',
            'onboarding_reason' => $this->onboarding_reason,
            'onboarding_reviewed_at' => $this->onboarding_reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

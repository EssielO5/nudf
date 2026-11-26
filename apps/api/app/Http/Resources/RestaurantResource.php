<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestaurantResource extends JsonResource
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
            // Suivi #68 : confirmer que l'email du restaurant est un contact
            // public ; sinon le retirer de la réponse publique.
            'email' => $this->email,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'cuisine_type' => $this->cuisine_type,
            'price_range' => $this->price_range,
            'cover_image' => $this->cover_image,
            'logo' => $this->logo,
            'opening_hours' => $this->opening_hours === []
                ? (object) []
                : $this->opening_hours,
            'rating_average' => (float) $this->rating_average,
            'rating_count' => $this->rating_count,
            'views_count' => (int) $this->views_count,
            'clicks_count' => (int) $this->clicks_count,
            'is_verified' => (bool) $this->is_verified,
            'is_active' => (bool) $this->is_active,
            'is_demo' => (bool) $this->is_demo,
            'card_variant' => $this->card_variant->value,
            'menu_variant' => $this->menu_variant->value,
            'menu_updated_at' => $this->menu_updated_at?->toISOString(),
            'freshness_days' => $this->menu_updated_at !== null
                ? (int) abs(now()->startOfDay()->diffInDays((clone $this->menu_updated_at)->startOfDay()))
                : null,
            $this->mergeWhen(isset($this->distance_m), [
                'distance_m' => round((float) $this->distance_m, 1),
            ]),
        ];
    }
}

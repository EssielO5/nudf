<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/**
 * Fiche privée du restaurateur (ticket #61).
 *
 * Contrat de `GET/PUT /api/v1/restaurant/profile` : champs éditables,
 * position `lat`/`lng`, horaires et statut d'onboarding. Le propriétaire, le
 * réviseur admin, la géométrie brute et les drapeaux de démonstration restent
 * hors de la réponse.
 */
final class RestaurantProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $point = DB::selectOne(
            'SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM restaurants WHERE id = ?',
            [$this->id],
        );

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
            // Position de la fiche, donnée publique (ticket #67, ADR-002).
            'lat' => $point?->lat === null ? null : round((float) $point->lat, 7),
            'lng' => $point?->lng === null ? null : round((float) $point->lng, 7),
            'cuisine_type' => $this->cuisine_type,
            'price_range' => $this->price_range,
            'delivery_fee' => (int) $this->delivery_fee,
            'cover_image' => MediaUrl::absolute($this->cover_image),
            'logo' => MediaUrl::absolute($this->logo),
            'opening_hours' => $this->opening_hours === []
                ? (object) []
                : $this->opening_hours,
            'onboarding_status' => $this->onboarding_status?->value ?? 'pending',
            'is_active' => (bool) $this->is_active,
            // Source unique de la visibilité publique (ADR-027) : le web ne
            // réimplémente pas la règle `approved` + `is_active`.
            'is_public' => $this->isPubliclyVisible(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

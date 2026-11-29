<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Plan exposé au back-office admin (ADR-033).
 *
 * Le prix et les limites sont des données d'exploitation. Aucune donnée de
 * paiement, aucun secret et aucune clé de prestataire.
 *
 * @mixin Plan
 */
final class AdminPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'code' => (string) $this->code,
            'name' => (string) $this->name,
            'price' => (int) $this->price,
            'currency' => (string) $this->currency,
            'period' => (string) $this->period,
            'is_free' => $this->isFree(),
            'limits' => (object) ($this->limits ?? []),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

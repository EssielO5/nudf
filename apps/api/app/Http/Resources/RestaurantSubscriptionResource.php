<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Subscriptions\CurrentSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Abonnement courant vu par le restaurateur (ADR-033).
 *
 * Lecture seule : statut, période et plan. Aucune référence de paiement, aucun
 * secret, aucune coordonnée bancaire.
 *
 * @mixin CurrentSubscription
 */
final class RestaurantSubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'plan' => new PlanSummaryResource($this->plan),
            'status' => $this->status->value,
            'is_active' => $this->isActive,
            'billing' => 'none',
            'starts_at' => $this->startsAt?->toISOString(),
            'ends_at' => $this->endsAt?->toISOString(),
        ];
    }
}

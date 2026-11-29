<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Subscriptions\CurrentSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Plan affiché dans le tableau de bord restaurateur (ADR-033).
 *
 * `billing: none` interdit toute facturation automatique dans ce contrat.
 * Aucune donnée de paiement n'entre dans cette réponse.
 *
 * @mixin CurrentSubscription
 */
final class RestaurantPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => (string) $this->plan->code,
            'name' => (string) $this->plan->name,
            'price' => (int) $this->plan->price,
            'currency' => (string) $this->plan->currency,
            'period' => (string) $this->plan->period,
            'is_free' => $this->plan->isFree(),
            'billing' => 'none',
            'status' => $this->status->value,
        ];
    }
}

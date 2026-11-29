<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Résumé public d'un plan (ADR-033).
 *
 * Le code, le nom, le prix et la période suffisent au restaurateur. Aucune
 * donnée de paiement, aucun secret et aucun identifiant de transaction.
 *
 * @mixin Plan
 */
final class PlanSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => (string) $this->code,
            'name' => (string) $this->name,
            'price' => (int) $this->price,
            'currency' => (string) $this->currency,
            'period' => (string) $this->period,
            'is_free' => $this->isFree(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Plat du menu privé du restaurateur (ticket #62).
 *
 * Même contrat que le plat public, plus l'identifiant de catégorie dont
 * l'éditeur a besoin pour rattacher un plat. Le contrat public reste inchangé.
 */
final class RestaurantDishResource extends DishResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'category_id' => $this->category_id === null ? null : (int) $this->category_id,
        ] + parent::toArray($request);
    }
}

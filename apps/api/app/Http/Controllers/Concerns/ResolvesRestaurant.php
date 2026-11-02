<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Restaurant;

/**
 * Garde-fou partagé des routes qui ciblent un restaurant par slug.
 *
 * Toute absence renvoie l'enveloppe `RESTAURANT_NOT_FOUND` du catalogue
 * d'erreurs (docs/annexes/error-codes.md), jamais le 404 générique de
 * Laravel (`RESOURCE_NOT_FOUND`).
 */
trait ResolvesRestaurant
{
    use AbortsWithErrorCode;

    protected function findRestaurantOrFail(string $slug, bool $activeOnly = false): Restaurant
    {
        $restaurant = Restaurant::where('slug', $slug)->first();

        if ($restaurant === null || ($activeOnly && ! $restaurant->is_active)) {
            $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
        }

        return $restaurant;
    }
}

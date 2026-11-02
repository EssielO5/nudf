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
    protected function findRestaurantOrFail(string $slug, bool $activeOnly = false): Restaurant
    {
        $restaurant = Restaurant::where('slug', $slug)->first();

        if ($restaurant === null || ($activeOnly && ! $restaurant->is_active)) {
            abort(response()->json([
                'error' => [
                    'code' => 'RESTAURANT_NOT_FOUND',
                    'message' => 'Restaurant introuvable.',
                    'details' => [],
                ],
            ], 404));
        }

        return $restaurant;
    }
}

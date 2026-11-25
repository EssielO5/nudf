<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Restaurant;

/**
 * Garde-fou partagé des routes qui ciblent un restaurant par slug.
 *
 * Deux niveaux : une fiche active est accessible à son propriétaire par le
 * lien magique signé, même avant validation ; les routes publiques exigent en
 * plus `onboarding_status = approved` (ticket #60, ADR-027). Un slug inconnu,
 * désactivé ou non approuvé répond 404 `RESTAURANT_NOT_FOUND`.
 *
 * Toute absence renvoie l'enveloppe `RESTAURANT_NOT_FOUND` du catalogue
 * d'erreurs (docs/annexes/error-codes.md), jamais le 404 générique de
 * Laravel (`RESOURCE_NOT_FOUND`).
 */
trait ResolvesRestaurant
{
    use AbortsWithErrorCode;

    protected function findRestaurantOrFail(string $slug): Restaurant
    {
        $restaurant = Restaurant::where('slug', $slug)->first();

        if ($restaurant === null || ! $restaurant->is_active) {
            $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
        }

        return $restaurant;
    }

    protected function findApprovedRestaurantOrFail(string $slug): Restaurant
    {
        $restaurant = $this->findRestaurantOrFail($slug);

        if (! $restaurant->isPubliclyVisible()) {
            $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
        }

        return $restaurant;
    }
}

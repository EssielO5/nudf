<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Restaurant;
use App\Models\User;

/**
 * Règles de lecture et d'écriture du restaurant (tickets #48, #60).
 *
 * Un restaurateur ne voit et ne soumet que son restaurant. Un admin consulte
 * les demandes et prend les décisions d'onboarding. Un client n'a accès à
 * aucune de ces routes.
 *
 * Le rôle est lu dans le miroir Spatie, comme le middleware `role:*`
 * (ADR-026) : la Policy et le middleware ne peuvent pas diverger.
 */
final class RestaurantPolicy
{
    public function viewStats(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    public function submitOnboarding(User $user): bool
    {
        return $user->hasRole('restaurant');
    }

    public function viewOnboarding(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    /**
     * Lecture de la fiche privée et de ses horaires (ticket #61).
     */
    public function viewProfile(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    /**
     * Écriture de la fiche privée et de ses horaires (ticket #61).
     */
    public function updateProfile(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    public function viewAnyOnboarding(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function reviewOnboarding(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Seul le restaurateur propriétaire agit sur sa fiche. Le rôle est lu dans
     * le miroir Spatie pour rester aligné sur le middleware `role:restaurant`.
     */
    private function ownsRestaurant(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRole('restaurant')
            && (int) $restaurant->owner_id === (int) $user->id;
    }
}

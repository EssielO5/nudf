<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\Restaurant;
use App\Models\User;

/**
 * Règle unique de propriété d'une fiche restaurant (ADR-026).
 *
 * Le rôle est lu dans le miroir Spatie, comme le middleware `role:restaurant`.
 * Partagée par les Policies restaurant, catégorie et plat pour qu'elles ne
 * puissent pas diverger.
 */
trait OwnsRestaurant
{
    private function ownsRestaurant(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRole('restaurant')
            && (int) $restaurant->owner_id === (int) $user->id;
    }
}

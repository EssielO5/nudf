<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Dish;
use App\Models\Restaurant;
use App\Models\User;
use App\Policies\Concerns\OwnsRestaurant;

/**
 * Autorisation des plats du menu (ticket #62).
 *
 * Un restaurateur ne lit et ne modifie que les plats de sa propre fiche. Le
 * rôle est lu dans le miroir Spatie, comme le middleware `role:restaurant`.
 */
final class DishPolicy
{
    use OwnsRestaurant;

    public function viewAny(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    public function view(User $user, Dish $dish): bool
    {
        return $this->ownsDish($user, $dish);
    }

    public function create(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    public function update(User $user, Dish $dish): bool
    {
        return $this->ownsDish($user, $dish);
    }

    public function delete(User $user, Dish $dish): bool
    {
        return $this->ownsDish($user, $dish);
    }

    public function toggleAvailability(User $user, Dish $dish): bool
    {
        return $this->ownsDish($user, $dish);
    }

    private function ownsDish(User $user, Dish $dish): bool
    {
        $restaurant = $dish->restaurant;

        return $restaurant !== null && $this->ownsRestaurant($user, $restaurant);
    }
}

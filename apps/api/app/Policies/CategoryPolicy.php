<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Category;
use App\Models\Restaurant;
use App\Models\User;
use App\Policies\Concerns\OwnsRestaurant;

/**
 * Autorisation des catégories du menu (ticket #62).
 *
 * Un restaurateur ne lit et ne modifie que les catégories de sa propre fiche.
 * Le rôle est lu dans le miroir Spatie, comme le middleware `role:restaurant`
 * (ADR-026) : la Policy et le middleware ne peuvent pas diverger.
 */
final class CategoryPolicy
{
    use OwnsRestaurant;

    public function viewAny(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    public function view(User $user, Category $category): bool
    {
        return $this->ownsCategory($user, $category);
    }

    public function create(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    public function reorder(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    public function update(User $user, Category $category): bool
    {
        return $this->ownsCategory($user, $category);
    }

    public function delete(User $user, Category $category): bool
    {
        return $this->ownsCategory($user, $category);
    }

    private function ownsCategory(User $user, Category $category): bool
    {
        $restaurant = $category->restaurant;

        return $restaurant !== null && $this->ownsRestaurant($user, $restaurant);
    }
}

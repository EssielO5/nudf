<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Restaurant;
use App\Models\User;

/**
 * Regles de lecture du restaurant (ticket #48).
 *
 * Un restaurateur ne voit que son restaurant. Un client, un visiteur et un
 * admin (pour l'instant) n'ont pas acces aux statistiques privees.
 *
 * Le role lu est la colonne `users.role`, source actuelle avant le lot des
 * comptes (ADR-018). La Policy centralise ce controle : le passage a Spatie
 * Permission n'aura pas a toucher le controleur ni les routes.
 */
final class RestaurantPolicy
{
    public function viewStats(User $user, Restaurant $restaurant): bool
    {
        return $user->role === 'restaurant'
            && (int) $restaurant->owner_id === (int) $user->id;
    }
}

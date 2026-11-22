<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Restaurant;
use App\Models\User;

/**
 * Règles de lecture du restaurant (ticket #48).
 *
 * Un restaurateur ne voit que son restaurant. Un client, un visiteur et un
 * admin (pour l'instant) n'ont pas accès aux statistiques privées.
 *
 * Le rôle lu est la colonne `users.role`, source actuelle avant le lot des
 * comptes (ADR-018). La Policy centralise ce contrôle : le passage à Spatie
 * Permission n'aura pas à toucher le contrôleur ni les routes.
 */
final class RestaurantPolicy
{
    public function viewStats(User $user, Restaurant $restaurant): bool
    {
        return $user->role === 'restaurant'
            && (int) $restaurant->owner_id === (int) $user->id;
    }
}

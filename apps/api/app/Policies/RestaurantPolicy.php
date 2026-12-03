<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Restaurant;
use App\Models\User;
use App\Policies\Concerns\OwnsRestaurant;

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
    use OwnsRestaurant;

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

    /**
     * Lecture du menu privé (ticket #62).
     */
    public function viewMenu(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    /**
     * Liste et traitement des commandes du restaurant (ticket #73).
     */
    public function viewOrders(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    /**
     * Vérification explicite du menu du jour (ticket #62, ADR-010).
     */
    public function verifyMenu(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    /**
     * Lecture du plan et du statut d'abonnement (ticket #85, ADR-033).
     */
    public function viewSubscription(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    /**
     * Souscription d'une offre payante en mode démo (ADR-035) : le
     * propriétaire de la fiche, jamais un autre compte.
     */
    public function purchaseSubscription(User $user, Restaurant $restaurant): bool
    {
        return $this->ownsRestaurant($user, $restaurant);
    }

    /**
     * Vérification du droit d'assigner un plan avant chargement de la fiche
     * (ticket #85, ADR-033). Elle évite qu'une régression du middleware de
     * rôle transforme l'ordre « 403 puis 404 » en oracle d'énumération.
     */
    public function assignAnyPlan(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Assignation d'un plan réservée à l'admin (ticket #85, ADR-033).
     */
    public function assignPlan(User $user, Restaurant $restaurant): bool
    {
        return $this->assignAnyPlan($user);
    }

    public function viewAnyOnboarding(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function reviewOnboarding(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRole('admin');
    }
}

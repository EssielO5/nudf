<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Policies\Concerns\OwnsRestaurant;

/**
 * Autorisation des commandes du restaurant (ticket #73, ADR-022).
 *
 * Une commande n'appartient qu'à son restaurant : le propriétaire de la fiche
 * peut la lire et faire avancer son statut. Les clients, admins et autres
 * restaurateurs sont refusés ; le contrôleur restreint en plus la requête au
 * restaurant connecté, ce qui renvoie 404 au lieu de révéler l'existence d'une
 * commande d'un autre restaurant.
 */
final class OrderPolicy
{
    use OwnsRestaurant;

    public function view(User $user, Order $order): bool
    {
        $restaurant = $order->restaurant;

        // La relation inclut les fiches supprimées logiquement, pour
        // l'historique admin et le suivi public. Un ancien propriétaire ne doit
        // pas retrouver l'accès à ses commandes par ce biais : la fiche doit
        // être vivante pour lire ou faire avancer une commande.
        return $restaurant !== null
            && ! $restaurant->trashed()
            && $this->ownsRestaurant($user, $restaurant);
    }

    public function updateStatus(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }

    /**
     * Back-office admin en lecture seule (ticket #75).
     *
     * Un admin voit toutes les commandes pour le support, mais ne peut ni les
     * accepter, ni les modifier : seuls `viewAnyAsAdmin`, `viewAsAdmin` et
     * `revealPersonalDataAsAdmin` sont exposés. Le middleware `role:admin`
     * reste la première barrière ; la Policy est la seconde.
     */
    public function viewAnyAsAdmin(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function viewAsAdmin(User $user, Order $order): bool
    {
        return $user->hasRole('admin');
    }

    public function revealPersonalDataAsAdmin(User $user, Order $order): bool
    {
        return $user->hasRole('admin');
    }
}

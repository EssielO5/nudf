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
        return $order->restaurant !== null
            && $this->ownsRestaurant($user, $order->restaurant);
    }

    public function updateStatus(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }
}

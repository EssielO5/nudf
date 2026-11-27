<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Policies\Concerns\OwnsRestaurant;

/**
 * Autorisation des commandes (tickets #73 et #74, ADR-022).
 *
 * Une commande n'appartient qu'à son restaurant ou au client qui l'a créée.
 * Le contrôleur restreint en plus chaque requête à son périmètre, ce qui
 * renvoie 404 au lieu de révéler l'existence d'une commande d'un autre acteur.
 * Les actions de statut restent réservées au restaurant.
 */
final class OrderPolicy
{
    use OwnsRestaurant;

    public function view(User $user, Order $order): bool
    {
        if ($user->hasRole('client')) {
            return $order->client_id !== null
                && (int) $order->client_id === (int) $user->id;
        }

        return $this->canManageRestaurant($user, $order);
    }

    /**
     * Création d'une commande liée à un compte (ticket #74). La route porte
     * déjà `role:client` ; cette Policy est la seconde barrière.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('client');
    }

    /**
     * Annulation d'une commande de compte avant acceptation (ticket #74).
     * La machine à états vérifie ensuite le statut et le délai.
     */
    public function cancelAsClient(User $user, Order $order): bool
    {
        return $user->hasRole('client')
            && $order->client_id !== null
            && (int) $order->client_id === (int) $user->id;
    }

    public function updateStatus(User $user, Order $order): bool
    {
        return $this->canManageRestaurant($user, $order);
    }

    private function canManageRestaurant(User $user, Order $order): bool
    {
        return $order->restaurant !== null
            && $this->ownsRestaurant($user, $order->restaurant);
    }
}

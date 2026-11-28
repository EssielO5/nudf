<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Policies\Concerns\OwnsRestaurant;

/**
 * Autorisation des commandes (tickets #73, #74 et #75, ADR-022).
 *
 * Une commande n'appartient qu'à son restaurant ou au client qui l'a créée.
 * Le contrôleur restreint en plus chaque requête à son périmètre, ce qui
 * renvoie 404 au lieu de révéler l'existence d'une commande d'un autre acteur.
 * Les actions de statut restent réservées au restaurant. L'admin dispose d'une
 * lecture seule pour le support.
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
        $restaurant = $order->restaurant;

        // La relation inclut les fiches supprimées logiquement, pour
        // l'historique admin et le suivi public. Un ancien propriétaire ne doit
        // pas retrouver l'accès à ses commandes par ce biais : la fiche doit
        // être vivante pour lire ou faire avancer une commande.
        return $restaurant !== null
            && ! $restaurant->trashed()
            && $this->ownsRestaurant($user, $restaurant);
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

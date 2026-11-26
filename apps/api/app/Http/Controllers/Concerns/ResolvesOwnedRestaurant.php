<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Résolution de la fiche du restaurateur connecté (ticket #62).
 *
 * Les routes de gestion du menu ne portent aucun identifiant de restaurant :
 * la cible est toujours la fiche du compte, donc aucun IDOR ne peut viser une
 * autre fiche. La Policy reste une seconde barrière sur chaque catégorie et
 * chaque plat.
 */
trait ResolvesOwnedRestaurant
{
    use AbortsWithErrorCode;

    protected function resolveOwnedRestaurant(User $user): Restaurant
    {
        $restaurant = $user->restaurants()->orderBy('id')->first();

        if ($restaurant === null) {
            $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
        }

        return $restaurant;
    }

    /**
     * Résout la fiche du compte et applique la Policy du modèle visé.
     *
     * @param  class-string  $policyModel
     */
    protected function resolveOwnedRestaurantFor(
        User $user,
        string $ability,
        string $policyModel,
    ): Restaurant {
        $restaurant = $this->resolveOwnedRestaurant($user);

        if (! Gate::forUser($user)->allows($ability, [$policyModel, $restaurant])) {
            $this->abortForbidden();
        }

        return $restaurant;
    }
}

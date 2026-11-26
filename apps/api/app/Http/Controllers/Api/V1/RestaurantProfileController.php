<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateRestaurantProfileRequest;
use App\Http\Resources\RestaurantProfileResource;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Fiche et horaires du restaurateur connecté (ticket #61).
 *
 * Aucune route ne prend d'identifiant de restaurant : la cible est toujours la
 * fiche du compte, donc aucun IDOR possible. La Policy reste une seconde
 * barrière d'autorisation, comme pour les statistiques et l'onboarding.
 *
 * Le slug n'est jamais régénéré : un changement de nom ne casse pas les liens
 * publics déjà partagés. Le pays et les drapeaux serveur restent hors du
 * formulaire.
 *
 * Suivi #68 : les changements de nom et de description d'une fiche approuvée
 * sont publiés immédiatement ; la re-modération reste à décider.
 */
final class RestaurantProfileController extends Controller
{
    use AbortsWithErrorCode;

    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'name',
        'description',
        'phone',
        'email',
        'address',
        'city',
        'cuisine_type',
        'price_range',
        'opening_hours',
    ];

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->ownedRestaurant($user, 'viewProfile');

        return response()->json([
            'restaurant' => new RestaurantProfileResource($restaurant),
        ]);
    }

    public function update(UpdateRestaurantProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->ownedRestaurant($user, 'updateProfile');

        $data = Arr::only($request->validated(), self::EDITABLE_FIELDS);

        // Une seule sauvegarde : l'observateur d'audit écrit un événement
        // unique avec l'avant et l'après de tous les champs modifiés.
        $restaurant->fill($data)->save();

        return response()->json([
            'restaurant' => new RestaurantProfileResource($restaurant->fresh()),
        ]);
    }

    private function ownedRestaurant(User $user, string $ability): Restaurant
    {
        $restaurant = $user->restaurants()->orderBy('id')->first();

        if ($restaurant === null) {
            $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
        }

        if (! Gate::forUser($user)->allows($ability, $restaurant)) {
            $this->abortForbidden();
        }

        return $restaurant;
    }
}

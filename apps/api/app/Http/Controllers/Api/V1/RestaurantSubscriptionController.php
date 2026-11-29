<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesOwnedRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Resources\RestaurantSubscriptionResource;
use App\Models\Restaurant;
use App\Models\User;
use App\Subscriptions\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Plan et statut d'abonnement du restaurateur connecté (ticket #85, ADR-033).
 *
 * Route strictement en lecture : aucun identifiant de restaurant dans l'URL,
 * aucune écriture possible. Le plan gratuit est renvoyé par défaut même sans
 * ligne d'abonnement.
 */
final class RestaurantSubscriptionController extends Controller
{
    use ResolvesOwnedRestaurant;

    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor(
            $user,
            'viewSubscription',
            Restaurant::class,
        );

        return response()->json([
            'subscription' => new RestaurantSubscriptionResource(
                $this->subscriptions->current($restaurant),
            ),
        ]);
    }
}

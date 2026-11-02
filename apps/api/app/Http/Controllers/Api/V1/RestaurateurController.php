<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\DishResource;
use App\Http\Resources\RestaurantResource;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Services\MagicLinkGenerator;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RestaurateurController extends Controller
{
    /**
     * Lecture signée de l'écran restaurateur (ADR-010, ticket #33).
     *
     * Ne compte jamais `views_count` : la visite du Restaurateur n'est pas
     * une visite de la fiche publique (cf. ADR-013 et US 31 du parent #25).
     */
    public function show(Request $request, MagicLinkGenerator $links, string $restaurant): JsonResponse
    {
        $model = Restaurant::where('slug', $restaurant)->firstOrFail();
        $expiresAt = $this->linkExpiration($request);

        $categories = $model->categories()->with('dishes')->get();

        return response()->json([
            'restaurant' => new RestaurantResource($model),
            'categories' => $categories->map(fn ($category) => [
                'category' => new CategoryResource($category),
                'dishes' => $category->dishes->map(fn (Dish $dish) => array_merge(
                    (new DishResource($dish))->resolve($request),
                    ['toggle_url' => $links->toggleUrl($model, $dish, $expiresAt)],
                )),
            ]),
            'verify_url' => $links->verifyUrl($model, $expiresAt),
        ]);
    }

    public function verifyToday(string $restaurant): JsonResponse
    {
        $model = Restaurant::where('slug', $restaurant)->firstOrFail();

        $model->menu_updated_at = now();
        $model->save();

        return response()->json([
            'restaurant' => new RestaurantResource($model->fresh()),
        ]);
    }

    public function toggleDish(string $restaurant, string $dish): JsonResponse
    {
        $model = Restaurant::where('slug', $restaurant)->firstOrFail();
        $dishModel = Dish::findOrFail($dish);

        if ($dishModel->restaurant_id !== $model->id) {
            return response()->json([
                'error' => [
                    'code' => 'DISH_NOT_OWNED_BY_RESTAURANT',
                    'message' => 'Ce plat n\'appartient pas à ce restaurant.',
                    'details' => [],
                ],
            ], 422);
        }

        $dishModel->is_available = ! $dishModel->is_available;
        $dishModel->save();

        return response()->json([
            'dish' => new DishResource($dishModel->fresh()),
        ]);
    }

    /**
     * Expiration du lien entrant : les URLs d'action partagent exactement la
     * même échéance, y compris l'absence d'expiration du lien (AC 5).
     */
    private function linkExpiration(Request $request): ?CarbonInterface
    {
        $expires = $request->query('expires');

        return is_numeric($expires) ? Carbon::createFromTimestamp((int) $expires) : null;
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DishResource;
use App\Http\Resources\RestaurantResource;
use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;

class RestaurateurController extends Controller
{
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
}

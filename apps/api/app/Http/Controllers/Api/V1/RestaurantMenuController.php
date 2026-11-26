<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditEventType;
use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\ResolvesOwnedRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Resources\MenuAssembler;
use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Menu privé et vérification du menu du restaurateur connecté (ticket #62).
 *
 * Le menu privé contient toutes les catégories actives et tous les plats du
 * restaurant, y compris les plats sans catégorie existante. La vérification
 * est une action explicite : seule elle pose `menu_updated_at` (ADR-010).
 */
final class RestaurantMenuController extends Controller
{
    use ResolvesOwnedRestaurant;

    public function __construct(private readonly AuditRecorder $audit) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewMenu', Restaurant::class);

        return response()->json([
            'restaurant' => [
                'id' => $restaurant->id,
                'name' => $restaurant->name,
                'slug' => $restaurant->slug,
            ],
            'menu_updated_at' => $restaurant->menu_updated_at?->toISOString(),
            'freshness_days' => $restaurant->freshnessDays(),
            'categories' => MenuAssembler::forRestaurateur(
                $restaurant,
                $request,
                fn (Dish $dish): array => [
                    'category_id' => $dish->category_id === null
                        ? null
                        : (int) $dish->category_id,
                ],
            ),
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'verifyMenu', Restaurant::class);

        $verified = DB::transaction(function () use ($restaurant): Restaurant {
            $locked = Restaurant::whereKey($restaurant->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                $this->abortWithErrorCode(
                    'RESTAURANT_NOT_FOUND',
                    'Restaurant introuvable.',
                    404,
                );
            }

            $before = [
                'menu_updated_at' => $locked->menu_updated_at?->toIso8601String(),
            ];

            $locked->menu_updated_at = now();
            $locked->save();

            $this->audit->record(
                AuditEventType::MenuVerified,
                $locked,
                $before,
                ['menu_updated_at' => $locked->menu_updated_at?->toIso8601String()],
            );

            return $locked;
        });

        return response()->json([
            'menu_updated_at' => $verified->menu_updated_at?->toISOString(),
            'freshness_days' => $verified->freshnessDays(),
        ]);
    }
}

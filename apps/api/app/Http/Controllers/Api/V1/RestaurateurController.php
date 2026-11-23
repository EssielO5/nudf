<?php

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditActor;
use App\Audit\AuditEventType;
use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\ResolvesRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Resources\DishResource;
use App\Http\Resources\MenuAssembler;
use App\Http\Resources\RestaurantResource;
use App\MagicLink\MagicLink;
use App\MagicLink\MagicLinkGenerator;
use App\Models\Dish;
use App\Models\Restaurant;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RestaurateurController extends Controller
{
    use ResolvesRestaurant;

    public function __construct(private readonly AuditRecorder $audit) {}

    /**
     * Lecture signée de l'écran restaurateur (ADR-010, ticket #33).
     *
     * Ne compte jamais `views_count` : la visite du Restaurateur n'est pas
     * une visite de la fiche publique (cf. ADR-013 et US 31 du parent #25).
     */
    public function show(Request $request, MagicLinkGenerator $links, string $restaurant): JsonResponse
    {
        $model = $this->findRestaurantOrFail($restaurant);
        $link = new MagicLink($model, $this->linkExpiration($request));

        return response()->json([
            'restaurant' => new RestaurantResource($model),
            'categories' => MenuAssembler::forRestaurateur(
                $model,
                $request,
                fn (Dish $dish): array => [
                    'toggle_url' => $links->toggleUrl($link, $dish),
                ],
            ),
            'verify_url' => $links->verifyUrl($link),
        ]);
    }

    public function verifyToday(string $restaurant): JsonResponse
    {
        $model = $this->findRestaurantOrFail($restaurant);

        $model = DB::transaction(function () use ($model): Restaurant {
            $locked = Restaurant::whereKey($model->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
            }

            $before = ['menu_updated_at' => $locked->menu_updated_at?->toIso8601String()];

            $locked->menu_updated_at = now();
            $locked->save();

            $this->audit->record(
                AuditEventType::MenuVerified,
                $locked,
                $before,
                ['menu_updated_at' => $locked->menu_updated_at?->toIso8601String()],
                AuditActor::magicLink($locked),
            );

            return $locked;
        });

        return response()->json([
            'restaurant' => new RestaurantResource($model->fresh()),
        ]);
    }

    public function toggleDish(string $restaurant, string $dish): JsonResponse
    {
        $model = $this->findRestaurantOrFail($restaurant);

        $dishModel = DB::transaction(function () use ($model, $dish): Dish {
            $locked = Dish::whereKey($dish)->lockForUpdate()->first();

            if ($locked === null) {
                $this->abortWithErrorCode('DISH_NOT_FOUND', 'Plat introuvable.', 404);
            }

            if ($locked->restaurant_id !== $model->id) {
                $this->abortWithErrorCode(
                    'DISH_NOT_OWNED_BY_RESTAURANT',
                    'Ce plat n\'appartient pas à ce restaurant.',
                    422,
                );
            }

            $before = ['is_available' => (bool) $locked->is_available];

            $locked->is_available = ! $before['is_available'];
            $locked->save();

            $this->audit->record(
                AuditEventType::DishAvailabilityToggled,
                $locked,
                $before,
                ['is_available' => (bool) $locked->is_available],
                AuditActor::magicLink($model),
            );

            return $locked;
        });

        return response()->json([
            'dish' => new DishResource($dishModel->fresh()),
        ]);
    }

    /**
     * Expiration du lien entrant. Le middleware du groupe `v1/r` garantit sa
     * présence : les URLs d'action partagent exactement cette échéance (AC 5).
     */
    private function linkExpiration(Request $request): CarbonInterface
    {
        // Le middleware exige une chaîne de chiffres : le cast est sans perte
        // et l'échéance reste exactement celle du lien signé.
        return Carbon::createFromTimestamp((int) $request->query('expires'));
    }
}

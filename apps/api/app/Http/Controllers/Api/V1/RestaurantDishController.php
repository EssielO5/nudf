<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditEventType;
use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\BuildsAuditDiff;
use App\Http\Controllers\Concerns\HandlesPhotoUploads;
use App\Http\Controllers\Concerns\ResolvesOwnedRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListRestaurantDishesRequest;
use App\Http\Requests\Api\V1\PhotoUploadRequest;
use App\Http\Requests\Api\V1\RestaurantDishAvailabilityRequest;
use App\Http\Requests\Api\V1\RestaurantDishRequest;
use App\Http\Resources\RestaurantDishResource;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Media\PhotoKind;
use App\Support\Media\PhotoManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Plats du menu du restaurateur connecté (ticket #62).
 *
 * La cible est toujours la fiche du compte ; un plat d'un autre restaurant
 * répond 404 `DISH_NOT_FOUND` et une catégorie étrangère 404
 * `CATEGORY_NOT_FOUND`. Chaque création, modification, bascule de
 * disponibilité et suppression est auditée.
 */
final class RestaurantDishController extends Controller
{
    use BuildsAuditDiff;
    use HandlesPhotoUploads;
    use ResolvesOwnedRestaurant;

    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly PhotoManager $photos,
    ) {}

    public function index(ListRestaurantDishesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Dish::class);

        $query = $restaurant->dishes()->orderBy('name')->orderBy('id');
        $categoryId = $request->validated('category_id');

        if ($categoryId !== null) {
            $category = $this->findCategoryOrFail($restaurant, (int) $categoryId);
            $query->where('category_id', $category->id);
        }

        $dishes = $query->paginate($request->perPage())->appends($request->query());

        return response()->json([
            'data' => RestaurantDishResource::collection($dishes),
            'meta' => [
                'current_page' => $dishes->currentPage(),
                'total' => $dishes->total(),
                'per_page' => $dishes->perPage(),
                'last_page' => $dishes->lastPage(),
                'prev' => $dishes->previousPageUrl(),
                'next' => $dishes->nextPageUrl(),
            ],
        ]);
    }

    public function store(RestaurantDishRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'create', Dish::class);

        $data = $request->validated();

        // Le verrou sur la fiche sérialise le comptage et la création : deux
        // requêtes concurrentes ne peuvent pas dépasser le plafond (revue #62).
        $dish = DB::transaction(function () use ($restaurant, $data): Dish {
            $locked = $this->lockOwnedRestaurant($restaurant);

            if ($locked->dishes()->count() >= (int) config('menu.max_dishes')) {
                $this->abortWithErrorCode(
                    'VALIDATION_FAILED',
                    'Limite de plats atteinte pour ce restaurant.',
                    422,
                    ['menu' => ['Supprimez un plat avant d\'en créer un nouveau.']],
                );
            }

            $category = $this->findCategoryOrFail($locked, (int) $data['category_id']);

            $dish = new Dish([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'price' => $data['price'],
                'image' => $data['image'] ?? null,
                'ingredients' => $data['ingredients'] ?? [],
                'allergens' => $data['allergens'] ?? [],
                'is_available' => $data['is_available'] ?? true,
                'is_featured' => $data['is_featured'] ?? false,
                'preparation_time' => $data['preparation_time'] ?? null,
            ]);
            $dish->restaurant_id = $locked->id;
            $dish->category_id = $category->id;
            $dish->save();

            return $dish;
        });

        $this->audit->record(
            AuditEventType::DishCreated,
            $dish,
            null,
            $this->dishPayload($dish),
        );

        return response()->json([
            'dish' => new RestaurantDishResource($dish->fresh()),
        ], 201);
    }

    public function show(Request $request, string $dish): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Dish::class);
        $model = $this->findDishOrFail($restaurant, (int) $dish, $user, 'view');

        return response()->json([
            'dish' => new RestaurantDishResource($model),
        ]);
    }

    public function update(RestaurantDishRequest $request, string $dish): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Dish::class);
        $model = $this->findDishOrFail($restaurant, (int) $dish, $user, 'update');

        $data = $request->validated();

        if (array_key_exists('category_id', $data)) {
            $data['category_id'] = $this->findCategoryOrFail(
                $restaurant,
                (int) $data['category_id'],
            )->id;
        }

        $model->fill($data);
        $dirty = array_keys($model->getDirty());
        $availabilityChanged = in_array('is_available', $dirty, true);
        $availabilityBefore = $availabilityChanged
            ? ['is_available' => (bool) $model->getOriginal('is_available')]
            : null;
        $availabilityAfter = $availabilityChanged
            ? ['is_available' => (bool) $model->getAttribute('is_available')]
            : null;
        $before = $this->dirtyPayload($model, true, ['is_available']);
        $after = $this->dirtyPayload($model, false, ['is_available']);
        $model->save();

        if ($availabilityBefore !== null) {
            $this->audit->record(
                AuditEventType::DishAvailabilityToggled,
                $model,
                $availabilityBefore,
                $availabilityAfter,
            );
        }

        if ($before !== []) {
            $this->audit->record(
                AuditEventType::DishUpdated,
                $model,
                $before,
                $after,
            );
        }

        return response()->json([
            'dish' => new RestaurantDishResource($model->fresh()),
        ]);
    }

    public function availability(
        RestaurantDishAvailabilityRequest $request,
        string $dish,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Dish::class);
        $model = $this->findDishOrFail($restaurant, (int) $dish, $user, 'toggleAvailability');

        $before = ['is_available' => (bool) $model->is_available];
        $model->is_available = $request->boolean('is_available');
        $model->save();

        $this->audit->record(
            AuditEventType::DishAvailabilityToggled,
            $model,
            $before,
            ['is_available' => (bool) $model->is_available],
        );

        return response()->json([
            'dish' => new RestaurantDishResource($model->fresh()),
        ]);
    }

    public function destroy(Request $request, string $dish): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Dish::class);
        $model = $this->findDishOrFail($restaurant, (int) $dish, $user, 'delete');

        $before = $this->dishPayload($model);
        $model->delete();

        $this->audit->record(
            AuditEventType::DishDeleted,
            $model,
            $before,
            null,
        );

        return response()->json(['ok' => true]);
    }

    public function uploadImage(PhotoUploadRequest $request, string $dish): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Dish::class);
        $model = $this->findDishOrFail($restaurant, (int) $dish, $user, 'update');
        $file = $request->file('photo');

        if (! $file instanceof UploadedFile) {
            $this->abortWithErrorCode(
                'VALIDATION_FAILED',
                'Choisissez une photo.',
                422,
                ['photo' => ['Choisissez une photo.']],
            );
        }

        $this->withPhotoErrors(
            fn () => $this->photos->replace($model, $file, PhotoKind::DishPhoto),
        );

        return response()->json([
            'dish' => new RestaurantDishResource($model->fresh()),
        ]);
    }

    public function deleteImage(Request $request, string $dish): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Dish::class);
        $model = $this->findDishOrFail($restaurant, (int) $dish, $user, 'update');

        $this->photos->remove($model, PhotoKind::DishPhoto);

        return response()->json([
            'dish' => new RestaurantDishResource($model->fresh()),
        ]);
    }

    private function findDishOrFail(
        Restaurant $restaurant,
        int $dish,
        User $user,
        string $ability,
    ): Dish {
        $model = $restaurant->dishes()->whereKey($dish)->first();

        if ($model === null) {
            $this->abortWithErrorCode('DISH_NOT_FOUND', 'Plat introuvable.', 404);
        }

        if (! Gate::forUser($user)->allows($ability, $model)) {
            $this->abortForbidden();
        }

        return $model;
    }

    private function findCategoryOrFail(Restaurant $restaurant, int $categoryId): Category
    {
        $category = $restaurant->categories()->whereKey($categoryId)->first();

        if ($category === null) {
            $this->abortWithErrorCode('CATEGORY_NOT_FOUND', 'Catégorie introuvable.', 404);
        }

        return $category;
    }

    /**
     * @return array<string, mixed>
     */
    private function dishPayload(Dish $dish): array
    {
        return [
            'category_id' => $dish->category_id === null ? null : (int) $dish->category_id,
            'name' => (string) $dish->name,
            'description' => $dish->description,
            'price' => (int) $dish->price,
            'image' => $dish->image,
            'ingredients' => $dish->ingredients ?? [],
            'allergens' => $dish->allergens ?? [],
            'is_available' => (bool) $dish->is_available,
            'is_featured' => (bool) $dish->is_featured,
            'preparation_time' => $dish->preparation_time === null
                ? null
                : (int) $dish->preparation_time,
        ];
    }
}

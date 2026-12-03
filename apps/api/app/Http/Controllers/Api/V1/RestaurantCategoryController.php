<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditEventType;
use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\BuildsAuditDiff;
use App\Http\Controllers\Concerns\ResolvesOwnedRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReorderRestaurantCategoriesRequest;
use App\Http\Requests\Api\V1\StoreRestaurantCategoryRequest;
use App\Http\Requests\Api\V1\UpdateRestaurantCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Catégories du menu du restaurateur connecté (ticket #62).
 *
 * Aucune route ne prend d'identifiant de restaurant : la cible est la fiche du
 * compte. Une catégorie d'un autre restaurant répond 404 `CATEGORY_NOT_FOUND`,
 * jamais 403, pour ne pas révéler son existence. Chaque action est auditée.
 */
final class RestaurantCategoryController extends Controller
{
    use BuildsAuditDiff;
    use ResolvesOwnedRestaurant;

    public function __construct(private readonly AuditRecorder $audit) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Category::class);

        return response()->json([
            'data' => CategoryResource::collection(
                $restaurant->categories()->get(),
            ),
        ]);
    }

    public function show(Request $request, string $category): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Category::class);
        $model = $this->findCategoryOrFail($restaurant, (int) $category, $user, 'view');

        return response()->json([
            'category' => new CategoryResource($model),
        ]);
    }

    public function store(StoreRestaurantCategoryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'create', Category::class);

        $data = $request->validated();

        // Le plafond doit rester strict sous concurrence : le verrou sur la
        // fiche sérialise deux créations qui compteraient toutes deux sous la
        // limite (revue sécurité #62).
        $category = DB::transaction(function () use ($restaurant, $data): Category {
            $locked = $this->lockOwnedRestaurant($restaurant);

            if ($locked->categories()->count() >= (int) config('menu.max_categories')) {
                $this->abortWithErrorCode(
                    'VALIDATION_FAILED',
                    'Limite de catégories atteinte pour ce restaurant.',
                    422,
                    ['menu' => ['Supprimez une catégorie avant d\'en créer une nouvelle.']],
                );
            }

            $this->assertNameAvailable($locked, $data['name']);

            $maxOrder = $locked->categories()->max('display_order');

            $category = new Category([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'display_order' => $data['display_order']
                    ?? ($maxOrder === null ? 0 : ((int) $maxOrder + 1)),
            ]);
            $category->restaurant_id = $locked->id;

            try {
                $category->save();
            } catch (QueryException $exception) {
                $this->abortOnDuplicateName($exception);
            }

            return $category;
        });

        $this->audit->record(
            AuditEventType::CategoryCreated,
            $category,
            null,
            $this->categoryPayload($category),
        );

        return response()->json([
            'category' => new CategoryResource($category->fresh()),
        ], 201);
    }

    public function update(
        UpdateRestaurantCategoryRequest $request,
        string $category,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Category::class);
        $model = $this->findCategoryOrFail($restaurant, (int) $category, $user, 'update');

        $data = $request->validated();

        if (array_key_exists('name', $data) && $data['name'] !== $model->name) {
            $this->assertNameAvailable($restaurant, $data['name'], $model);
        }

        $model->fill($data);
        $before = $this->dirtyPayload($model, true);
        $after = $this->dirtyPayload($model, false);

        try {
            $model->save();
        } catch (QueryException $exception) {
            $this->abortOnDuplicateName($exception);
        }

        if ($before !== []) {
            $this->audit->record(
                AuditEventType::CategoryUpdated,
                $model,
                $before,
                $after,
            );
        }

        return response()->json([
            'category' => new CategoryResource($model->fresh()),
        ]);
    }

    public function reorder(ReorderRestaurantCategoriesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'reorder', Category::class);

        /** @var list<int> $requestedIds */
        $requestedIds = array_map('intval', $request->validated('ids'));

        $ordered = DB::transaction(function () use ($restaurant, $requestedIds): array {
            $locked = Category::where('restaurant_id', $restaurant->id)
                ->lockForUpdate()
                ->orderBy('display_order')
                ->orderBy('id')
                ->get();

            $existingIds = array_map('intval', $locked->modelKeys());
            $sortedRequested = $requestedIds;
            $sortedExisting = $existingIds;
            sort($sortedRequested);
            sort($sortedExisting);

            if ($sortedRequested !== $sortedExisting) {
                $this->abortWithErrorCode(
                    'VALIDATION_FAILED',
                    'La liste doit contenir exactement les catégories actives de votre menu.',
                    422,
                    ['ids' => ['La liste ne correspond pas à vos catégories.']],
                );
            }

            $byId = $locked->keyBy('id');
            $result = [];

            foreach ($requestedIds as $position => $id) {
                $model = $byId->get($id);
                $model->display_order = $position;
                $model->save();
                $result[] = $model;
            }

            $this->audit->record(
                AuditEventType::CategoriesReordered,
                $restaurant,
                ['ids' => $existingIds],
                ['ids' => $requestedIds],
            );

            return $result;
        });

        return response()->json([
            'data' => CategoryResource::collection($ordered),
        ]);
    }

    public function destroy(Request $request, string $category): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewAny', Category::class);
        $model = $this->findCategoryOrFail($restaurant, (int) $category, $user, 'delete');

        $before = $this->categoryPayload($model);

        // La fiche est verrouillée comme à la création d'un plat : sans cela,
        // un plat créé pendant la suppression resterait orphelin (#69).
        DB::transaction(function () use ($restaurant, $model): void {
            $this->lockOwnedRestaurant($restaurant);

            if ($model->dishes()->exists()) {
                $this->abortWithErrorCode(
                    'CATEGORY_HAS_DISHES',
                    'Cette catégorie contient encore des plats.',
                    409,
                );
            }

            $model->delete();
        });

        $this->audit->record(
            AuditEventType::CategoryDeleted,
            $model,
            $before,
            null,
        );

        return response()->json(['ok' => true]);
    }

    private function findCategoryOrFail(
        Restaurant $restaurant,
        int $category,
        User $user,
        string $ability,
    ): Category {
        $model = $restaurant->categories()->whereKey($category)->first();

        if ($model === null) {
            $this->abortWithErrorCode('CATEGORY_NOT_FOUND', 'Catégorie introuvable.', 404);
        }

        if (! Gate::forUser($user)->allows($ability, $model)) {
            $this->abortForbidden();
        }

        return $model;
    }

    private function assertNameAvailable(
        Restaurant $restaurant,
        string $name,
        ?Category $ignore = null,
    ): void {
        $query = Category::withTrashed()
            ->where('restaurant_id', $restaurant->id)
            ->where('name', $name);

        if ($ignore !== null) {
            $query->whereKeyNot($ignore->getKey());
        }

        if ($query->exists()) {
            $this->abortWithErrorCode(
                'CATEGORY_DUPLICATE_NAME',
                'Une catégorie porte déjà ce nom dans ce restaurant.',
                409,
            );
        }
    }

    /**
     * @return array{name: string, description: string|null, display_order: int}
     */
    private function categoryPayload(Category $category): array
    {
        return [
            'name' => (string) $category->name,
            'description' => $category->description,
            'display_order' => (int) $category->display_order,
        ];
    }

    private function abortOnDuplicateName(QueryException $exception): never
    {
        if (($exception->errorInfo[0] ?? null) === '23505') {
            $this->abortWithErrorCode(
                'CATEGORY_DUPLICATE_NAME',
                'Une catégorie porte déjà ce nom dans ce restaurant.',
                409,
            );
        }

        throw $exception;
    }
}

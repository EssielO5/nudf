<?php

namespace App\Http\Resources;

use App\Models\Dish;
use App\Models\Restaurant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Assembleur statique du menu d'un restaurant (catégories et plats).
 *
 * Ce n'est pas une ressource Illuminate : aucun `toArray()` ni enveloppe
 * `data`. Partagé par la fiche publique et l'écran restaurateur (ticket
 * #33) : le second ajoute une URL d'action par plat et inclut les plats dont
 * la catégorie est absente, supprimée ou rattachée à un autre restaurant. La
 * fiche publique conserve exactement sa forme historique et n'expose jamais
 * `toggle_url`.
 */
final class MenuAssembler
{
    /**
     * Menu public : catégories non supprimées et plats du restaurant, sans action.
     *
     * @return Collection<int, array{category: CategoryResource, dishes: Collection<int, array<string, mixed>>}>
     */
    public static function forPublic(Restaurant $restaurant, Request $request): Collection
    {
        return self::build($restaurant, $request);
    }

    /**
     * Menu de l'écran restaurateur : tous les plats du restaurant et une URL
     * d'action par plat. Un bucket final (`category` = null) regroupe les
     * plats dont la catégorie est absente, supprimée ou rattachée à un autre
     * restaurant.
     *
     * @param  Closure(Dish): array<string, mixed>  $dishExtras
     * @return Collection<int, array{category: CategoryResource|null, dishes: Collection<int, array<string, mixed>>}>
     */
    public static function forRestaurateur(
        Restaurant $restaurant,
        Request $request,
        Closure $dishExtras,
    ): Collection {
        return self::build($restaurant, $request, includeUncategorized: true, dishExtras: $dishExtras);
    }

    /**
     * @param  (Closure(Dish): array<string, mixed>)|null  $dishExtras
     * @return Collection<int, array{category: CategoryResource|null, dishes: Collection<int, array<string, mixed>>}>
     */
    private static function build(
        Restaurant $restaurant,
        Request $request,
        bool $includeUncategorized = false,
        ?Closure $dishExtras = null,
    ): Collection {
        $categories = $restaurant->categories()->get();
        $dishes = $restaurant->dishes()->orderBy('name')->get();

        $renderDish = function (Dish $dish) use ($request, $dishExtras): array {
            $payload = (new DishResource($dish))->resolve($request);

            return $dishExtras === null ? $payload : array_merge($payload, $dishExtras($dish));
        };

        $menu = $categories->map(function ($category) use ($dishes, $renderDish): array {
            return [
                'category' => new CategoryResource($category),
                'dishes' => $dishes
                    ->where('category_id', $category->id)
                    ->values()
                    ->map($renderDish),
            ];
        });

        if ($includeUncategorized) {
            $categoryIds = array_map('intval', $categories->modelKeys());
            $uncategorized = $dishes
                ->filter(fn (Dish $dish): bool => ! in_array((int) $dish->category_id, $categoryIds, true))
                ->values();

            if ($uncategorized->isNotEmpty()) {
                $menu->push([
                    'category' => null,
                    'dishes' => $uncategorized->map($renderDish),
                ]);
            }
        }

        return $menu;
    }
}

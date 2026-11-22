<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;
use RuntimeException;

class MenuSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    /** 17 plats par menu (4 entrées, 8 plats, 3 desserts, 2 boissons). */
    private const DISHES_PER_MENU = 17;

    /** 50 restaurants x 17 plats = 850 plats de démonstration (#49). */
    public const DEMO_DISH_COUNT = 850;

    public function run(): void
    {
        $this->guardDemoSeed();

        /** @var array<string, array<string, list<array{0: string, 1: int, 2: string, 3: list<string>, 4: list<string>}>>> $menus */
        $menus = require __DIR__.'/data/demo_menus.php';

        $restaurants = Restaurant::query()->where('is_demo', true)->orderBy('id')->get();

        if ($restaurants->count() !== RestaurantSeeder::DEMO_RESTAURANT_COUNT) {
            throw new RuntimeException(sprintf(
                'MenuSeeder attend %d restaurants de démonstration, %d trouvés.',
                RestaurantSeeder::DEMO_RESTAURANT_COUNT,
                $restaurants->count(),
            ));
        }

        foreach ($restaurants as $restaurant) {
            $menu = $menus[$restaurant->cuisine_type] ?? null;

            if ($menu === null) {
                throw new RuntimeException(sprintf(
                    'Aucun menu de démonstration pour la cuisine "%s" (%s).',
                    (string) $restaurant->cuisine_type,
                    $restaurant->slug,
                ));
            }

            if (array_sum(array_map('count', $menu)) !== self::DISHES_PER_MENU) {
                throw new RuntimeException(sprintf(
                    'Le menu "%s" doit contenir %d plats.',
                    (string) $restaurant->cuisine_type,
                    self::DISHES_PER_MENU,
                ));
            }

            $order = 0;
            foreach ($menu as $categoryName => $dishes) {
                $category = Category::withTrashed()->firstOrNew([
                    'restaurant_id' => $restaurant->id,
                    'name' => $categoryName,
                ]);

                $category->forceFill([
                    'description' => null,
                    'display_order' => $order,
                    'deleted_at' => null,
                ])->save();

                foreach (array_values($dishes) as $dishIndex => [$name, $priceFcfa, $description, $ingredients, $allergens]) {
                    $dish = Dish::withTrashed()->firstOrNew([
                        'restaurant_id' => $restaurant->id,
                        'name' => $name,
                    ]);

                    $dish->forceFill([
                        'category_id' => $category->id,
                        'description' => $description,
                        'price' => $this->priceInCents($priceFcfa, $restaurant->slug),
                        'ingredients' => $ingredients,
                        'allergens' => $allergens,
                        'is_available' => true,
                        'is_featured' => $categoryName === 'Plats' && $dishIndex === 0,
                        'preparation_time' => 10 + ((abs(crc32($restaurant->slug)) + $dishIndex * 7) % 25),
                        'deleted_at' => null,
                    ])->save();
                }

                $order++;
            }
        }

        $dishCount = Dish::query()
            ->whereHas('restaurant', fn ($query) => $query->where('is_demo', true))
            ->count();

        if ($dishCount !== self::DEMO_DISH_COUNT) {
            throw new RuntimeException(sprintf(
                'Le seed doit produire %d plats de démonstration, %d trouvés.',
                self::DEMO_DISH_COUNT,
                $dishCount,
            ));
        }
    }

    /**
     * Variation déterministe par restaurant (100 à 130 %) pour éviter 50 menus
     * strictement identiques, arrondie à 50 FCFA puis convertie en centimes.
     * La base est le slug, pas l'ordre d'insertion : un prix ne change pas si
     * les identifiants ou l'ordre de seed changent.
     */
    private function priceInCents(int $priceFcfa, string $slug): int
    {
        $factor = 1.0 + (abs(crc32($slug)) % 4) * 0.1;
        $roundedFcfa = (int) (round(($priceFcfa * $factor) / 50) * 50);

        return $roundedFcfa * 100;
    }
}

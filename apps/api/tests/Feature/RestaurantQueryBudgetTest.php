<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Budget de requêtes SQL des endpoints publics (#47).
 *
 * Le nombre de requêtes doit être constant : ni la taille de page, ni le
 * nombre de catégories ou de plats ne doivent le faire varier. Budget
 * documenté dans docs/perf/database-queries-2026-11-22.md.
 */
class RestaurantQueryBudgetTest extends TestCase
{
    use SeedsTestDatabase;

    private const LIST_QUERY_BUDGET = 2;

    private const SHOW_QUERY_BUDGET = 3;

    private const MENU_QUERY_BUDGET = 3;

    private int $queries = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        DB::listen(function (): void {
            $this->queries++;
        });
    }

    public function test_list_query_count_is_constant_across_page_sizes(): void
    {
        $small = $this->countQueries(function (): void {
            $this->getJson('/api/v1/restaurants?per_page=1')
                ->assertOk()
                ->assertJsonCount(1, 'data');
        });

        $large = $this->countQueries(function (): void {
            $this->getJson('/api/v1/restaurants?per_page=12')
                ->assertOk()
                ->assertJsonCount(12, 'data');
        });

        $this->assertSame(
            $small,
            $large,
            'La liste doit garder un nombre de requêtes constant quelle que soit la taille de page.'
        );
        $this->assertLessThanOrEqual(
            self::LIST_QUERY_BUDGET,
            $small,
            'Budget liste dépassé : count + select attendus.'
        );
    }

    public function test_show_query_count_is_constant(): void
    {
        $first = $this->countQueries(function (): void {
            $this->getJson('/api/v1/restaurants/le-palais-beninois')->assertOk();
        });

        $second = $this->countQueries(function (): void {
            $this->getJson('/api/v1/restaurants/chez-maman-benin')->assertOk();
        });

        $this->assertSame(
            $first,
            $second,
            'La fiche doit garder un nombre de requêtes constant quel que soit le restaurant.'
        );
        $this->assertLessThanOrEqual(
            self::SHOW_QUERY_BUDGET,
            $first,
            'Budget fiche dépassé : find + increment + refresh attendus.'
        );
    }

    public function test_menu_query_count_is_constant_whatever_the_menu_size(): void
    {
        $restaurant = Restaurant::where('slug', 'le-palais-beninois')->firstOrFail();
        $category = $restaurant->categories()->firstOrFail();

        $before = $this->countQueries(function (): void {
            $this->getJson('/api/v1/restaurants/le-palais-beninois/menu')->assertOk();
        });

        $createdDishes = [];
        $createdCategories = [];

        try {
            for ($i = 1; $i <= 10; $i++) {
                $createdDishes[] = Dish::create([
                    'restaurant_id' => $restaurant->id,
                    'category_id' => $category->id,
                    'name' => sprintf('Plat budget %02d', $i),
                    'price' => 1000,
                ]);
            }

            for ($i = 1; $i <= 2; $i++) {
                $createdCategory = Category::create([
                    'restaurant_id' => $restaurant->id,
                    'name' => sprintf('Catégorie budget %02d', $i),
                    'display_order' => 90 + $i,
                ]);
                $createdCategories[] = $createdCategory;

                $createdDishes[] = Dish::create([
                    'restaurant_id' => $restaurant->id,
                    'category_id' => $createdCategory->id,
                    'name' => sprintf('Plat catégorie budget %02d', $i),
                    'price' => 1000,
                ]);
            }

            $after = $this->countQueries(function (): void {
                $this->getJson('/api/v1/restaurants/le-palais-beninois/menu')
                    ->assertOk()
                    ->assertJsonFragment(['name' => 'Catégorie budget 01']);
            });
        } finally {
            foreach ($createdDishes as $dish) {
                $dish->forceDelete();
            }
            foreach ($createdCategories as $createdCategory) {
                $createdCategory->forceDelete();
            }
        }

        $this->assertSame(
            $before,
            $after,
            'Le menu ne doit pas ajouter une requête par plat ou par catégorie (N+1).'
        );
        $this->assertLessThanOrEqual(
            self::MENU_QUERY_BUDGET,
            $after,
            'Budget menu dépassé : find + catégories + plats attendus.'
        );
    }

    private function countQueries(callable $request): int
    {
        $this->queries = 0;

        $request();

        return $this->queries;
    }
}

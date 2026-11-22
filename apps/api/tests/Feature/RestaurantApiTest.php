<?php

namespace Tests\Feature;

use App\Models\Dish;
use App\Models\Restaurant;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Lot 1-API : endpoints publics de découverte (contrat docs/annexes/endpoints-v1.md).
 */
class RestaurantApiTest extends TestCase
{
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_list_returns_paginated_envelope(): void
    {
        $response = $this->getJson('/api/v1/restaurants');

        $response->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'total', 'per_page', 'last_page', 'prev', 'next']])
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonCount(12, 'data');
    }

    /**
     * Socle SEO (#46) : le contrat de pagination expose des liens prev/next
     * exploitables, nuls aux bornes.
     */
    public function test_list_pagination_meta_exposes_prev_and_next(): void
    {
        $first = $this->getJson('/api/v1/restaurants?per_page=5')->assertOk();
        $first->assertJsonPath('meta.current_page', 1);
        $first->assertJsonPath('meta.prev', null);

        $next = $first->json('meta.next');
        $this->assertIsString($next);
        $this->assertStringContainsString('page=2', $next);
        $this->assertStringContainsString('per_page=5', $next);

        $middle = $this->getJson('/api/v1/restaurants?per_page=5&page=2')->assertOk();
        $this->assertStringContainsString('page=1', (string) $middle->json('meta.prev'));
        $this->assertStringContainsString('page=3', (string) $middle->json('meta.next'));

        $last = $this->getJson('/api/v1/restaurants?per_page=5&page=3')->assertOk();
        $this->assertStringContainsString('page=2', (string) $last->json('meta.prev'));
        $last->assertJsonPath('meta.next', null);
    }

    /**
     * Tri stable : à notes égales, le nom puis l'id tranchent, et deux requêtes
     * identiques rendent exactement le même ordre (exigence SEO #46).
     */
    public function test_list_default_sort_is_stable_on_ties(): void
    {
        $first = $this->getJson('/api/v1/restaurants?per_page=24')->assertOk()->json('data');
        $second = $this->getJson('/api/v1/restaurants?per_page=24')->assertOk()->json('data');

        $slugs = array_column($first, 'slug');

        $this->assertSame($slugs, array_column($second, 'slug'));

        // 4.5 ex aequo : Chez Maman Bénin avant Pasta Paradise.
        $this->assertSame('chez-maman-benin', $slugs[2]);
        $this->assertSame('pasta-paradise', $slugs[3]);

        // 4.0 ex aequo : Le Petit Baobab avant Saveurs d'Asie.
        $this->assertSame('le-petit-baobab', $slugs[8]);
        $this->assertSame('saveurs-dasie', $slugs[9]);
    }

    public function test_list_paginates(): void
    {
        $this->getJson('/api/v1/restaurants?per_page=5')
            ->assertOk()
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonCount(5, 'data');

        $this->getJson('/api/v1/restaurants?per_page=5&page=3')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonCount(2, 'data');
    }

    public function test_list_filters_by_cuisine_and_price(): void
    {
        $this->getJson('/api/v1/restaurants?cuisine_type=Béninoise')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['slug' => 'le-palais-beninois'])
            ->assertJsonFragment(['slug' => 'le-petit-baobab'])
            ->assertJsonFragment(['slug' => 'chez-maman-benin']);

        $this->getJson('/api/v1/restaurants?price_range=1')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    /**
     * Régression 2026-10-31 : un GET nu (sans Content-Type JSON) perdait la
     * traduction des params nus, donc le filtre était ignoré par le
     * QueryBuilder (seul un vrai `fetch` est dans ce cas, pas `getJson`).
     */
    public function test_list_filters_with_naked_params_on_a_plain_get(): void
    {
        $this->get('/api/v1/restaurants?cuisine_type=Béninoise', ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->get('/api/v1/restaurants?price_range=1', ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_list_filters_by_city(): void
    {
        $this->getJson('/api/v1/restaurants?city=Cotonou')
            ->assertOk()
            ->assertJsonPath('meta.total', 10);

        $this->getJson('/api/v1/restaurants?city=Ouidah')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['slug' => 'chez-maman-benin']);
    }

    public function test_list_filters_by_verified(): void
    {
        $this->getJson('/api/v1/restaurants?is_verified=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['slug' => 'tacos-loco']);

        $this->getJson('/api/v1/restaurants?is_verified=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 11);
    }

    public function test_list_sorts_by_name(): void
    {
        $this->getJson('/api/v1/restaurants?sort=name&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Chez Maman Bénin');
    }

    public function test_list_geo_returns_distances_in_meters_sorted(): void
    {
        $response = $this->getJson('/api/v1/restaurants?lat=6.3654&lng=2.4357&radius=5000');

        $response->assertOk()->assertJsonPath('meta.total', 10);

        $data = $response->json('data');
        $this->assertCount(10, $data);

        $distances = array_column($data, 'distance_m');
        $this->assertContainsOnly('numeric', $distances);

        $sorted = $distances;
        sort($sorted);
        $this->assertSame($sorted, $distances);

        $this->assertSame('le-palais-beninois', $data[0]['slug']);
        $this->assertEqualsWithDelta(0.0, (float) $data[0]['distance_m'], 0.1);
        $this->assertLessThan(5000, (float) end($distances));
    }

    public function test_list_geo_small_radius_returns_only_nearest(): void
    {
        $this->getJson('/api/v1/restaurants?lat=6.3654&lng=2.4357&radius=1000')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'le-palais-beninois');
    }

    public function test_list_validation_errors(): void
    {
        // lat sans lng.
        $this->getJson('/api/v1/restaurants?lat=6.3654')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        // radius hors plage.
        $this->getJson('/api/v1/restaurants?lat=6.3654&lng=2.4357&radius=50')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        // lat hors plage.
        $this->getJson('/api/v1/restaurants?lat=999&lng=2.4357')
            ->assertStatus(422);

        // tri inconnu.
        $this->getJson('/api/v1/restaurants?sort=nope')
            ->assertStatus(422);

        // tri distance sans coordonnées.
        $this->getJson('/api/v1/restaurants?sort=distance')
            ->assertStatus(422);

        // price_range hors ENUM.
        $this->getJson('/api/v1/restaurants?price_range=9')
            ->assertStatus(422);
    }

    public function test_show_returns_restaurant(): void
    {
        $this->getJson('/api/v1/restaurants/le-palais-beninois')
            ->assertOk()
            ->assertJsonPath('restaurant.slug', 'le-palais-beninois')
            ->assertJsonPath('restaurant.cuisine_type', 'Béninoise')
            ->assertJsonPath('restaurant.opening_hours.lundi.open', '11:00')
            ->assertJsonMissingPath('restaurant.distance_m');
    }

    public function test_show_unknown_slug_returns_restaurant_not_found(): void
    {
        $this->getJson('/api/v1/restaurants/n-existe-pas')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_menu_returns_grouped_structure(): void
    {
        $response = $this->getJson('/api/v1/restaurants/le-palais-beninois/menu');

        $response->assertOk()->assertJsonStructure(['categories']);

        $categories = $response->json('categories');
        $this->assertCount(3, $categories);
        $this->assertSame('Entrées', $categories[0]['category']['name']);
        $this->assertCount(2, $categories[0]['dishes']);
        $this->assertCount(4, $categories[1]['dishes']);

        $response->assertJsonFragment(['name' => 'Pâte + sauce arachide', 'price' => 200000]);

        $prices = array_column(array_merge(...array_column($categories, 'dishes')), 'price');
        $this->assertContainsOnly('int', $prices);
        $this->assertGreaterThanOrEqual(0, min($prices));
    }

    public function test_menu_never_exposes_restaurateur_action_urls(): void
    {
        $response = $this->getJson('/api/v1/restaurants/le-palais-beninois/menu')->assertOk();

        foreach ($response->json('categories') as $category) {
            foreach ($category['dishes'] as $dish) {
                $this->assertArrayNotHasKey('toggle_url', $dish);
            }
        }
    }

    public function test_menu_ignores_dishes_owned_by_another_restaurant(): void
    {
        $restaurant = Restaurant::where('slug', 'le-palais-beninois')->firstOrFail();
        $category = $restaurant->categories()->firstOrFail();
        $other = Restaurant::where('slug', '!=', 'le-palais-beninois')->firstOrFail();

        $foreign = Dish::create([
            'restaurant_id' => $other->id,
            'category_id' => $category->id,
            'name' => 'Plat étranger du menu public',
            'price' => 1000,
        ]);

        try {
            $response = $this->getJson('/api/v1/restaurants/le-palais-beninois/menu')->assertOk();

            $ids = collect($response->json('categories'))
                ->flatMap(fn ($category) => $category['dishes'])
                ->pluck('id')
                ->all();

            $this->assertNotContains($foreign->id, $ids);
        } finally {
            $foreign->forceDelete();
        }
    }

    public function test_menu_unknown_slug_returns_restaurant_not_found(): void
    {
        $this->getJson('/api/v1/restaurants/n-existe-pas/menu')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_menu_orders_dishes_by_name_within_each_category(): void
    {
        $restaurant = Restaurant::where('slug', 'le-palais-beninois')->firstOrFail();
        $category = $restaurant->categories()->firstOrFail();

        // Noms ASCII simples : l'ordre attendu est identique quelle que soit
        // la collation SQL, sans repliquer le tri en PHP.
        $expected = ['Alpha Test Order', 'Mike Test Order', 'Zulu Test Order'];

        $created = [];
        foreach (['Zulu Test Order', 'Alpha Test Order', 'Mike Test Order'] as $name) {
            $created[] = Dish::create([
                'restaurant_id' => $restaurant->id,
                'category_id' => $category->id,
                'name' => $name,
                'price' => 1000,
            ]);
        }

        try {
            $response = $this->getJson('/api/v1/restaurants/le-palais-beninois/menu')->assertOk();

            $bucket = collect($response->json('categories'))
                ->firstWhere(fn ($entry) => ($entry['category']['id'] ?? null) === $category->id);

            $this->assertNotNull($bucket);

            $actual = array_values(array_intersect(
                array_column($bucket['dishes'], 'name'),
                $expected,
            ));

            $this->assertSame($expected, $actual);
        } finally {
            foreach ($created as $dish) {
                $dish->forceDelete();
            }
        }
    }
}

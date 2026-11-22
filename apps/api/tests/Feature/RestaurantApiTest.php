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
            ->assertJsonPath('meta.total', 50)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 4)
            ->assertJsonCount(15, 'data');
    }

    /**
     * Jeu de démonstration (#49) : chaque restaurant exposé porte le marqueur
     * `is_demo`, pour que l'interface puisse signaler les fausses notes.
     */
    public function test_list_marks_demo_restaurants(): void
    {
        $response = $this->getJson('/api/v1/restaurants?per_page=100')->assertOk();

        $this->assertCount(50, $response->json('data'));

        foreach ($response->json('data') as $restaurant) {
            $this->assertTrue($restaurant['is_demo']);
        }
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

        $last = $this->getJson('/api/v1/restaurants?per_page=5&page=10')->assertOk();
        $this->assertStringContainsString('page=9', (string) $last->json('meta.prev'));
        $last->assertJsonPath('meta.next', null);
    }

    /**
     * Tri stable : les notes décroissent, deux requêtes identiques rendent le
     * même ordre, et à note égale le nom reste dans le même ordre (exigence
     * SEO #46). Le départage final par id est verrouillé dans
     * RestaurantPaginationRequestTest.
     */
    public function test_list_default_sort_is_stable_on_ties(): void
    {
        $first = $this->getJson('/api/v1/restaurants?per_page=100')->assertOk()->json('data');
        $second = $this->getJson('/api/v1/restaurants?per_page=100')->assertOk()->json('data');

        $this->assertSame(
            array_column($first, 'slug'),
            array_column($second, 'slug'),
            'Deux requêtes identiques doivent rendre le même ordre.'
        );

        $previous = null;
        foreach ($first as $restaurant) {
            if ($previous !== null) {
                $this->assertGreaterThanOrEqual(
                    $restaurant['rating_average'],
                    $previous['rating_average'],
                    'Le tri par défaut doit décroître par note.'
                );
            }

            $previous = $restaurant;
        }

        // Le seed contient des notes ex aequo : à note égale, le nom puis
        // l'id départagent, exactement comme la requête SQL de référence.
        $byRating = [];
        foreach ($first as $restaurant) {
            $byRating[(string) $restaurant['rating_average']][] = $restaurant['slug'];
        }

        $ties = array_filter($byRating, static fn (array $slugs): bool => count($slugs) > 1);
        $this->assertNotEmpty($ties, 'Le jeu de démonstration doit contenir des notes ex aequo.');

        // Groupe 4.5 connu du seed : le nom tranche, pas l'ordre d'insertion.
        $this->assertSame([
            'chez-maman-benin',
            'dragon-dor',
            'la-villa-dadjahon',
            'pasta-paradise',
            'pizza-sprint',
            'sushi-porto',
        ], $byRating['4.5'] ?? []);

        foreach ($ties as $rating => $apiSlugs) {
            $expected = Restaurant::query()
                ->where('is_active', true)
                ->where('rating_average', (float) $rating)
                ->orderBy('name')
                ->orderBy('id')
                ->pluck('slug')
                ->all();

            $this->assertSame($expected, $apiSlugs, "Départage instable pour la note {$rating}.");
        }
    }

    public function test_list_paginates(): void
    {
        $this->getJson('/api/v1/restaurants?per_page=5')
            ->assertOk()
            ->assertJsonPath('meta.total', 50)
            ->assertJsonPath('meta.last_page', 10)
            ->assertJsonCount(5, 'data');

        $this->getJson('/api/v1/restaurants?per_page=5&page=3')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonCount(5, 'data');
    }

    /**
     * Volume complet (#49) : la concaténation des pages rend les 50 slugs,
     * sans doublon ni oubli.
     */
    public function test_list_pagination_covers_the_whole_demo_dataset(): void
    {
        $first = $this->getJson('/api/v1/restaurants?per_page=7')->assertOk();
        $lastPage = (int) $first->json('meta.last_page');
        $slugs = array_column($first->json('data'), 'slug');

        for ($page = 2; $page <= $lastPage; $page++) {
            $pageData = $this->getJson("/api/v1/restaurants?per_page=7&page={$page}")
                ->assertOk()
                ->json('data');

            $slugs = array_merge($slugs, array_column($pageData, 'slug'));
        }

        $this->assertCount(50, $slugs);
        $this->assertCount(50, array_unique($slugs));
    }

    public function test_list_filters_by_cuisine_and_price(): void
    {
        // Valeurs figées du jeu #49 : toute dérive du seed doit faire échouer
        // le filtre public, pas seulement une comparaison avec la base.
        $this->getJson('/api/v1/restaurants?cuisine_type=Béninoise&per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 9)
            ->assertJsonFragment(['slug' => 'le-palais-beninois'])
            ->assertJsonFragment(['slug' => 'le-petit-baobab'])
            ->assertJsonFragment(['slug' => 'chez-maman-benin']);

        $this->getJson('/api/v1/restaurants?price_range=1&per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 9);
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
            ->assertJsonPath('meta.total', 9);

        $this->get('/api/v1/restaurants?price_range=1', ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('meta.total', 9);
    }

    public function test_list_filters_by_city(): void
    {
        $this->getJson('/api/v1/restaurants?city=Cotonou&per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 30);

        $this->getJson('/api/v1/restaurants?city=Ouidah&per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 7)
            ->assertJsonFragment(['slug' => 'chez-maman-benin']);
    }

    public function test_list_filters_by_verified(): void
    {
        $this->getJson('/api/v1/restaurants?is_verified=0&per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonFragment(['slug' => 'tacos-loco']);

        $this->getJson('/api/v1/restaurants?is_verified=1&per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 46);
    }

    public function test_list_sorts_by_name(): void
    {
        $this->getJson('/api/v1/restaurants?sort=name&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Attiéké Palace');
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
        $this->assertCount(4, $categories);
        $this->assertSame('Entrées', $categories[0]['category']['name']);
        $this->assertCount(4, $categories[0]['dishes']);
        $this->assertCount(8, $categories[1]['dishes']);
        $this->assertSame('Boissons', $categories[3]['category']['name']);

        $response->assertJsonFragment(['name' => 'Pâte + sauce arachide']);

        $prices = array_column(array_merge(...array_column($categories, 'dishes')), 'price');
        $this->assertContainsOnly('int', $prices);
        $this->assertGreaterThanOrEqual(50000, min($prices));
        $this->assertLessThanOrEqual(1000000, max($prices));
        $this->assertSame(
            0,
            count(array_filter($prices, static fn (int $price): bool => $price % 100 !== 0)),
            'Les prix du menu doivent rester des centimes XOF entiers.'
        );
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

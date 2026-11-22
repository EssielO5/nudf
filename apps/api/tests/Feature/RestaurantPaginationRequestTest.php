<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Plafond de pagination, tri stable et résistance à l'injection (#47).
 */
class RestaurantPaginationRequestTest extends TestCase
{
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_per_page_is_capped(): void
    {
        $this->getJson('/api/v1/restaurants?per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100);

        foreach (['101', '1000', '0', '-1', 'abc', '1.5', '999999999999999999999'] as $invalid) {
            $response = $this->getJson('/api/v1/restaurants?per_page='.urlencode($invalid));

            $response->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED')
                ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['per_page']]]);

            $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $response->getContent());
        }
    }

    public function test_explicit_sort_is_stable_on_name_ties(): void
    {
        $created = $this->createTiedRestaurants();

        try {
            $first = $this->getJson('/api/v1/restaurants?sort=name&per_page=100')
                ->assertOk()
                ->json('data');
            $second = $this->getJson('/api/v1/restaurants?sort=name&per_page=100')
                ->assertOk()
                ->json('data');

            $this->assertSame(
                array_column($first, 'slug'),
                array_column($second, 'slug'),
                'Deux requêtes identiques doivent rendre le même ordre.'
            );

            $tiedIds = array_values(array_map(
                static fn (array $restaurant): int => $restaurant['id'],
                array_filter($first, static fn (array $restaurant): bool => $restaurant['name'] === 'Zzz Tri Stable'),
            ));

            $this->assertSame(
                array_map(static fn (Restaurant $restaurant): int => $restaurant->id, $created),
                $tiedIds,
                'À nom égal, l\'id doit départager dans l\'ordre croissant.'
            );
        } finally {
            $this->deleteRestaurants($created);
        }
    }

    public function test_pagination_does_not_reorder_between_pages(): void
    {
        $created = $this->createTiedRestaurants();

        try {
            $whole = $this->getJson('/api/v1/restaurants?sort=name&per_page=100')
                ->assertOk()
                ->json('data');

            $paged = [];
            for ($page = 1; $page <= 4; $page++) {
                $paged = array_merge($paged, $this->getJson(
                    "/api/v1/restaurants?sort=name&per_page=4&page={$page}"
                )->assertOk()->json('data'));
            }

            $this->assertSame(
                array_column($whole, 'slug'),
                array_column($paged, 'slug'),
                'La concaténation des pages doit reproduire l\'ordre de la liste complète.'
            );
        } finally {
            $this->deleteRestaurants($created);
        }
    }

    public function test_injection_attempt_in_a_filter_is_rejected_without_sql_leak(): void
    {
        $payloads = [
            'price_range' => "1' OR 1=1 --",
            'is_verified' => "1' OR 1=1 --",
            'sort' => "name' OR 1=1 --",
        ];

        foreach ($payloads as $parameter => $payload) {
            $response = $this->getJson('/api/v1/restaurants?'.http_build_query([$parameter => $payload]));

            $response->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED')
                ->assertJsonStructure(['error' => ['code', 'message', 'details' => [$parameter]]]);

            $body = $response->getContent();
            $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $body);
            $this->assertStringNotContainsStringIgnoringCase('pgsql', $body);
            $this->assertStringNotContainsStringIgnoringCase('select ', $body);
        }
    }

    public function test_injection_attempt_in_a_free_text_filter_returns_no_row(): void
    {
        $response = $this->getJson(
            '/api/v1/restaurants?'.http_build_query(['city' => "Cotonou' OR 1=1 --"])
        );

        $response->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $response->getContent());
    }

    /**
     * @return list<Restaurant>
     */
    private function createTiedRestaurants(): array
    {
        $created = [];

        foreach (['zzz-tri-stable-a', 'zzz-tri-stable-b', 'zzz-tri-stable-c'] as $slug) {
            $created[] = Restaurant::factory()->create([
                'name' => 'Zzz Tri Stable',
                'slug' => $slug,
                'rating_average' => 4.25,
                'is_active' => true,
            ]);
        }

        return $created;
    }

    /**
     * @param  list<Restaurant>  $restaurants
     */
    private function deleteRestaurants(array $restaurants): void
    {
        foreach ($restaurants as $restaurant) {
            $restaurant->forceDelete();
            $restaurant->owner?->forceDelete();
        }
    }
}

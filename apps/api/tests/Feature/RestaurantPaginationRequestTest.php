<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use Tests\Concerns\AssertsValidationFailure;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Plafond de pagination et tri stable de la liste publique (#47).
 */
class RestaurantPaginationRequestTest extends TestCase
{
    use AssertsValidationFailure;
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_per_page_out_of_range_is_rejected(): void
    {
        $this->getJson('/api/v1/restaurants')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 15);

        $this->getJson('/api/v1/restaurants?per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100);

        foreach (['101', '1000', '0', '-1', 'abc', '1.5', '999999999999999999999'] as $invalid) {
            $this->assertValidationFailureWithoutSqlLeak(
                $this->getJson('/api/v1/restaurants?per_page='.urlencode($invalid)),
                'per_page',
            );
        }
    }

    public function test_page_out_of_range_is_rejected(): void
    {
        $this->getJson('/api/v1/restaurants?page=10000')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 10000)
            ->assertJsonPath('meta.last_page', 4)
            ->assertJsonCount(0, 'data');

        foreach (['10001', '1000000000', '9223372036854775807', '999999999999999999999', '0', '-1', 'abc'] as $invalid) {
            $this->assertValidationFailureWithoutSqlLeak(
                $this->getJson('/api/v1/restaurants?page='.urlencode($invalid)),
                'page',
            );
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

            $first = $this->getJson('/api/v1/restaurants?sort=name&per_page=4')->assertOk();
            $lastPage = $first->json('meta.last_page');
            $paged = $first->json('data');

            for ($page = 2; $page <= $lastPage; $page++) {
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

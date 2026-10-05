<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Lot mini-stats Phase 2 (ADR-013, TDD : écrits AVANT l'implémentation).
 */
class RestaurantStatsTest extends TestCase
{
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_show_increments_views_count(): void
    {
        $before = (int) DB::table('restaurants')->where('slug', 'le-palais-beninois')->value('views_count');

        $this->getJson('/api/v1/restaurants/le-palais-beninois')->assertOk();
        $this->getJson('/api/v1/restaurants/le-palais-beninois')->assertOk();

        $after = (int) DB::table('restaurants')->where('slug', 'le-palais-beninois')->value('views_count');

        $this->assertSame($before + 2, $after);
    }

    public function test_click_increments_clicks_count(): void
    {
        $before = (int) DB::table('restaurants')->where('slug', 'le-palais-beninois')->value('clicks_count');

        $this->postJson('/api/v1/restaurants/le-palais-beninois/click', ['target' => 'phone'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $after = (int) DB::table('restaurants')->where('slug', 'le-palais-beninois')->value('clicks_count');

        $this->assertSame($before + 1, $after);
    }

    public function test_click_invalid_target_is_rejected(): void
    {
        $this->postJson('/api/v1/restaurants/le-palais-beninois/click', ['target' => 'nope'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_click_unknown_slug_returns_restaurant_not_found(): void
    {
        $this->postJson('/api/v1/restaurants/n-existe-pas/click', ['target' => 'phone'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_resource_exposes_counters(): void
    {
        $this->getJson('/api/v1/restaurants/le-palais-beninois')
            ->assertOk()
            ->assertJsonStructure(['restaurant' => ['views_count', 'clicks_count']]);
    }
}

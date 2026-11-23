<?php

namespace Tests\Feature;

use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Throttle de la liste publique (#47).
 *
 * Le middleware `api` limite à 60 requêtes par minute et par IP. Ce test
 * verrouille le 429 de la route publique, qui n'était couvert que pour les
 * liens magiques.
 */
class RestaurantRateLimitTest extends TestCase
{
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_public_list_is_rate_limited_beyond_quota(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/restaurants?per_page=1')->assertOk();
        }

        $this->getJson('/api/v1/restaurants?per_page=1')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_public_view_is_rate_limited_beyond_quota(): void
    {
        // Le SSR Next appelle cette route depuis un petit nombre d'IP : le
        // throttle global 60/min/IP reste la reference, sans plafond dedie
        // plus strict qui casserait le rendu des pages publiques.
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/restaurants/le-palais-beninois')->assertOk();
        }

        $this->getJson('/api/v1/restaurants/le-palais-beninois')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_public_click_is_rate_limited_beyond_quota(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/v1/restaurants/le-palais-beninois/click', [
                'target' => 'phone',
            ])->assertOk();
        }

        $this->postJson('/api/v1/restaurants/le-palais-beninois/click', [
            'target' => 'phone',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }
}

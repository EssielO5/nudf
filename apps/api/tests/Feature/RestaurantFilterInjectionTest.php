<?php

namespace Tests\Feature;

use Tests\Concerns\AssertsValidationFailure;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Résistance à l'injection des filtres de la liste publique (#47).
 */
class RestaurantFilterInjectionTest extends TestCase
{
    use AssertsValidationFailure;
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_injection_attempt_in_a_filter_is_rejected_without_sql_leak(): void
    {
        $payloads = [
            'price_range' => "1' OR 1=1 --",
            'is_verified' => "1' OR 1=1 --",
            'sort' => "name' OR 1=1 --",
        ];

        foreach ($payloads as $parameter => $payload) {
            $this->assertValidationFailureWithoutSqlLeak(
                $this->getJson('/api/v1/restaurants?'.http_build_query([$parameter => $payload])),
                $parameter,
            );
        }
    }

    public function test_injection_attempt_in_a_free_text_filter_returns_no_row(): void
    {
        foreach (['city', 'cuisine_type'] as $parameter) {
            $response = $this->getJson(
                '/api/v1/restaurants?'.http_build_query([$parameter => "Cotonou' OR 1=1 --"])
            );

            $response->assertOk()->assertJsonPath('meta.total', 0);
            $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $response->getContent());
        }
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class RootEndpointTest extends TestCase
{
    /**
     * Sonde d'information de l'API : `/` doit rester une réponse JSON
     * sans vue Blade (ADR-003).
     */
    public function test_the_root_probe_returns_api_metadata(): void
    {
        $response = $this->get('/');

        $response->assertOk()->assertJson([
            'api' => '/api/v1',
        ]);
        $this->assertNotEmpty($response->json('app'));
    }
}

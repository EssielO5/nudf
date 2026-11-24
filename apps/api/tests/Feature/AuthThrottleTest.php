<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Quota d'authentification (#54, ADR-007a §1).
 *
 * Aucune route `/auth/*` n'existe encore : ce test verrouille le limiteur
 * nommé `auth` sur une route de test représentative, pour que le branchement
 * des comptes (lot 3) ne puisse pas livrer un login sans plafond à 10 req/min.
 */
class AuthThrottleTest extends TestCase
{
    public function test_auth_limiter_allows_10_attempts_then_rate_limits(): void
    {
        Route::middleware('throttle:auth')->post(
            '/api/v1/auth/test-login',
            fn () => response()->json(['ok' => true]),
        );

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/test-login')
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '10');
        }

        $this->postJson('/api/v1/auth/test-login')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10')
            ->assertHeader('Retry-After');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\RateLimiting\RateLimitCounter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Route Sanctum CSRF et sessions (revue sécurité #54).
 *
 * La route `/sanctum/csrf-cookie` du paquet crée une session sans
 * authentification. Elle est limitée à 10 req/min par IP avant `StartSession` :
 * un 429 ne doit ni créer de session ni poser de cookie.
 */
class SanctumCsrfThrottleTest extends TestCase
{
    public function test_csrf_cookie_route_is_rate_limited_before_any_session(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get('/sanctum/csrf-cookie')
                ->assertNoContent()
                ->assertHeader('X-RateLimit-Limit', '10');
        }

        $this->get('/sanctum/csrf-cookie')
            ->assertStatus(429)
            ->assertHeader('X-RateLimit-Limit', '10')
            ->assertHeader('X-RateLimit-Reset')
            ->assertHeader('Retry-After')
            ->assertHeaderMissing('Set-Cookie');

        $this->assertSame(1, RateLimitCounter::count('sanctum-csrf'));
        $this->assertSame(0, RateLimitCounter::count('auth'));
    }

    /**
     * Le cookie CSRF ne doit pas consommer le budget de connexion : sinon un
     * site tiers peut verrouiller la connexion d'une IP avec de simples GET.
     */
    public function test_csrf_cookie_does_not_consume_the_login_quota(): void
    {
        Route::middleware('throttle:auth')->post(
            '/api/v1/auth/test-login',
            fn () => response()->json(['ok' => true]),
        );

        for ($i = 0; $i < 10; $i++) {
            $this->get('/sanctum/csrf-cookie')->assertNoContent();
        }

        $this->postJson('/api/v1/auth/test-login')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '10');
    }
}

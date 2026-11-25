<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\RateLimiting\ThrottleMiddleware;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Garde-fou #54 : toute route de l'API déclare un limiteur nommé.
 *
 * Depuis #54, le throttle n'est plus appliqué globalement par `throttleApi()`
 * (il plafonnait toutes les lectures à 60). Chaque route porte donc son
 * middleware `throttle:<limiteur>`. Ce test empêche une nouvelle route de
 * livrer sans plafond.
 */
class ApiRoutesThrottleTest extends TestCase
{
    public function test_every_api_route_declares_a_rate_limiter(): void
    {
        $missing = [];
        $undefined = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $limiter = ThrottleMiddleware::limiterName($route);

            if ($limiter === 'unknown') {
                $missing[] = $route->uri();

                continue;
            }

            if (RateLimiter::limiter($limiter) === null) {
                $undefined[] = $route->uri().' ('.$limiter.')';
            }
        }

        $this->assertSame([], $missing);
        $this->assertSame([], $undefined);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ApiCacheControl;
use Tests\Concerns\ExhaustsPublicReadQuota;
use Tests\TestCase;

/**
 * En-têtes de sécurité des réponses API (#53, ADR-007a §4).
 *
 * L'API est une surface publique JSON : elle ne charge aucune ressource, ne
 * doit jamais être cadrée, suit le referrer d'ADR-007a et n'expose aucune
 * permission navigateur. HSTS est posé sur HTTPS et forcé en production ; un
 * navigateur ne l'honore que reçu sur TLS.
 */
class SecurityHeadersTest extends TestCase
{
    use ExhaustsPublicReadQuota;

    private const PERMISSIONS_POLICY = 'accelerometer=(), autoplay=(), camera=(), '
        .'clipboard-read=(), clipboard-write=(), display-capture=(), '
        .'encrypted-media=(), fullscreen=(), geolocation=(), gyroscope=(), '
        .'magnetometer=(), microphone=(), midi=(), notifications=(), payment=(), '
        .'picture-in-picture=(), publickey-credentials-get=(), serial=(), '
        .'usb=(), xr-spatial-tracking=()';

    public function test_success_responses_carry_browser_security_headers(): void
    {
        $response = $this->getJson('/api/v1/restaurants?per_page=1');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', self::PERMISSIONS_POLICY);

        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    /**
     * Le handler d'exceptions rend les 404 et les 422 hors du pipeline de
     * middlewares : les en-têtes doivent aussi couvrir ces réponses, sinon une
     * sonde ou un scan de sécurité voit un trou.
     */
    public function test_error_responses_carry_browser_security_headers(): void
    {
        foreach ([
            ['/api/v1/route-inexistante', 404],
            ['/api/v1/restaurants?per_page=0', 422],
        ] as [$url, $status]) {
            $response = $this->getJson($url);

            $response->assertStatus($status)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Permissions-Policy', self::PERMISSIONS_POLICY)
                ->assertHeaderMissing('Strict-Transport-Security');

            $this->assertStringContainsString(
                "frame-ancestors 'none'",
                (string) $response->headers->get('Content-Security-Policy'),
                $url,
            );
        }
    }

    /**
     * Le préflight CORS est rendu par `HandleCors` avant les middlewares
     * ajoutés au pipeline : il doit pourtant porter la politique, sinon un
     * scan de sécurité voit une route API sans en-têtes.
     */
    public function test_cors_preflight_carries_browser_security_headers(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/restaurants');

        $response->assertNoContent()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', self::PERMISSIONS_POLICY)
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            (string) $response->headers->get('Content-Security-Policy'),
        );
    }

    /**
     * `$exceptions->respond()` applique aussi HSTS : une erreur servie en
     * HTTPS ou en production doit en porter, comme une réponse de succès.
     */
    public function test_error_responses_carry_hsts_over_https(): void
    {
        $this->getJson('https://localhost/api/v1/route-inexistante')
            ->assertStatus(404)
            ->assertHeader(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains; preload',
            );
    }

    /**
     * Le 429 est rendu par le handler d'exceptions, après le middleware de
     * throttle : il doit porter les mêmes en-têtes que le 404 et le 422.
     * Les lectures publiques passent à 300 req/min au ticket #54.
     */
    public function test_rate_limited_responses_carry_browser_security_headers(): void
    {
        $this->exhaustPublicReadQuota();

        $this->getJson('/api/v1/restaurants?per_page=1')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', self::PERMISSIONS_POLICY)
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->getJson('/api/v1/restaurants?per_page=1')
            ->assertHeaderMissing('Strict-Transport-Security');

        // Une URL absolue en https force le schéma de la requête de test ;
        // `withServerVariables(['HTTPS' => 'on'])` est écrasé par Symfony.
        $this->getJson('https://localhost/api/v1/restaurants?per_page=1')
            ->assertOk()
            ->assertHeader(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains; preload',
            );
    }

    /**
     * Un proxy qui omet `X-Forwarded-Proto` ne doit pas priver la production
     * de HSTS. En local (`APP_ENV` hors production), la réponse HTTP reste
     * sans HSTS ; en production, le navigateur ignore HSTS reçu hors TLS.
     */
    public function test_hsts_is_forced_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->getJson('/api/v1/restaurants?per_page=1')
                ->assertOk()
                ->assertHeader(
                    'Strict-Transport-Security',
                    'max-age=31536000; includeSubDomains; preload',
                );
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}

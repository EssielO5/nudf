<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/**
 * En-têtes de sécurité des réponses API (#53, ADR-007a §4).
 *
 * L'API est une surface publique JSON : elle ne charge aucune ressource, ne
 * doit jamais être cadrée, ne transmet pas de referrer et n'expose aucune
 * permission navigateur. HSTS n'a de sens qu'en HTTPS : la requête le décide,
 * pas l'environnement, pour qu'un test local en HTTP reste sans effet.
 */
class SecurityHeadersTest extends TestCase
{
    private const PERMISSIONS_POLICY = 'accelerometer=(), autoplay=(), camera=(), '
        .'clipboard-read=(), clipboard-write=(), display-capture=(), '
        .'encrypted-media=(), fullscreen=(), geolocation=(), gyroscope=(), '
        .'magnetometer=(), microphone=(), midi=(), payment=(), '
        .'picture-in-picture=(), publickey-credentials-get=(), serial=(), '
        .'usb=(), xr-spatial-tracking=()';

    public function test_success_responses_carry_browser_security_headers(): void
    {
        $response = $this->getJson('/api/v1/restaurants?per_page=1');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', self::PERMISSIONS_POLICY)
            ->assertHeaderMissing('Strict-Transport-Security');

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
        $response = $this->getJson('/api/v1/route-inexistante');

        $response->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', self::PERMISSIONS_POLICY);

        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            (string) $response->headers->get('Content-Security-Policy'),
        );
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
}

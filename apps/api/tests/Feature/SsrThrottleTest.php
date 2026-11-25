<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Concerns\ExhaustsPublicReadQuota;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Clé de service SSR (#54).
 *
 * Le serveur Next rend les pages publiques côté serveur : ses lectures
 * partagent une IP et ne doivent pas être bloquées par le quota public. La clé
 * est un secret d'environnement, comparée à temps constant, refusée si elle
 * est vide ou trop courte, et elle ne donne aucun droit en écriture. Elle
 * dispose de son propre plafond anti-abus, pas d'un débit illimité.
 */
class SsrThrottleTest extends TestCase
{
    use ExhaustsPublicReadQuota;
    use SeedsTestDatabase;

    private const KEY = 'ssr-test-key-0123456789abcdef0123456789';

    private const HEADER = 'X-NuDF-SSR-Key';

    private const CLIENT_IP_HEADER = 'X-NuDF-Client-IP';

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
        config()->set('services.ssr.key', self::KEY);
    }

    public function test_service_key_bypasses_exhausted_public_quota(): void
    {
        $this->exhaustPublicReadQuota();

        $this->getJson('/api/v1/restaurants?per_page=1')
            ->assertStatus(429);

        // Clé invalide : le quota reste appliqué.
        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => 'cle-invalide',
        ])->assertStatus(429);

        // Clé valide : la lecture SSR passe sur son plafond séparé et ne
        // consomme pas le quota public.
        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => self::KEY,
        ])
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '6000');

        $this->getJson('/api/v1/restaurants?per_page=1')
            ->assertStatus(429);
    }

    /**
     * Le SSR est protégé par deux budgets : un par visiteur (IP transmise par
     * Next, seulement quand la clé est valide) et un plafond global anti-abus.
     * Une IP ne doit pas pouvoir consommer le budget d'une autre.
     */
    public function test_service_key_is_isolated_per_visitor_ip(): void
    {
        config()->set('services.ssr.per_client_per_minute', 2);
        config()->set('services.ssr.per_minute', 10);

        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/v1/restaurants?per_page=1', [
                self::HEADER => self::KEY,
                self::CLIENT_IP_HEADER => '203.0.113.10',
            ])
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '2');
        }

        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => self::KEY,
            self::CLIENT_IP_HEADER => '203.0.113.10',
        ])->assertStatus(429);

        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => self::KEY,
            self::CLIENT_IP_HEADER => '203.0.113.11',
        ])
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '2');
    }

    /**
     * Le plafond global reste partagé : il borne une clé valide ou plusieurs
     * IP visiteuses, sans remplacer la limite par visiteur.
     */
    public function test_service_key_global_ceiling_is_shared_across_visitors(): void
    {
        config()->set('services.ssr.per_minute', 3);
        config()->set('services.ssr.per_client_per_minute', 300);

        foreach (['203.0.113.10', '203.0.113.11', '203.0.113.12'] as $ip) {
            $this->getJson('/api/v1/restaurants?per_page=1', [
                self::HEADER => self::KEY,
                self::CLIENT_IP_HEADER => $ip,
            ])->assertOk();
        }

        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => self::KEY,
            self::CLIENT_IP_HEADER => '203.0.113.13',
        ])->assertStatus(429);
    }

    /**
     * Une liste d'IP source optionnelle empêche une clé volée d'être utilisée
     * depuis n'importe où. Vide = compatible avec le développement local.
     */
    public function test_service_key_is_refused_from_an_ip_outside_the_allowed_list(): void
    {
        config()->set('services.ssr.allowed_ips', '203.0.113.10');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7']);
        $this->exhaustPublicReadQuota();

        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => self::KEY,
        ])->assertStatus(429);
    }

    public function test_service_key_is_accepted_from_an_allowed_ip(): void
    {
        config()->set('services.ssr.allowed_ips', '203.0.113.10');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
        $this->exhaustPublicReadQuota();

        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => self::KEY,
        ])->assertOk();
    }

    /**
     * Une clé configurée trop courte est traitée comme absente. Un opérateur
     * qui colle un secret faible n'ouvre pas le contournement.
     */
    public function test_short_configured_key_never_bypasses_quota(): void
    {
        config()->set('services.ssr.key', 'trop-court');
        $this->exhaustPublicReadQuota();

        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => 'trop-court',
        ])->assertStatus(429);
    }

    /**
     * Une clé fuie ne doit pas ouvrir un débit illimité : le plafond SSR est
     * un garde-fou anti-abus, réglable par configuration.
     */
    public function test_service_key_has_a_separate_ceiling(): void
    {
        config()->set('services.ssr.per_minute', 2);

        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/v1/restaurants?per_page=1', [
                self::HEADER => self::KEY,
            ])
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '2');
        }

        $this->getJson('/api/v1/restaurants?per_page=1', [
            self::HEADER => self::KEY,
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_service_key_does_not_bypass_write_quota(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/v1/restaurants/le-palais-beninois/click', [
                'target' => 'phone',
            ], [self::HEADER => self::KEY])->assertOk();
        }

        $this->postJson('/api/v1/restaurants/le-palais-beninois/click', [
            'target' => 'phone',
        ], [self::HEADER => self::KEY])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }
}

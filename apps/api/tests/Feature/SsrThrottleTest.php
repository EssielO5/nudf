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

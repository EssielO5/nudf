<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\RateLimiting\RateLimitCounter;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\ExhaustsPublicReadQuota;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Throttle public (#47, #54).
 *
 * Depuis #54, les lectures publiques ont un budget de 300 requêtes par minute
 * et par IP, les écritures restent à 60. Les appels SSR de confiance portent une
 * clé de service et ne consomment pas le budget public. Le contrôle du 429 est
 * verrouillé ici, avec ses en-têtes de quota.
 */
class RestaurantRateLimitTest extends TestCase
{
    use ExhaustsPublicReadQuota;
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_public_reads_accept_300_requests_then_all_read_routes_rate_limit(): void
    {
        $this->exhaustPublicReadQuota();

        $this->getJson('/api/v1/restaurants?per_page=1')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '300')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertHeader('X-RateLimit-Reset')
            ->assertHeader('Retry-After');

        // Fiche et menu partagent le budget de lectures publiques.
        $this->getJson('/api/v1/restaurants/le-palais-beninois')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');

        $this->getJson('/api/v1/restaurants/le-palais-beninois/menu')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');

        $this->assertSame(3, RateLimitCounter::count('public-reads'));
    }

    public function test_public_click_is_rate_limited_beyond_quota(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/v1/restaurants/le-palais-beninois/click', [
                'target' => 'phone',
            ])
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '60');
        }

        $this->postJson('/api/v1/restaurants/le-palais-beninois/click', [
            'target' => 'phone',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '60')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertHeader('Retry-After');

        $this->assertSame(1, RateLimitCounter::count('public-clicks'));

        // Le clic public et les écritures du lien magique ont des budgets
        // distincts : épuiser le clic ne bloque pas une vérification signée.
        $verifyUrl = URL::signedRoute('api.v1.r.verify', [
            'restaurant' => 'le-palais-beninois',
        ], now()->addDay());

        $this->postJson($verifyUrl)->assertOk();
    }

    /**
     * Un formulaire cross-site ne doit pas pouvoir gonfler les clics ni
     * consommer un budget d'écriture : le contrat public est JSON.
     */
    public function test_form_encoded_click_is_rejected_before_analytics(): void
    {
        $before = (int) DB::table('restaurants')
            ->where('slug', 'le-palais-beninois')
            ->value('clicks_count');

        $this->post('/api/v1/restaurants/le-palais-beninois/click', [
            'target' => 'phone',
        ])->assertStatus(415);

        $after = (int) DB::table('restaurants')
            ->where('slug', 'le-palais-beninois')
            ->value('clicks_count');

        $this->assertSame($before, $after);
    }

    /**
     * Le compteur de 429 ne porte pas d'adresse IP : deux IP distinctes
     * alimentent le même compteur horaire.
     */
    public function test_rate_limit_counter_aggregates_reads_from_different_ips(): void
    {
        RateLimitCounter::record($this->counterRequest('203.0.113.10'));
        RateLimitCounter::record($this->counterRequest('203.0.113.11'));

        $this->assertSame(2, RateLimitCounter::count('public-reads'));
    }

    private function counterRequest(string $ip): Request
    {
        $request = Request::create(
            '/api/v1/restaurants',
            'GET',
            server: ['REMOTE_ADDR' => $ip],
        );

        $request->setRouteResolver(fn (): Route => new Route(
            ['GET'],
            'api/v1/restaurants',
            ['middleware' => ['throttle:public-reads']],
        ));

        return $request;
    }
}

<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Routes publiques sans session (#52, revue sécurité).
 *
 * Les routes de découverte et les liens magiques sont publics et sans compte :
 * elles ne doivent pas appliquer le middleware stateful de Sanctum, qui crée
 * une session et dépose des cookies de session. Le stateful reste réservé aux
 * routes authentifiées.
 */
class PublicRoutesStatelessTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private const ORIGIN = 'http://localhost:3000';

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $owner = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'restaurant']),
        );

        $this->restaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $owner->id,
                'slug' => 'stateless-'.bin2hex(random_bytes(6)),
            ]),
        );
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_public_and_magic_link_routes_are_not_stateful(): void
    {
        foreach ([
            'api.v1.restaurants.index',
            'api.v1.restaurants.show',
            'api.v1.restaurants.menu',
            'api.v1.restaurants.click',
            'api.v1.orders.store',
            'api.v1.orders.track',
            'api.v1.orders.cancel',
            'api.v1.payments.start',
            'api.v1.payments.status',
            'api.v1.payments.retry',
            'api.v1.webhooks.fedapay',
            'api.v1.r.show',
            'api.v1.r.verify',
            'api.v1.r.toggle-dish',
        ] as $name) {
            $this->assertNotContains(
                EnsureFrontendRequestsAreStateful::class,
                $this->middlewareFor($name),
                $name,
            );
        }
    }

    public function test_authenticated_restaurateur_route_keeps_stateful_middleware(): void
    {
        $this->assertContains(
            EnsureFrontendRequestsAreStateful::class,
            $this->middlewareFor('api.v1.restaurant.stats'),
        );
    }

    public function test_public_click_does_not_set_a_session_cookie(): void
    {
        $response = $this->withHeader('Origin', self::ORIGIN)
            ->postJson('/api/v1/restaurants/'.$this->restaurant->slug.'/click', [
                'target' => 'phone',
            ]);

        $response->assertOk()->assertHeaderMissing('Set-Cookie');
    }

    public function test_public_click_does_not_create_a_database_session(): void
    {
        config(['session.driver' => 'database']);

        $before = DB::table('sessions')->count();

        $this->withHeader('Origin', self::ORIGIN)
            ->postJson('/api/v1/restaurants/'.$this->restaurant->slug.'/click', [
                'target' => 'phone',
            ])
            ->assertOk();

        $this->assertSame($before, DB::table('sessions')->count());
    }

    public function test_guest_order_creation_does_not_set_a_session_cookie(): void
    {
        // Une charge invalide suffit : le middleware stateless doit être le
        // même avant la validation, et aucune session ne doit être créée.
        $this->withHeader('Origin', self::ORIGIN)
            ->postJson('/api/v1/orders', [])
            ->assertStatus(422)
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_magic_link_read_does_not_set_a_session_cookie(): void
    {
        $url = URL::signedRoute(
            'api.v1.r.show',
            ['restaurant' => $this->restaurant->slug],
            now()->addDay(),
        );

        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->withHeader('Origin', self::ORIGIN)
            ->getJson($path)
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie');
    }

    /**
     * @return list<string>
     */
    private function middlewareFor(string $name): array
    {
        $route = app('router')->getRoutes()->getByName($name);

        $this->assertNotNull($route, $name);

        return array_values(app('router')->gatherRouteMiddleware($route));
    }
}

<?php

namespace Tests\Feature;

use App\Http\Middleware\ApiCacheControl;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Statistiques restaurateur (ticket #48, TDD : écrits AVANT le code).
 *
 * Isolation stricte : un restaurateur ne lit que son restaurant, un client ou
 * un visiteur ne lit rien. Contrat : docs/annexes/endpoints-v1.md.
 */
class RestaurantStatsEndpointTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    private User $owner;

    private User $otherOwner;

    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'restaurant']),
        );
        $this->otherOwner = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'restaurant']),
        );
        $this->client = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'client']),
        );
        $this->admin = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'admin']),
        );

        $this->restaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $this->owner->id,
                'slug' => Str::slug('stats-'.Str::random(10)),
            ]),
        );

        $this->otherRestaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $this->otherOwner->id,
                'slug' => Str::slug('other-'.Str::random(10)),
            ]),
        );
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_stats_require_authentication(): void
    {
        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_client_cannot_read_restaurant_stats(): void
    {
        Sanctum::actingAs($this->client);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_admin_cannot_read_restaurant_stats_yet(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_client_owning_a_restaurant_cannot_read_stats(): void
    {
        $clientRestaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $this->client->id,
                'slug' => Str::slug('client-owned-'.Str::random(10)),
            ]),
        );

        Sanctum::actingAs($this->client);

        $this->getJson('/api/v1/restaurant/dashboard/stats?restaurant='.$clientRestaurant->slug)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_admin_owning_a_restaurant_cannot_read_stats(): void
    {
        $adminRestaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $this->admin->id,
                'slug' => Str::slug('admin-owned-'.Str::random(10)),
            ]),
        );

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/restaurant/dashboard/stats?restaurant='.$adminRestaurant->slug)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_restaurateur_without_restaurant_is_forbidden(): void
    {
        $lonely = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'restaurant']),
        );

        Sanctum::actingAs($lonely);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_restaurateur_cannot_read_another_restaurant_stats(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats?restaurant='.$this->otherRestaurant->slug)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_unknown_restaurant_returns_not_found(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats?restaurant=restaurant-inconnu')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_invalid_period_is_rejected(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats?period=annee')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_empty_period_falls_back_to_the_default(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats?period=')
            ->assertOk()
            ->assertJsonPath('period', '7d')
            ->assertJsonCount(7, 'daily');
    }

    public function test_inactive_restaurant_stats_are_not_exposed(): void
    {
        $this->restaurant->forceFill(['is_active' => false])->save();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats?restaurant='.$this->restaurant->slug)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_stats_are_rate_limited_beyond_quota(): void
    {
        Sanctum::actingAs($this->owner);

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/restaurant/dashboard/stats')
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '60');
        }

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '60')
            ->assertHeader('Retry-After');
    }

    public function test_restaurateur_sees_only_his_own_aggregates(): void
    {
        Carbon::setTestNow('2026-11-22 10:00:00');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->postJson('/api/v1/restaurants/'.$this->restaurant->slug.'/click', [
            'target' => 'phone',
        ])->assertOk();
        $this->paidOrder($this->restaurant, 2500);

        $this->getJson('/api/v1/restaurants/'.$this->otherRestaurant->slug)->assertOk();
        $this->postJson('/api/v1/restaurants/'.$this->otherRestaurant->slug.'/click', [
            'target' => 'address',
        ])->assertOk();
        $this->paidOrder($this->otherRestaurant, 9900);

        Artisan::call('analytics:aggregate');

        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/restaurant/dashboard/stats?period=7d');

        $response->assertOk()
            ->assertJsonPath('restaurant.id', $this->restaurant->id)
            ->assertJsonPath('restaurant.slug', $this->restaurant->slug)
            ->assertJsonPath('period', '7d')
            ->assertJsonPath('currency', 'XOF')
            ->assertJsonPath('totals.views', 2)
            ->assertJsonPath('totals.clicks', 1)
            ->assertJsonPath('totals.orders', 1)
            ->assertJsonPath('totals.revenue', 2500)
            ->assertJsonCount(7, 'daily')
            ->assertJsonPath('daily.6.date', '2026-11-22')
            ->assertJsonPath('daily.6.views', 2)
            ->assertJsonPath('daily.6.orders', 1)
            ->assertJsonPath('daily.6.revenue', 2500);
    }

    public function test_dashboard_adds_restaurant_status_and_menu_freshness(): void
    {
        Carbon::setTestNow('2026-11-26 10:00:00');

        $verifiedAt = Carbon::parse('2026-11-24 09:00:00');

        $this->restaurant->forceFill([
            'onboarding_status' => 'approved',
            'is_active' => true,
            'menu_updated_at' => $verifiedAt,
        ])->save();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats?period=today')
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'approved')
            ->assertJsonPath('restaurant.is_active', true)
            ->assertJsonPath('restaurant.is_public', true)
            ->assertJsonPath('restaurant.menu_updated_at', $verifiedAt->toISOString())
            ->assertJsonPath('restaurant.freshness_days', 2);
    }

    public function test_dashboard_exposes_a_pending_restaurant_as_private(): void
    {
        $this->restaurant->forceFill([
            'onboarding_status' => 'pending',
            'is_active' => true,
        ])->save();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'pending')
            ->assertJsonPath('restaurant.is_active', true)
            ->assertJsonPath('restaurant.is_public', false)
            ->assertJsonPath('restaurant.menu_updated_at', null)
            ->assertJsonPath('restaurant.freshness_days', null);
    }

    public function test_dashboard_reports_the_free_pilot_plan_without_billing(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('plan.code', 'free')
            ->assertJsonPath('plan.is_free', true)
            ->assertJsonPath('plan.price', 0)
            ->assertJsonPath('plan.currency', 'XOF')
            ->assertJsonPath('plan.period', 'none')
            ->assertJsonPath('plan.billing', 'none')
            ->assertJsonPath('plan.status', 'active')
            ->assertJsonMissingPath('plan.payment_id')
            ->assertJsonMissingPath('plan.ends_at');

        $this->assertSame(
            ['code', 'name', 'price', 'currency', 'period', 'is_free', 'billing', 'status'],
            array_keys((array) $response->json('plan')),
        );
    }

    public function test_dashboard_never_exposes_owner_identity(): void
    {
        $this->owner->forceFill([
            'name' => 'Proprietaire Secret',
            'email' => 'proprietaire.secret@example.test',
            'phone' => '+22900000000',
        ])->save();

        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertJsonMissingPath('restaurant.owner')
            ->assertJsonMissingPath('restaurant.owner_id')
            ->assertJsonMissingPath('restaurant.email')
            ->assertJsonMissingPath('restaurant.phone');

        $content = (string) $response->getContent();

        $this->assertStringNotContainsString('Proprietaire Secret', $content);
        $this->assertStringNotContainsString('proprietaire.secret@example.test', $content);
        $this->assertStringNotContainsString('+22900000000', $content);
    }

    public function test_dashboard_without_activity_returns_zero_totals(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('totals.views', 0)
            ->assertJsonPath('totals.clicks', 0)
            ->assertJsonPath('totals.orders', 0)
            ->assertJsonPath('totals.revenue', 0)
            ->assertJsonCount(7, 'daily')
            ->assertJsonPath('plan.code', 'free');
    }

    /**
     * Les statistiques sont privées : même servies à un utilisateur authentifié,
     * elles ne doivent jamais entrer dans un cache public (#54).
     */
    public function test_stats_are_never_publicly_cacheable(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
    }

    public function test_default_restaurant_is_the_one_owned_by_the_restaurateur(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('restaurant.slug', $this->restaurant->slug)
            ->assertJsonCount(7, 'daily');
    }

    public function test_today_period_returns_a_single_day(): void
    {
        Carbon::setTestNow('2026-11-22 10:00:00');
        Artisan::call('analytics:aggregate');

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats?period=today')
            ->assertOk()
            ->assertJsonPath('from', '2026-11-22')
            ->assertJsonPath('to', '2026-11-22')
            ->assertJsonCount(1, 'daily')
            ->assertJsonPath('daily.0.date', '2026-11-22');
    }

    private function paidOrder(Restaurant $restaurant, int $total): Order
    {
        $client = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'client']),
        );

        $order = Order::factory()->create([
            'restaurant_id' => $restaurant->id,
            'client_id' => $client->id,
            'status' => 'pending',
            'subtotal' => $total,
            'delivery_fee' => 0,
            'total' => $total,
            'currency' => 'XOF',
            'payment_status' => 'pending',
        ]);

        $order->update(['payment_status' => 'captured']);

        return $order;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Payments\PaymentProvider;
use App\Subscriptions\SubscriptionService;
use Database\Seeders\PaidPlanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Souscription d'une offre payante en mode démo (TDD, ADR-035).
 *
 * Le restaurateur choisit une offre, le serveur relit le prix en base, valide
 * le paiement simulé et active le plan. Hors mode démo, aucune souscription
 * en libre-service n'existe encore.
 */
class DemoSubscriptionCheckoutTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $owner;

    private User $otherOwner;

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    private Plan $paid;

    /** @var list<int> */
    private array $planIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        config(['payments.provider' => 'demo']);
        $this->app->forgetInstance(PaymentProvider::class);

        $this->owner = $this->trackAnalyticsUser(User::factory()->create(['role' => 'restaurant']));
        $this->otherOwner = $this->trackAnalyticsUser(User::factory()->create(['role' => 'restaurant']));

        $this->restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'slug' => Str::slug('demo-sub-'.Str::random(10)),
            'onboarding_status' => 'approved',
        ]));
        $this->otherRestaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $this->otherOwner->id,
            'slug' => Str::slug('demo-sub-'.Str::random(10)),
            'onboarding_status' => 'approved',
        ]));

        app(SubscriptionService::class)->ensureFree($this->restaurant);
        app(SubscriptionService::class)->ensureFree($this->otherRestaurant);

        $this->paid = $this->makePlan(['price' => 1500000, 'period' => 'month']);
    }

    protected function tearDown(): void
    {
        if (! isset($this->restaurant)) {
            parent::tearDown();

            return;
        }

        $restaurantIds = [$this->restaurant->id, $this->otherRestaurant->id];
        $subscriptionIds = DB::table('subscriptions')->whereIn('restaurant_id', $restaurantIds)->pluck('id');

        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            DB::table('audit_events')
                ->where('subject_type', 'subscription')
                ->whereIn('subject_id', $subscriptionIds)
                ->delete();
            DB::table('audit_events')
                ->where('subject_type', 'subscription_payment')
                ->delete();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }

        SubscriptionPayment::whereIn('restaurant_id', $restaurantIds)->forceDelete();
        Subscription::whereIn('restaurant_id', $restaurantIds)->delete();
        Plan::whereIn('id', $this->planIds)->delete();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_the_owner_pays_a_plan_in_demo_and_it_is_activated_at_once(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
            ->assertCreated()
            ->assertJsonPath('payment.status', 'approved')
            ->assertJsonPath('payment.method', 'demo')
            ->assertJsonPath('payment.amount', 1500000)
            ->assertJsonPath('payment.currency', 'XOF')
            ->assertJsonPath('subscription.plan.code', $this->paid->code)
            ->assertJsonPath('subscription.status', 'active');

        Http::assertNothingSent();

        $payment = SubscriptionPayment::where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $this->assertSame('demo', $payment->provider);
        $this->assertSame('demo', $payment->method);
        $this->assertSame('approved', $payment->status);
        $this->assertSame(1500000, $payment->amount);
        $this->assertNotNull($payment->paid_at);

        $this->getJson('/api/v1/restaurant/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', $this->paid->code);

        foreach (['subscription_payment_initiated', 'subscription_payment_succeeded', 'subscription_changed'] as $type) {
            $this->assertDatabaseHas('audit_events', ['type' => $type]);
        }

        $this->assertSame(1, DB::table('audit_events')
            ->where('type', 'subscription_payment_succeeded')
            ->where('subject_type', 'subscription_payment')
            ->where('subject_id', $payment->id)
            ->count());
    }

    public function test_paying_the_same_plan_twice_is_idempotent(): void
    {
        Sanctum::actingAs($this->owner);

        $first = $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
            ->assertCreated();
        $second = $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
            ->assertOk()
            ->assertJsonPath('payment.reference', $first->json('payment.reference'));

        $this->assertSame(1, SubscriptionPayment::where('restaurant_id', $this->restaurant->id)->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('type', 'subscription_payment_succeeded')
            ->where('subject_type', 'subscription_payment')
            ->count());
        $this->assertNotNull($second->json('subscription.plan.code'));
    }

    public function test_the_price_comes_from_the_database_never_from_the_client(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/subscription/checkout', [
            'plan_code' => $this->paid->code,
            'price' => 1,
        ])->assertStatus(422);

        $this->assertSame(0, SubscriptionPayment::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_guests_are_unauthenticated(): void
    {
        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
            ->assertUnauthorized();
        $this->getJson('/api/v1/restaurant/plans')->assertUnauthorized();
    }

    public function test_clients_and_admins_are_forbidden(): void
    {
        foreach (['client', 'admin'] as $role) {
            $user = $this->trackAnalyticsUser(User::factory()->create(['role' => $role]));
            Sanctum::actingAs($user);

            $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
                ->assertForbidden();
            $this->getJson('/api/v1/restaurant/plans')->assertForbidden();
        }

        $this->assertSame(0, SubscriptionPayment::whereIn('restaurant_id', [
            $this->restaurant->id,
            $this->otherRestaurant->id,
        ])->count());
    }

    public function test_an_owner_without_a_restaurant_gets_a_not_found(): void
    {
        $orphan = $this->trackAnalyticsUser(User::factory()->create(['role' => 'restaurant']));
        Sanctum::actingAs($orphan);

        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_the_payment_only_affects_the_callers_restaurant(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
            ->assertCreated();

        Sanctum::actingAs($this->otherOwner);

        $this->getJson('/api/v1/restaurant/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free');
        $this->assertSame(0, SubscriptionPayment::where('restaurant_id', $this->otherRestaurant->id)->count());
    }

    public function test_unknown_inactive_free_and_missing_plans_are_unprocessable(): void
    {
        Sanctum::actingAs($this->owner);

        $inactive = $this->makePlan(['price' => 100000, 'is_active' => false]);

        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => 'inconnu-xyz'])
            ->assertStatus(422)->assertJsonPath('error.code', 'PLAN_NOT_FOUND');
        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $inactive->code])
            ->assertStatus(422)->assertJsonPath('error.code', 'PLAN_INACTIVE');
        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => 'free'])
            ->assertStatus(422)->assertJsonPath('error.code', 'PLAN_NOT_PAYABLE');
        $this->postJson('/api/v1/restaurant/subscription/checkout', [])
            ->assertStatus(422);

        $this->assertSame(0, SubscriptionPayment::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_checkout_is_unavailable_outside_demo_mode(): void
    {
        config(['payments.provider' => 'fedapay']);
        $this->app->forgetInstance(PaymentProvider::class);
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/subscription/checkout', ['plan_code' => $this->paid->code])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'SUBSCRIPTION_PAYMENT_UNAVAILABLE');

        $this->assertSame(0, SubscriptionPayment::where('restaurant_id', $this->restaurant->id)->count());
        $this->assertSame('free', Subscription::where('restaurant_id', $this->restaurant->id)
            ->where('is_active', true)->firstOrFail()->planRecord->code);
    }

    public function test_the_owner_lists_active_plans_with_prices(): void
    {
        $inactive = $this->makePlan(['price' => 100000, 'is_active' => false]);
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/restaurant/plans')->assertOk();
        $codes = collect($response->json('plans'))->pluck('code');

        $this->assertTrue($codes->contains('free'));
        $this->assertTrue($codes->contains($this->paid->code));
        $this->assertFalse($codes->contains($inactive->code));
        $response->assertJsonMissingPath('plans.0.limits');
    }

    public function test_the_paid_plan_seeder_is_idempotent_and_leaves_free_untouched(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();
        $before = [$free->name, $free->price, $free->is_active, (string) $free->updated_at];

        $this->seed(PaidPlanSeeder::class);
        $this->seed(PaidPlanSeeder::class);

        foreach (config('plans.demo_paid') as $definition) {
            $this->assertSame(1, Plan::where('code', $definition['code'])->count());
            $plan = Plan::where('code', $definition['code'])->firstOrFail();
            $this->assertGreaterThan(0, $plan->price);
            $this->assertSame($definition['price'], $plan->price);
            $this->assertSame('XOF', $plan->currency);
            $this->assertTrue($plan->is_active);
            $this->assertTrue((bool) ($plan->limits['provisional_price'] ?? false));
        }

        $after = Plan::where('code', 'free')->firstOrFail();
        $this->assertSame($before, [$after->name, $after->price, $after->is_active, (string) $after->updated_at]);
    }

    public function test_the_paid_plan_seeder_refuses_production(): void
    {
        $original = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(\RuntimeException::class);
            (new PaidPlanSeeder)->run();
        } finally {
            $this->app['env'] = $original;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makePlan(array $attributes = []): Plan
    {
        $plan = Plan::factory()->create($attributes);
        $this->planIds[] = $plan->id;

        return $plan;
    }
}

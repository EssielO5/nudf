<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\User;
use App\Subscriptions\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Plans et abonnement gratuit du pilote (ticket #85, ADR-020 et ADR-033).
 *
 * Le plan `free` est la source de vérité en base, tout restaurant sans
 * abonnement le reçoit par défaut, et le restaurateur ne peut que lire son
 * statut. Aucun prix client, aucune facturation et aucun blocage pendant le
 * pilote.
 */
class PlanSubscriptionTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    /** @var list<int> */
    private array $planIds = [];

    private Restaurant $restaurant;

    private User $owner;

    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = $this->trackAnalyticsUser(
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
                'slug' => Str::slug('plans-'.Str::random(10)),
                'onboarding_status' => 'approved',
            ]),
        );

        app(SubscriptionService::class)->ensureFree($this->restaurant);
    }

    protected function tearDown(): void
    {
        if (! isset($this->restaurant)) {
            parent::tearDown();

            return;
        }

        $restaurantIds = [$this->restaurant->id];

        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            $subscriptionIds = DB::table('subscriptions')
                ->whereIn('restaurant_id', $restaurantIds)
                ->pluck('id');

            DB::table('audit_events')
                ->where('subject_type', 'subscription')
                ->whereIn('subject_id', $subscriptionIds)
                ->delete();

            DB::table('audit_events')
                ->where('subject_type', 'restaurant')
                ->whereIn('subject_id', $restaurantIds)
                ->delete();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }

        Subscription::whereIn('restaurant_id', $restaurantIds)->delete();
        Plan::whereIn('id', $this->planIds)->delete();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_every_pilot_restaurant_receives_the_free_plan(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();

        $demoRestaurants = Restaurant::where('is_demo', true)->pluck('id');

        $this->assertGreaterThan(0, $demoRestaurants->count());

        foreach ($demoRestaurants as $restaurantId) {
            $subscription = Subscription::where('restaurant_id', $restaurantId)
                ->where('is_active', true)
                ->first();

            $this->assertNotNull($subscription, 'Restaurant sans abonnement actif : '.$restaurantId);
            $this->assertSame($free->id, $subscription->plan_id);
            $this->assertSame('active', $subscription->status->value);
            $this->assertSame('free', $subscription->planRecord?->code);
        }
    }

    public function test_restaurant_without_subscription_gets_the_free_plan_by_default(): void
    {
        Subscription::where('restaurant_id', $this->restaurant->id)->delete();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('plan.code', 'free')
            ->assertJsonPath('plan.is_free', true)
            ->assertJsonPath('plan.price', 0)
            ->assertJsonPath('plan.currency', 'XOF')
            ->assertJsonPath('plan.period', 'none')
            ->assertJsonPath('plan.status', 'active')
            ->assertJsonPath('plan.billing', 'none')
            ->assertJsonMissingPath('plan.payment_id')
            ->assertJsonMissingPath('plan.ends_at');
    }

    public function test_restaurateur_reads_their_plan_and_status(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/restaurant/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free')
            ->assertJsonPath('subscription.plan.is_free', true)
            ->assertJsonPath('subscription.status', 'active')
            ->assertJsonPath('subscription.is_active', true)
            ->assertJsonPath('subscription.billing', 'none')
            ->assertJsonMissingPath('subscription.payment_id')
            ->assertJsonMissingPath('subscription.provider_reference');

        $content = (string) $response->getContent();

        $this->assertStringNotContainsString('payment_id', $content);
        $this->assertStringNotContainsString('secret', $content);
    }

    public function test_subscription_and_plans_require_authentication(): void
    {
        $this->getJson('/api/v1/restaurant/subscription')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->getJson('/api/v1/admin/plans')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => 'free',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_client_cannot_read_a_restaurant_subscription_or_plans(): void
    {
        Sanctum::actingAs($this->client);

        $this->getJson('/api/v1/restaurant/subscription')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

        $this->getJson('/api/v1/admin/plans')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_restaurateur_cannot_list_plans(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/admin/plans')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_client_cannot_assign_a_plan(): void
    {
        $plan = $this->makeTestPlan();

        Sanctum::actingAs($this->client);

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => $plan->code,
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

        $this->assertSame(
            'free',
            Subscription::where('restaurant_id', $this->restaurant->id)
                ->where('is_active', true)
                ->firstOrFail()
                ->planRecord
                ->code,
        );
    }

    public function test_plan_assignment_policy_requires_admin(): void
    {
        $this->assertTrue(
            Gate::forUser($this->admin)->allows('assignAnyPlan', Restaurant::class),
        );
        $this->assertFalse(
            Gate::forUser($this->owner)->allows('assignAnyPlan', Restaurant::class),
        );
        $this->assertFalse(
            Gate::forUser($this->client)->allows('assignAnyPlan', Restaurant::class),
        );
    }

    public function test_admin_lists_plans_without_payment_data(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/plans')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'free')
            ->assertJsonPath('data.0.price', 0)
            ->assertJsonPath('data.0.currency', 'XOF')
            ->assertJsonPath('data.0.period', 'none')
            ->assertJsonPath('data.0.is_free', true)
            ->assertJsonPath('data.0.is_active', true);

        $payload = (array) $response->json('data.0');

        $this->assertArrayHasKey('name', $payload);
        $this->assertArrayHasKey('limits', $payload);
        $this->assertArrayNotHasKey('payment_id', $payload);
        $this->assertArrayNotHasKey('secret', $payload);
    }

    public function test_admin_restaurant_list_exposes_the_current_plan_only(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->getJson(
            '/api/v1/admin/restaurants?q='.urlencode($this->restaurant->name).'&per_page=100',
        )
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->restaurant->id)
            ->assertJsonPath('data.0.plan.code', 'free')
            ->assertJsonPath('data.0.plan.name', 'Gratuit')
            ->assertJsonPath('data.0.plan.is_free', true);

        $plan = (array) $response->json('data.0.plan');

        $this->assertArrayNotHasKey('price', $plan);
        $this->assertArrayNotHasKey('payment_id', $plan);
    }

    public function test_admin_restaurant_list_ignores_a_newer_inactive_subscription(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();

        // Une ligne historique inactive plus récente ne doit pas masquer
        // l'abonnement actif plus ancien dans la relation `activeSubscription`.
        Subscription::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'plan_id' => $free->id,
            'status' => SubscriptionStatus::Cancelled,
            'is_active' => false,
            'starts_at' => now(),
            'ends_at' => null,
        ]);

        Sanctum::actingAs($this->admin);

        $this->getJson(
            '/api/v1/admin/restaurants?q='.urlencode($this->restaurant->name).'&per_page=100',
        )
            ->assertOk()
            ->assertJsonPath('data.0.plan.code', 'free')
            ->assertJsonPath('data.0.plan.is_free', true);
    }

    public function test_unknown_restaurant_is_rejected_for_plan_assignment(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/99999999/plan', [
            'plan' => 'free',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_plan_assignment_is_rate_limited(): void
    {
        Sanctum::actingAs($this->admin);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
                'plan' => 'free',
            ])->assertOk();
        }

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => 'free',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('Retry-After');
    }

    public function test_plan_listing_is_rate_limited(): void
    {
        Sanctum::actingAs($this->admin);

        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/admin/plans')->assertOk();
        }

        $this->getJson('/api/v1/admin/plans')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('Retry-After');
    }

    public function test_free_plan_cannot_be_soft_deleted(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();

        $this->assertProtectedFreePlan(fn () => $free->delete());
        $this->assertProtectedFreePlan(
            fn () => DB::table('plans')->where('id', $free->id)->update(['deleted_at' => now()]),
        );

        $this->assertSame('free', app(SubscriptionService::class)->freePlan()->code);
    }

    public function test_free_plan_cannot_be_deactivated_or_hard_deleted_or_recoded(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();

        $this->assertProtectedFreePlan(fn () => $free->update(['is_active' => false]));
        $this->assertProtectedFreePlan(fn () => $free->update(['code' => 'gratuit']));
        $this->assertProtectedFreePlan(fn () => $free->forceDelete());

        $fresh = Plan::where('code', 'free')->firstOrFail();
        $this->assertTrue($fresh->is_active);
        $this->assertNull($fresh->deleted_at);
    }

    public function test_plans_table_cannot_be_truncated(): void
    {
        $this->assertProtectedFreePlan(fn () => DB::statement('TRUNCATE plans CASCADE'));

        $this->assertSame('free', app(SubscriptionService::class)->freePlan()->code);
    }

    public function test_free_plan_name_can_still_be_changed(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();
        $name = $free->name;

        $free->update(['name' => $name.' bis']);
        $this->assertSame($name.' bis', $free->fresh()->name);

        $free->update(['name' => $name]);
    }

    public function test_other_plans_can_still_be_deactivated_and_deleted(): void
    {
        $plan = $this->makeTestPlan();

        $plan->update(['is_active' => false]);
        $plan->delete();

        $this->assertSoftDeleted('plans', ['id' => $plan->id]);
    }

    public function test_concurrent_assignments_keep_consistent_before_and_after_snapshots(): void
    {
        $planA = $this->makeTestPlan();
        $planB = $this->makeTestPlan();

        // Une transaction externe tient le verrou de la fiche : les deux
        // processus enfants doivent s'y bloquer, puis s'exécuter l'un après
        // l'autre sans perdre d'état intermédiaire.
        DB::beginTransaction();
        Restaurant::whereKey($this->restaurant->id)->lockForUpdate()->first();

        $children = [
            $this->spawnAssignment($planA->code),
            $this->spawnAssignment($planB->code),
        ];

        // Attente observable : chaque enfant écrit READY avant d'appeler le
        // service. Une fois les deux prêts, ils doivent rester en vie (bloqués
        // sur le verrou) : sans `lockForUpdate`, ils se termineraient en
        // quelques centaines de millisecondes.
        foreach ($children as $child) {
            stream_set_blocking($child['pipes'][1], false);
        }

        $ready = [];
        $deadline = microtime(true) + 90;
        $buffers = ['', ''];
        while (microtime(true) < $deadline && count($ready) < 2) {
            foreach ($children as $i => $child) {
                $buffers[$i] .= (string) fread($child['pipes'][1], 8192);
                if (str_contains($buffers[$i], 'READY')) {
                    $ready[$i] = true;
                }
            }
            usleep(100_000);
        }

        $this->assertCount(2, $ready, 'Les deux enfants doivent démarrer.');

        usleep(3_000_000);

        foreach ($children as $child) {
            $this->assertTrue(
                proc_get_status($child['process'])['running'],
                'Le processus doit attendre le verrou de la fiche.',
            );
        }

        foreach ($children as $child) {
            stream_set_blocking($child['pipes'][1], true);
        }

        DB::commit();

        $results = array_map(fn (array $child) => $this->collectAssignment($child), $children);

        $first = collect($results)->firstWhere('before', 'free');
        $this->assertNotNull($first, 'Une assignation doit partir de l\'état free.');

        $second = collect($results)->first(fn (array $r) => $r !== $first);

        $this->assertSame($first['after'], $second['before']);
        $this->assertNotSame($first['after'], $second['after']);
        $this->assertEqualsCanonicalizing(
            [$planA->code, $planB->code],
            [$first['after'], $second['after']],
        );

        $active = Subscription::where('restaurant_id', $this->restaurant->id)
            ->where('is_active', true)
            ->get();

        $this->assertCount(1, $active);
        $this->assertSame($second['after'], $active->first()->planRecord->code);
    }

    public function test_admin_assigns_a_plan_and_audits_the_change(): void
    {
        $plan = $this->makeTestPlan();
        $before = Subscription::where('restaurant_id', $this->restaurant->id)
            ->where('is_active', true)
            ->firstOrFail();

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => $plan->code,
        ])
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', $plan->code)
            ->assertJsonPath('subscription.plan.name', $plan->name)
            ->assertJsonPath('subscription.plan.price', $plan->price)
            ->assertJsonPath('subscription.plan.currency', 'XOF')
            ->assertJsonPath('subscription.status', 'active')
            ->assertJsonPath('subscription.billing', 'none')
            ->assertJsonMissingPath('subscription.payment_id');

        $after = Subscription::where('restaurant_id', $this->restaurant->id)
            ->where('is_active', true)
            ->firstOrFail();

        $this->assertSame($before->id, $after->id);
        $this->assertSame($plan->id, $after->plan_id);
        $this->assertSame('active', $after->status->value);

        $event = DB::table('audit_events')
            ->where('type', 'subscription_changed')
            ->where('subject_type', 'subscription')
            ->where('subject_id', $after->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($event);
        $this->assertSame($this->admin->id, (int) $event->actor_id);

        $payloadBefore = json_decode((string) $event->before, true);
        $payloadAfter = json_decode((string) $event->after, true);

        $this->assertSame('free', $payloadBefore['plan']);
        $this->assertSame($plan->code, $payloadAfter['plan']);
        $this->assertSame('active', $payloadAfter['status']);
        $this->assertSame($this->restaurant->id, $payloadAfter['restaurant_id']);
    }

    public function test_reassigning_the_same_plan_is_still_audited(): void
    {
        $subscription = Subscription::where('restaurant_id', $this->restaurant->id)
            ->where('is_active', true)
            ->firstOrFail();

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => 'free',
        ])->assertOk();

        $event = DB::table('audit_events')
            ->where('type', 'subscription_changed')
            ->where('subject_type', 'subscription')
            ->where('subject_id', $subscription->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($event, 'Une assignation identique reste une action admin auditée.');

        $payloadBefore = json_decode((string) $event->before, true);
        $payloadAfter = json_decode((string) $event->after, true);

        $this->assertSame('free', $payloadBefore['plan']);
        $this->assertSame('free', $payloadAfter['plan']);
        $this->assertSame('active', $payloadBefore['status']);
        $this->assertSame('active', $payloadAfter['status']);
    }

    public function test_unknown_plan_code_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => 'offre-inconnue',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PLAN_NOT_FOUND');
    }

    public function test_soft_deleted_plan_is_rejected(): void
    {
        $plan = $this->makeTestPlan();
        $plan->delete();

        Sanctum::actingAs($this->admin);

        try {
            $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
                'plan' => $plan->code,
            ])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'PLAN_NOT_FOUND');
        } finally {
            Plan::withTrashed()->whereKey($plan->id)->forceDelete();
        }
    }

    public function test_soft_deleted_restaurant_is_rejected_for_plan_assignment(): void
    {
        $restaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $this->owner->id,
                'slug' => Str::slug('plans-supprime-'.Str::random(10)),
                'onboarding_status' => 'approved',
            ]),
        );

        $restaurant->delete();

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/plan', [
            'plan' => 'free',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_inactive_plan_is_rejected(): void
    {
        $plan = $this->makeTestPlan(['is_active' => false]);

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => $plan->code,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PLAN_INACTIVE');

        $this->assertSame(
            'free',
            Subscription::where('restaurant_id', $this->restaurant->id)
                ->where('is_active', true)
                ->firstOrFail()
                ->planRecord
                ->code,
        );
    }

    public function test_client_price_or_currency_is_rejected(): void
    {
        $plan = $this->makeTestPlan();

        Sanctum::actingAs($this->admin);

        foreach ([
            ['price' => 1],
            ['currency' => 'EUR'],
            ['name' => 'Plan falsifié'],
            ['payment_id' => 'pay_123'],
            ['card_number' => '4242424242424242'],
        ] as $forbidden) {
            $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
                'plan' => $plan->code,
                ...$forbidden,
            ])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED');
        }

        $this->assertSame(
            $plan->price,
            Plan::whereKey($plan->id)->firstOrFail()->price,
        );
        $this->assertSame(
            'free',
            Subscription::where('restaurant_id', $this->restaurant->id)
                ->where('is_active', true)
                ->firstOrFail()
                ->planRecord
                ->code,
        );
    }

    public function test_restaurateur_cannot_assign_a_plan(): void
    {
        $plan = $this->makeTestPlan();

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => $plan->code,
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

        $this->assertSame(
            'free',
            Subscription::where('restaurant_id', $this->restaurant->id)
                ->where('is_active', true)
                ->firstOrFail()
                ->planRecord
                ->code,
        );
    }

    public function test_restaurateur_subscription_route_is_read_only(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/subscription', [
            'plan' => 'free',
        ])->assertMethodNotAllowed();

        $this->putJson('/api/v1/restaurant/subscription', [
            'plan' => 'free',
        ])->assertMethodNotAllowed();
    }

    public function test_plan_limits_do_not_block_pilot_features(): void
    {
        $plan = $this->makeTestPlan([
            'limits' => ['max_dishes' => 0, 'max_categories' => 0, 'orders' => 0],
        ]);

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/restaurants/'.$this->restaurant->id.'/plan', [
            'plan' => $plan->code,
        ])->assertOk();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('plan.code', $plan->code);

        // Aucune fonctionnalité n'est conditionnée au plan pendant le pilote :
        // la vérification du menu reste ouverte malgré des limites à zéro.
        $this->postJson('/api/v1/restaurant/menu/verify')
            ->assertOk();
    }

    public function test_free_backfill_does_not_replace_an_active_test_plan(): void
    {
        $plan = $this->makeTestPlan();

        app(SubscriptionService::class)->assign($this->restaurant, $plan);
        app(SubscriptionService::class)->ensureFree($this->restaurant);

        $this->assertSame(
            $plan->code,
            Subscription::where('restaurant_id', $this->restaurant->id)
                ->where('is_active', true)
                ->firstOrFail()
                ->planRecord
                ->code,
        );
    }

    public function test_assign_returns_the_before_and_after_snapshot(): void
    {
        $plan = $this->makeTestPlan();

        $assignment = app(SubscriptionService::class)->assign($this->restaurant, $plan);

        $this->assertSame('free', $assignment->before->plan->code);
        $this->assertSame('active', $assignment->before->status->value);
        $this->assertSame($plan->code, $assignment->after->plan->code);
        $this->assertSame('active', $assignment->after->status->value);
        $this->assertSame($plan->id, $assignment->subscription->plan_id);
    }

    public function test_legacy_subscription_without_plan_is_attached_to_free(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();

        Subscription::where('restaurant_id', $this->restaurant->id)->delete();

        DB::table('subscriptions')->insert([
            'restaurant_id' => $this->restaurant->id,
            'plan' => 'elite',
            'plan_id' => null,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $subscription = app(SubscriptionService::class)->ensureFree($this->restaurant);

        $this->assertSame($free->id, $subscription->plan_id);
        $this->assertSame('free', $subscription->planRecord?->code);
        $this->assertSame(
            'elite',
            DB::table('subscriptions')->where('id', $subscription->id)->value('plan'),
            'L’ancienne valeur ENUM reste une trace historique.',
        );

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free')
            ->assertJsonPath('subscription.status', 'active');
    }

    public function test_legacy_enum_plan_is_not_read_by_the_domain(): void
    {
        $free = Plan::where('code', 'free')->firstOrFail();

        Subscription::where('restaurant_id', $this->restaurant->id)->delete();

        DB::table('subscriptions')->insert([
            'restaurant_id' => $this->restaurant->id,
            'plan' => 'elite',
            'plan_id' => $free->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free')
            ->assertJsonPath('subscription.plan.name', $free->name);
    }

    private function assertProtectedFreePlan(callable $mutation): void
    {
        try {
            $mutation();
        } catch (\Throwable $e) {
            $this->assertStringContainsString('free_plan_protected', $e->getMessage());
            $this->assertSame('23000', (string) $e->getCode());

            return;
        }

        $this->fail('Le plan système free doit être protégé.');
    }

    /**
     * Lance un vrai processus PHP qui assigne un plan, sur sa propre connexion.
     *
     * @return array{process: resource, pipes: array<int, resource>}
     */
    private function spawnAssignment(string $planCode): array
    {
        $code = sprintf(
            'echo "READY "; flush(); $r = App\Models\Restaurant::findOrFail(%d); $p = App\Models\Plan::where("code", %s)->firstOrFail(); '
            .'$a = app(App\Subscriptions\SubscriptionService::class)->assign($r, $p); '
            .'echo "RESULT:".json_encode(["before" => $a->before->plan->code, "after" => $a->after->plan->code]);',
            $this->restaurant->id,
            var_export($planCode, true),
        );

        $env = array_merge(getenv(), ['APP_ENV' => 'testing']);

        $process = proc_open(
            [PHP_BINARY, 'artisan', 'tinker', '--execute='.$code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
            $env,
        );

        $this->assertIsResource($process);

        return ['process' => $process, 'pipes' => $pipes];
    }

    /**
     * @param  array{process: resource, pipes: array<int, resource>}  $child
     * @return array{before: string, after: string}
     */
    private function collectAssignment(array $child): array
    {
        $out = (string) stream_get_contents($child['pipes'][1]);
        $err = (string) stream_get_contents($child['pipes'][2]);
        proc_close($child['process']);

        $this->assertMatchesRegularExpression('/RESULT:(\{.*\})/', $out, $out.$err);
        preg_match('/RESULT:(\{.*\})/', $out, $m);

        return json_decode($m[1], true);
    }

    private function makeTestPlan(array $attributes = []): Plan
    {
        $plan = Plan::factory()->create([
            'code' => 'plan-test-'.Str::lower(Str::random(8)),
            'name' => 'Plan de test',
            'price' => 0,
            'currency' => 'XOF',
            'period' => 'month',
            ...$attributes,
        ]);

        $this->planIds[] = $plan->id;

        return $plan;
    }
}

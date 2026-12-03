<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Onboarding restaurateur et validation admin (ticket #60, ADR-027, TDD).
 *
 * Un restaurateur vérifié soumet sa fiche en `pending`, elle reste invisible
 * publiquement. Un admin l'approuve, la refuse avec un motif ou la suspend ;
 * chaque décision est auditée. La visibilité publique exige `approved` et
 * `is_active`.
 */
class RestaurantOnboardingTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $owner;

    private User $admin;

    private User $client;

    /** @var list<int> */
    private array $restaurantIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'onboarding-owner-'.Str::uuid().'@example.test',
        ]));

        $this->admin = $this->trackUser(User::factory()->create([
            'role' => 'admin',
            'email' => 'onboarding-admin-'.Str::uuid().'@example.test',
        ]));

        $this->client = $this->trackUser(User::factory()->create([
            'role' => 'client',
            'email' => 'onboarding-client-'.Str::uuid().'@example.test',
        ]));
    }

    protected function tearDown(): void
    {
        $this->deleteAuditEvents();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_verified_restaurateur_submits_a_pending_restaurant(): void
    {
        Sanctum::actingAs($this->owner);

        $payload = $this->onboardingPayload();

        $response = $this->postJson('/api/v1/restaurant/onboarding', $payload);

        $response->assertCreated()
            ->assertJsonPath('restaurant.name', $payload['name'])
            ->assertJsonPath('restaurant.onboarding_status', 'pending')
            ->assertJsonPath('restaurant.onboarding_reason', null)
            ->assertJsonPath('restaurant.is_active', true)
            ->assertJsonPath('restaurant.slug', Str::slug($payload['name']));

        $restaurant = Restaurant::where('slug', $response->json('restaurant.slug'))->firstOrFail();
        $this->restaurantIds[] = $restaurant->id;
        $this->trackAnalyticsRestaurant($restaurant);

        $this->assertSame($this->owner->id, $restaurant->owner_id);
        $this->assertSame('pending', $restaurant->onboarding_status->value);

        $location = DB::selectOne(
            'SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM restaurants WHERE id = ?',
            [$restaurant->id],
        );

        $this->assertEqualsWithDelta((float) $payload['lat'], (float) $location->lat, 0.000001);
        $this->assertEqualsWithDelta((float) $payload['lng'], (float) $location->lng, 0.000001);

        $event = $this->latestEvent('restaurant_onboarding_submitted', $restaurant->id);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertSame('pending', $event->after['onboarding_status']);

        $rawAudit = json_encode($event->after, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString((string) $restaurant->phone, $rawAudit);
        $this->assertStringNotContainsString((string) $restaurant->email, $rawAudit);
        $this->assertStringNotContainsString((string) $restaurant->address, $rawAudit);
    }

    public function test_submission_suffixes_a_slug_already_taken(): void
    {
        $this->createRestaurant('approved', [
            'name' => 'Chez Doublon',
            'slug' => 'chez-doublon',
        ]);

        $secondOwner = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
        ]));

        Sanctum::actingAs($secondOwner);

        $response = $this->postJson('/api/v1/restaurant/onboarding', $this->onboardingPayload([
            'name' => 'Chez Doublon',
        ]))
            ->assertCreated()
            ->assertJsonPath('restaurant.slug', 'chez-doublon-2');

        $restaurant = Restaurant::where('slug', 'chez-doublon-2')->firstOrFail();
        $this->restaurantIds[] = $restaurant->id;
        $this->trackAnalyticsRestaurant($restaurant);
    }

    public function test_pending_restaurant_is_invisible_on_public_pages(): void
    {
        $restaurant = $this->createRestaurant('pending');

        $this->getJson('/api/v1/restaurants?city='.urlencode((string) $restaurant->city))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug.'/menu')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_restaurateur_reads_his_own_pending_status_without_restaurant_yet(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/onboarding')
            ->assertOk()
            ->assertJsonPath('restaurant', null);
    }

    public function test_status_endpoint_never_exposes_another_owner_restaurant(): void
    {
        $otherOwner = $this->trackUser(User::factory()->create(['role' => 'restaurant']));
        $otherRestaurant = $this->createRestaurant('pending', owner: $otherOwner);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/onboarding')
            ->assertOk()
            ->assertJsonPath('restaurant', null);

        $response = $this->getJson('/api/v1/restaurant/onboarding');

        $this->assertNotSame($otherRestaurant->slug, $response->json('restaurant.slug'));
    }

    public function test_restaurateur_sees_status_and_rejection_reason(): void
    {
        $restaurant = $this->createRestaurant('pending');

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/reject', [
            'reason' => 'Le RCCM fourni est illisible.',
        ])->assertOk();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/onboarding')
            ->assertOk()
            ->assertJsonPath('restaurant.id', $restaurant->id)
            ->assertJsonPath('restaurant.onboarding_status', 'rejected')
            ->assertJsonPath('restaurant.onboarding_reason', 'Le RCCM fourni est illisible.')
            ->assertJsonPath('restaurant.onboarding_reviewed_at', fn (mixed $value): bool => is_string($value));
    }

    public function test_restaurateur_cannot_submit_twice(): void
    {
        $this->createRestaurant('pending');

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/onboarding', $this->onboardingPayload())
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ONBOARDING_ALREADY_SUBMITTED');
    }

    public function test_submission_requires_a_verified_restaurateur(): void
    {
        $unverified = $this->trackUser(User::factory()->unverified()->create([
            'role' => 'restaurant',
        ]));

        Sanctum::actingAs($unverified);

        $this->postJson('/api/v1/restaurant/onboarding', $this->onboardingPayload())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_NOT_VERIFIED');
    }

    public function test_submission_is_rejected_for_a_client(): void
    {
        Sanctum::actingAs($this->client);

        $this->postJson('/api/v1/restaurant/onboarding', $this->onboardingPayload())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_submission_requires_authentication(): void
    {
        $this->getJson('/api/v1/restaurant/onboarding')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->postJson('/api/v1/restaurant/onboarding', $this->onboardingPayload())
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_submission_validates_fields(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/onboarding', [
            'name' => '',
            'phone' => 'pas-un-numero',
            'address' => '',
            'city' => '',
            'cuisine_type' => '',
            'email' => str_repeat('a', 190).'@example.test',
            'lat' => 6.3,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => ['name', 'phone', 'address', 'city', 'cuisine_type', 'email', 'lng'],
                ],
            ]);
    }

    public function test_submission_rejects_server_managed_fields(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/onboarding', $this->onboardingPayload([
            'owner_id' => $this->admin->id,
            'slug' => 'slug-forge',
            'country' => 'FR',
            'is_active' => false,
            'is_verified' => true,
            'is_demo' => true,
            'onboarding_status' => 'approved',
            'onboarding_reason' => 'Motif forgé.',
            'onboarding_reviewed_at' => now()->toIso8601String(),
            'onboarding_reviewed_by' => $this->admin->id,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => [
                        'owner_id',
                        'slug',
                        'country',
                        'is_active',
                        'is_verified',
                        'is_demo',
                        'onboarding_status',
                        'onboarding_reason',
                        'onboarding_reviewed_at',
                        'onboarding_reviewed_by',
                    ],
                ],
            ]);

        $this->assertSame(0, Restaurant::where('slug', 'slug-forge')->count());
        $this->assertSame(0, Restaurant::where('owner_id', $this->owner->id)->count());
    }

    /**
     * `VerifyCsrfToken` est volontairement inactif pendant PHPUnit
     * (`runningUnitTests()`), donc un 419 réel ne peut pas être testé ici. On
     * vérifie la configuration qui l'active : groupe stateful et absence
     * d'exception CSRF. Le 419 a été vérifié manuellement sur l'API locale
     * avec un `Origin` frontend et sans `X-XSRF-TOKEN`.
     */
    public function test_onboarding_and_admin_writes_are_csrf_protected(): void
    {
        $names = [
            'api.v1.restaurant.onboarding.store',
            'api.v1.admin.restaurants.approve',
            'api.v1.admin.restaurants.reject',
            'api.v1.admin.restaurants.suspend',
        ];

        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route absente : {$name}.");

            $this->assertContains(
                EnsureFrontendRequestsAreStateful::class,
                $route->gatherMiddleware(),
                "La route {$name} doit rester stateful pour que le CSRF s'applique.",
            );

            $this->assertFalse(
                collect($excluded)->contains(
                    static fn (string $except): bool => Str::is($except, $route->uri()),
                ),
                "La route {$name} ne doit pas être exemptée de CSRF.",
            );
        }
    }

    public function test_admin_lists_pending_restaurants_with_owner_information(): void
    {
        $pending = $this->createRestaurant('pending');
        $approved = $this->createRestaurant('approved');

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/restaurants?onboarding_status=pending&city='.urlencode((string) $pending->city))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.onboarding_status', 'pending')
            ->assertJsonPath('data.0.owner.id', $this->owner->id)
            ->assertJsonPath('data.0.owner.email', $this->owner->email)
            ->assertJsonPath('data.0.address', $pending->address)
            ->assertJsonPath('data.0.city', $pending->city)
            ->assertJsonPath('data.0.cuisine_type', $pending->cuisine_type);

        $this->assertNotSame($approved->id, $response->json('data.0.id'));
    }

    public function test_admin_list_reads_are_audited_with_filter_names_only(): void
    {
        $pending = $this->createRestaurant('pending');

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/restaurants?onboarding_status=pending&q=jean.dupont&city='.urlencode((string) $pending->city))
            ->assertOk();
        $this->getJson('/api/v1/admin/restaurants')->assertOk();

        $events = AuditEvent::where('type', 'admin_restaurants_listed')
            ->where('actor_id', $this->admin->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $events);
        $this->assertSame(['city', 'onboarding_status', 'q'], $events[0]->after['filters']);
        $this->assertSame([], $events[1]->after['filters']);
        $this->assertStringNotContainsString('jean.dupont', (string) json_encode($events[0]->after));
        $this->assertStringNotContainsString((string) $pending->city, (string) json_encode($events[0]->after));
        $this->assertNull($events[0]->subject_id);
    }

    public function test_refused_list_reads_are_not_audited(): void
    {
        $this->createRestaurant('pending');

        $before = AuditEvent::where('type', 'admin_restaurants_listed')->count();

        foreach ([$this->client, $this->owner] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/restaurants')->assertForbidden();
        }

        $this->assertSame($before, AuditEvent::where('type', 'admin_restaurants_listed')->count());
    }

    public function test_admin_list_hides_owner_contact_for_approved_restaurants(): void
    {
        $approved = $this->createRestaurant('approved');

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/restaurants?onboarding_status=approved&city='.urlencode((string) $approved->city))
            ->assertOk()
            ->assertJsonPath('data.0.id', $approved->id)
            ->assertJsonPath('data.0.owner.id', $this->owner->id)
            ->assertJsonPath('data.0.owner.name', $this->owner->name)
            ->assertJsonPath('data.0.owner.email', null)
            ->assertJsonPath('data.0.owner.phone', null);
    }

    public function test_admin_approves_and_restaurant_becomes_public(): void
    {
        $restaurant = $this->createRestaurant('pending');

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/approve')
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'approved')
            ->assertJsonPath('restaurant.onboarding_reason', null);

        $this->getJson('/api/v1/restaurants?city='.urlencode((string) $restaurant->city))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $restaurant->id);

        $detail = $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertOk()
            ->assertJsonPath('restaurant.id', $restaurant->id);

        $this->assertStringContainsString('"lundi"', (string) $detail->getContent());

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug.'/menu')
            ->assertOk();

        $event = $this->latestEvent('restaurant_onboarding_approved', $restaurant->id);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->admin->id, $event->actor_id);
        $this->assertSame('pending', $event->before['onboarding_status']);
        $this->assertSame('approved', $event->after['onboarding_status']);
    }

    public function test_new_restaurant_without_hours_returns_an_empty_object(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/v1/restaurant/onboarding', $this->onboardingPayload())
            ->assertCreated();

        $restaurant = Restaurant::where('slug', $response->json('restaurant.slug'))->firstOrFail();
        $this->restaurantIds[] = $restaurant->id;
        $this->trackAnalyticsRestaurant($restaurant);

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/approve')
            ->assertOk();

        $detail = $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk();

        // Une fiche neuve n'a pas d'horaires : le contrat attend un objet vide,
        // jamais un tableau JSON (Zod `z.record` côté web).
        $this->assertStringContainsString(
            '"opening_hours":{}',
            (string) $detail->getContent(),
        );
    }

    public function test_admin_rejects_with_reason_and_restaurant_disappears(): void
    {
        $restaurant = $this->createRestaurant('pending');

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertNotFound();

        Sanctum::actingAs($this->admin);

        $reason = 'Adresse invérifiable et téléphone injoignable.';

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/reject', [
            'reason' => $reason,
        ])
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'rejected')
            ->assertJsonPath('restaurant.onboarding_reason', $reason);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->getJson('/api/v1/restaurants?city='.urlencode((string) $restaurant->city))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $event = $this->latestEvent('restaurant_onboarding_rejected', $restaurant->id);
        $this->assertSame($this->admin->id, $event->actor_id);
        $this->assertSame('pending', $event->before['onboarding_status']);
        $this->assertSame('rejected', $event->after['onboarding_status']);
        $this->assertTrue($event->after['reason_present']);
        $this->assertStringNotContainsString($reason, json_encode($event->after, JSON_THROW_ON_ERROR));
    }

    public function test_admin_suspends_and_restaurant_disappears(): void
    {
        $restaurant = $this->createRestaurant('approved');

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/suspend', [
            'reason' => 'Fiche signalée pour contenu trompeur.',
        ])
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'suspended');

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertNotFound();

        $this->getJson('/api/v1/restaurants?city='.urlencode((string) $restaurant->city))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $event = $this->latestEvent('restaurant_onboarding_suspended', $restaurant->id);
        $this->assertSame('approved', $event->before['onboarding_status']);
        $this->assertSame('suspended', $event->after['onboarding_status']);
        $this->assertTrue($event->after['reason_present']);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/onboarding')
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'suspended')
            ->assertJsonPath('restaurant.onboarding_reason', 'Fiche signalée pour contenu trompeur.');
    }

    public function test_inactive_approved_restaurant_is_not_public(): void
    {
        $restaurant = $this->createRestaurant('approved', ['is_active' => false]);

        $this->getJson('/api/v1/restaurants?city='.urlencode((string) $restaurant->city))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertNotFound();
    }

    public function test_admin_routes_require_authentication(): void
    {
        $restaurant = $this->createRestaurant('pending');

        $this->getJson('/api/v1/admin/restaurants')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/approve')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_client_cannot_reach_admin_onboarding_routes(): void
    {
        $restaurant = $this->createRestaurant('pending');

        Sanctum::actingAs($this->client);

        foreach ([
            ['get', '/api/v1/admin/restaurants'],
            ['post', '/api/v1/admin/restaurants/'.$restaurant->id.'/approve'],
            ['post', '/api/v1/admin/restaurants/'.$restaurant->id.'/reject'],
            ['post', '/api/v1/admin/restaurants/'.$restaurant->id.'/suspend'],
        ] as [$method, $uri]) {
            $this->{$method.'Json'}($uri, $method === 'post' ? ['reason' => 'Motif suffisant.'] : [])
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
        }
    }

    public function test_restaurateur_cannot_decide_on_his_own_restaurant(): void
    {
        $restaurant = $this->createRestaurant('pending');

        Sanctum::actingAs($this->owner);

        foreach ([
            ['get', '/api/v1/admin/restaurants'],
            ['post', '/api/v1/admin/restaurants/'.$restaurant->id.'/approve'],
            ['post', '/api/v1/admin/restaurants/'.$restaurant->id.'/reject'],
            ['post', '/api/v1/admin/restaurants/'.$restaurant->id.'/suspend'],
        ] as [$method, $uri]) {
            $this->{$method.'Json'}($uri, $method === 'post' ? ['reason' => 'Motif suffisant.'] : [])
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
        }

        $this->assertSame('pending', $restaurant->fresh()->onboarding_status->value);
    }

    public function test_admin_can_approve_a_rejected_restaurant_again(): void
    {
        $restaurant = $this->createRestaurant('rejected', [
            'onboarding_reason' => 'Ancien motif de refus.',
        ]);

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$restaurant->id.'/approve')
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'approved')
            ->assertJsonPath('restaurant.onboarding_reason', null);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertOk()
            ->assertJsonPath('restaurant.id', $restaurant->id);
    }

    public function test_invalid_onboarding_transitions_are_refused(): void
    {
        $approved = $this->createRestaurant('approved');
        $pending = $this->createRestaurant('pending');

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$approved->id.'/approve')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ONBOARDING_ALREADY_APPROVED');

        $this->postJson('/api/v1/admin/restaurants/'.$approved->id.'/reject', [
            'reason' => 'Une fiche publiée se suspend, elle ne se refuse pas.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ONBOARDING_INVALID_TRANSITION');

        $this->postJson('/api/v1/admin/restaurants/'.$pending->id.'/suspend', [
            'reason' => 'Suspension impossible avant publication.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ONBOARDING_INVALID_TRANSITION');
    }

    public function test_reject_and_suspend_require_a_reason(): void
    {
        $pending = $this->createRestaurant('pending');
        $approved = $this->createRestaurant('approved');

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/'.$pending->id.'/reject', [
            'reason' => '',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['reason']]]);

        $this->postJson('/api/v1/admin/restaurants/'.$approved->id.'/suspend', [
            'reason' => '',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['reason']]]);
    }

    public function test_unknown_admin_restaurant_returns_not_found(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/restaurants/999999999/approve')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_onboarding_read_is_rate_limited(): void
    {
        Sanctum::actingAs($this->owner);

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/restaurant/onboarding')
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '60');
        }

        $this->getJson('/api/v1/restaurant/onboarding')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '60')
            ->assertHeader('Retry-After');
    }

    public function test_admin_search_does_not_expand_sql_wildcards(): void
    {
        $this->createRestaurant('pending');

        Sanctum::actingAs($this->admin);

        // `%` est échappé : ce n'est pas un joker qui rendrait toutes les
        // fiches, mais un caractère littéral absent des noms.
        $this->getJson('/api/v1/admin/restaurants?q=%25')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_existing_restaurants_are_approved(): void
    {
        $this->assertSame(
            0,
            Restaurant::where('onboarding_status', '!=', 'approved')->count(),
            'La migration doit approuver toutes les fiches existantes.',
        );

        $this->getJson('/api/v1/restaurants?per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 50);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function onboardingPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Chez Awa '.Str::upper(Str::random(6)),
            'description' => 'Cuisine béninoise de quartier, spécialités au feu de bois.',
            'phone' => '+229 01 23 45 67 89',
            'email' => 'contact-'.Str::lower(Str::random(8)).'@example.test',
            'address' => '12 rue des Palmiers',
            'city' => 'Ville-'.Str::lower(Str::random(8)),
            'cuisine_type' => 'Béninoise',
            'price_range' => '2',
            'lat' => 6.3654,
            'lng' => 2.4357,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRestaurant(string $status, array $overrides = [], ?User $owner = null): Restaurant
    {
        $restaurant = Restaurant::factory()->create(array_merge([
            'owner_id' => ($owner ?? $this->owner)->id,
            'slug' => Str::slug('onboarding-'.Str::random(10)),
            'city' => 'Ville-'.Str::lower(Str::random(8)),
            'onboarding_status' => $status,
        ], $overrides));

        $this->restaurantIds[] = $restaurant->id;

        return $this->trackAnalyticsRestaurant($restaurant);
    }

    private function trackUser(User $user): User
    {
        return $this->trackAnalyticsUser($user);
    }

    private function latestEvent(string $type, int $restaurantId): AuditEvent
    {
        return AuditEvent::where('subject_type', 'restaurant')
            ->where('subject_id', $restaurantId)
            ->where('type', $type)
            ->latest('id')
            ->firstOrFail();
    }

    private function deleteAuditEvents(): void
    {
        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            DB::table('audit_events')
                ->where('subject_type', 'restaurant')
                ->whereIn('subject_id', $this->restaurantIds)
                ->delete();
            DB::table('audit_events')
                ->where('type', 'admin_restaurants_listed')
                ->whereIn('actor_id', [$this->admin->id, $this->client->id, $this->owner->id])
                ->delete();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }
    }
}

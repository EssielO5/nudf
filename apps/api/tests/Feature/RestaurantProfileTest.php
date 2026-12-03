<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Fiche et horaires du restaurateur (ticket #61).
 *
 * Le restaurateur modifie sa propre fiche et ses horaires ; la fiche publique
 * suit immédiatement. Les horaires sont validés jour par jour, une journée
 * fermée s'écrit avec deux bornes nulles, et chaque modification est auditée
 * avec l'avant et l'après. Aucune route ne porte d'identifiant de restaurant :
 * l'isolation vient du compte connecté, la Policy restant une seconde barrière.
 */
class RestaurantProfileTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    /** @var list<string> */
    private const DAYS = [
        'lundi',
        'mardi',
        'mercredi',
        'jeudi',
        'vendredi',
        'samedi',
        'dimanche',
    ];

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
            'email' => 'profile-owner-'.Str::uuid().'@example.test',
        ]));

        $this->admin = $this->trackUser(User::factory()->create([
            'role' => 'admin',
            'email' => 'profile-admin-'.Str::uuid().'@example.test',
        ]));

        $this->client = $this->trackUser(User::factory()->create([
            'role' => 'client',
            'email' => 'profile-client-'.Str::uuid().'@example.test',
        ]));
    }

    protected function tearDown(): void
    {
        $this->deleteAuditEvents();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_restaurateur_updates_profile_and_public_page_reflects_changes(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $response = $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Chez Awa Modifiée',
            'description' => 'Nouvelle description <script>alert(1)</script>',
            'phone' => '+229 01 98 76 54 32',
            'email' => 'NOUVELLE@EXAMPLE.TEST',
            'address' => '45 avenue de la Paix',
            'city' => 'Porto-Novo',
            'cuisine_type' => 'Béninoise',
            'price_range' => 3,
            'delivery_fee' => 750,
            'opening_hours' => $this->validHours(),
        ])
            ->assertOk()
            ->assertJsonPath('restaurant.id', $restaurant->id)
            ->assertJsonPath('restaurant.name', 'Chez Awa Modifiée')
            ->assertJsonPath('restaurant.description', 'Nouvelle description <script>alert(1)</script>')
            ->assertJsonPath('restaurant.phone', '+2290198765432')
            ->assertJsonPath('restaurant.email', 'nouvelle@example.test')
            ->assertJsonPath('restaurant.address', '45 avenue de la Paix')
            ->assertJsonPath('restaurant.city', 'Porto-Novo')
            ->assertJsonPath('restaurant.cuisine_type', 'Béninoise')
            ->assertJsonPath('restaurant.price_range', '3')
            ->assertJsonPath('restaurant.delivery_fee', 750)
            ->assertJsonPath('restaurant.slug', $restaurant->slug)
            ->assertJsonPath('restaurant.opening_hours.lundi.open', '11:00')
            ->assertJsonPath('restaurant.opening_hours.dimanche.close', '22:00');

        $fresh = $restaurant->fresh();

        $this->assertSame('Chez Awa Modifiée', $fresh->name);
        $this->assertSame('+2290198765432', $fresh->phone);
        $this->assertSame('nouvelle@example.test', $fresh->email);
        $this->assertSame('3', $fresh->price_range);
        $this->assertSame(750, $fresh->delivery_fee);

        // La fiche publique reflète la modification immédiatement.
        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertOk()
            ->assertJsonPath('restaurant.name', 'Chez Awa Modifiée')
            ->assertJsonPath('restaurant.description', 'Nouvelle description <script>alert(1)</script>')
            ->assertJsonPath('restaurant.phone', '+2290198765432')
            ->assertJsonPath('restaurant.email', 'nouvelle@example.test')
            ->assertJsonPath('restaurant.address', '45 avenue de la Paix')
            ->assertJsonPath('restaurant.city', 'Porto-Novo')
            ->assertJsonPath('restaurant.cuisine_type', 'Béninoise')
            ->assertJsonPath('restaurant.price_range', '3')
            ->assertJsonPath('restaurant.delivery_fee', 750)
            ->assertJsonPath('restaurant.opening_hours.lundi.open', '11:00');
    }

    public function test_pending_profile_can_be_edited_and_stays_private(): void
    {
        $restaurant = $this->createRestaurant(['onboarding_status' => 'pending']);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/profile')
            ->assertOk()
            ->assertJsonPath('restaurant.onboarding_status', 'pending')
            ->assertJsonPath('restaurant.is_public', false);

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Chez En Attente',
        ])
            ->assertOk()
            ->assertJsonPath('restaurant.name', 'Chez En Attente')
            ->assertJsonPath('restaurant.onboarding_status', 'pending')
            ->assertJsonPath('restaurant.is_public', false);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertNotFound();
    }

    public function test_hours_update_supports_closed_days_and_overnight_ranges(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $hours = $this->hours([
            'mardi' => ['open' => null, 'close' => null],
            'vendredi' => ['open' => '18:00', 'close' => '01:30'],
        ]);

        $this->putJson('/api/v1/restaurant/profile', [
            'opening_hours' => $hours,
        ])
            ->assertOk()
            ->assertJsonPath('restaurant.opening_hours.mardi.open', null)
            ->assertJsonPath('restaurant.opening_hours.mardi.close', null)
            ->assertJsonPath('restaurant.opening_hours.vendredi.open', '18:00')
            ->assertJsonPath('restaurant.opening_hours.vendredi.close', '01:30');

        $stored = $restaurant->fresh()->opening_hours;

        $this->assertSame(['open' => null, 'close' => null], $stored['mardi']);
        $this->assertSame(['open' => '18:00', 'close' => '01:30'], $stored['vendredi']);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)
            ->assertOk()
            ->assertJsonPath('restaurant.opening_hours.mardi.open', null)
            ->assertJsonPath('restaurant.opening_hours.vendredi.close', '01:30');
    }

    public function test_partial_update_preserves_untouched_fields_and_hours(): void
    {
        $restaurant = $this->createRestaurant();
        $originalHours = $restaurant->opening_hours;

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Nom Seul',
        ])
            ->assertOk()
            ->assertJsonPath('restaurant.name', 'Nom Seul')
            ->assertJsonPath('restaurant.opening_hours.lundi.open', '11:00');

        $fresh = $restaurant->fresh();

        $this->assertSame('Nom Seul', $fresh->name);
        $this->assertSame($restaurant->phone, $fresh->phone);
        $this->assertSame($restaurant->city, $fresh->city);
        // JSONB ne conserve pas l'ordre des clés : on compare le contenu.
        $this->assertEquals($originalHours, $fresh->opening_hours);
    }

    public function test_hours_reject_invalid_time_format_with_field_details(): void
    {
        $restaurant = $this->createRestaurant();
        $originalHours = $restaurant->opening_hours;

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'opening_hours' => $this->hours([
                'lundi' => ['open' => '25:00', 'close' => '23:00'],
            ]),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => ['opening_hours.lundi.open'],
                ],
            ]);

        $this->assertEquals($originalHours, $restaurant->fresh()->opening_hours);
    }

    public function test_hours_reject_incomplete_or_identical_bounds(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        // Une seule plage par jour (ADR-004) : un chevauchement ne peut venir
        // que de bornes identiques, et une demi-plage n'a pas de sens.
        $this->putJson('/api/v1/restaurant/profile', [
            'opening_hours' => $this->hours([
                'mardi' => ['open' => '11:00', 'close' => null],
            ]),
        ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'error' => [
                    'details' => ['opening_hours.mardi.close'],
                ],
            ]);

        $this->putJson('/api/v1/restaurant/profile', [
            'opening_hours' => $this->hours([
                'mercredi' => ['open' => '12:00', 'close' => '12:00'],
            ]),
        ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'error' => [
                    'details' => ['opening_hours.mercredi.close'],
                ],
            ]);

        $this->assertSame('11:00', $restaurant->fresh()->opening_hours['mardi']['open']);
        $this->assertSame('23:00', $restaurant->fresh()->opening_hours['mercredi']['close']);
    }

    public function test_hours_require_all_seven_days(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $hours = Arr::except($this->validHours(), ['dimanche']);

        $this->putJson('/api/v1/restaurant/profile', [
            'opening_hours' => $hours,
        ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'error' => [
                    'details' => ['opening_hours.dimanche'],
                ],
            ]);

        $this->assertSame(
            '22:00',
            $restaurant->fresh()->opening_hours['dimanche']['close'],
        );
    }

    public function test_hours_reject_unknown_days_and_unknown_keys(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $withUnknownDay = $this->validHours();
        $withUnknownDay['funday'] = ['open' => '10:00', 'close' => '12:00'];

        $this->putJson('/api/v1/restaurant/profile', [
            'opening_hours' => $withUnknownDay,
        ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'error' => [
                    'details' => ['opening_hours'],
                ],
            ]);

        $this->putJson('/api/v1/restaurant/profile', [
            'opening_hours' => $this->hours([
                'lundi' => ['open' => '11:00', 'close' => '23:00', 'closed' => false],
            ]),
        ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'error' => [
                    'details' => ['opening_hours.lundi'],
                ],
            ]);

        $this->assertSame('11:00', $restaurant->fresh()->opening_hours['lundi']['open']);
    }

    public function test_profile_validation_rejects_invalid_fields(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $response = $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'x',
            'description' => str_repeat('a', 2001),
            'phone' => 'pas-un-numero',
            'email' => 'pas-un-email',
            'address' => '',
            'city' => '',
            'cuisine_type' => '',
            'price_range' => '5',
            'opening_hours' => 'fermé',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => [
                        'name',
                        'description',
                        'phone',
                        'email',
                        'address',
                        'city',
                        'cuisine_type',
                        'price_range',
                        'opening_hours',
                    ],
                ],
            ]);

        $this->assertSame($restaurant->name, $restaurant->fresh()->name);

        // Le refus ne laisse fuir ni SQL, ni pilote, ni détail interne.
        $body = (string) $response->getContent();
        $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $body);
        $this->assertStringNotContainsStringIgnoringCase('pgsql', $body);
        $this->assertStringNotContainsStringIgnoringCase('select ', $body);
    }

    public function test_profile_update_rejects_server_managed_fields(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Tentative',
            'id' => 999999,
            'restaurant_id' => $restaurant->id,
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
            'location' => 'SRID=4326;POINT(2.4357 6.3654)',
            'created_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => [
                        'id',
                        'restaurant_id',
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
                        'location',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ]);

        $fresh = $restaurant->fresh();

        $this->assertSame($restaurant->name, $fresh->name);
        $this->assertSame($this->owner->id, (int) $fresh->owner_id);
        $this->assertSame($restaurant->slug, $fresh->slug);
        $this->assertSame($restaurant->country, $fresh->country);
        $this->assertSame('approved', $fresh->onboarding_status->value);
        $this->assertSame((bool) $restaurant->is_active, (bool) $fresh->is_active);
        $this->assertSame((bool) $restaurant->is_verified, (bool) $fresh->is_verified);
    }

    public function test_restaurateur_cannot_modify_another_restaurant(): void
    {
        $first = $this->createRestaurant();

        $otherOwner = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'profile-other-'.Str::uuid().'@example.test',
        ]));
        $second = $this->createRestaurant(owner: $otherOwner);

        $firstName = $first->name;

        Sanctum::actingAs($otherOwner);

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Chez le Voisin',
            'restaurant_id' => $first->id,
        ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'error' => [
                    'details' => ['restaurant_id'],
                ],
            ]);

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Chez le Voisin',
        ])
            ->assertOk()
            ->assertJsonPath('restaurant.id', $second->id)
            ->assertJsonPath('restaurant.name', 'Chez le Voisin');

        $this->assertSame($firstName, $first->fresh()->name);
        $this->assertSame('Chez le Voisin', $second->fresh()->name);
    }

    public function test_restaurateur_without_restaurant_gets_not_found(): void
    {
        $orphan = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'profile-orphan-'.Str::uuid().'@example.test',
        ]));

        Sanctum::actingAs($orphan);

        $this->getJson('/api/v1/restaurant/profile')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Chez Personne',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_profile_response_never_exposes_server_managed_fields(): void
    {
        $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/profile')
            ->assertOk()
            ->assertJsonPath('restaurant.opening_hours.lundi.open', '11:00')
            ->assertJsonPath('restaurant.is_public', true)
            ->assertJsonMissingPath('restaurant.owner_id')
            ->assertJsonMissingPath('restaurant.owner')
            ->assertJsonMissingPath('restaurant.onboarding_reviewed_by')
            ->assertJsonMissingPath('restaurant.location');
    }

    public function test_profile_exposes_lat_and_lng_to_the_owner(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/profile')
            ->assertOk()
            ->assertJsonPath('restaurant.lat', 6.3654)
            ->assertJsonPath('restaurant.lng', 2.4357);
    }

    public function test_profile_exposes_null_coordinates_without_location(): void
    {
        $restaurant = $this->createRestaurant();
        DB::statement('UPDATE restaurants SET location = NULL WHERE id = ?', [$restaurant->id]);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/profile')
            ->assertOk()
            ->assertJsonPath('restaurant.lat', null)
            ->assertJsonPath('restaurant.lng', null);
    }

    public function test_profile_update_repositions_the_restaurant(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', ['lat' => 6.5, 'lng' => 2.6])
            ->assertOk()
            ->assertJsonPath('restaurant.lat', 6.5)
            ->assertJsonPath('restaurant.lng', 2.6);

        $this->assertEqualsWithDelta(6.5, $this->coords($restaurant)['lat'], 0.000001);
        $this->assertEqualsWithDelta(2.6, $this->coords($restaurant)['lng'], 0.000001);
    }

    public function test_repositioning_is_reflected_by_public_distance_search(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $near = fn () => collect(
            $this->getJson('/api/v1/restaurants?lat=6.3654&lng=2.4357&radius=500&per_page=100')
                ->assertOk()
                ->json('data'),
        )->pluck('id')->contains($restaurant->id);

        $this->assertTrue($near());

        $this->putJson('/api/v1/restaurant/profile', ['lat' => 6.9, 'lng' => 2.9])->assertOk();

        $this->assertFalse($near());
    }

    public function test_repositioning_can_be_combined_with_other_fields(): void
    {
        $restaurant = $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'city' => 'Porto-Novo',
            'lat' => 6.4969,
            'lng' => 2.6289,
        ])->assertOk()->assertJsonPath('restaurant.city', 'Porto-Novo');

        $this->assertEqualsWithDelta(6.4969, $this->coords($restaurant)['lat'], 0.000001);
    }

    public function test_position_can_be_removed_with_two_nulls(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', ['lat' => null, 'lng' => null])
            ->assertOk()
            ->assertJsonPath('restaurant.lat', null)
            ->assertJsonPath('restaurant.lng', null);

        $this->assertNull($this->coords($restaurant)['lat']);
    }

    public function test_update_without_coordinates_keeps_the_position(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', ['name' => 'Nom Sans Position'])->assertOk();

        $this->assertEqualsWithDelta(6.3654, $this->coords($restaurant)['lat'], 0.000001);
    }

    public function test_lat_without_lng_or_lng_without_lat_is_rejected(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', ['lat' => 6.5])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['lng']]]);
        $this->putJson('/api/v1/restaurant/profile', ['lng' => 2.5])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['lat']]]);
        $this->putJson('/api/v1/restaurant/profile', ['lat' => null, 'lng' => 2.5])
            ->assertStatus(422);

        $this->assertEqualsWithDelta(6.3654, $this->coords($restaurant)['lat'], 0.000001);
    }

    public function test_out_of_range_or_non_numeric_coordinates_are_rejected(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        foreach ([
            ['lat' => 90.5, 'lng' => 2.4],
            ['lat' => -91, 'lng' => 2.4],
            ['lat' => 6.4, 'lng' => 180.5],
            ['lat' => 6.4, 'lng' => -181],
            ['lat' => 'abc', 'lng' => 2.4],
            ['lat' => 6.4, 'lng' => ['x']],
        ] as $payload) {
            $this->putJson('/api/v1/restaurant/profile', $payload)
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED');
        }

        $this->assertEqualsWithDelta(6.3654, $this->coords($restaurant)['lat'], 0.000001);
    }

    public function test_repositioning_never_touches_another_restaurant(): void
    {
        $mine = $this->createRestaurant();
        $otherOwner = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'profile-other-'.Str::uuid().'@example.test',
        ]));
        $other = $this->createRestaurant([], $otherOwner);
        $this->setLocation($other, 6.1, 2.1);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'lat' => 6.7,
            'lng' => 2.7,
            'restaurant_id' => $other->id,
        ])->assertStatus(422);

        $this->putJson('/api/v1/restaurant/profile', ['lat' => 6.7, 'lng' => 2.7])->assertOk();

        $this->assertEqualsWithDelta(6.7, $this->coords($mine)['lat'], 0.000001);
        $this->assertEqualsWithDelta(6.1, $this->coords($other)['lat'], 0.000001);
    }

    public function test_repositioning_is_audited_with_before_and_after(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', ['lat' => 6.5, 'lng' => 2.6])->assertOk();

        $event = $this->latestEvent('restaurant_updated', $restaurant->id);

        $this->assertEqualsWithDelta(6.3654, $event->before['location']['lat'], 0.000001);
        $this->assertEqualsWithDelta(2.4357, $event->before['location']['lng'], 0.000001);
        $this->assertEqualsWithDelta(6.5, $event->after['location']['lat'], 0.000001);
        $this->assertEqualsWithDelta(2.6, $event->after['location']['lng'], 0.000001);
        $this->assertSame(['location'], array_keys($event->after));
    }

    public function test_unchanged_position_is_not_audited(): void
    {
        $restaurant = $this->createRestaurant();
        $this->setLocation($restaurant, 6.3654, 2.4357);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', ['lat' => 6.3654, 'lng' => 2.4357])->assertOk();

        $this->assertSame(
            0,
            AuditEvent::where('subject_type', 'restaurant')
                ->where('subject_id', $restaurant->id)
                ->where('type', 'restaurant_updated')
                ->count(),
        );
    }

    public function test_repositioning_requires_authentication_and_owner_role(): void
    {
        $this->createRestaurant();
        $payload = ['lat' => 6.5, 'lng' => 2.6];

        $this->putJson('/api/v1/restaurant/profile', $payload)->assertStatus(401);

        Sanctum::actingAs($this->client);
        $this->putJson('/api/v1/restaurant/profile', $payload)->assertStatus(403);
    }

    private function setLocation(Restaurant $restaurant, float $lat, float $lng): void
    {
        DB::statement(
            'UPDATE restaurants SET location = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography WHERE id = ?',
            [$lng, $lat, $restaurant->id],
        );
    }

    /**
     * @return array{lat: float|null, lng: float|null}
     */
    private function coords(Restaurant $restaurant): array
    {
        $row = DB::selectOne(
            'SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM restaurants WHERE id = ?',
            [$restaurant->id],
        );

        return [
            'lat' => $row->lat === null ? null : (float) $row->lat,
            'lng' => $row->lng === null ? null : (float) $row->lng,
        ];
    }

    public function test_profile_policy_allows_only_the_owner(): void
    {
        $restaurant = $this->createRestaurant();
        $otherOwner = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'profile-policy-'.Str::uuid().'@example.test',
        ]));

        $this->assertTrue(
            Gate::forUser($this->owner)->allows('viewProfile', $restaurant),
        );
        $this->assertTrue(
            Gate::forUser($this->owner)->allows('updateProfile', $restaurant),
        );
        $this->assertFalse(
            Gate::forUser($otherOwner)->allows('viewProfile', $restaurant),
        );
        $this->assertFalse(
            Gate::forUser($otherOwner)->allows('updateProfile', $restaurant),
        );
        $this->assertFalse(
            Gate::forUser($this->admin)->allows('updateProfile', $restaurant),
        );
        $this->assertFalse(
            Gate::forUser($this->client)->allows('updateProfile', $restaurant),
        );
    }

    public function test_profile_routes_require_authentication(): void
    {
        $restaurant = $this->createRestaurant();

        $this->getJson('/api/v1/restaurant/profile')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Sans session',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->assertNotSame('Sans session', $restaurant->fresh()->name);
    }

    public function test_client_and_admin_cannot_use_profile_routes(): void
    {
        $this->createRestaurant();

        foreach ([$this->client, $this->admin] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/restaurant/profile')
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

            $this->putJson('/api/v1/restaurant/profile', [
                'name' => 'Tentative',
            ])
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
        }
    }

    public function test_unverified_restaurant_cannot_use_profile_routes(): void
    {
        $unverified = $this->trackUser(User::factory()->unverified()->create([
            'role' => 'restaurant',
            'email' => 'profile-unverified-'.Str::uuid().'@example.test',
        ]));

        Sanctum::actingAs($unverified);

        $this->getJson('/api/v1/restaurant/profile')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_NOT_VERIFIED');

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Tentative',
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_NOT_VERIFIED');
    }

    public function test_profile_is_rate_limited_beyond_quota(): void
    {
        $this->createRestaurant();

        Sanctum::actingAs($this->owner);

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/restaurant/profile')
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '60');
        }

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Tentative hors quota',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '60')
            ->assertHeader('Retry-After');
    }

    public function test_profile_update_is_audited_with_before_and_after(): void
    {
        $restaurant = $this->createRestaurant();
        $originalName = $restaurant->name;
        $originalHours = $restaurant->opening_hours;

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'name' => 'Nom Audité',
            'phone' => '+229 01 11 22 33 44',
            'city' => 'Ville Auditée',
            'opening_hours' => $this->hours([
                'lundi' => ['open' => '10:00', 'close' => '22:00'],
            ]),
        ])->assertOk();

        $event = $this->latestEvent('restaurant_updated', $restaurant->id);

        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertSame($originalName, $event->before['name']);
        $this->assertSame('Nom Audité', $event->after['name']);
        $this->assertSame('Ville Auditée', $event->after['city']);
        $this->assertEquals($originalHours['lundi'], $event->before['opening_hours']['lundi']);
        $this->assertEquals(
            ['open' => '10:00', 'close' => '22:00'],
            $event->after['opening_hours']['lundi'],
        );

        // Les PII de contact restent hors du journal (ADR-021).
        $this->assertSame('[REDACTED]', $event->before['phone']);
        $this->assertSame('[REDACTED]', $event->after['phone']);
        $this->assertStringNotContainsString(
            '+2290111223344',
            json_encode($event->after, JSON_THROW_ON_ERROR),
        );

        $this->assertSame(
            1,
            AuditEvent::where('subject_type', 'restaurant')
                ->where('subject_id', $restaurant->id)
                ->where('type', 'restaurant_updated')
                ->count(),
        );
    }

    public function test_long_description_is_audited_without_truncation(): void
    {
        $restaurant = $this->createRestaurant();
        $description = str_repeat('😀', 2000);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'description' => $description,
        ])->assertOk();

        $event = $this->latestEvent('restaurant_updated', $restaurant->id);

        $this->assertArrayNotHasKey('_truncated', $event->after);
        $this->assertSame($description, $event->after['description']);
    }

    public function test_profile_routes_are_csrf_protected(): void
    {
        $names = [
            'api.v1.restaurant.profile.show',
            'api.v1.restaurant.profile.update',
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

    /**
     * @param  array<string, array{open: string|null, close: string|null}>  $overrides
     * @return array<string, array{open: string|null, close: string|null}>
     */
    private function hours(array $overrides = []): array
    {
        return array_replace($this->validHours(), $overrides);
    }

    /**
     * @return array<string, array{open: string|null, close: string|null}>
     */
    private function validHours(): array
    {
        return [
            'lundi' => ['open' => '11:00', 'close' => '23:00'],
            'mardi' => ['open' => '11:00', 'close' => '23:00'],
            'mercredi' => ['open' => '11:00', 'close' => '23:00'],
            'jeudi' => ['open' => '11:00', 'close' => '23:00'],
            'vendredi' => ['open' => '11:00', 'close' => '23:00'],
            'samedi' => ['open' => '11:00', 'close' => '23:00'],
            'dimanche' => ['open' => '12:00', 'close' => '22:00'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRestaurant(array $overrides = [], ?User $owner = null): Restaurant
    {
        $restaurant = Restaurant::factory()->create(array_merge([
            'owner_id' => ($owner ?? $this->owner)->id,
            'slug' => Str::slug('profile-'.Str::random(10)),
            'city' => 'Ville-'.Str::lower(Str::random(8)),
            'onboarding_status' => 'approved',
            'is_active' => true,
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
        if ($this->restaurantIds === []) {
            return;
        }

        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            DB::table('audit_events')
                ->where('subject_type', 'restaurant')
                ->whereIn('subject_id', $this->restaurantIds)
                ->delete();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }
    }
}

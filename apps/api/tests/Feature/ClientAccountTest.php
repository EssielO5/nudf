<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\WriteAuditEvent;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Notifications\AccountIdentifierChangedNotification;
use App\Orders\OrderLifecycle;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\Concerns\UsesFrontendOrigin;
use Tests\TestCase;

/**
 * Compte client, profil et historique (ticket #74, TDD : écrits AVANT le code).
 *
 * Un client crée un compte avec email ou téléphone, retrouve son profil et ses
 * commandes, et ne voit jamais celles d'un autre client. La commande invitée
 * reste possible et ne s'attache jamais automatiquement à un compte.
 */
class ClientAccountTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;
    use UsesFrontendOrigin;

    private const PASSWORD = 'un-mot-de-passe-client-solide';

    private ?Restaurant $restaurant = null;

    private ?Dish $dish = null;

    private ?User $owner = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Awa Client',
            'email' => 'client-'.Str::uuid().'@example.test',
            'phone' => '+22901'.random_int(10000000, 99999999),
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'role' => 'client',
        ], $overrides);
    }

    public function test_client_can_register_with_email_and_phone(): void
    {
        $payload = $this->payload();

        $response = $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload);

        $response->assertCreated()
            ->assertJsonPath('user.name', $payload['name'])
            ->assertJsonPath('user.email', $payload['email'])
            ->assertJsonPath('user.phone', $payload['phone'])
            ->assertJsonPath('user.role', 'client')
            ->assertJsonPath('user.locale', 'fr')
            ->assertJsonMissingPath('user.password');

        $user = User::where('email', $payload['email'])->firstOrFail();

        $this->assertSame('client', $user->role);
        $this->assertTrue($user->hasRole('client'));
        $this->assertFalse($user->hasRole('restaurant'));
        $this->assertSame('fr', $user->locale);
        $this->assertStringStartsWith('$argon2id$', $user->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
    }

    public function test_client_can_register_with_a_phone_only(): void
    {
        $payload = $this->payload(['email' => null]);

        $response = $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload);

        $response->assertCreated()
            ->assertJsonPath('user.email', null)
            ->assertJsonPath('user.phone', $payload['phone'])
            ->assertJsonPath('user.role', 'client');

        $user = User::where('phone', $payload['phone'])->firstOrFail();

        $this->assertNull($user->email);
        $this->assertSame('client', $user->role);
    }

    public function test_client_can_register_with_an_email_only(): void
    {
        $payload = $this->payload(['phone' => null]);

        $response = $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload);

        $response->assertCreated()
            ->assertJsonPath('user.email', $payload['email'])
            ->assertJsonPath('user.phone', null)
            ->assertJsonPath('user.role', 'client');

        $this->assertNull(User::where('email', $payload['email'])->firstOrFail()->phone);
    }

    public function test_client_registration_requires_at_least_one_identifier(): void
    {
        $payload = $this->payload([
            'name' => 'Awa Sans Identifiant '.Str::uuid(),
            'email' => null,
            'phone' => null,
        ]);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => ['details' => ['email', 'phone']],
            ]);

        $this->assertDatabaseMissing('users', ['name' => $payload['name']]);
    }

    public function test_client_registration_still_rejects_an_admin_role(): void
    {
        $payload = $this->payload(['role' => 'admin']);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.role.0', 'Le rôle demandé est invalide.');

        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    }

    public function test_client_registration_is_audited_without_pii(): void
    {
        Queue::fake();

        $payload = $this->payload();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertCreated();

        $user = User::where('email', $payload['email'])->firstOrFail();

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job) use ($user, $payload): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] !== 'auth_registered') {
                    continue;
                }

                $this->assertSame('user', $row['actor_type']);
                $this->assertSame($user->id, $row['actor_id']);
                $this->assertSame(['role' => 'client'], json_decode((string) $row['after'], true));

                $encoded = json_encode($row, JSON_THROW_ON_ERROR);
                $this->assertStringNotContainsString((string) $payload['email'], $encoded);
                $this->assertStringNotContainsString((string) $payload['phone'], $encoded);
                $this->assertStringNotContainsString((string) $payload['password'], $encoded);

                return true;
            }

            return false;
        });
    }

    private function asUser(User $user): self
    {
        Sanctum::actingAs($user);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function client(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'client',
            'name' => 'Awa Client',
            'email' => 'client-'.Str::uuid().'@example.test',
            'phone' => '+22901'.random_int(10000000, 99999999),
            'password' => Hash::make(self::PASSWORD),
            'locale' => 'fr',
        ], $overrides));
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'feature-test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_client_can_login_with_email_or_phone(): void
    {
        $client = $this->client();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $client->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.role', 'client')
            ->assertJsonPath('user.locale', 'fr');

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $client->phone,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $client->id);
    }

    public function test_client_with_a_phone_only_can_login(): void
    {
        $client = $this->client(['email' => null]);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $client->phone,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $client->id)
            ->assertJsonPath('user.email', null);
    }

    public function test_client_reads_and_updates_preferences(): void
    {
        $client = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->getJson('/api/v1/client/profile')
            ->assertOk()
            ->assertJsonPath('user.id', $client->id)
            ->assertJsonPath('user.name', 'Awa Client')
            ->assertJsonPath('user.locale', 'fr');

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'name' => 'Awa Sossou',
                'locale' => 'en',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Awa Sossou')
            ->assertJsonPath('user.locale', 'en')
            ->assertJsonPath('user.email', $client->email);

        $client->refresh();

        $this->assertSame('Awa Sossou', $client->name);
        $this->assertSame('en', $client->locale);
    }

    public function test_changing_email_requires_the_current_password(): void
    {
        $client = $this->client();
        $newEmail = 'nouveau-'.Str::uuid().'@example.test';

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', ['email' => $newEmail])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['current_password']]]);

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'email' => $newEmail,
                'current_password' => 'mauvais-mot-de-passe',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.details.current_password.0', 'Le mot de passe actuel est incorrect.');

        $this->assertNotSame($newEmail, $client->refresh()->email);
    }

    public function test_client_changes_email_and_phone_with_the_current_password(): void
    {
        $client = $this->client();
        $newEmail = 'nouveau-'.Str::uuid().'@example.test';
        $newPhone = '+22901'.random_int(10000000, 99999999);

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'email' => $newEmail,
                'phone' => $newPhone,
                'current_password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.email', $newEmail)
            ->assertJsonPath('user.phone', $newPhone)
            ->assertJsonPath('user.email_verified', false);

        $client->refresh();

        $this->assertSame($newEmail, $client->email);
        $this->assertSame($newPhone, $client->phone);
        $this->assertNull($client->email_verified_at);
    }

    public function test_profile_update_rejects_an_identifier_used_by_another_account(): void
    {
        $client = $this->client();
        $other = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'email' => $other->email,
                'current_password' => self::PASSWORD,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'AUTH_EMAIL_ALREADY_USED');

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'phone' => $other->phone,
                'current_password' => self::PASSWORD,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'AUTH_PHONE_ALREADY_USED');
    }

    public function test_profile_update_is_forbidden_to_restaurants_and_admins(): void
    {
        foreach (['restaurant', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->asUser($user)
                ->fromFrontend()
                ->getJson('/api/v1/client/profile')
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

            $this->asUser($user)
                ->fromFrontend()
                ->putJson('/api/v1/client/profile', ['name' => 'Intrusion'])
                ->assertForbidden();
        }
    }

    public function test_client_profile_requires_authentication(): void
    {
        $this->fromFrontend()
            ->getJson('/api/v1/client/profile')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->fromFrontend()
            ->putJson('/api/v1/client/profile', ['name' => 'Anonyme'])
            ->assertUnauthorized();
    }

    public function test_client_write_routes_are_stateful_and_csrf_protected(): void
    {
        $names = [
            'api.v1.client.profile.update',
            'api.v1.client.orders.store',
            'api.v1.client.orders.cancel',
        ];

        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, 'Route absente : '.$name.'.');

            $this->assertContains(
                EnsureFrontendRequestsAreStateful::class,
                $route->gatherMiddleware(),
                'La route '.$name.' doit rester stateful pour que le CSRF s\'applique.',
            );

            $this->assertFalse(
                collect($excluded)->contains(
                    static fn (string $except): bool => Str::is($except, $route->uri()),
                ),
                'La route '.$name.' ne doit pas être exemptée de CSRF.',
            );
        }
    }

    public function test_profile_update_is_audited_without_pii(): void
    {
        Queue::fake();

        $client = $this->client();
        $newEmail = 'audit-'.Str::uuid().'@example.test';

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'name' => 'Awa Audit',
                'email' => $newEmail,
                'locale' => 'en',
                'current_password' => self::PASSWORD,
            ])
            ->assertOk();

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job) use ($client, $newEmail): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] !== 'client_profile_updated') {
                    continue;
                }

                $this->assertSame('user', $row['actor_type']);
                $this->assertSame($client->id, $row['actor_id']);
                $this->assertSame(
                    ['changed_fields' => ['name', 'email', 'locale']],
                    json_decode((string) $row['after'], true),
                );

                $encoded = json_encode($row, JSON_THROW_ON_ERROR);

                $this->assertStringNotContainsString($newEmail, $encoded);
                $this->assertStringNotContainsString((string) $client->phone, $encoded);

                return true;
            }

            return false;
        });
    }

    public function test_profile_update_is_rate_limited_per_account(): void
    {
        $client = $this->client();

        for ($i = 0; $i < 10; $i++) {
            $this->asUser($client)
                ->fromFrontend()
                ->putJson('/api/v1/client/profile', ['name' => 'Awa '.$i])
                ->assertOk();
        }

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', ['name' => 'Awa Trop'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10');
    }

    public function test_client_profile_rejects_removing_both_identifiers(): void
    {
        $client = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'email' => null,
                'phone' => null,
                'current_password' => self::PASSWORD,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['email']]]);

        $client->refresh();

        $this->assertNotNull($client->email);
        $this->assertNotNull($client->phone);
    }

    public function test_profile_update_rejects_control_characters(): void
    {
        $client = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', ['name' => "Awa\u{0000}Client"])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['name']]]);
    }

    public function test_profile_update_rejects_server_fields(): void
    {
        $client = $this->client();
        $originalName = $client->name;
        $originalPassword = $client->password;
        $originalVerifiedAt = $client->email_verified_at?->toIso8601String();

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'name' => 'Awa Pirate',
                'id' => $client->id + 1000,
                'role' => 'admin',
                'password' => 'mot-de-passe-detourne',
                'email_verified_at' => now()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => [
                        'id',
                        'role',
                        'password',
                        'email_verified_at',
                    ],
                ],
            ]);

        $client->refresh();

        $this->assertSame($originalName, $client->name);
        $this->assertSame('client', $client->role);
        $this->assertSame($originalPassword, $client->password);
        $this->assertSame(
            $originalVerifiedAt,
            $client->email_verified_at?->toIso8601String(),
        );
    }

    public function test_profile_name_is_kept_as_text(): void
    {
        $client = $this->client();
        $name = '<script>alert(1)</script>';

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', ['name' => $name])
            ->assertOk()
            ->assertJsonPath('user.name', $name);

        $this->assertSame($name, $client->refresh()->name);
    }

    public function test_failed_current_password_is_audited_without_pii(): void
    {
        Queue::fake();

        $client = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'email' => 'tentative-'.Str::uuid().'@example.test',
                'current_password' => 'mauvais-mot-de-passe',
            ])
            ->assertStatus(422);

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job) use ($client): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] !== 'client_profile_update_rejected') {
                    continue;
                }

                $this->assertSame($client->id, $row['actor_id']);
                $this->assertSame(
                    ['reason' => 'current_password'],
                    json_decode((string) $row['after'], true),
                );
                $this->assertStringNotContainsString(
                    'mauvais-mot-de-passe',
                    json_encode($row, JSON_THROW_ON_ERROR),
                );

                return true;
            }

            return false;
        });
    }

    public function test_identifier_change_notifies_old_email_and_revokes_other_credentials(): void
    {
        Notification::fake();

        $client = $this->client();
        $oldEmail = (string) $client->email;
        $newEmail = 'nouveau-'.Str::uuid().'@example.test';
        $currentToken = $client->createToken('courant');
        $otherToken = $client->createToken('autre');
        $otherSession = 'session-autre-'.Str::uuid();
        $oldSession = 'session-ancienne-'.Str::uuid();

        $this->insertSession($otherSession, $client);
        $this->insertSession($oldSession, $client);

        $this->withHeader('Authorization', 'Bearer '.$currentToken->plainTextToken)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', [
                'email' => $newEmail,
                'current_password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.email', $newEmail);

        Notification::assertSentOnDemand(
            AccountIdentifierChangedNotification::class,
            function (AccountIdentifierChangedNotification $notification, array $channels, object $notifiable) use ($oldEmail, $newEmail): bool {
                $this->assertSame(['email'], $notification->changedFields);
                $this->assertSame($oldEmail, $notifiable->routes['mail'] ?? null);
                $this->assertNotSame($newEmail, $notifiable->routes['mail'] ?? null);

                return true;
            },
        );
        Notification::assertSentOnDemandTimes(
            AccountIdentifierChangedNotification::class,
            1,
        );

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $currentToken->accessToken->id,
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $otherToken->accessToken->id,
        ]);
        $this->assertDatabaseMissing('sessions', ['id' => $otherSession]);
        $this->assertDatabaseMissing('sessions', ['id' => $oldSession]);
    }

    public function test_name_change_keeps_sessions_and_tokens(): void
    {
        Notification::fake();

        $client = $this->client();
        $token = $client->createToken('courant');
        $session = 'session-courante-'.Str::uuid();

        $this->insertSession($session, $client);

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->fromFrontend()
            ->putJson('/api/v1/client/profile', ['name' => 'Awa Nouvelle'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Awa Nouvelle');

        Notification::assertNothingSent();
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
        $this->assertDatabaseHas('sessions', ['id' => $session]);
    }

    public function test_client_can_reset_password_by_email(): void
    {
        $client = $this->client();
        $token = Password::broker()->createToken($client);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => $token,
                'email' => $client->email,
                'password' => 'nouveau-mot-de-passe-client',
                'password_confirmation' => 'nouveau-mot-de-passe-client',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertTrue(Hash::check('nouveau-mot-de-passe-client', $client->refresh()->password));
    }

    public function test_phone_only_client_resend_is_a_safe_noop(): void
    {
        Notification::fake();

        $client = $this->client(['email' => null]);

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/auth/email/resend')
            ->assertOk()
            ->assertJsonPath('ok', true);

        Notification::assertNothingSent();
    }

    /**
     * @return array{restaurant: Restaurant, dish: Dish}
     */
    private function orderFixture(): array
    {
        if ($this->restaurant !== null && $this->dish !== null) {
            return ['restaurant' => $this->restaurant, 'dish' => $this->dish];
        }

        $owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'client-order-owner-'.Str::uuid().'@example.test',
        ]));
        $this->owner = $owner;

        $this->restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $owner->id,
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
            'delivery_fee' => 500,
        ]));

        $category = Category::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Catégorie client '.Str::random(8),
        ]);

        $this->dish = Dish::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $category->id,
            'name' => 'Attiéké client',
            'price' => 2500,
            'is_available' => true,
        ]);

        return ['restaurant' => $this->restaurant, 'dish' => $this->dish];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        $fixture = $this->orderFixture();

        return array_replace([
            'restaurant_id' => $fixture['restaurant']->id,
            'fulfillment_type' => 'pickup',
            'customer_name' => 'Awa Client',
            'customer_phone' => '+229 01 23 45 67 89',
            'delivery_address' => null,
            'delivery_notes' => null,
            'payment_method' => 'cash',
            'idempotency_key' => (string) Str::uuid(),
            'items' => [
                ['dish_id' => $fixture['dish']->id, 'quantity' => 2],
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createClientOrder(User $client, array $overrides = []): Order
    {
        $response = $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload($overrides))
            ->assertCreated();

        return Order::where('reference', (string) $response->json('order.reference'))->firstOrFail();
    }

    public function test_client_order_is_attached_to_the_account_and_hidden_from_guest_tracking(): void
    {
        $client = $this->client();

        $response = $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload());

        $response->assertCreated()
            ->assertJsonPath('order.is_guest', false)
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.total', 5000)
            ->assertJsonPath('order.customer_phone', '+229********89');

        $order = Order::where('reference', (string) $response->json('order.reference'))->firstOrFail();

        $this->assertSame($client->id, $order->client_id);

        $this->fromFrontend()
            ->postJson('/api/v1/orders/track', [
                'reference' => $order->reference,
                'phone' => '+2290123456789',
            ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_guest_order_stays_unattached_when_a_client_is_logged_in(): void
    {
        $client = $this->client();

        $response = $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/orders', $this->orderPayload());

        $response->assertCreated();

        $order = Order::where('reference', (string) $response->json('order.reference'))->firstOrFail();

        $this->assertNull($order->client_id);
        $this->assertTrue($response->json('order.is_guest'));
    }

    public function test_client_order_creation_is_audited_without_pii(): void
    {
        Queue::fake();

        $client = $this->client();
        $order = $this->createClientOrder($client);

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job) use ($client, $order): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] !== 'order_created' || $row['subject_id'] !== $order->id) {
                    continue;
                }

                $this->assertSame('user', $row['actor_type']);
                $this->assertSame($client->id, $row['actor_id']);

                $encoded = json_encode($row, JSON_THROW_ON_ERROR);

                $this->assertStringNotContainsString('Awa Client', $encoded);
                $this->assertStringNotContainsString('+2290123456789', $encoded);

                return true;
            }

            return false;
        });
    }

    public function test_client_history_only_lists_its_own_orders(): void
    {
        $client = $this->client();
        $other = $this->client();

        $first = $this->createClientOrder($client);
        $second = $this->createClientOrder($client);
        $foreign = $this->createClientOrder($other);

        $response = $this->asUser($client)
            ->fromFrontend()
            ->getJson('/api/v1/client/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 1);

        $references = array_column($response->json('data'), 'reference');

        $this->assertContains($first->reference, $references);
        $this->assertContains($second->reference, $references);
        $this->assertNotContains($foreign->reference, $references);
    }

    public function test_client_reads_its_own_order_detail(): void
    {
        $client = $this->client();
        $order = $this->createClientOrder($client);

        $this->asUser($client)
            ->fromFrontend()
            ->getJson('/api/v1/client/orders/'.$order->reference)
            ->assertOk()
            ->assertJsonPath('order.reference', $order->reference)
            ->assertJsonPath('order.is_guest', false)
            ->assertJsonPath('order.items.0.dish_name', 'Attiéké client')
            ->assertJsonMissingPath('order.id')
            ->assertJsonMissingPath('order.client_id');
    }

    public function test_client_cancels_its_pending_order(): void
    {
        $client = $this->client();
        $order = $this->createClientOrder($client);

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders/'.$order->reference.'/cancel', [
                'reason' => 'Changement d\'avis.',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled')
            ->assertJsonPath('order.cancellation_reason', 'Changement d\'avis.');

        $order->refresh();

        $this->assertSame('cancelled', $order->status);
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->id,
            'action' => 'cancelled',
            'actor_type' => 'client',
            'actor_id' => $client->id,
        ]);
    }

    public function test_client_cannot_cancel_another_clients_order(): void
    {
        $client = $this->client();
        $other = $this->client();
        $foreign = $this->createClientOrder($other);

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders/'.$foreign->reference.'/cancel')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_client_cannot_cancel_after_acceptance(): void
    {
        $client = $this->client();
        $order = $this->createClientOrder($client);
        $this->orderFixture();

        app(OrderLifecycle::class)->accept($order, $this->owner);

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders/'.$order->reference.'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_CANCEL_TOO_LATE');
    }

    public function test_client_idempotent_replay_returns_the_same_order(): void
    {
        $client = $this->client();
        $key = (string) Str::uuid();

        $first = $this->createClientOrder($client, ['idempotency_key' => $key]);

        $response = $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload(['idempotency_key' => $key]));

        $response->assertOk()
            ->assertJsonPath('order.reference', $first->reference)
            ->assertJsonPath('order.total', 5000);
    }

    public function test_client_history_rejects_out_of_bounds_pagination(): void
    {
        $client = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->getJson('/api/v1/client/orders?per_page=51')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['per_page']]]);
    }

    public function test_client_order_creation_rejects_control_characters_in_name(): void
    {
        $client = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload([
                'customer_name' => "Awa\u{0000}Client",
            ]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['customer_name']]]);
    }

    public function test_client_cannot_read_another_clients_order(): void
    {
        $client = $this->client();
        $other = $this->client();
        $foreign = $this->createClientOrder($other);

        $this->asUser($client)
            ->fromFrontend()
            ->getJson('/api/v1/client/orders/'.$foreign->reference)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_client_cannot_read_a_guest_order(): void
    {
        $client = $this->client();

        $response = $this->fromFrontend()
            ->postJson('/api/v1/orders', $this->orderPayload());

        $response->assertCreated();

        $this->asUser($client)
            ->fromFrontend()
            ->getJson('/api/v1/client/orders/'.(string) $response->json('order.reference'))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_idempotency_key_cannot_replay_another_clients_order(): void
    {
        $client = $this->client();
        $other = $this->client();
        $key = (string) Str::uuid();

        $this->createClientOrder($client, ['idempotency_key' => $key]);

        $this->asUser($other)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload(['idempotency_key' => $key]))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_IDEMPOTENCY_CONFLICT');
    }

    public function test_guest_cannot_replay_a_client_order(): void
    {
        $client = $this->client();
        $key = (string) Str::uuid();

        $this->createClientOrder($client, ['idempotency_key' => $key]);

        $this->fromFrontend()
            ->postJson('/api/v1/orders', $this->orderPayload(['idempotency_key' => $key]))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_IDEMPOTENCY_CONFLICT');
    }

    public function test_client_order_creation_rejects_server_fields(): void
    {
        $client = $this->client();

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload([
                'client_id' => $client->id,
                'total' => 1,
            ]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['client_id', 'total']]]);
    }

    public function test_client_order_routes_require_authentication(): void
    {
        $this->fromFrontend()
            ->getJson('/api/v1/client/orders')
            ->assertUnauthorized();

        $this->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload())
            ->assertUnauthorized();

        $this->fromFrontend()
            ->getJson('/api/v1/client/orders/NUD-20261127-ABCDEFGHIJ')
            ->assertUnauthorized();
    }

    public function test_client_order_routes_are_forbidden_to_restaurants_and_admins(): void
    {
        foreach (['restaurant', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->asUser($user)
                ->fromFrontend()
                ->getJson('/api/v1/client/orders')
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

            $this->asUser($user)
                ->fromFrontend()
                ->postJson('/api/v1/client/orders', $this->orderPayload())
                ->assertForbidden();
        }
    }

    public function test_client_history_is_rate_limited_per_account(): void
    {
        $client = $this->client();

        for ($i = 0; $i < 30; $i++) {
            $this->asUser($client)
                ->fromFrontend()
                ->getJson('/api/v1/client/orders')
                ->assertOk();
        }

        $this->asUser($client)
            ->fromFrontend()
            ->getJson('/api/v1/client/orders')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '30')
            ->assertHeader('Retry-After');
    }

    public function test_client_order_creation_is_rate_limited_per_account(): void
    {
        $client = $this->client();

        for ($i = 0; $i < 10; $i++) {
            $this->asUser($client)
                ->fromFrontend()
                ->postJson('/api/v1/client/orders', $this->orderPayload())
                ->assertCreated();
        }

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders', $this->orderPayload())
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10');
    }

    public function test_client_order_cancellation_is_rate_limited_per_account(): void
    {
        $client = $this->client();
        $order = $this->createClientOrder($client);

        for ($i = 0; $i < 10; $i++) {
            $response = $this->asUser($client)
                ->fromFrontend()
                ->postJson('/api/v1/client/orders/'.$order->reference.'/cancel');

            if ($i === 0) {
                $response->assertOk();
            } else {
                $response->assertStatus(409)
                    ->assertJsonPath('error.code', 'ORDER_INVALID_TRANSITION');
            }
        }

        $this->asUser($client)
            ->fromFrontend()
            ->postJson('/api/v1/client/orders/'.$order->reference.'/cancel')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10');
    }
}

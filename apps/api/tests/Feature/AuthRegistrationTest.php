<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\WriteAuditEvent;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsTestDatabase;
use Tests\Concerns\UsesFrontendOrigin;
use Tests\TestCase;

/**
 * Inscription restaurateur (ticket #59, TDD : écrits AVANT le code).
 *
 * Un restaurateur crée son compte avec nom, email, téléphone et mot de passe.
 * Son rôle est `restaurant`, son email doit être vérifié, son mot de passe est
 * haché en argon2id et aucun secret ne sort dans la réponse ni dans l'audit.
 */
class AuthRegistrationTest extends TestCase
{
    use SeedsTestDatabase;
    use UsesFrontendOrigin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    /** @return array<string, string> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Awa Sossou',
            'email' => 'awa-'.Str::uuid().'@example.test',
            'phone' => '+22901'.random_int(10000000, 99999999),
            'password' => 'un-mot-de-passe-solide',
            'password_confirmation' => 'un-mot-de-passe-solide',
        ], $overrides);
    }

    public function test_restaurateur_can_register_with_email_and_phone(): void
    {
        $payload = $this->payload();

        $response = $this->fromFrontend()->postJson('/api/v1/auth/register', $payload);

        $response->assertCreated()
            ->assertJsonPath('user.name', $payload['name'])
            ->assertJsonPath('user.email', $payload['email'])
            ->assertJsonPath('user.phone', $payload['phone'])
            ->assertJsonPath('user.role', 'restaurant')
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token');

        $user = User::where('email', $payload['email'])->firstOrFail();

        $this->assertSame('restaurant', $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('restaurant'));
    }

    public function test_registration_assigns_the_restaurant_role_without_a_role_field(): void
    {
        $payload = $this->payload();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertCreated()
            ->assertJsonPath('user.role', 'restaurant');
    }

    public function test_registration_rejects_an_admin_role(): void
    {
        $payload = $this->payload(['role' => 'admin']);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.role.0', 'Le rôle demandé est invalide.');

        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    }

    public function test_registration_hashes_the_password_with_argon2id(): void
    {
        $payload = $this->payload();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertCreated();

        $user = User::where('email', $payload['email'])->firstOrFail();

        $this->assertNotSame($payload['password'], $user->password);
        $this->assertStringStartsWith('$argon2id$', $user->password);
        $this->assertTrue(Hash::check($payload['password'], $user->password));
    }

    public function test_registration_sends_a_verification_email(): void
    {
        Notification::fake();

        $payload = $this->payload();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertCreated();

        $user = User::where('email', $payload['email'])->firstOrFail();

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_registration_opens_a_session(): void
    {
        $payload = $this->payload();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertCreated();

        $this->assertAuthenticated();
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $existing = User::factory()->create(['role' => 'restaurant']);
        $payload = $this->payload(['email' => $existing->email, 'phone' => '+22901'.random_int(10000000, 99999999)]);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'AUTH_EMAIL_ALREADY_USED')
            ->assertJsonPath('error.message', 'Cette adresse e-mail est déjà utilisée.');
    }

    public function test_duplicate_phone_is_rejected(): void
    {
        $existing = User::factory()->create([
            'role' => 'restaurant',
            'phone' => '+22901'.random_int(10000000, 99999999),
        ]);
        $payload = $this->payload(['phone' => $existing->phone]);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'AUTH_PHONE_ALREADY_USED')
            ->assertJsonPath('error.message', 'Ce numéro de téléphone est déjà utilisé.');
    }

    public function test_registration_validates_input(): void
    {
        $response = $this->fromFrontend()->postJson('/api/v1/auth/register', []);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => ['name', 'email', 'phone', 'password'],
                ],
            ]);
    }

    public function test_registration_rejects_a_short_password(): void
    {
        $payload = $this->payload([
            'password' => 'court',
            'password_confirmation' => 'court',
        ]);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['password']]]);

        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    }

    public function test_registration_rejects_an_invalid_phone(): void
    {
        $payload = $this->payload(['phone' => 'telephone-invalide']);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['phone']]]);
    }

    public function test_registration_is_rate_limited_after_ten_attempts(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->fromFrontend()
                ->postJson('/api/v1/auth/register', $this->payload())
                ->assertCreated();
        }

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $this->payload())
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10')
            ->assertHeader('Retry-After');
    }

    public function test_registration_is_audited_without_pii(): void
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

                $encoded = json_encode($row, JSON_THROW_ON_ERROR);

                $this->assertStringNotContainsString($payload['email'], $encoded);
                $this->assertStringNotContainsString($payload['phone'], $encoded);
                $this->assertStringNotContainsString($payload['password'], $encoded);
                $this->assertStringNotContainsString($user->password, $encoded);

                return true;
            }

            return false;
        });
    }

    public function test_auth_responses_are_never_publicly_cacheable(): void
    {
        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $this->payload())
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}

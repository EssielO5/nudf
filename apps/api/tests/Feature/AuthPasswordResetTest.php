<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\WriteAuditEvent;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsTestDatabase;
use Tests\Concerns\UsesFrontendOrigin;
use Tests\TestCase;

/**
 * Réinitialisation du mot de passe (ticket #59, TDD).
 *
 * Le lien passe par un email signé (jeton Laravel). La demande ne révèle
 * jamais l'existence d'un compte, le jeton est à usage unique et un succès
 * révoque les tokens et sessions existants.
 */
class AuthPasswordResetTest extends TestCase
{
    use SeedsTestDatabase;
    use UsesFrontendOrigin;

    private const OLD_PASSWORD = 'ancien-mot-de-passe';

    private const NEW_PASSWORD = 'nouveau-mot-de-passe';

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    private function restaurateur(): User
    {
        return User::factory()->create([
            'role' => 'restaurant',
            'email' => 'reset-'.Str::uuid().'@example.test',
            'password' => Hash::make(self::OLD_PASSWORD),
        ]);
    }

    public function test_reset_notification_is_queued_to_reduce_timing_leakage(): void
    {
        $this->assertInstanceOf(
            ShouldQueue::class,
            new ResetPasswordNotification('jeton-de-test'),
        );
    }

    public function test_forgot_password_sends_a_reset_link(): void
    {
        Notification::fake();

        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('ok', true);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            return is_string($url)
                && str_contains($url, '/fr/auth/reset-password')
                && str_contains($url, 'token=')
                && str_contains($url, 'email='.urlencode($user->email));
        });
    }

    public function test_unknown_email_gets_the_same_answer_without_sending_anything(): void
    {
        Notification::fake();

        $known = $this->restaurateur();

        $knownResponse = $this->fromFrontend()
            ->postJson('/api/v1/auth/forgot-password', ['email' => $known->email]);

        $unknownResponse = $this->fromFrontend()
            ->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu-'.Str::uuid().'@example.test']);

        $knownResponse->assertOk()->assertJsonPath('ok', true);
        $unknownResponse->assertOk()->assertJsonPath('ok', true);
        $this->assertSame($knownResponse->json(), $unknownResponse->json());
        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_forgot_password_calls_the_broker_for_an_unknown_email(): void
    {
        $email = 'inconnu-'.Str::uuid().'@example.test';

        // Le broker est le point qui porte le Timebox anti-oracle : il doit
        // être appelé même quand l'email est inconnu, et ne rien envoyer.
        Password::shouldReceive('sendResetLink')
            ->once()
            ->with(['email' => $email])
            ->andReturn(PasswordBroker::INVALID_USER);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/forgot-password', ['email' => $email])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_forgot_password_validates_the_email(): void
    {
        $this->fromFrontend()
            ->postJson('/api/v1/auth/forgot-password', ['email' => 'pas-un-email'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['email']]]);
    }

    public function test_forgot_password_is_rate_limited_after_ten_requests(): void
    {
        Notification::fake();

        for ($i = 0; $i < 10; $i++) {
            $this->fromFrontend()
                ->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu-'.$i.'@example.test'])
                ->assertOk();
        }

        $this->fromFrontend()
            ->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu@example.test'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10');
    }

    public function test_valid_token_resets_the_password_and_revokes_sessions_and_tokens(): void
    {
        Queue::fake();

        $user = $this->restaurateur();
        $user->createToken('mobile');

        $sessionId = 'reset-session-'.Str::uuid();
        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'payload',
            'last_activity' => time(),
        ]);

        $token = Password::createToken($user);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => $token,
                'email' => $user->email,
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $user->refresh();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertFalse(Hash::check(self::OLD_PASSWORD, $user->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] === 'auth_password_reset') {
                    return true;
                }
            }

            return false;
        });
    }

    public function test_password_reset_invalidates_an_existing_session(): void
    {
        $user = $this->restaurateur();

        $login = $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => self::OLD_PASSWORD,
            ])
            ->assertOk();

        $cookie = $login->getCookie(config('session.cookie'));
        $this->assertNotNull($cookie, 'La connexion doit déposer un cookie de session.');

        $token = Password::createToken($user);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => $token,
                'email' => $user->email,
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->fromFrontend()
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_invalid_token_is_rejected(): void
    {
        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => 'jeton-invalide',
                'email' => $user->email,
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'AUTH_RESET_TOKEN_INVALID');

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_reset_password_is_rate_limited_after_ten_requests(): void
    {
        $user = $this->restaurateur();

        $payload = [
            'token' => 'jeton-invalide',
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ];

        for ($i = 0; $i < 10; $i++) {
            $this->fromFrontend()
                ->postJson('/api/v1/auth/reset-password', $payload)
                ->assertStatus(400);
        }

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', $payload)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10')
            ->assertHeader('Retry-After');

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_reset_token_cannot_be_reused(): void
    {
        $user = $this->restaurateur();
        $token = Password::createToken($user);

        $payload = [
            'token' => $token,
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ];

        $this->fromFrontend()->postJson('/api/v1/auth/reset-password', $payload)->assertOk();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => $token,
                'email' => $user->email,
                'password' => 'encore-un-autre-mot-de-passe',
                'password_confirmation' => 'encore-un-autre-mot-de-passe',
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'AUTH_RESET_TOKEN_INVALID');
    }

    public function test_unknown_email_is_rejected_with_the_same_error_as_an_invalid_token(): void
    {
        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => 'jeton-invalide',
                'email' => 'inconnu-'.Str::uuid().'@example.test',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'AUTH_RESET_TOKEN_INVALID')
            ->assertJsonPath('error.message', 'Lien de réinitialisation invalide ou expiré.');
    }

    public function test_weak_password_is_rejected_before_the_token_is_consumed(): void
    {
        $user = $this->restaurateur();
        $token = Password::createToken($user);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => $token,
                'email' => $user->email,
                'password' => 'court',
                'password_confirmation' => 'court',
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['password']]]);

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_forgot_password_is_audited_without_the_email(): void
    {
        Queue::fake();

        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertOk();

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job) use ($user): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] !== 'auth_password_reset_requested') {
                    continue;
                }

                // Demande anonyme : le compte est le sujet, jamais l'acteur.
                $this->assertSame('system', $row['actor_type']);
                $this->assertSame('user', $row['subject_type']);
                $this->assertSame($user->id, $row['subject_id']);
                $this->assertStringNotContainsString($user->email, json_encode($row, JSON_THROW_ON_ERROR));

                return true;
            }

            return false;
        });
    }
}

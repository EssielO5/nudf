<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\WriteAuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsTestDatabase;
use Tests\Concerns\UsesFrontendOrigin;
use Tests\TestCase;

/**
 * Connexion et déconnexion restaurateur (ticket #59, TDD).
 *
 * La connexion accepte l'email ou le téléphone, renvoie toujours la même
 * erreur pour un compte inconnu et un mauvais mot de passe, régénère la
 * session et révoque le token courant à la déconnexion.
 */
class AuthLoginTest extends TestCase
{
    use SeedsTestDatabase;
    use UsesFrontendOrigin;

    private const PASSWORD = 'un-mot-de-passe-solide';

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    private function restaurateur(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'restaurant',
            'email' => 'login-'.Str::uuid().'@example.test',
            'phone' => '+22901'.random_int(10000000, 99999999),
            'password' => Hash::make(self::PASSWORD),
        ], $overrides));
    }

    /**
     * Connexion par session réelle, avec report du cookie sur la requête
     * suivante : le client de test Laravel ne conserve pas les cookies seul.
     */
    private function loginWithSession(User $user): TestResponse
    {
        $response = $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk();

        $cookie = $response->getCookie(config('session.cookie'));
        $this->assertNotNull($cookie, 'La connexion doit déposer un cookie de session.');
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());

        return $response;
    }

    public function test_restaurateur_can_login_with_email(): void
    {
        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role', 'restaurant')
            ->assertJsonPath('user.email_verified', true)
            ->assertJsonMissingPath('user.password');

        $this->assertAuthenticatedAs($user);
    }

    public function test_restaurateur_can_login_with_phone(): void
    {
        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->phone,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_normalizes_a_phone_written_with_a_00_prefix_or_spaces(): void
    {
        $user = $this->restaurateur();
        $digits = substr((string) $user->phone, 1);
        $formatted = '00'.substr($digits, 0, 3).' '.substr($digits, 3, 2).' '.substr($digits, 5);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $formatted,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_unknown_account_and_wrong_password_share_the_same_response(): void
    {
        $user = $this->restaurateur();

        $wrongPassword = $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => 'mauvais-mot-de-passe',
            ]);

        $unknownAccount = $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => 'inconnu-'.Str::uuid().'@example.test',
                'password' => 'mauvais-mot-de-passe',
            ]);

        $wrongPassword->assertStatus(401)
            ->assertJsonPath('error.code', 'AUTH_INVALID_CREDENTIALS')
            ->assertJsonPath('error.message', 'Identifiants incorrects.');

        $unknownAccount->assertStatus(401)
            ->assertJsonPath('error.code', 'AUTH_INVALID_CREDENTIALS')
            ->assertJsonPath('error.message', 'Identifiants incorrects.');

        $this->assertSame($wrongPassword->json(), $unknownAccount->json());
        $this->assertGuest();
    }

    public function test_unverified_restaurateur_can_login_but_is_blocked_from_the_restaurant_space(): void
    {
        $user = $this->restaurateur(['email_verified_at' => null]);

        $this->loginWithSession($user)
            ->assertJsonPath('user.email_verified', false);

        $this->assertAuthenticatedAs($user);

        $this->fromFrontend()
            ->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_NOT_VERIFIED');
    }

    public function test_logout_invalidates_the_session(): void
    {
        $user = $this->restaurateur();

        $login = $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk();

        $cookie = $login->getCookie(config('session.cookie'));
        $this->assertNotNull($cookie, 'La connexion doit déposer un cookie de session.');

        // Le client de test garde les guards en mémoire entre deux appels :
        // on les oublie pour prouver que la session vient bien du cookie.
        $this->app['auth']->forgetGuards();

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->fromFrontend()
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->app['auth']->forgetGuards();

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->fromFrontend()
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_logout_revokes_the_current_api_token(): void
    {
        $user = $this->restaurateur();
        $newToken = $user->createToken('mobile');

        $this->withHeader('Authorization', 'Bearer '.$newToken->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $newToken->accessToken->id,
        ]);
    }

    public function test_expired_api_token_is_rejected(): void
    {
        $user = $this->restaurateur();
        $newToken = $user->createToken('mobile');

        $newToken->accessToken->forceFill([
            'created_at' => now()->subDays(31),
        ])->save();

        $this->withHeader('Authorization', 'Bearer '.$newToken->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_session_cookie_is_secure_when_configured(): void
    {
        config(['session.secure' => true]);

        $user = $this->restaurateur();

        $response = $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk();

        $cookie = $response->getCookie(config('session.cookie'));

        $this->assertNotNull($cookie, 'La connexion doit déposer un cookie de session.');
        $this->assertTrue($cookie->isSecure());
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_me_returns_the_authenticated_profile(): void
    {
        $user = $this->restaurateur();

        $this->loginWithSession($user);

        $this->fromFrontend()
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('user.role', 'restaurant')
            ->assertJsonMissingPath('user.password');
    }

    public function test_login_is_rate_limited_after_ten_attempts(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->fromFrontend()
                ->postJson('/api/v1/auth/login', [
                    'identifier' => 'inconnu-'.$i.'@example.test',
                    'password' => 'mauvais-mot-de-passe',
                ])
                ->assertUnauthorized();
        }

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => 'inconnu@example.test',
                'password' => 'mauvais-mot-de-passe',
            ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10')
            ->assertHeader('Retry-After');
    }

    public function test_login_success_and_failure_are_audited_without_identifiers(): void
    {
        Queue::fake();

        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => 'mauvais-mot-de-passe',
            ])
            ->assertUnauthorized();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk();

        $types = [];
        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job) use (&$types, $user): bool {
            foreach ($job->rows as $row) {
                $types[] = $row['type'];
                $encoded = json_encode($row, JSON_THROW_ON_ERROR);

                $this->assertStringNotContainsString($user->email, $encoded);
                $this->assertStringNotContainsString((string) $user->phone, $encoded);
                $this->assertStringNotContainsString(self::PASSWORD, $encoded);
            }

            return true;
        });

        $this->assertContains('auth_login_failed', $types);
        $this->assertContains('auth_login_succeeded', $types);
    }

    public function test_failed_login_on_a_known_account_is_audited_with_the_system_actor(): void
    {
        Queue::fake();

        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => 'mauvais-mot-de-passe',
            ])
            ->assertUnauthorized();

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job) use ($user): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] !== 'auth_login_failed') {
                    continue;
                }

                // L'échec est anonyme : le compte connu reste le sujet, il
                // n'est jamais l'acteur de la tentative.
                $this->assertSame('system', $row['actor_type']);
                $this->assertSame('user', $row['subject_type']);
                $this->assertSame($user->id, $row['subject_id']);

                return true;
            }

            return false;
        });
    }

    public function test_login_response_is_never_publicly_cacheable(): void
    {
        $user = $this->restaurateur();

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => $user->email,
                'password' => self::PASSWORD,
            ])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\WriteAuditEvent;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SeedsTestDatabase;
use Tests\Concerns\UsesFrontendOrigin;
use Tests\TestCase;

/**
 * Vérification de l'email restaurateur (ticket #59, TDD).
 *
 * L'onboarding reste bloqué tant que l'email n'est pas vérifié. Le lien de
 * vérification est signé, temporaire, idempotent, et le renvoi est limité.
 */
class AuthEmailVerificationTest extends TestCase
{
    use SeedsTestDatabase;
    use UsesFrontendOrigin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    private function unverifiedRestaurateur(): User
    {
        return User::factory()->create([
            'role' => 'restaurant',
            'email' => 'verify-'.Str::uuid().'@example.test',
            'email_verified_at' => null,
        ]);
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            now()->addHour(),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ],
        );
    }

    public function test_signed_link_verifies_the_email(): void
    {
        Queue::fake();

        $user = $this->unverifiedRestaurateur();

        $this->getJson($this->verificationUrl($user))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $user->refresh();

        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNotNull($user->email_verified_at);

        Queue::assertPushed(WriteAuditEvent::class, function (WriteAuditEvent $job): bool {
            foreach ($job->rows as $row) {
                if ($row['type'] === 'auth_email_verified') {
                    return true;
                }
            }

            return false;
        });
    }

    public function test_verification_redirects_the_browser_to_the_web_page(): void
    {
        $user = $this->unverifiedRestaurateur();

        $expected = sprintf(
            '%s/%s/auth/verify-email?status=verified',
            rtrim((string) config('app.frontend_url'), '/'),
            trim((string) config('app.frontend_locale'), '/'),
        );

        $this->get($this->verificationUrl($user))
            ->assertRedirect($expected);
    }

    public function test_verification_link_is_idempotent(): void
    {
        $user = $this->unverifiedRestaurateur();
        $url = $this->verificationUrl($user);

        $this->getJson($url)->assertOk();
        $this->getJson($url)->assertOk();

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $user = $this->unverifiedRestaurateur();
        $url = preg_replace('/signature=[^&]+/', 'signature=deadbeef', $this->verificationUrl($user));

        $this->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_VERIFICATION_INVALID');

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_expired_link_is_rejected(): void
    {
        $user = $this->unverifiedRestaurateur();
        $url = URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            now()->subMinute(),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ],
        );

        $this->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_VERIFICATION_INVALID');
    }

    public function test_wrong_hash_is_rejected_even_with_a_valid_signature(): void
    {
        $user = $this->unverifiedRestaurateur();
        $url = URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            now()->addHour(),
            [
                'id' => $user->id,
                'hash' => sha1('autre-adresse@example.test'),
            ],
        );

        $this->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_VERIFICATION_INVALID');

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_unknown_user_is_rejected(): void
    {
        $url = URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            now()->addHour(),
            [
                'id' => 999999,
                'hash' => sha1('inconnu@example.test'),
            ],
        );

        $this->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_VERIFICATION_INVALID');
    }

    public function test_unverified_restaurateur_is_blocked_from_the_restaurant_space(): void
    {
        $user = $this->unverifiedRestaurateur();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_NOT_VERIFIED');
    }

    public function test_resend_sends_a_new_verification_email(): void
    {
        Notification::fake();

        $user = $this->unverifiedRestaurateur();

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/resend')
            ->assertOk()
            ->assertJsonPath('ok', true);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_resend_is_ignored_when_the_email_is_already_verified(): void
    {
        Notification::fake();

        $user = User::factory()->create(['role' => 'restaurant']);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/resend')
            ->assertOk()
            ->assertJsonPath('ok', true);

        Notification::assertNothingSent();
    }

    public function test_resend_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/email/resend')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_verification_is_rate_limited_after_ten_requests(): void
    {
        $user = $this->unverifiedRestaurateur();
        $url = $this->verificationUrl($user);

        for ($i = 0; $i < 10; $i++) {
            $this->getJson($url)->assertOk();
        }

        $this->getJson($url)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10')
            ->assertHeader('Retry-After');
    }

    public function test_resend_is_rate_limited_after_ten_requests(): void
    {
        Notification::fake();

        $user = $this->unverifiedRestaurateur();
        Sanctum::actingAs($user);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/email/resend')->assertOk();
        }

        $this->postJson('/api/v1/auth/email/resend')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '10');
    }
}

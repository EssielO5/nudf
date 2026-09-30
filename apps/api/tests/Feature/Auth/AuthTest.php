<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\URL;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::create(['name' => 'admin']);
        Role::create(['name' => 'restaurant']);
        Role::create(['name' => 'client']);
        Notification::fake();
    }

    public function test_user_can_register()
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Jean Dupont',
            'email' => 'jean@example.com',
            'password' => 'Password123456',
            'password_confirmation' => 'Password123456',
        ]);

        $response->assertStatus(201)
                 ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']]);

        $this->assertDatabaseHas('users', ['email' => 'jean@example.com']);
        $this->assertEquals('client', User::where('email', 'jean@example.com')->first()->getRoleNames()->first());
        Notification::assertSentTo(User::where('email', 'jean@example.com')->first(), VerifyEmailNotification::class);
    }

    public function test_registration_requires_strong_password()
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Jean Dupont',
            'email' => 'jean@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertStatus(422);
    }

    public function test_user_cannot_self_assign_admin_role()
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Hacker',
            'email' => 'hacker@example.com',
            'password' => 'Password123456',
            'password_confirmation' => 'Password123456',
            'role' => 'admin',
        ]);

        $response->assertStatus(201);
        $user = User::where('email', 'hacker@example.com')->first();
        $this->assertEquals('client', $user->getRoleNames()->first());
    }

    public function test_user_can_login()
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => Hash::make('Password123456'),
        ]);
        $user->assignRole('client');

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'login@example.com',
            'password' => 'Password123456',
        ]);

        $response->assertStatus(200)
                 ->assertJsonStructure(['token', 'user']);
    }

    public function test_login_fails_with_wrong_password()
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => Hash::make('Password123456'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'login@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401);
    }

    public function test_logout_revokes_token()
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')
             ->assertStatus(200);

        Auth::forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')
             ->assertStatus(401);
    }

    public function test_forgot_password_sends_email_for_existing_user()
    {
        $user = User::factory()->create(['email' => 'forgot@example.com']);

        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'forgot@example.com',
        ]);

        $response->assertStatus(200)
                 ->assertJson(['message' => 'Si cet email existe dans notre système, un lien de réinitialisation a été envoyé.']);

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_forgot_password_generic_response_for_non_existing_user()
    {
        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'nonexistent@example.com',
        ]);

        $response->assertStatus(200)
                 ->assertJson(['message' => 'Si cet email existe dans notre système, un lien de réinitialisation a été envoyé.']);

        Notification::assertNothingSent();
    }

    public function test_reset_password_success()
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
        ]);
        $token = Password::createToken($user);

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertStatus(200);
        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
    }

    public function test_reset_password_fails_with_invalid_token()
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertStatus(422);
    }

    public function test_reset_password_fails_with_weak_password()
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertStatus(422);
    }

    public function test_email_verification_flow()
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')
             ->assertStatus(403);

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => 'any-hash']
        );

        $this->get($url)
             ->assertStatus(200);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        // Force clear auth state to avoid stale user in memory
        Auth::forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')
             ->assertStatus(200);
    }

    public function test_email_verification_fails_with_invalid_token()
    {
        $user = User::factory()->create();
        $url = url("/api/v1/auth/verify-email/{$user->id}/invalid-token");
        $this->get($url)
             ->assertStatus(403);
    }

    public function test_resend_verification_email()
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/resend-verification')
             ->assertStatus(200);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_login_rate_limiting()
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'wrong',
            ]);
        }

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong',
        ]);

        $response->assertStatus(429);
    }

    public function test_argon2id_hashing_is_used()
    {
        $password = 'Password123456';
        $hashed = Hash::make($password);

        $this->assertStringStartsWith('$argon2id$', $hashed);
    }

    public function test_idor_me_endpoint_uses_auth_context()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $token1 = $user1->createToken('test')->plainTextToken;

        $response = $this->withToken($token1)->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
                 ->assertJsonPath('user.id', $user1->id)
                 ->assertJsonPath('user.email', $user1->email);

        $response->assertJsonMissing(['id' => $user2->id]);
    }
}

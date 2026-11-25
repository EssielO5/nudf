<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserIdentifierNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsTestDatabase;
use Tests\Concerns\UsesFrontendOrigin;
use Tests\TestCase;

/**
 * Normalisation des identifiants historiques (revue sécurité #59).
 *
 * Les comptes antérieurs à la normalisation des requêtes peuvent porter un
 * email en casse mixte ou un téléphone formaté. La migration les aligne et les
 * recherches d'authentification restent insensibles à la casse de l'email.
 */
class UserIdentifierNormalizationTest extends TestCase
{
    use SeedsTestDatabase;
    use UsesFrontendOrigin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_the_normalizer_lowercases_emails_and_canonicalizes_phones(): void
    {
        $rawEmail = '  Legacy.'.Str::uuid().'@Example.TEST ';
        $id = $this->insertLegacyUser($rawEmail, '00229 01 2345 6789', 'mot-de-passe-historique');

        UserIdentifierNormalizer::normalizeAll();

        $user = DB::table('users')->find($id);

        $this->assertNotNull($user);
        $this->assertSame(mb_strtolower(trim($rawEmail)), $user->email);
        $this->assertSame('+2290123456789', $user->phone);

        DB::table('users')->where('id', $id)->delete();
    }

    public function test_login_accepts_a_mixed_case_email_that_was_not_normalized(): void
    {
        $email = 'mixed-'.Str::uuid().'@Example.TEST';
        $password = 'mot-de-passe-mixte';
        $id = $this->insertLegacyUser($email, $this->uniquePhone(), $password);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => mb_strtolower($email),
                'password' => $password,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $id);

        DB::table('users')->where('id', $id)->delete();
    }

    public function test_registration_rejects_a_case_variant_of_an_existing_email(): void
    {
        $email = 'case-'.Str::uuid().'@Example.TEST';
        $id = $this->insertLegacyUser($email, $this->uniquePhone(), 'mot-de-passe-historique');

        try {
            $this->fromFrontend()
                ->postJson('/api/v1/auth/register', [
                    'name' => 'Compte Concurrent',
                    'email' => mb_strtolower($email),
                    'phone' => $this->uniquePhone(),
                    'password' => 'un-mot-de-passe-solide',
                    'password_confirmation' => 'un-mot-de-passe-solide',
                ])
                ->assertStatus(409)
                ->assertJsonPath('error.code', 'AUTH_EMAIL_ALREADY_USED');

            $this->assertDatabaseMissing('users', ['email' => mb_strtolower($email)]);
        } finally {
            // Même en cas d'échec du test, ne pas laisser deux variantes de
            // casse qui bloqueraient la migration sur la base de test.
            DB::table('users')
                ->where('id', $id)
                ->orWhere('email', mb_strtolower($email))
                ->delete();
        }
    }

    public function test_password_reset_accepts_a_mixed_case_stored_email(): void
    {
        $email = 'reset-'.Str::uuid().'@Example.TEST';
        $oldPassword = 'ancien-mot-de-passe';
        $id = $this->insertLegacyUser($email, $this->uniquePhone(), $oldPassword);

        $user = User::findOrFail($id);
        $token = Password::createToken($user);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/reset-password', [
                'token' => $token,
                'email' => mb_strtolower($email),
                'password' => 'nouveau-mot-de-passe',
                'password_confirmation' => 'nouveau-mot-de-passe',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertTrue(Hash::check('nouveau-mot-de-passe', $user->refresh()->password));

        DB::table('users')->where('id', $id)->delete();
    }

    private function insertLegacyUser(string $email, string $phone, string $password): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Compte Historique',
            'email' => $email,
            'phone' => $phone,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'role' => 'restaurant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function uniquePhone(): string
    {
        return '+22901'.str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
    }
}

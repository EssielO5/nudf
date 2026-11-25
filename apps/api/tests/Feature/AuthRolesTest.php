<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Concerns\SeedsTestDatabase;
use Tests\Concerns\UsesFrontendOrigin;
use Tests\TestCase;

/**
 * Rôles et accès serveur (ticket #59, ADR-026, TDD).
 *
 * `users.role` reste le rôle primaire ; Spatie Permission en est le miroir
 * pour les permissions fines. Aucun compte admin ne s'inscrit publiquement.
 */
class AuthRolesTest extends TestCase
{
    use SeedsTestDatabase;
    use UsesFrontendOrigin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_the_three_primary_roles_exist_in_spatie(): void
    {
        foreach (['client', 'restaurant', 'admin'] as $role) {
            $this->assertNotNull(Role::findByName($role, 'web'), "Rôle Spatie manquant : {$role}.");
        }
    }

    public function test_users_role_and_spatie_role_stay_in_sync(): void
    {
        $user = User::factory()->create(['role' => 'restaurant']);

        $this->assertTrue($user->fresh()->hasRole('restaurant'));

        $user->forceFill(['role' => 'admin'])->save();

        $this->assertTrue($user->fresh()->hasRole('admin'));
        $this->assertFalse($user->fresh()->hasRole('restaurant'));
    }

    public function test_seeded_admin_can_login(): void
    {
        $admin = User::where('email', 'admin@demo.nudutin.test')->firstOrFail();

        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertSame('admin', $admin->role);

        $this->fromFrontend()
            ->postJson('/api/v1/auth/login', [
                'identifier' => 'admin@demo.nudutin.test',
                'password' => 'password',
            ])
            ->assertOk()
            ->assertJsonPath('user.role', 'admin');
    }

    public function test_admin_can_reach_an_admin_route(): void
    {
        $admin = User::where('email', 'admin@demo.nudutin.test')->firstOrFail();

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard/health')
            ->assertOk()
            ->assertJsonPath('api', 'ok');
    }

    public function test_client_cannot_reach_an_admin_route(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        Sanctum::actingAs($client);

        $this->getJson('/api/v1/admin/dashboard/health')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_restaurateur_cannot_reach_an_admin_route(): void
    {
        $owner = User::factory()->create(['role' => 'restaurant']);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/admin/dashboard/health')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_unauthenticated_request_cannot_reach_an_admin_route(): void
    {
        $this->getJson('/api/v1/admin/dashboard/health')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_admin_cannot_reach_the_restaurant_space(): void
    {
        $admin = User::where('email', 'admin@demo.nudutin.test')->firstOrFail();

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/restaurant/dashboard/stats')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_public_registration_cannot_create_an_admin(): void
    {
        $payload = [
            'name' => 'Faux Admin',
            'email' => 'faux-admin-'.Str::uuid().'@example.test',
            'phone' => '+22901'.random_int(10000000, 99999999),
            'password' => 'un-mot-de-passe-solide',
            'password_confirmation' => 'un-mot-de-passe-solide',
            'role' => 'admin',
        ];

        $this->fromFrontend()
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    }

    public function test_roles_sync_command_backfills_a_legacy_user(): void
    {
        $user = User::factory()->create(['role' => 'restaurant']);

        DB::table('model_has_roles')
            ->where('model_id', $user->id)
            ->where('model_type', User::class)
            ->delete();

        $this->assertFalse($user->fresh()->hasRole('restaurant'));

        $this->artisan('roles:sync')->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('restaurant'));
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Rôles Spatie (ticket #59, ADR-026).
 *
 * `users.role` reste le rôle primaire ; ce seeder crée les trois rôles et
 * aligne les comptes existants, pour qu'une base antérieure au ticket #59
 * n'ait jamais un utilisateur sans rôle Spatie.
 */
class RoleSeeder extends Seeder
{
    public const ROLES = ['client', 'restaurant', 'admin'];

    public function run(): void
    {
        foreach (self::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }

        User::query()
            ->whereIn('role', self::ROLES)
            ->chunkById(200, static function ($users): void {
                foreach ($users as $user) {
                    $user->syncPrimaryRole();
                }
            });
    }
}

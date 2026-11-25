<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;

/**
 * Alignement des rôles Spatie pour un déploiement (ticket #59, ADR-026).
 *
 * `users.role` reste la source de vérité, mais une base antérieure à #59 peut
 * avoir des comptes sans ligne `model_has_roles`. Le middleware `role:*`
 * s'appuie sur Spatie : sans cette commande, un admin existant perdrait son
 * accès après le déploiement. Idempotente, elle peut tourner à chaque release.
 */
final class SyncRolesCommand extends Command
{
    protected $signature = 'roles:sync';

    protected $description = 'Crée les rôles Spatie et aligne le pivot sur users.role';

    public function handle(): int
    {
        $this->call('db:seed', [
            '--class' => RoleSeeder::class,
            '--force' => true,
        ]);

        $this->info('Rôles Spatie synchronisés avec users.role.');

        return self::SUCCESS;
    }
}

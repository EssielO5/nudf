<?php

namespace Tests\Concerns;

use Database\Seeders\RestaurantSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

trait SeedsTestDatabase
{
    protected function migrateAndSeedOnce(): void
    {
        // Base de test dédiée (phpunit.xml : nudutin_test). Migrate SANS fresh
        // (consigne projet) + seed idempotent.
        Artisan::call('migrate', ['--force' => true]);

        // Rôles Spatie (ticket #59) : toujours présents, même sur une base
        // déjà seedée avant l'ajout du rôle primaire. Le seeder est idempotent
        // et aligne aussi les comptes historiques.
        Artisan::call('db:seed', [
            '--class' => RoleSeeder::class,
            '--force' => true,
        ]);

        // Le seed est rejouable (#49) : on le relance aussi quand une base
        // existante contient encore un ancien volume de démonstration.
        $demoRestaurants = DB::table('restaurants')
            ->where('is_demo', true)
            ->count();

        if ($demoRestaurants < RestaurantSeeder::DEMO_RESTAURANT_COUNT) {
            Artisan::call('db:seed', ['--force' => true]);
        }
    }
}

<?php

namespace Tests\Concerns;

use Database\Seeders\RestaurantSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

trait SeedsTestDatabase
{
    protected function migrateAndSeedOnce(): void
    {
        // Base de test dédiée (phpunit.xml : nudutin_test). Migrate SANS fresh
        // (consigne projet) + seed idempotent.
        Artisan::call('migrate', ['--force' => true]);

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

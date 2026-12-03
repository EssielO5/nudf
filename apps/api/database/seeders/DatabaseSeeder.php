<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    /**
     * Seed the application's database.
     *
     * Les données de démonstration ne doivent s'exécuter que sur un poste
     * local ou dans les tests (ticket #49, section sécurité). La liste
     * blanche `local`/`testing` échoue fermé sur tout autre `APP_ENV`,
     * staging et préproduction compris.
     */
    public function run(): void
    {
        $this->guardDemoSeed();

        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
            RestaurantSeeder::class,
            PaidPlanSeeder::class,
            SubscriptionSeeder::class,
            PaymentSeeder::class,
            MenuSeeder::class,
            InteractionSeeder::class,
        ]);
    }
}

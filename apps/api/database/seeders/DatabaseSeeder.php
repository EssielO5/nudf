<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\RefusesProduction;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use RefusesProduction;

    /**
     * Seed the application's database.
     *
     * Les données de démonstration ne doivent jamais partir en production
     * (ticket #49, section sécurité). Le garde-fou est doublé par le fait que
     * la CI et les procédures d'exploitation ne lancent pas `db:seed` en prod.
     */
    public function run(): void
    {
        $this->refuseProduction();

        $this->call([
            UserSeeder::class,
            RestaurantSeeder::class,
            PaymentSeeder::class,
            MenuSeeder::class,
            InteractionSeeder::class,
        ]);
    }
}

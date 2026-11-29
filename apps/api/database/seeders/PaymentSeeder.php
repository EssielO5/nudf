<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    public function run(): void
    {
        $this->guardDemoSeed();

        $restaurants = DB::table('restaurants')->where('is_demo', true)->orderBy('id')->get();

        $now = now();

        foreach ($restaurants as $restaurant) {
            // Clés sandbox de démonstration, déterministes et sans valeur
            // réelle : jamais un secret FedaPay, jamais un aléa au seed (#49).
            DB::table('payment_gateways')->updateOrInsert(
                [
                    'restaurant_id' => $restaurant->id,
                    'provider' => 'fedapay',
                ],
                [
                    'mode' => 'sandbox',
                    'public_key' => sprintf('demo_pk_%d', $restaurant->id),
                    'secret_key' => sprintf('demo_sk_%d', $restaurant->id),
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
}

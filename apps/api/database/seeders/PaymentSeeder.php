<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentSeeder extends Seeder
{
    public function run(): void
    {
        $restaurants = DB::table('restaurants')->get();

        // Les plans vivent en `subscriptions.plan` (restaurants.subscription_plan
        // supprimé au lot 0-C, cf. ADR-004). Distribution cyclique déterministe.
        $plans = ['essentiel', 'pro', 'elite'];

        foreach ($restaurants as $index => $restaurant) {
            DB::table('payment_gateways')->insert([
                'restaurant_id' => $restaurant->id,
                'provider' => 'fedapay',
                'mode' => 'sandbox',
                'public_key' => 'pk_sandbox_'.bin2hex(random_bytes(16)),
                'secret_key' => 'sk_sandbox_'.bin2hex(random_bytes(16)),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('subscriptions')->insert([
                'restaurant_id' => $restaurant->id,
                'plan' => $plans[$index % count($plans)],
                'starts_at' => now(),
                'ends_at' => now()->addYear(),
                'is_active' => true,
                'payment_id' => 'sub_'.bin2hex(random_bytes(8)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}

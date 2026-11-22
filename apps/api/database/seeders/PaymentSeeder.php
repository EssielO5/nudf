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

        // Les plans vivent en `subscriptions.plan` (restaurants.subscription_plan
        // supprimé au lot 0-C, cf. ADR-004). Distribution cyclique déterministe.
        $plans = ['essentiel', 'pro', 'elite'];
        $now = now();

        foreach ($restaurants as $index => $restaurant) {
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

            DB::table('subscriptions')->updateOrInsert(
                ['restaurant_id' => $restaurant->id],
                [
                    'plan' => $plans[$index % count($plans)],
                    'starts_at' => $now,
                    'ends_at' => $now->copy()->addYear(),
                    'is_active' => true,
                    'payment_id' => sprintf('demo_sub_%d', $restaurant->id),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
}

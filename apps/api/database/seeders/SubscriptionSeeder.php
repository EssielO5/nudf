<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Restaurant;
use App\Subscriptions\SubscriptionService;
use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;

/**
 * Abonnement gratuit des fiches du pilote (ticket #85, ADR-033).
 *
 * Idempotent : chaque restaurant reçoit ou conserve un abonnement `free`
 * actif. Rejouable après un seed existant, y compris avec d'anciens plans
 * `essentiel`, `pro` ou `elite` en base.
 */
class SubscriptionSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    public function run(): void
    {
        $this->guardDemoSeed();

        /** @var SubscriptionService $subscriptions */
        $subscriptions = app(SubscriptionService::class);

        Restaurant::query()
            // Le seed de démonstration ne crée un abonnement que pour ses
            // propres fiches. Les autres restaurants restent couverts par le
            // plan gratuit par défaut, sans dépendre d'une fixture de test.
            ->where('is_demo', true)
            ->orderBy('id')
            ->chunkById(100, function ($restaurants) use ($subscriptions): void {
                foreach ($restaurants as $restaurant) {
                    $subscriptions->ensureFree($restaurant);
                }
            });
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Plan;
use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;

/**
 * Offres payantes de démonstration (mode démo, ADR-035, ticket #70).
 *
 * PRIX PROVISOIRES : ils ne sont pas décidés par le propriétaire. Ils servent
 * uniquement à tester le parcours de souscription. Idempotent (clé `code`) ;
 * le plan `free` n'est jamais touché. Local et testing uniquement.
 */
class PaidPlanSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    public function run(): void
    {
        $this->guardDemoSeed();

        foreach ((array) config('plans.demo_paid', []) as $definition) {
            $plan = Plan::query()->withTrashed()->where('code', $definition['code'])->first() ?? new Plan;

            $plan->forceFill([
                'code' => $definition['code'],
                'name' => $definition['name'],
                'price' => $definition['price'],
                'currency' => $definition['currency'],
                'period' => $definition['period'],
                'limits' => ['provisional_price' => true],
                'is_active' => true,
                'deleted_at' => null,
            ])->save();
        }
    }
}

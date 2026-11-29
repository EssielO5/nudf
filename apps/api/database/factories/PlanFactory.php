<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * La factory contourne `$fillable` : les tests posent les champs serveur
     * (code, prix, état) sans ouvrir le mass assignment d'une future API.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = [])
    {
        return (new Plan)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'code' => 'plan-'.Str::lower(Str::random(12)),
            'name' => 'Plan de test '.fake()->unique()->word(),
            'price' => 0,
            'currency' => 'XOF',
            'period' => 'none',
            'limits' => [],
            'is_active' => true,
        ];
    }
}

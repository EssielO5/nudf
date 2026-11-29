<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubscriptionFactory extends Factory
{
    /**
     * La factory contourne `$fillable` : elle pose l'identifiant de la fiche,
     * le plan et les dates sans passer par le formulaire public.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = [])
    {
        return (new Subscription)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'plan_id' => Plan::factory(),
            'starts_at' => now(),
            'ends_at' => null,
            'is_active' => true,
            'status' => SubscriptionStatus::Active,
        ];
    }
}

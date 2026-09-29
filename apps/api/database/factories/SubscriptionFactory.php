<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => \App\Models\Restaurant::factory(),
            'plan' => fake()->randomElement(['essentiel', 'pro', 'elite']),
            'starts_at' => now(),
            'ends_at' => now()->addYear(),
            'is_active' => true,
            'payment_id' => fake()->uuid(),
        ];
    }
}

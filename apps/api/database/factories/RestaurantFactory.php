<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class RestaurantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => \App\Models\User::factory(),
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            'description' => fake()->paragraph(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->safeEmail(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'country' => 'BJ',
            'cuisine_type' => fake()->randomElement(['Ivoirienne', 'Béninoise', 'Française', 'Italienne', 'Fast-food']),
            'price_range' => fake()->randomElement(['1', '2', '3', '4']),
            'cover_image' => null,
            'logo' => null,
            'opening_hours' => '{"mon": "08:00-22:00", "tue": "08:00-22:00", "wed": "08:00-22:00", "thu": "08:00-22:00", "fri": "08:00-22:00", "sat": "08:00-22:00", "sun": "closed"}',
            'is_verified' => fake()->boolean(80),
            'is_active' => true,
            'subscription_plan' => fake()->randomElement(['essentiel', 'pro', 'elite']),
            'rating_average' => fake()->randomFloat(2, 0, 5),
            'rating_count' => fake()->numberBetween(0, 100),
        ];
    }
}

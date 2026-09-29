<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => \App\Models\Restaurant::factory(),
            'name' => fake()->randomElement(['Entrées', 'Plats Principaux', 'Desserts', 'Boissons', 'Cocktails']),
            'description' => fake()->sentence(),
            'display_order' => fake()->numberBetween(0, 10),
        ];
    }
}

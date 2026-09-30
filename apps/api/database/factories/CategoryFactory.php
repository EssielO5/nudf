<?php

namespace Database\Factories;

use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'name' => fake()->randomElement(['Entrées', 'Plats Principaux', 'Desserts', 'Boissons', 'Cocktails']),
            'description' => fake()->sentence(),
            'display_order' => fake()->numberBetween(0, 10),
        ];
    }
}

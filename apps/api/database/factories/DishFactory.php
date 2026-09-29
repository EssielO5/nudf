<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class DishFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => \App\Models\Restaurant::factory(),
            'category_id' => \App\Models\Category::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'price' => fake()->numberBetween(1000, 15000),
            'image' => null,
            'ingredients' => json_encode([fake()->word(), fake()->word()]),
            'allergens' => json_encode([]),
            'is_available' => true,
            'is_featured' => fake()->boolean(),
            'preparation_time' => fake()->numberBetween(10, 45),
        ];
    }
}

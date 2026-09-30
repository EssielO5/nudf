<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

class DishFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'category_id' => Category::factory(),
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

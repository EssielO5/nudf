<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Review;
use App\Models\Order;
use App\Models\User;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

class ReviewFactory extends Factory
{
    // Remove the redundant $model declaration


    public function definition(): array
    {
        $order = Order::factory();
        return [
            'order_id' => $order,
            'client_id' => $order->client_id ?? User::factory(),
            'restaurant_id' => $order->restaurant_id ?? Restaurant::factory(),
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->paragraph(),
            'response_from_restaurant' => fake()->paragraph(),
            'is_verified' => fake()->boolean(),
        ];
    }
}

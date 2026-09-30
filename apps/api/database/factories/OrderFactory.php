<?php

namespace Database\Factories;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'ORD-'.strtoupper(fake()->bothify('??######')),
            'client_id' => User::factory(),
            'restaurant_id' => Restaurant::factory(),
            'status' => fake()->randomElement(['pending', 'confirmed', 'preparing', 'ready', 'delivered', 'cancelled']),
            'subtotal' => fake()->numberBetween(2000, 50000),
            'delivery_fee' => 500,
            'total' => 0, // Calculated in seeder
            'currency' => 'XOF',
            'payment_method' => fake()->randomElement(['mobile_money', 'cash', 'card']),
            'payment_status' => fake()->randomElement(['pending', 'authorized', 'captured', 'failed', 'refunded']),
            'payment_id' => fake()->uuid(),
            'delivery_address' => fake()->address(),
            'delivery_phone' => fake()->phoneNumber(),
            'delivery_notes' => fake()->sentence(),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentGatewayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'provider' => 'fedapay',
            'mode' => 'sandbox',
            'public_key' => 'pk_sandbox_'.fake()->sha1(),
            'secret_key' => 'sk_sandbox_'.fake()->sha1(),
            'is_active' => true,
        ];
    }
}

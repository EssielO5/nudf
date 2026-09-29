<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentGatewayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => \App\Models\Restaurant::factory(),
            'provider' => 'fedapay',
            'mode' => 'sandbox',
            'public_key' => 'pk_sandbox_' . fake()->sha1(),
            'secret_key' => 'sk_sandbox_' . fake()->sha1(),
            'is_active' => true,
        ];
    }
}

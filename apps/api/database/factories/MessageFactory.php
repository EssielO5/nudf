<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Message;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MessageFactory extends Factory
{
    // Remove the redundant $model declaration


    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => User::factory(),
            'sender_type' => fake()->randomElement(['client', 'restaurant']),
            'content' => fake()->sentence(),
            'is_read' => fake()->boolean(),
            'read_at' => now(),
        ];
    }
}

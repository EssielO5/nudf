<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\User;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

class ConversationFactory extends Factory
{
    // Remove the redundant $model declaration


    public function definition(): array
    {
        return [
            'client_id' => User::factory(),
            'restaurant_id' => Restaurant::factory(),
            'last_message_at' => now(),
        ];
    }
}

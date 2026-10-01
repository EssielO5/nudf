<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Favorite;
use App\Models\User;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

class FavoriteFactory extends Factory
{
    // Remove the redundant $model declaration


    public function definition(): array
    {
        return [
            'client_id' => User::factory(),
            'restaurant_id' => Restaurant::factory(),
        ];
    }
}

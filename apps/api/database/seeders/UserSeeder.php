<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@nudf.bj'],
            [
                'name' => 'Nùdutin Admin',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        for ($i = 1; $i <= 12; $i++) {
            User::factory()->create([
                'name' => "Owner Restaurant $i",
                'email' => "owner$i@restaurant.bj",
                'password' => Hash::make('password'),
                'role' => 'restaurant',
                'email_verified_at' => now(),
            ]);
        }

        for ($i = 1; $i <= 20; $i++) {
            User::factory()->create([
                'name' => "Client $i",
                'email' => "client$i@gmail.com",
                'password' => Hash::make('password'),
                'role' => 'client',
                'email_verified_at' => now(),
            ]);
        }
    }
}

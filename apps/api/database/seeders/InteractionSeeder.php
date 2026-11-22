<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InteractionSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    public function run(): void
    {
        $this->guardDemoSeed();

        $clients = User::query()
            ->where('role', 'client')
            ->where('email', 'like', '%@demo.nudutin.test')
            ->orderBy('id')
            ->limit(10)
            ->get();

        $restaurants = DB::table('restaurants')
            ->where('is_demo', true)
            ->orderBy('id')
            ->get();

        if ($clients->isEmpty() || $restaurants->isEmpty()) {
            return;
        }

        $now = now();
        $restaurantCount = $restaurants->count();

        // Favoris déterministes : deux restaurants par client, sans doublon.
        foreach ($clients->values() as $clientIndex => $client) {
            for ($favoriteIndex = 0; $favoriteIndex < 2; $favoriteIndex++) {
                $restaurant = $restaurants[($clientIndex * 3 + $favoriteIndex) % $restaurantCount];

                DB::table('favorites')->updateOrInsert(
                    [
                        'client_id' => $client->id,
                        'restaurant_id' => $restaurant->id,
                    ],
                    ['created_at' => $now],
                );
            }
        }

        // Conversations de démonstration : cinq fils, deux messages chacun.
        foreach ($clients->take(5)->values() as $clientIndex => $client) {
            $restaurant = $restaurants[($clientIndex * 7 + 3) % $restaurantCount];

            DB::table('conversations')->updateOrInsert(
                [
                    'client_id' => $client->id,
                    'restaurant_id' => $restaurant->id,
                ],
                [
                    'last_message_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );

            $conversationId = (int) DB::table('conversations')
                ->where('client_id', $client->id)
                ->where('restaurant_id', $restaurant->id)
                ->value('id');

            $clientMessage = 'Bonjour, est-ce que vous livrez à Cotonou ?';
            DB::table('messages')->updateOrInsert(
                [
                    'conversation_id' => $conversationId,
                    'sender_id' => $client->id,
                    'content' => $clientMessage,
                ],
                [
                    'sender_type' => 'client',
                    'is_read' => true,
                    'read_at' => $now,
                    'created_at' => $now,
                ],
            );

            $restaurantMessage = 'Oui, nous livrons partout en ville !';
            DB::table('messages')->updateOrInsert(
                [
                    'conversation_id' => $conversationId,
                    'sender_id' => $restaurant->owner_id,
                    'content' => $restaurantMessage,
                ],
                [
                    'sender_type' => 'restaurant',
                    'is_read' => false,
                    'read_at' => null,
                    'created_at' => $now->copy()->addMinutes(5),
                ],
            );
        }
    }
}

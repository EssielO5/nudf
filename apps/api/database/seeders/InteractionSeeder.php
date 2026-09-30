<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InteractionSeeder extends Seeder
{
    public function run(): void
    {
        $clients = User::where('role', 'client')->get();
        $restaurants = DB::table('restaurants')->get();

        if ($clients->isEmpty() || $restaurants->isEmpty()) {
            return;
        }

        foreach ($clients->random(10) as $client) {
            $favRestaurants = $restaurants->random(rand(1, 3));
            foreach ($favRestaurants as $fav) {
                DB::table('favorites')->insert([
                    'client_id' => $client->id,
                    'restaurant_id' => $fav->id,
                    'created_at' => now(),
                ]);
            }
        }

        foreach ($clients->random(5) as $client) {
            $res = $restaurants->random();
            $owner = User::where('id', $res->owner_id)->first();

            if (! $owner) {
                continue;
            }

            $convId = DB::table('conversations')->insertGetId([
                'client_id' => $client->id,
                'restaurant_id' => $res->id,
                'last_message_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('messages')->insert([
                [
                    'conversation_id' => $convId,
                    'sender_id' => $client->id,
                    'sender_type' => 'client',
                    'content' => 'Bonjour, est-ce que vous livrez à Cotonou ?',
                    'is_read' => true,
                    'read_at' => now(),
                    'created_at' => now(),
                ],
                [
                    'conversation_id' => $convId,
                    'sender_id' => $owner->id,
                    'sender_type' => 'restaurant',
                    'content' => 'Oui, nous livrons partout en ville !',
                    'is_read' => false,
                    'read_at' => null,
                    'created_at' => now()->addMinutes(5),
                ],
            ]);
        }
    }
}

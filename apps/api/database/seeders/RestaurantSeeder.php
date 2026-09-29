<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RestaurantSeeder extends Seeder
{
    public function run(): void
    {
        $owners = User::where('role', 'restaurant')->get();

        $restaurants = [
            [
                'name' => 'Le Palais Béninois',
                'slug' => 'le-palais-beninois',
                'owner_id' => $owners->first()->id,
                'cuisine_type' => 'Béninoise',
                'price_range' => '3',
                'subscription_plan' => 'pro',
                'location' => 'POINT(2.4357 6.3654)',
            ],
            [
                'name' => 'Pasta Paradise',
                'slug' => 'pasta-paradise',
                'owner_id' => $owners->get(1)->id,
                'cuisine_type' => 'Italienne',
                'price_range' => '2',
                'subscription_plan' => 'essentiel',
                'location' => 'POINT(2.4450 6.3700)',
            ],
            [
                'name' => 'Sushis Zen',
                'slug' => 'sushis-zen',
                'owner_id' => $owners->get(2)->id,
                'cuisine_type' => 'Japonaise',
                'price_range' => '4',
                'subscription_plan' => 'elite',
                'location' => 'POINT(2.4200 6.3500)',
            ],
            [
                'name' => 'Burger King Local',
                'slug' => 'burger-king-local',
                'owner_id' => $owners->get(3)->id,
                'cuisine_type' => 'Fast-food',
                'price_range' => '1',
                'subscription_plan' => 'essentiel',
                'location' => 'POINT(2.4600 6.3800)',
            ],
            [
                'name' => 'L\'Art Culinaire',
                'slug' => 'lart-culinaire',
                'owner_id' => $owners->get(4)->id,
                'cuisine_type' => 'Française',
                'price_range' => '3',
                'subscription_plan' => 'pro',
                'location' => 'POINT(2.4100 6.3400)',
            ],
        ];

        foreach ($restaurants as $data) {
            DB::table('restaurants')->insert([
                'owner_id' => $data['owner_id'],
                'name' => $data['name'],
                'slug' => $data['slug'],
                'country' => 'BJ',
                'cuisine_type' => $data['cuisine_type'],
                'price_range' => $data['price_range'],
                'subscription_plan' => $data['subscription_plan'],
                'opening_hours' => '{"mon": "08:00-22:00", "tue": "08:00-22:00", "wed": "08:00-22:00", "thu": "08:00-22:00", "fri": "08:00-22:00", "sat": "08:00-22:00", "sun": "closed"}',
                'is_verified' => true,
                'is_active' => true,
                'rating_average' => 0.00,
                'rating_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $restaurantId = DB::getPdo()->lastInsertId();
            DB::statement("UPDATE restaurants SET location = ST_GeomFromText(?, 4326) WHERE id = ?", [$data['location'], $restaurantId]);
        }
    }
}

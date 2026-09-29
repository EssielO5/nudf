<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $restaurants = DB::table('restaurants')->get();

        foreach ($restaurants as $restaurant) {
            $categories_to_create = ['Entrées', 'Plats Principaux', 'Desserts', 'Boissons', 'Cocktails', 'Spécialités'];
            $selected_categories = array_rand(array_flip($categories_to_create), rand(2, 3));

            if (!is_array($selected_categories)) {
                $selected_categories = [$selected_categories];
            }

            foreach ($selected_categories as $index => $cat_name) {
                $categoryId = DB::table('categories')->insertGetId([
                    'restaurant_id' => $restaurant->id,
                    'name' => $cat_name,
                    'description' => 'Description de la catégorie ' . ($index + 1),
                    'display_order' => $index,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                for ($j = 0; $j < rand(5, 10); $j++) {
                    DB::table('dishes')->insert([
                        'restaurant_id' => $restaurant->id,
                        'category_id' => $categoryId,
                        'name' => 'Plat ' . ($j + 1) . ' de ' . $restaurant->name,
                        'description' => 'Description gourmande du plat ' . ($j + 1),
                        'price' => rand(1500, 8000),
                        'ingredients' => json_encode(['Ingrédient A', 'Ingrédient B']),
                        'allergens' => json_encode([]),
                        'is_available' => true,
                        'is_featured' => rand(0, 1),
                        'preparation_time' => rand(15, 40),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    private function getRandomCategoryName(int $index): string
    {
        $names = ['Entrées', 'Plats Principaux', 'Desserts', 'Boissons', 'Cocktails', 'Spécialités'];
        return $names[array_rand($names)];
    }
}

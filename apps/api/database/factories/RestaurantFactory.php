<?php

namespace Database\Factories;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class RestaurantFactory extends Factory
{
    /**
     * La factory contourne volontairement `$fillable` : les tests doivent
     * pouvoir poser les champs serveur (propriétaire, slug, statut, flags)
     * sans rouvrir le mass assignment de l'API.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = [])
    {
        return (new Restaurant)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            'description' => fake()->paragraph(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->safeEmail(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'country' => 'BJ',
            'cuisine_type' => fake()->randomElement(['Ivoirienne', 'Béninoise', 'Française', 'Italienne', 'Fast-food']),
            'price_range' => fake()->randomElement(['1', '2', '3', '4']),
            'delivery_fee' => 0,
            'cover_image' => null,
            'logo' => null,
            'opening_hours' => [
                'lundi' => ['open' => '11:00', 'close' => '23:00'],
                'mardi' => ['open' => '11:00', 'close' => '23:00'],
                'mercredi' => ['open' => '11:00', 'close' => '23:00'],
                'jeudi' => ['open' => '11:00', 'close' => '23:00'],
                'vendredi' => ['open' => '11:00', 'close' => '23:00'],
                'samedi' => ['open' => '11:00', 'close' => '23:00'],
                'dimanche' => ['open' => '12:00', 'close' => '22:00'],
            ],
            'is_verified' => fake()->boolean(80),
            'is_active' => true,
            'onboarding_status' => 'approved',
            // Les notes publiques viennent du seed de démonstration ou d'un
            // test explicite ; la factory ne doit pas inventer une note.
        ];
    }
}

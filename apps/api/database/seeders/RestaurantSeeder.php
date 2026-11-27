<?php

namespace Database\Seeders;

use App\Enums\RestaurantCardVariant;
use App\Enums\RestaurantMenuVariant;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RestaurantSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    /** Nombre de fiches du jeu de démonstration (#49). */
    public const DEMO_RESTAURANT_COUNT = 50;

    /**
     * Variantes visuelles (#50). L'ordre est contractuel : PHPUnit verrouille
     * ce cycle, les tests e2e retrouvent les variantes via l'API. Jamais de
     * tirage aléatoire.
     *
     * @var list<RestaurantCardVariant>
     */
    private const CARD_VARIANTS = [
        RestaurantCardVariant::Standard,
        RestaurantCardVariant::Featured,
        RestaurantCardVariant::Compact,
    ];

    /**
     * Les menus changent par blocs de trois fiches : chaque groupe de neuf
     * restaurants couvre les neuf combinaisons carte x menu.
     *
     * @var list<RestaurantMenuVariant>
     */
    private const MENU_VARIANTS = [
        RestaurantMenuVariant::Sections,
        RestaurantMenuVariant::Columns,
        RestaurantMenuVariant::Accordion,
    ];

    /**
     * Modèles d'horaires (ADR-004 §4). Les clés sont les jours en français.
     *
     * @var array<string, array<string, array{open: string|null, close: string|null}>>
     */
    private const HOURS = [
        'standard' => [
            'lundi' => ['open' => '11:00', 'close' => '23:00'],
            'mardi' => ['open' => '11:00', 'close' => '23:00'],
            'mercredi' => ['open' => '11:00', 'close' => '23:00'],
            'jeudi' => ['open' => '11:00', 'close' => '23:00'],
            'vendredi' => ['open' => '11:00', 'close' => '23:00'],
            'samedi' => ['open' => '11:00', 'close' => '23:00'],
            'dimanche' => ['open' => '12:00', 'close' => '22:00'],
        ],
        'late' => [
            'lundi' => ['open' => '17:00', 'close' => '23:30'],
            'mardi' => ['open' => '17:00', 'close' => '23:30'],
            'mercredi' => ['open' => '17:00', 'close' => '23:30'],
            'jeudi' => ['open' => '17:00', 'close' => '23:30'],
            'vendredi' => ['open' => '17:00', 'close' => '00:30'],
            'samedi' => ['open' => '17:00', 'close' => '00:30'],
            'dimanche' => ['open' => '12:00', 'close' => '22:00'],
        ],
        'lunch' => [
            'lundi' => ['open' => '10:30', 'close' => '15:30'],
            'mardi' => ['open' => '10:30', 'close' => '15:30'],
            'mercredi' => ['open' => '10:30', 'close' => '15:30'],
            'jeudi' => ['open' => '10:30', 'close' => '15:30'],
            'vendredi' => ['open' => '10:30', 'close' => '15:30'],
            'samedi' => ['open' => '10:30', 'close' => '15:30'],
            'dimanche' => ['open' => null, 'close' => null],
        ],
    ];

    public function run(): void
    {
        $this->guardDemoSeed();

        /** @var list<array{name: string, slug: string, cuisine: string, price: string, point: string, city: string, verified: bool, address: string, stale_days: int|null, rating: float, rating_count: int, description: string, hours: string}> $restaurants */
        $restaurants = require __DIR__.'/data/demo_restaurants.php';

        if (count($restaurants) !== self::DEMO_RESTAURANT_COUNT) {
            throw new RuntimeException(sprintf(
                'Le jeu de démonstration doit contenir %d restaurants, %d trouvés.',
                self::DEMO_RESTAURANT_COUNT,
                count($restaurants),
            ));
        }

        // Un propriétaire de démonstration par restaurant, adressé par email
        // (pas par position) pour rester stable même sur une base existante.
        $owners = User::query()
            ->where('role', 'restaurant')
            ->where('email', 'like', '%@demo.nudutin.test')
            ->get()
            ->keyBy('email');

        $now = now();

        foreach ($restaurants as $index => $data) {
            $hours = self::HOURS[$data['hours']] ?? throw new RuntimeException(sprintf(
                'Modèle d\'horaires inconnu "%s" pour %s.',
                $data['hours'],
                $data['slug'],
            ));

            $owner = $owners->get($this->ownerEmail($index));

            if ($owner === null) {
                throw new RuntimeException(sprintf(
                    'Propriétaire de démonstration manquant pour %s. Lancez UserSeeder avant RestaurantSeeder.',
                    $data['slug'],
                ));
            }

            $restaurant = Restaurant::withTrashed()->firstOrNew(['slug' => $data['slug']]);
            $restaurant->forceFill([
                'owner_id' => $owner->id,
                // `slug` n'est plus mass-assignable : la recherche le pose,
                // mais la création doit le forcer explicitement.
                'slug' => $data['slug'],
                'name' => $data['name'],
                'description' => $data['description'],
                'phone' => $this->demoPhone($index),
                'email' => $this->demoEmail($data['slug']),
                'address' => $data['address'],
                'country' => 'BJ',
                'city' => $data['city'],
                'cuisine_type' => $data['cuisine'],
                'price_range' => $data['price'],
                'delivery_fee' => [50000, 75000, 100000, 150000][$index % 4],
                'opening_hours' => $hours,
                'is_verified' => $data['verified'],
                'is_active' => true,
                'is_demo' => true,
                'onboarding_status' => 'approved',
                'card_variant' => self::CARD_VARIANTS[$index % count(self::CARD_VARIANTS)]->value,
                'menu_variant' => self::MENU_VARIANTS[intdiv($index, count(self::CARD_VARIANTS)) % count(self::MENU_VARIANTS)]->value,
                'rating_average' => $data['rating'],
                'rating_count' => $data['rating_count'],
                'menu_updated_at' => $data['stale_days'] === null
                    ? null
                    : $now->copy()->subDays($data['stale_days']),
                'deleted_at' => null,
            ])->save();

            // Coordonnées lon/lat WGS84 en geography(Point,4326) : distances
            // en mètres (ADR-004), hors mass assignment.
            DB::statement(
                'UPDATE restaurants SET location = ST_GeogFromText(?) WHERE id = ?',
                [$data['point'], $restaurant->id],
            );
        }
    }

    private function ownerEmail(int $index): string
    {
        return sprintf('owner%d@demo.nudutin.test', $index + 1);
    }

    private function demoPhone(int $index): string
    {
        // Le plan béninois commence par 01 : 00 n'est attribué à personne.
        // Le préfixe 00 rend le numéro visiblement fictif et non appelable.
        return sprintf('+22900%08d', $index + 1);
    }

    private function demoEmail(string $slug): string
    {
        return sprintf('contact+%s@demo.nudutin.test', $slug);
    }
}

<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RestaurantSeeder extends Seeder
{
    public function run(): void
    {
        $owners = User::where('role', 'restaurant')->orderBy('id')->get();

        // Coordonnées lon/lat WGS84 (Cotonou + environs). Stockées en
        // geography(Point,4326) via ST_GeogFromText — distances en mètres
        // (ADR-004, lot 0-C). Les 10 premiers sont dans un rayon de 5 km du
        // centre (POINT 2.4357 6.3654) ; les 2 derniers hors zone (tests geo).
        // Horaires au format ADR-004 §4. Pas de subscription_plan ici (colonne
        // supprimée — la donnée vit en `subscriptions.plan`, cf. PaymentSeeder).
        // Fraîcheur de démo (ADR-010) : 4 frais (2 j), 4 à 9 j, 2 à 20 j,
        // 2 jamais vérifiés (NULL). Les tests normalisent ces dates.
        $staleDays = [2, 2, 2, 2, 9, 9, 9, 9, 20, 20, null, null];

        $hours = '{"lundi": {"open": "11:00", "close": "23:00"}, "mardi": {"open": "11:00", "close": "23:00"}, "mercredi": {"open": "11:00", "close": "23:00"}, "jeudi": {"open": "11:00", "close": "23:00"}, "vendredi": {"open": "11:00", "close": "23:00"}, "samedi": {"open": "11:00", "close": "23:00"}, "dimanche": {"open": "12:00", "close": "22:00"}}';

        $restaurants = [
            ['Le Palais Béninois', 'le-palais-beninois', 'Béninoise', '3', 'POINT(2.4357 6.3654)', 'Cotonou', true],
            ['Pasta Paradise', 'pasta-paradise', 'Italienne', '2', 'POINT(2.4450 6.3700)', 'Cotonou', true],
            ['Sushis Zen', 'sushis-zen', 'Japonaise', '4', 'POINT(2.4200 6.3500)', 'Cotonou', true],
            ['Le Burger Cotonou', 'le-burger-cotonou', 'Fast-food', '1', 'POINT(2.4600 6.3800)', 'Cotonou', true],
            ['L\'Art Culinaire', 'lart-culinaire', 'Française', '3', 'POINT(2.4100 6.3400)', 'Cotonou', true],
            ['Le Teranga', 'le-teranga', 'Sénégalaise', '2', 'POINT(2.4280 6.3720)', 'Cotonou', true],
            ['Saveurs d\'Asie', 'saveurs-dasie', 'Chinoise', '2', 'POINT(2.4520 6.3580)', 'Cotonou', true],
            ['Le Maquis des Copains', 'le-maquis-des-copains', 'Ivoirienne', '1', 'POINT(2.4180 6.3620)', 'Cotonou', true],
            ['La Pizzeria Roma', 'la-pizzeria-roma', 'Italienne', '3', 'POINT(2.4410 6.3490)', 'Cotonou', true],
            ['Tacos Loco', 'tacos-loco', 'Mexicaine', '2', 'POINT(2.4300 6.3450)', 'Cotonou', false],
            ['Le Petit Baobab', 'le-petit-baobab', 'Béninoise', '1', 'POINT(2.3800 6.4400)', 'Abomey-Calavi', true],
            ['Chez Maman Bénin', 'chez-maman-benin', 'Béninoise', '2', 'POINT(2.3600 6.3600)', 'Ouidah', true],
        ];

        // Contact de démo (utilisé par les tests clic + E2E).
        $contact = [
            'le-palais-beninois' => ['phone' => '+22921300000', 'address' => 'Rue 123, Cotonou'],
        ];

        // Notes réalistes déterministes (lot UI) : fini le « 0.0 (0) » partout.
        $ratings = [
            [4.2, 132], [4.5, 89], [4.7, 214], [3.9, 45], [4.6, 167], [4.1, 78],
            [4.0, 56], [3.8, 34], [4.4, 143], [4.3, 61], [4.0, 28], [4.5, 97],
        ];

        // Descriptions de démonstration : elles rendent les fiches crédibles
        // sans inventer d'avis ni de labels. À remplacer par le contenu réel.
        $descriptions = [
            'le-palais-beninois' => 'Amiwo, garba et poisson braisé au centre de Cotonou. Une table béninoise généreuse, ouverte midi et soir.',
            'pasta-paradise' => 'Pâtes fraîches, pizzas au feu et sauces maison. Une adresse italienne simple, à partager.',
            'sushis-zen' => 'Sushis, makis et bowls japonais préparés à la commande. Une pause fraîche dans la ville.',
            'le-burger-cotonou' => 'Burgers généreux, frites maison et sauces épicées. Le rendez-vous fast-food de Cotonou.',
            'lart-culinaire' => 'Une cuisine française de saison, servie dans une salle calme. Idéal pour un déjeuner posé.',
            'le-teranga' => 'Thiéboudienne, yassa et mafé : les classiques sénégalais, cuisinés chaque jour.',
            'saveurs-dasie' => 'Woks, riz sautés et plats chinois à partager. Des portions généreuses, à emporter ou sur place.',
            'le-maquis-des-copains' => 'Un maquis ivoirien convivial : grillades, attiéké et plats du jour à prix doux.',
            'la-pizzeria-roma' => 'Pizzas romaines à pâte fine, cuites au four. Une valeur sûre pour les soirs de semaine.',
            'tacos-loco' => 'Tacos, quesadillas et sauces relevées. Une street-food mexicaine à emporter.',
            'le-petit-baobab' => 'Une cuisine béninoise de quartier, simple et parfumée, à Abomey-Calavi.',
            'chez-maman-benin' => 'Les plats de la maison à Ouidah : pâte rouge, poulet braisé et attassi, comme à la maison.',
        ];

        foreach ($restaurants as $index => [$name, $slug, $cuisine, $price, $point, $city, $verified]) {
            DB::table('restaurants')->insert([
                'owner_id' => $owners->get($index)->id,
                'name' => $name,
                'slug' => $slug,
                'description' => $descriptions[$slug] ?? null,
                'phone' => $contact[$slug]['phone'] ?? null,
                'address' => $contact[$slug]['address'] ?? null,
                'country' => 'BJ',
                'city' => $city,
                'cuisine_type' => $cuisine,
                'price_range' => $price,
                'opening_hours' => $hours,
                'is_verified' => $verified,
                'is_active' => true,
                'rating_average' => $ratings[$index][0],
                'rating_count' => $ratings[$index][1],
                'menu_updated_at' => $staleDays[$index] === null ? null : now()->subDays($staleDays[$index]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $restaurantId = DB::getPdo()->lastInsertId();
            DB::statement('UPDATE restaurants SET location = ST_GeogFromText(?) WHERE id = ?', [$point, $restaurantId]);
        }
    }
}

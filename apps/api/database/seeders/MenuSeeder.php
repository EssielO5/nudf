<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenuSeeder extends Seeder
{
    /**
     * Menus déterministes par cuisine : [nom, prix FCFA, description,
     * ingrédients, allergènes]. Prix stockés ×100 (centimes XOF, ADR-004).
     */
    private const MENUS = [
        'Béninoise' => [
            'Entrées' => [
                ['Salade d\'avocat', 1500, 'Avocat, tomates, oignons, vinaigrette.', ['avocat', 'tomate', 'oignon'], []],
                ['Klaklo', 1000, 'Beignets de banane plantain, piment doux.', ['banane plantain', 'farine', 'piment'], ['gluten']],
            ],
            'Plats' => [
                ['Pâte + sauce arachide', 2000, 'Pâte de maïs, sauce arachide, viande.', ['maïs', 'arachide', 'bœuf'], ['arachide']],
                ['Amiwo au poulet', 2500, 'Pâte de maïs rouge, poulet fermier, sauce tomate.', ['maïs', 'poulet', 'tomate'], []],
                ['Poisson braisé + attiéké', 3500, 'Capitaine braisé, attiéké, oignons, piment.', ['poisson', 'attiéké', 'oignon'], ['poisson']],
                ['Garba revisité', 1800, 'Attiéké, thon, œuf, mayonnaise maison.', ['attiéké', 'thon', 'œuf'], ['poisson', 'œuf']],
            ],
            'Desserts' => [
                ['Ananas rôti au miel', 1200, 'Ananas Victoria rôti, miel, cannelle.', ['ananas', 'miel', 'cannelle'], []],
                ['Jus de gingembre frais', 800, 'Gingembre, ananas, menthe.', ['gingembre', 'ananas', 'menthe'], []],
            ],
        ],
        'Italienne' => [
            'Entrées' => [
                ['Bruschetta al pomodoro', 2000, 'Pain grillé, tomates, basilic, ail.', ['pain', 'tomate', 'basilic'], ['gluten']],
                ['Salade caprese', 2800, 'Mozzarella, tomates, basilic, huile d\'olive.', ['mozzarella', 'tomate'], ['lactose']],
            ],
            'Plats' => [
                ['Pizza margherita', 3500, 'Sauce tomate, mozzarella, basilic.', ['farine', 'tomate', 'mozzarella'], ['gluten', 'lactose']],
                ['Spaghetti bolognaise', 4000, 'Sauce bœuf mijotée, parmesan.', ['pâtes', 'bœuf', 'parmesan'], ['gluten', 'lactose']],
                ['Lasagnes maison', 4500, 'Bolognaise, béchamel gratinée.', ['pâtes', 'bœuf', 'béchamel'], ['gluten', 'lactose']],
                ['Risotto aux champignons', 4200, 'Riz arborio crémeux, champignons, parmesan.', ['riz', 'champignons', 'parmesan'], ['lactose']],
            ],
            'Desserts' => [
                ['Tiramisu', 2000, 'Mascarpone, café, cacao.', ['mascarpone', 'café', 'cacao'], ['lactose', 'œuf']],
                ['Panna cotta', 1800, 'Crème vanillée, coulis de fruits.', ['crème', 'vanille'], ['lactose']],
            ],
        ],
        'Japonaise' => [
            'Entrées' => [
                ['Soupe miso', 1500, 'Bouillon miso, tofu, algues wakame.', ['miso', 'tofu', 'algue'], ['soja']],
                ['Gyoza (5 pièces)', 2500, 'Raviolis grillés porc-légumes.', ['porc', 'chou', 'gingembre'], ['gluten', 'soja']],
            ],
            'Plats' => [
                ['California rolls (8)', 4500, 'Saumon, avocat, concombre, riz vinaigré.', ['saumon', 'avocat', 'riz'], ['poisson']],
                ['Chirashi saumon', 6000, 'Assortiment de saumon sur riz.', ['saumon', 'riz'], ['poisson']],
                ['Ramen tonkotsu', 5000, 'Bouillon porc 12h, nouilles, œuf mariné.', ['porc', 'nouilles', 'œuf'], ['gluten', 'œuf', 'soja']],
            ],
            'Desserts' => [
                ['Mochi glacé', 1800, 'Riz gluant, glace vanille.', ['riz', 'glace'], ['lactose']],
                ['Dorayaki', 1500, 'Pancakes fourrés pâte de haricot rouge.', ['farine', 'haricot rouge'], ['gluten', 'œuf']],
            ],
        ],
        'Fast-food' => [
            'Entrées' => [
                ['Frites maison', 1200, 'Pommes de terre fraîches, sel aux herbes.', ['pomme de terre'], []],
                ['Nuggets x6', 1500, 'Poulet pané, sauce au choix.', ['poulet', 'panure'], ['gluten']],
            ],
            'Plats' => [
                ['Burger classic', 2500, 'Steak, cheddar, salade, tomate, frites.', ['bœuf', 'cheddar', 'pain'], ['gluten', 'lactose']],
                ['Cheeseburger double', 3500, 'Double steak, double cheddar, oignons crispy.', ['bœuf', 'cheddar'], ['gluten', 'lactose']],
                ['Tacos poulet', 3000, 'Galette, poulet mariné, sauce fromagère, frites.', ['poulet', 'galette'], ['gluten', 'lactose']],
            ],
            'Desserts' => [
                ['Milkshake vanille', 1500, 'Lait fermier, glace vanille.', ['lait', 'glace'], ['lactose']],
                ['Cookie géant', 1000, 'Pépites de chocolat, cœur fondant.', ['farine', 'chocolat'], ['gluten', 'lactose']],
            ],
        ],
        'Française' => [
            'Entrées' => [
                ['Soupe à l\'oignon', 2200, 'Oignons confits, croûte gratinée.', ['oignon', 'fromage', 'pain'], ['gluten', 'lactose']],
                ['Salade niçoise', 3000, 'Thon, œuf, olives, anchois.', ['thon', 'œuf', 'olives'], ['poisson', 'œuf']],
            ],
            'Plats' => [
                ['Steak-frites', 5500, 'Faux-filet, frites maison, sauce poivre.', ['bœuf', 'pomme de terre'], []],
                ['Poulet rôti + gratin', 5000, 'Poulet fermier, gratin dauphinois.', ['poulet', 'pomme de terre', 'crème'], ['lactose']],
                ['Canard à l\'orange', 7000, 'Magret, sauce orange, riz pilaf.', ['canard', 'orange', 'riz'], []],
            ],
            'Desserts' => [
                ['Crème brûlée', 2200, 'Vanille Bourbon, sucre caramélisé.', ['crème', 'vanille'], ['lactose', 'œuf']],
                ['Fondant au chocolat', 2500, 'Cœur coulant, glace vanille.', ['chocolat', 'beurre'], ['gluten', 'lactose', 'œuf']],
            ],
        ],
        'Sénégalaise' => [
            'Entrées' => [
                ['Pastels (4 pièces)', 1200, 'Beignets farcis au poisson, sauce.', ['poisson', 'farine'], ['gluten', 'poisson']],
                ['Salade de fruits de mer', 2500, 'Crevettes, calamars, vinaigrette citron.', ['crevettes', 'calamars'], ['crustacé']],
            ],
            'Plats' => [
                ['Thiéboudienne', 3000, 'Riz au poisson, légumes, tamarin.', ['poisson', 'riz', 'légumes'], ['poisson']],
                ['Yassa poulet', 2800, 'Poulet mariné citron-oignons, riz.', ['poulet', 'citron', 'riz'], []],
                ['Mafé bœuf', 3200, 'Sauce arachide, bœuf fondant, riz.', ['bœuf', 'arachide', 'riz'], ['arachide']],
            ],
            'Desserts' => [
                ['Thiakry', 1000, 'Couscous de mil, lait caillé, vanille.', ['mil', 'lait'], ['lactose', 'gluten']],
                ['Jus de bissap', 800, 'Fleurs d\'hibiscus, menthe.', ['bissap', 'menthe'], []],
            ],
        ],
        'Chinoise' => [
            'Entrées' => [
                ['Nems (4 pièces)', 1500, 'Porc, champignons noirs, sauce nuoc-mâm.', ['porc', 'champignons'], ['gluten']],
                ['Soupe wonton', 1800, 'Raviolis crevettes, bouillon clair.', ['crevettes', 'bouillon'], ['crustacé', 'gluten']],
            ],
            'Plats' => [
                ['Riz cantonais', 2500, 'Riz sauté, œuf, petits pois, jambon.', ['riz', 'œuf', 'jambon'], ['œuf']],
                ['Nouilles sautées au poulet', 3000, 'Nouilles de blé, légumes croquants.', ['nouilles', 'poulet'], ['gluten', 'soja']],
                ['Canard laqué', 5500, 'Canard laqué, crêpes, sauce hoisin.', ['canard', 'crêpes'], ['gluten']],
            ],
            'Desserts' => [
                ['Beignets de banane', 1200, 'Banane, miel, sésame.', ['banane', 'miel', 'sésame'], ['sésame']],
                ['Thé glacé maison', 800, 'Thé vert, citron, menthe.', ['thé', 'citron'], []],
            ],
        ],
        'Ivoirienne' => [
            'Entrées' => [
                ['Alloco', 1000, 'Banane plantain frite, sauce oignon-piment.', ['plantain', 'oignon'], []],
                ['Salade d\'avocat', 1500, 'Avocat, tomates, citron vert.', ['avocat', 'tomate'], []],
            ],
            'Plats' => [
                ['Attiéké poisson', 2500, 'Attiéké, poisson braisé, crudités.', ['attiéké', 'poisson'], ['poisson']],
                ['Kedjenou poulet', 3000, 'Poulet mijoté canari, foutou.', ['poulet', 'foutou'], []],
                ['Foutou sauce graine', 2800, 'Foutou igname, sauce graine de palme.', ['igname', 'graine de palme'], []],
            ],
            'Desserts' => [
                ['Ananas rôti', 1200, 'Ananas, sucre roux, rhum (flambé).', ['ananas', 'sucre'], []],
                ['Jus de passion', 1000, 'Fruits de la passion pressés.', ['passion'], []],
            ],
        ],
        'Mexicaine' => [
            'Entrées' => [
                ['Nachos + guacamole', 2200, 'Chips de maïs, guacamole frais.', ['maïs', 'avocat'], []],
                ['Quesadilla', 2500, 'Tortilla grillée, fromage, poulet.', ['tortilla', 'fromage', 'poulet'], ['gluten', 'lactose']],
            ],
            'Plats' => [
                ['Tacos al pastor', 3000, 'Porc mariné, ananas, coriandre.', ['porc', 'ananas'], ['gluten']],
                ['Burrito bœuf', 3500, 'Haricots rouges, riz, cheddar.', ['bœuf', 'haricots', 'riz'], ['gluten', 'lactose']],
                ['Enchiladas', 3200, 'Sauce tomate épicée, gratinées.', ['tortilla', 'tomate', 'fromage'], ['gluten', 'lactose']],
            ],
            'Desserts' => [
                ['Churros', 1200, 'Sucre-cannelle, chocolat chaud.', ['farine', 'chocolat'], ['gluten']],
                ['Flan mexicain', 1300, 'Lait concentré, caramel.', ['lait', 'caramel'], ['lactose', 'œuf']],
            ],
        ],
    ];

    public function run(): void
    {
        $restaurants = DB::table('restaurants')->orderBy('id')->get();

        foreach ($restaurants as $restaurant) {
            $menu = self::MENUS[$restaurant->cuisine_type] ?? self::MENUS['Béninoise'];

            foreach (array_values($menu) as $order => $dishes) {
                $categoryName = array_keys($menu)[$order];

                $categoryId = DB::table('categories')->insertGetId([
                    'restaurant_id' => $restaurant->id,
                    'name' => $categoryName,
                    'description' => null,
                    'display_order' => $order,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach (array_values($dishes) as $index => [$name, $priceFcfa, $description, $ingredients, $allergens]) {
                    DB::table('dishes')->insert([
                        'restaurant_id' => $restaurant->id,
                        'category_id' => $categoryId,
                        'name' => $name,
                        'description' => $description,
                        'price' => $priceFcfa * 100,
                        'ingredients' => json_encode($ingredients),
                        'allergens' => json_encode($allergens),
                        'is_available' => true,
                        'is_featured' => $categoryName === 'Plats' && $index === 0,
                        'preparation_time' => 10 + (($index * 7) % 25),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }
}

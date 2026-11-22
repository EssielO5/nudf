<?php

declare(strict_types=1);

/**
 * Menus de démonstration du catalogue (#49).
 *
 * Chaque cuisine fournit exactement 17 plats : 4 entrées, 8 plats, 3 desserts
 * et 2 boissons. Avec 50 restaurants, le seed produit donc 850 plats.
 * Prix en FCFA, convertis en centimes XOF par MenuSeeder (ADR-004).
 *
 * Contenu inventé pour la démo : aucun restaurateur, aucun avis et aucune
 * photo réelle. Les noms historiques du seed sont conservés pour que le
 * nouveau seed mette à jour les lignes existantes sans doublon.
 *
 * Format : [nom, prix FCFA, description, ingrédients, allergènes].
 */
return [
    'Béninoise' => [
        'Entrées' => [
            ['Salade d\'avocat', 1500, 'Avocat, tomates, oignons, vinaigrette.', ['avocat', 'tomate', 'oignon'], []],
            ['Klaklo', 1000, 'Beignets de banane plantain, piment doux.', ['banane plantain', 'farine', 'piment'], ['gluten']],
            ['Atassi', 800, 'Beignets de haricot, sauce tomate pimentée.', ['haricot', 'oignon', 'farine'], ['gluten']],
            ['Brochettes de bœuf', 1800, 'Bœuf grillé, oignons et piment.', ['bœuf', 'oignon', 'piment'], []],
        ],
        'Plats' => [
            ['Pâte + sauce arachide', 2000, 'Pâte de maïs, sauce arachide, viande.', ['maïs', 'arachide', 'bœuf'], ['arachide']],
            ['Amiwo au poulet', 2500, 'Pâte de maïs rouge, poulet fermier, sauce tomate.', ['maïs', 'poulet', 'tomate'], []],
            ['Poisson braisé + attiéké', 3500, 'Capitaine braisé, attiéké, oignons, piment.', ['poisson', 'attiéké', 'oignon'], ['poisson']],
            ['Garba revisité', 1800, 'Attiéké, thon, œuf, mayonnaise maison.', ['attiéké', 'thon', 'œuf'], ['poisson', 'œuf']],
            ['Igname pilée sauce égusi', 2800, 'Igname pilée, sauce égusi, bœuf mijoté.', ['igname', 'égusi', 'bœuf'], []],
            ['Riz au gras', 2200, 'Riz mijoté à la tomate, poulet et légumes.', ['riz', 'tomate', 'poulet'], []],
            ['Wagasi frit', 2000, 'Fromage peulh grillé, tomate et piment.', ['fromage peulh', 'tomate', 'piment'], ['lactose']],
            ['Poulet braisé + frites', 3200, 'Poulet braisé, frites maison, sauce oignon.', ['poulet', 'pomme de terre', 'oignon'], []],
        ],
        'Desserts' => [
            ['Ananas rôti au miel', 1200, 'Ananas Victoria rôti, miel, cannelle.', ['ananas', 'miel', 'cannelle'], []],
            ['Jus de gingembre frais', 800, 'Gingembre, ananas, menthe.', ['gingembre', 'ananas', 'menthe'], []],
            ['Beignets de banane', 1000, 'Banane mûre, farine, sucre roux.', ['banane', 'farine', 'sucre'], ['gluten']],
        ],
        'Boissons' => [
            ['Bissap maison', 700, 'Fleurs d\'hibiscus, menthe et sucre.', ['hibiscus', 'menthe'], []],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],

    'Italienne' => [
        'Entrées' => [
            ['Bruschetta al pomodoro', 2000, 'Pain grillé, tomates, basilic, ail.', ['pain', 'tomate', 'basilic'], ['gluten']],
            ['Salade caprese', 2800, 'Mozzarella, tomates, basilic, huile d\'olive.', ['mozzarella', 'tomate'], ['lactose']],
            ['Arancini', 2500, 'Boulettes de risotto panées, cœur de fromage.', ['riz', 'fromage', 'panure'], ['gluten', 'lactose']],
            ['Focaccia', 1800, 'Pain plat à l\'huile d\'olive et au romarin.', ['farine', 'huile d\'olive', 'romarin'], ['gluten']],
        ],
        'Plats' => [
            ['Pizza margherita', 3500, 'Sauce tomate, mozzarella, basilic.', ['farine', 'tomate', 'mozzarella'], ['gluten', 'lactose']],
            ['Spaghetti bolognaise', 4000, 'Sauce bœuf mijotée, parmesan.', ['pâtes', 'bœuf', 'parmesan'], ['gluten', 'lactose']],
            ['Lasagnes maison', 4500, 'Bolognaise, béchamel gratinée.', ['pâtes', 'bœuf', 'béchamel'], ['gluten', 'lactose']],
            ['Risotto aux champignons', 4200, 'Riz arborio crémeux, champignons, parmesan.', ['riz', 'champignons', 'parmesan'], ['lactose']],
            ['Penne arrabbiata', 3200, 'Pâtes, tomate, ail et piment.', ['pâtes', 'tomate', 'piment'], ['gluten']],
            ['Gnocchi gorgonzola', 3800, 'Gnocchi de pomme de terre, crème de gorgonzola.', ['pomme de terre', 'farine', 'gorgonzola'], ['gluten', 'lactose']],
            ['Saltimbocca', 5200, 'Veau, jambon cru et sauge, sauce vin blanc.', ['veau', 'jambon', 'sauge'], []],
            ['Pizza quattro formaggi', 4500, 'Quatre fromages, pâte fine au feu de bois.', ['farine', 'fromage', 'tomate'], ['gluten', 'lactose']],
        ],
        'Desserts' => [
            ['Tiramisu', 2000, 'Mascarpone, café, cacao.', ['mascarpone', 'café', 'cacao'], ['lactose', 'œuf']],
            ['Panna cotta', 1800, 'Crème vanillée, coulis de fruits.', ['crème', 'vanille'], ['lactose']],
            ['Gelato pistache', 1500, 'Glace artisanale à la pistache.', ['lait', 'pistache'], ['lactose', 'fruits à coque']],
        ],
        'Boissons' => [
            ['Limonade maison', 900, 'Citron pressé, sucre et eau gazeuse.', ['citron', 'sucre'], []],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],

    'Japonaise' => [
        'Entrées' => [
            ['Soupe miso', 1500, 'Bouillon miso, tofu, algues wakame.', ['miso', 'tofu', 'algue'], ['soja']],
            ['Gyoza (5 pièces)', 2500, 'Raviolis grillés porc-légumes.', ['porc', 'chou', 'gingembre'], ['gluten', 'soja']],
            ['Edamame', 1200, 'Fèves de soja vapeur, sel marin.', ['soja', 'sel'], ['soja']],
            ['Takoyaki', 2200, 'Boules de poulpe, sauce et flocons de bonite.', ['poulpe', 'farine', 'sauce'], ['gluten', 'mollusque']],
        ],
        'Plats' => [
            ['California rolls (8)', 4500, 'Saumon, avocat, concombre, riz vinaigré.', ['saumon', 'avocat', 'riz'], ['poisson']],
            ['Chirashi saumon', 6000, 'Assortiment de saumon sur riz.', ['saumon', 'riz'], ['poisson']],
            ['Ramen tonkotsu', 5000, 'Bouillon porc 12h, nouilles, œuf mariné.', ['porc', 'nouilles', 'œuf'], ['gluten', 'œuf', 'soja']],
            ['Donburi poulet', 4200, 'Poulet laqué, riz, œuf et oignons.', ['poulet', 'riz', 'œuf'], ['œuf', 'soja']],
            ['Uramaki avocat', 3800, 'Riz vinaigré, avocat, sésame.', ['riz', 'avocat', 'sésame'], ['sésame']],
            ['Yakisoba', 3500, 'Nouilles sautées, légumes et porc.', ['nouilles', 'légumes', 'porc'], ['gluten', 'soja']],
            ['Sashimi thon', 5500, 'Thon rouge en fines tranches, wasabi.', ['thon', 'wasabi'], ['poisson']],
            ['Katsu curry', 4500, 'Porc pané, riz et sauce curry douce.', ['porc', 'panure', 'riz'], ['gluten']],
        ],
        'Desserts' => [
            ['Mochi glacé', 1800, 'Riz gluant, glace vanille.', ['riz', 'glace'], ['lactose']],
            ['Dorayaki', 1500, 'Pancakes fourrés pâte de haricot rouge.', ['farine', 'haricot rouge'], ['gluten', 'œuf']],
            ['Cheesecake matcha', 2000, 'Gâteau frais au thé vert matcha.', ['fromage', 'thé matcha', 'œuf'], ['lactose', 'œuf']],
        ],
        'Boissons' => [
            ['Thé vert', 700, 'Thé sencha infusé, sans sucre.', ['thé'], []],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],

    'Fast-food' => [
        'Entrées' => [
            ['Frites maison', 1200, 'Pommes de terre fraîches, sel aux herbes.', ['pomme de terre'], []],
            ['Nuggets x6', 1500, 'Poulet pané, sauce au choix.', ['poulet', 'panure'], ['gluten']],
            ['Onion rings', 1400, 'Rondelles d\'oignon panées et croustillantes.', ['oignon', 'panure'], ['gluten']],
            ['Mozza sticks', 1600, 'Bâtonnets de mozzarella panés.', ['mozzarella', 'panure'], ['gluten', 'lactose']],
        ],
        'Plats' => [
            ['Burger classic', 2500, 'Steak, cheddar, salade, tomate, frites.', ['bœuf', 'cheddar', 'pain'], ['gluten', 'lactose']],
            ['Cheeseburger double', 3500, 'Double steak, double cheddar, oignons crispy.', ['bœuf', 'cheddar'], ['gluten', 'lactose']],
            ['Tacos poulet', 3000, 'Galette, poulet mariné, sauce fromagère, frites.', ['poulet', 'galette'], ['gluten', 'lactose']],
            ['Chicken wrap', 2800, 'Tortilla, poulet grillé, crudités, sauce blanche.', ['poulet', 'tortilla', 'légumes'], ['gluten', 'lactose']],
            ['Fish burger', 2900, 'Poisson pané, pain moelleux, sauce tartare.', ['poisson', 'pain', 'sauce'], ['gluten', 'poisson']],
            ['Hot-dog', 2200, 'Saucisse, pain moelleux, moutarde et ketchup.', ['saucisse', 'pain', 'moutarde'], ['gluten']],
            ['Menu enfant', 2000, 'Petit burger, frites et jus de fruit.', ['bœuf', 'pomme de terre', 'jus'], ['gluten']],
            ['Salade César', 2600, 'Poulet grillé, salade, parmesan, croûtons.', ['poulet', 'salade', 'parmesan'], ['gluten', 'lactose', 'œuf']],
        ],
        'Desserts' => [
            ['Milkshake vanille', 1500, 'Lait fermier, glace vanille.', ['lait', 'glace'], ['lactose']],
            ['Cookie géant', 1000, 'Pépites de chocolat, cœur fondant.', ['farine', 'chocolat'], ['gluten', 'lactose']],
            ['Sundae chocolat', 1200, 'Glace vanille, sauce chocolat.', ['glace', 'chocolat'], ['lactose']],
        ],
        'Boissons' => [
            ['Soda', 700, 'Boisson gazeuse fraîche au choix.', ['eau gazeuse'], []],
            ['Jus d\'orange', 900, 'Orange pressée du jour.', ['orange'], []],
        ],
    ],

    'Française' => [
        'Entrées' => [
            ['Soupe à l\'oignon', 2200, 'Oignons confits, croûte gratinée.', ['oignon', 'fromage', 'pain'], ['gluten', 'lactose']],
            ['Salade niçoise', 3000, 'Thon, œuf, olives, anchois.', ['thon', 'œuf', 'olives'], ['poisson', 'œuf']],
            ['Œufs mimosa', 1800, 'Œufs durs, mayonnaise et ciboulette.', ['œuf', 'mayonnaise'], ['œuf']],
            ['Terrine de campagne', 2400, 'Terrine de porc, cornichons et pain grillé.', ['porc', 'cornichon', 'pain'], ['gluten']],
        ],
        'Plats' => [
            ['Steak-frites', 5500, 'Faux-filet, frites maison, sauce poivre.', ['bœuf', 'pomme de terre'], []],
            ['Poulet rôti + gratin', 5000, 'Poulet fermier, gratin dauphinois.', ['poulet', 'pomme de terre', 'crème'], ['lactose']],
            ['Canard à l\'orange', 7000, 'Magret, sauce orange, riz pilaf.', ['canard', 'orange', 'riz'], []],
            ['Bœuf bourguignon', 6200, 'Bœuf mijoté au vin rouge, carottes et pommes vapeur.', ['bœuf', 'vin rouge', 'carotte'], []],
            ['Quiche lorraine', 3500, 'Pâte brisée, œufs, crème et lardons.', ['farine', 'œuf', 'lardon'], ['gluten', 'œuf', 'lactose']],
            ['Saumon grillé', 5800, 'Pavé de saumon, beurre citronné, légumes.', ['saumon', 'beurre', 'citron'], ['poisson', 'lactose']],
            ['Ratatouille', 3200, 'Courgette, aubergine, tomate et herbes.', ['courgette', 'aubergine', 'tomate'], []],
            ['Croque-monsieur', 3000, 'Pain de mie, jambon, fromage fondu.', ['pain', 'jambon', 'fromage'], ['gluten', 'lactose']],
        ],
        'Desserts' => [
            ['Crème brûlée', 2200, 'Vanille Bourbon, sucre caramélisé.', ['crème', 'vanille'], ['lactose', 'œuf']],
            ['Fondant au chocolat', 2500, 'Cœur coulant, glace vanille.', ['chocolat', 'beurre'], ['gluten', 'lactose', 'œuf']],
            ['Tarte tatin', 2000, 'Pommes caramélisées, pâte feuilletée.', ['pomme', 'beurre', 'farine'], ['gluten', 'lactose']],
        ],
        'Boissons' => [
            ['Citronnade', 900, 'Citron, eau et sucre, servie fraîche.', ['citron', 'sucre'], []],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],

    'Sénégalaise' => [
        'Entrées' => [
            ['Pastels (4 pièces)', 1200, 'Beignets farcis au poisson, sauce.', ['poisson', 'farine'], ['gluten', 'poisson']],
            ['Salade de fruits de mer', 2500, 'Crevettes, calamars, vinaigrette citron.', ['crevettes', 'calamars'], ['crustacé']],
            ['Fataya', 1000, 'Chausson frit à la viande épicée.', ['farine', 'viande', 'épices'], ['gluten']],
            ['Accara', 900, 'Beignets de haricot, sauce pimentée.', ['haricot', 'oignon', 'piment'], []],
        ],
        'Plats' => [
            ['Thiéboudienne', 3000, 'Riz au poisson, légumes, tamarin.', ['poisson', 'riz', 'légumes'], ['poisson']],
            ['Yassa poulet', 2800, 'Poulet mariné citron-oignons, riz.', ['poulet', 'citron', 'riz'], []],
            ['Mafé bœuf', 3200, 'Sauce arachide, bœuf fondant, riz.', ['bœuf', 'arachide', 'riz'], ['arachide']],
            ['Thiof grillé', 4500, 'Mérou grillé, citron et légumes.', ['poisson', 'citron', 'légumes'], ['poisson']],
            ['Domoda', 3000, 'Poulet mijoté à la pâte d\'arachide, riz.', ['poulet', 'arachide', 'riz'], ['arachide']],
            ['Mbahal', 2600, 'Riz au poisson fumé et légumes.', ['riz', 'poisson', 'légumes'], ['poisson']],
            ['Clande', 3300, 'Mouton mijoté, riz et légumes.', ['mouton', 'riz', 'légumes'], []],
            ['Boulettes de viande', 3100, 'Boulettes de bœuf, riz et sauce tomate.', ['bœuf', 'riz', 'tomate'], []],
        ],
        'Desserts' => [
            ['Thiakry', 1000, 'Couscous de mil, lait caillé, vanille.', ['mil', 'lait'], ['lactose', 'gluten']],
            ['Jus de bissap', 800, 'Fleurs d\'hibiscus, menthe.', ['bissap', 'menthe'], []],
            ['Gâteau de mil', 1200, 'Gâteau moelleux au mil et au lait.', ['mil', 'lait'], ['lactose']],
        ],
        'Boissons' => [
            ['Jus de bouye', 800, 'Jus de baobab, légèrement sucré.', ['baobab'], []],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],

    'Chinoise' => [
        'Entrées' => [
            ['Nems (4 pièces)', 1500, 'Porc, champignons noirs, sauce nuoc-mâm.', ['porc', 'champignons'], ['gluten']],
            ['Soupe wonton', 1800, 'Raviolis crevettes, bouillon clair.', ['crevettes', 'bouillon'], ['crustacé', 'gluten']],
            ['Raviolis vapeur', 2000, 'Raviolis porc-chou à la vapeur.', ['porc', 'chou', 'farine'], ['gluten']],
            ['Salade de chou', 1200, 'Chou blanc, carotte, vinaigrette au sésame.', ['chou', 'carotte', 'sésame'], ['sésame']],
        ],
        'Plats' => [
            ['Riz cantonais', 2500, 'Riz sauté, œuf, petits pois, jambon.', ['riz', 'œuf', 'jambon'], ['œuf']],
            ['Nouilles sautées au poulet', 3000, 'Nouilles de blé, légumes croquants.', ['nouilles', 'poulet'], ['gluten', 'soja']],
            ['Canard laqué', 5500, 'Canard laqué, crêpes, sauce hoisin.', ['canard', 'crêpes'], ['gluten']],
            ['Porc au caramel', 3800, 'Porc fondant, caramel et sauce soja.', ['porc', 'sucre', 'soja'], ['soja']],
            ['Bœuf aux oignons', 4000, 'Bœuf sauté, oignons et sauce soja.', ['bœuf', 'oignon', 'soja'], ['soja']],
            ['Poulet General Tso', 3600, 'Poulet croustillant, piment et soja.', ['poulet', 'piment', 'soja'], ['soja', 'gluten']],
            ['Crevettes sautées', 4500, 'Crevettes sautées à l\'ail et au gingembre.', ['crevettes', 'ail', 'gingembre'], ['crustacé']],
            ['Chop suey', 3200, 'Légumes variés sautés, nouilles fines.', ['légumes', 'nouilles'], ['gluten']],
        ],
        'Desserts' => [
            ['Beignets de banane', 1200, 'Banane, miel, sésame.', ['banane', 'miel', 'sésame'], ['sésame']],
            ['Thé glacé maison', 800, 'Thé vert, citron, menthe.', ['thé', 'citron'], []],
            ['Perles de coco', 1300, 'Boules de riz gluant à la noix de coco.', ['riz', 'coco'], []],
        ],
        'Boissons' => [
            ['Thé jasmin', 700, 'Thé au jasmin infusé.', ['thé'], []],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],

    'Ivoirienne' => [
        'Entrées' => [
            ['Alloco', 1000, 'Banane plantain frite, sauce oignon-piment.', ['plantain', 'oignon'], []],
            ['Salade d\'avocat', 1500, 'Avocat, tomates, citron vert.', ['avocat', 'tomate'], []],
            ['Beignets de crevettes', 1600, 'Crevettes, farine et piment doux.', ['crevettes', 'farine'], ['crustacé', 'gluten']],
            ['Brochettes de gésier', 1800, 'Gésier grillé, oignon et piment.', ['gésier', 'oignon'], []],
        ],
        'Plats' => [
            ['Attiéké poisson', 2500, 'Attiéké, poisson braisé, crudités.', ['attiéké', 'poisson'], ['poisson']],
            ['Kedjenou poulet', 3000, 'Poulet mijoté canari, foutou.', ['poulet', 'foutou'], []],
            ['Foutou sauce graine', 2800, 'Foutou igname, sauce graine de palme.', ['igname', 'graine de palme'], []],
            ['Poisson braisé', 3200, 'Poisson entier braisé, tomate et piment.', ['poisson', 'tomate', 'piment'], ['poisson']],
            ['Riz sauce arachide', 2400, 'Riz, sauce arachide et bœuf.', ['riz', 'arachide', 'bœuf'], ['arachide']],
            ['Sauce claire', 2600, 'Poisson mijoté, légumes et riz.', ['poisson', 'légumes', 'riz'], ['poisson']],
            ['Poulet braisé', 3000, 'Poulet mariné braisé, oignons.', ['poulet', 'oignon'], []],
            ['Igname frite + sauce', 2200, 'Igname frite, sauce tomate épicée.', ['igname', 'tomate'], []],
        ],
        'Desserts' => [
            ['Ananas rôti', 1200, 'Ananas, sucre roux, rhum (flambé).', ['ananas', 'sucre'], []],
            ['Jus de passion', 1000, 'Fruits de la passion pressés.', ['passion'], []],
            ['Beignets sucrés', 900, 'Beignets moelleux saupoudrés de sucre.', ['farine', 'sucre'], ['gluten']],
        ],
        'Boissons' => [
            ['Bissap', 700, 'Hibiscus, menthe et sucre.', ['hibiscus', 'menthe'], []],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],

    'Mexicaine' => [
        'Entrées' => [
            ['Nachos + guacamole', 2200, 'Chips de maïs, guacamole frais.', ['maïs', 'avocat'], []],
            ['Quesadilla', 2500, 'Tortilla grillée, fromage, poulet.', ['tortilla', 'fromage', 'poulet'], ['gluten', 'lactose']],
            ['Taquitos poulet', 2300, 'Rouleaux de tortilla au poulet, salsa.', ['tortilla', 'poulet'], ['gluten']],
            ['Elotes', 1800, 'Maïs grillé, fromage, piment et citron.', ['maïs', 'fromage', 'piment'], ['lactose']],
        ],
        'Plats' => [
            ['Tacos al pastor', 3000, 'Porc mariné, ananas, coriandre.', ['porc', 'ananas'], ['gluten']],
            ['Burrito bœuf', 3500, 'Haricots rouges, riz, cheddar.', ['bœuf', 'haricots', 'riz'], ['gluten', 'lactose']],
            ['Enchiladas', 3200, 'Sauce tomate épicée, gratinées.', ['tortilla', 'tomate', 'fromage'], ['gluten', 'lactose']],
            ['Chili con carne', 3300, 'Bœuf, haricots rouges, tomate et piment.', ['bœuf', 'haricots', 'tomate'], []],
            ['Fajitas poulet', 3400, 'Poulet, poivrons, tortillas à partager.', ['poulet', 'poivron', 'tortilla'], ['gluten']],
            ['Chilaquiles', 2900, 'Tortillas, sauce tomate, fromage et œuf.', ['tortilla', 'tomate', 'fromage'], ['gluten', 'lactose', 'œuf']],
            ['Tostadas', 2700, 'Tortilla croustillante, haricots, avocat.', ['tortilla', 'haricots', 'avocat'], ['gluten']],
            ['Pollo mole', 3600, 'Poulet, sauce mole au chocolat et piment.', ['poulet', 'chocolat', 'piment'], []],
        ],
        'Desserts' => [
            ['Churros', 1200, 'Sucre-cannelle, chocolat chaud.', ['farine', 'chocolat'], ['gluten']],
            ['Flan mexicain', 1300, 'Lait concentré, caramel.', ['lait', 'caramel'], ['lactose', 'œuf']],
            ['Paletas fruits', 1100, 'Glace à l\'eau aux fruits frais.', ['fruits', 'eau'], []],
        ],
        'Boissons' => [
            ['Horchata', 900, 'Riz, cannelle et lait, servis glacés.', ['riz', 'cannelle', 'lait'], ['lactose']],
            ['Eau minérale', 500, 'Bouteille d\'eau minérale fraîche.', ['eau'], []],
        ],
    ],
];

<?php

declare(strict_types=1);

/**
 * Plafonds du menu d'un restaurant (ticket #62).
 *
 * Le menu complet est chargé et sérialisé en une réponse : sans plafond, un
 * compte authentifié pourrait faire croître la charge des workers partagés.
 *
 * Suivi #69 : ces plafonds bornent le nombre de lignes, pas la taille totale
 * du menu public (descriptions et listes). Un budget de réponse reste à définir.
 */
return [
    'max_categories' => (int) env('MENU_MAX_CATEGORIES', 50),
    'max_dishes' => (int) env('MENU_MAX_DISHES', 500),
];

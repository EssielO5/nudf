<?php

declare(strict_types=1);

/**
 * Configuration commerciale des plans (ADR-020, ADR-033).
 *
 * Seul le plan gratuit du pilote est décrit ici. Les offres payantes seront
 * saisies en base quand le propriétaire aura décidé leurs noms et leurs prix :
 * aucun prix inventé ne doit entrer dans le code.
 */
return [
    'free' => [
        'code' => 'free',
        'name' => 'Gratuit',
        // Montant en centimes XOF (ADR-004).
        'price' => 0,
        'currency' => 'XOF',
        'period' => 'none',
        'limits' => [],
        'is_active' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Offres payantes de DÉMONSTRATION : PRIX PROVISOIRES (ticket #70)
    |--------------------------------------------------------------------------
    |
    | Non décidés par le propriétaire : ils ne servent qu'à tester le parcours
    | de souscription en mode démo (ADR-035). Chargés par `PaidPlanSeeder`
    | (local et testing uniquement). Montants en centimes XOF (ADR-004).
    |
    */
    'demo_paid' => [
        ['code' => 'essentiel', 'name' => 'Essentiel', 'price' => 500000, 'currency' => 'XOF', 'period' => 'month'],
        ['code' => 'pro', 'name' => 'Pro', 'price' => 1500000, 'currency' => 'XOF', 'period' => 'month'],
        ['code' => 'premium', 'name' => 'Premium', 'price' => 3000000, 'currency' => 'XOF', 'period' => 'month'],
    ],
];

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
];

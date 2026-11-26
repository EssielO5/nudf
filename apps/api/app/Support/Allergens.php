<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Codes d'allergènes acceptés par le menu (ADR-004 §4).
 *
 * La liste reprend les codes déjà présents dans le jeu de démonstration. Un
 * libellé libre n'est pas accepté : le menu public et les futurs filtres
 * doivent comparer des valeurs stables.
 */
final class Allergens
{
    /**
     * @var list<string>
     */
    public const CODES = [
        'arachide',
        'crustacé',
        'fruits à coque',
        'gluten',
        'lactose',
        'mollusque',
        'poisson',
        'sésame',
        'soja',
        'œuf',
    ];

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return self::CODES;
    }
}

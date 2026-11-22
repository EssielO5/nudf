<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Mise en page d'une fiche restaurant dans la liste publique (#50).
 *
 * Liste fermée : toute valeur hors de ces trois cas est refusée par la base.
 */
enum RestaurantCardVariant: string
{
    case Standard = 'standard';
    case Featured = 'featured';
    case Compact = 'compact';
}

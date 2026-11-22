<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Mise en page du menu public d'une fiche restaurant (#50).
 *
 * Liste fermée : toute valeur hors de ces trois cas est refusée par la base.
 */
enum RestaurantMenuVariant: string
{
    case Sections = 'sections';
    case Columns = 'columns';
    case Accordion = 'accordion';
}

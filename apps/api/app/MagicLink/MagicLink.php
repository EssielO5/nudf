<?php

namespace App\MagicLink;

use App\Models\Restaurant;
use Carbon\CarbonInterface;

/**
 * Lien magique restaurateur : un restaurant et une échéance, jamais nulle.
 *
 * L'objet rend l'expiration obligatoire à la construction : les URLs de
 * lecture, de vérification et de toggle héritent toutes de la même date
 * (ADR-010, ticket #33).
 */
final readonly class MagicLink
{
    public function __construct(
        public Restaurant $restaurant,
        public CarbonInterface $expiresAt,
    ) {}
}

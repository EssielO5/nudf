<?php

declare(strict_types=1);

namespace App\RateLimiting;

/**
 * Middleware qui applique un limiteur nommé sans passer par `throttle:`.
 *
 * Certaines routes doivent limiter après une validation (signature du lien
 * magique, session Sanctum) ou ne sont pas des routes API classiques. Ce
 * contrat permet au garde-fou des routes et au compteur de 429 de retrouver
 * le nom du limiteur sans dupliquer une liste de classes.
 */
interface DeclaresLimiter
{
    public static function limiterName(): string;
}

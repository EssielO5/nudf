<?php

declare(strict_types=1);

namespace App\RateLimiting;

use Illuminate\Routing\Route;

/**
 * Lecture du limiteur déclaré par une route (#54).
 *
 * Le nom est porté par le middleware `throttle:<limiteur>`. Ce helper évite de
 * dupliquer le préfixe et son découpage entre le compteur de 429 et le test
 * qui vérifie que chaque route API est protégée.
 */
final class ThrottleMiddleware
{
    public const PREFIX = 'throttle:';

    public static function limiterName(?Route $route): string
    {
        foreach ($route?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, self::PREFIX)) {
                return substr($middleware, strlen(self::PREFIX));
            }
        }

        return 'unknown';
    }

    public static function isDeclared(?Route $route): bool
    {
        return self::limiterName($route) !== 'unknown';
    }
}

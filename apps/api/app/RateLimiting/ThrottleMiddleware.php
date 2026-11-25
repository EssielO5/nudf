<?php

declare(strict_types=1);

namespace App\RateLimiting;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Lecture du limiteur déclaré par une route (#54).
 *
 * Le nom est porté soit par le middleware `throttle:<limiteur>`, soit par un
 * middleware qui implémente `DeclaresLimiter` quand la limite doit s'exécuter
 * après une validation. Le compteur de 429 lit en priorité l'attribut posé
 * par ce middleware, puis le nom déclaré par la route.
 */
final class ThrottleMiddleware
{
    public const PREFIX = 'throttle:';

    /** Attribut de requête posé par un middleware à limiteur nommé. */
    public const ATTRIBUTE = 'nudf.throttle_limiter';

    public static function limiterName(?Route $route, ?Request $request = null): string
    {
        if ($request !== null) {
            $attribute = $request->attributes->get(self::ATTRIBUTE);

            if (is_string($attribute) && $attribute !== '') {
                return $attribute;
            }
        }

        return self::declaredLimiterName($route) ?? 'unknown';
    }

    public static function declaredLimiterName(?Route $route): ?string
    {
        foreach ($route?->gatherMiddleware() ?? [] as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if (str_starts_with($middleware, self::PREFIX)) {
                return substr($middleware, strlen(self::PREFIX));
            }

            if (is_a($middleware, DeclaresLimiter::class, true)) {
                return $middleware::limiterName();
            }
        }

        return null;
    }

    public static function isDeclared(?Route $route): bool
    {
        return self::declaredLimiterName($route) !== null;
    }
}

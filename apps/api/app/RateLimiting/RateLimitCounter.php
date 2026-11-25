<?php

declare(strict_types=1);

namespace App\RateLimiting;

use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Compteur des réponses 429 (#54).
 *
 * Le compteur ne porte ni adresse IP ni identité : seulement le nom du
 * limiteur et l'heure. Il est incrémenté depuis le handler d'exceptions, hors
 * du pipeline de middlewares, et reste lisible sans outil externe :
 *
 *   Cache::get(RateLimitCounter::keyFor('public-reads', now()))
 *
 * Rétention de 48 heures, purge implicite par expiration du cache.
 */
final class RateLimitCounter
{
    public const PREFIX = 'metrics:rate-limit:429';

    private const RETENTION_HOURS = 48;

    public static function record(Request $request): void
    {
        $key = self::keyFor(self::limiterName($request), now());

        try {
            Cache::add($key, 0, now()->addHours(self::RETENTION_HOURS));
            Cache::increment($key);
        } catch (Throwable) {
            // L'observabilité ne doit jamais empêcher la réponse 429 de sortir.
        }
    }

    public static function count(string $limiter, ?DateTimeInterface $at = null): int
    {
        return (int) Cache::get(self::keyFor($limiter, $at ?? now()), 0);
    }

    public static function keyFor(string $limiter, DateTimeInterface $at): string
    {
        return self::PREFIX.':'.$limiter.':'.$at->format('YmdH');
    }

    private static function limiterName(Request $request): string
    {
        return ThrottleMiddleware::limiterName($request->route(), $request);
    }
}

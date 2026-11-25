<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\RateLimiting\DeclaresLimiter;
use App\RateLimiting\ThrottleMiddleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limite les écritures signées du lien magique après validation (#54).
 *
 * Le middleware est placé après `signed` et `RequireMagicLinkExpiration` :
 * une rafale de signatures invalides ne consomme pas le quota du
 * restaurateur. Le limiteur est nommé par restaurant signé, pas par IP, pour
 * qu'un réseau partagé ne mélange pas plusieurs établissements.
 */
final class ThrottleMagicLinkWrites implements DeclaresLimiter
{
    public const LIMITER = 'magic-link-writes';

    public function __construct(private readonly ThrottleRequests $throttle) {}

    public static function limiterName(): string
    {
        return self::LIMITER;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(ThrottleMiddleware::ATTRIBUTE, self::LIMITER);

        return $this->throttle->handle($request, $next, self::LIMITER);
    }
}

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
 * Limite la route Sanctum `/sanctum/csrf-cookie` avant l'ouverture de session
 * (revue sécurité #54).
 *
 * La route du paquet crée un cookie et une session, mais ne porte que le
 * groupe `web` : sans ce middleware, un visiteur non authentifié peut créer
 * des sessions en série. Le limiteur `sanctum-csrf` (10 req/min par IP) est
 * distinct de `auth` : un site tiers ne peut pas verrouiller la connexion
 * d'une IP en épuisant les GET CSRF. Le middleware global s'exécute avant
 * `StartSession`, donc un 429 ne crée aucune session.
 *
 * Le SPA n'utilise pas encore cette route (aucun appel dans `apps/web`). Elle
 * reste disponible pour le lot des comptes, avec ce plafond.
 */
final class ThrottleSanctumCsrf implements DeclaresLimiter
{
    public const LIMITER = 'sanctum-csrf';

    public function __construct(private readonly ThrottleRequests $throttle) {}

    public static function limiterName(): string
    {
        return self::LIMITER;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('sanctum/csrf-cookie')) {
            return $next($request);
        }

        $request->attributes->set(ThrottleMiddleware::ATTRIBUTE, self::LIMITER);

        return $this->throttle->handle($request, $next, self::LIMITER);
    }
}

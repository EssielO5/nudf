<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
 * des sessions en série. Le limiteur `auth` (10 req/min par IP) réutilise le
 * quota de l'authentification ; le middleware global s'exécute avant
 * `StartSession`, donc un 429 ne crée aucune session.
 *
 * Le SPA n'utilise pas encore cette route (aucun appel dans `apps/web`). Elle
 * reste disponible pour le lot des comptes, avec ce plafond.
 */
final class ThrottleSanctumCsrf
{
    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('sanctum/csrf-cookie')) {
            return $next($request);
        }

        return $this->throttle->handle($request, $next, 'auth');
    }
}

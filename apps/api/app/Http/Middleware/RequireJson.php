<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Exige un corps JSON sur les écritures publiques (#54, revue sécurité).
 *
 * Le clic public est exempté de CSRF et le contrat du web est déjà JSON. Un
 * formulaire cross-site simple (`application/x-www-form-urlencoded`) ne peut
 * pas produire ce Content-Type sans preflight CORS : le refuser ferme le
 * gonflement de compteur et le détournement de quota par un site tiers.
 */
final class RequireJson
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isJson()) {
            throw new HttpException(415, 'Content-Type application/json requis.');
        }

        return $next($request);
    }
}

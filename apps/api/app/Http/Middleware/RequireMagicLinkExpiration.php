<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse un lien magique sans échéance (ADR-010).
 *
 * Le middleware `signed` de Laravel considère une URL sans `expires` comme
 * valide pour toujours. ADR-010 fixe une durée de 30 jours : un lien sans
 * expiration est donc traité comme une signature invalide.
 */
class RequireMagicLinkExpiration
{
    public function handle(Request $request, Closure $next): Response
    {
        $expires = $request->query('expires');

        if (! is_string($expires) || ! ctype_digit($expires)) {
            // Le rendu JSON du handler transforme cette exception en
            // AUTH_MAGIC_LINK_INVALID avec le message du catalogue.
            throw new InvalidSignatureException;
        }

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limiteur métier des routes à URL signée (#89, ADR-032).
 *
 * Laravel trie les middlewares par classe : tout `throttle:` passe avant
 * `signed`, quel que soit l'ordre déclaré, et une signature invalide
 * consommerait alors le budget métier (10 démarrages par minute et par IP,
 * partagée par tout un réseau mobile). Ce middleware n'hérite pas de
 * `ThrottleRequests` (sinon le tri le range avec lui) : il le délègue, et
 * reste donc après `signed`. `throttle:payment-link-probe` borne, lui, les
 * URLs invalides avant la vérification.
 */
final class ThrottleAfterSignature
{
    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next, string $limiter): Response
    {
        return $this->throttle->handle($request, $next, $limiter);
    }
}

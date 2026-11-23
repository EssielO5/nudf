<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité des réponses HTTP (#53, ADR-007a §4).
 *
 * L'API est une surface JSON : la CSP interdit tout chargement de ressource et
 * tout cadrage, les permissions navigateur sont toutes refusées et le referrer
 * n'est jamais transmis. HSTS dépend de la requête (`isSecure()`), pas de
 * l'environnement : une requête HTTP locale n'en reçoit pas, et un proxy TLS
 * déclaré dans `TRUSTED_PROXIES` suffit en production.
 *
 * Les réponses d'erreur sont rendues hors du pipeline de middlewares par le
 * handler d'exceptions : `bootstrap/app.php` réapplique `apply()` via
 * `$exceptions->respond()` pour couvrir aussi les 404, 422 et 429.
 */
final class SecurityHeaders
{
    public const HSTS = 'max-age=31536000; includeSubDomains; preload';

    /**
     * Toutes les fonctionnalités navigateur sont inutiles sur une réponse
     * JSON. `publickey-credentials-get` sera rouvert par un ADR si les
     * passkeys entrent au périmètre.
     */
    public const PERMISSIONS_POLICY = 'accelerometer=(), autoplay=(), camera=(), '
        .'clipboard-read=(), clipboard-write=(), display-capture=(), '
        .'encrypted-media=(), fullscreen=(), geolocation=(), gyroscope=(), '
        .'magnetometer=(), microphone=(), midi=(), payment=(), '
        .'picture-in-picture=(), publickey-credentials-get=(), serial=(), '
        .'usb=(), xr-spatial-tracking=()';

    public const CSP = "default-src 'none'; frame-ancestors 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        return self::apply($next($request), $request);
    }

    public static function apply(Response $response, Request $request): Response
    {
        $headers = $response->headers;

        $headers->set('Content-Security-Policy', self::CSP);
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->set('Permissions-Policy', self::PERMISSIONS_POLICY);

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', self::HSTS);
        }

        return $response;
    }
}

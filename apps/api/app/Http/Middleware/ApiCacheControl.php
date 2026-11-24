<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cache HTTP des réponses API (#54).
 *
 * Seules les lectures publiques sans donnée personnelle ni effet de bord sont
 * stockables : la liste et le menu. La fiche met à jour `views_count`, le lien
 * magique est un secret porteur et les statistiques sont privées : tout le
 * reste sort en `no-store, private`, y compris les erreurs.
 *
 * Une réponse qui porte un utilisateur authentifié, un en-tête
 * `Authorization`, un cookie de requête ou de réponse, une géolocalisation
 * (`lat`, `lng`, `radius`, jamais persistée par ADR-002) ou le filtre de
 * fraîcheur `fresh=1` n'est jamais publique : coordonnées, session et
 * fraîcheur ne doivent pas entrer dans un cache partagé. Même règle si sa
 * route est dans la liste.
 */
final class ApiCacheControl
{
    /** Forme rendue par Symfony (`ResponseHeaderBag` trie les directives). */
    public const PUBLIC_CACHE = 'max-age=60, public';

    public const PRIVATE_CACHE = 'no-store, private';

    /** Routes GET publiques sans donnée personnelle ni compteur. */
    private const PUBLIC_READ_ROUTES = [
        'api.v1.restaurants.index',
        'api.v1.restaurants.menu',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        return self::apply($next($request), $request);
    }

    public static function apply(Response $response, Request $request): Response
    {
        $cacheable = $request->isMethodCacheable()
            && $response->isSuccessful()
            && $request->user() === null
            && ! $request->headers->has('Authorization')
            && $request->cookies->count() === 0
            && ! $response->headers->has('Set-Cookie')
            && ! self::hasSensitiveParameter($request)
            && in_array($request->route()?->getName(), self::PUBLIC_READ_ROUTES, true);

        $response->headers->set(
            'Cache-Control',
            $cacheable ? self::PUBLIC_CACHE : self::PRIVATE_CACHE,
        );

        return $response;
    }

    /**
     * Coordonnées et fraîcheur : paramètres propres à la requête du visiteur,
     * qui ne doivent jamais servir à un autre client depuis un cache partagé.
     */
    private static function hasSensitiveParameter(Request $request): bool
    {
        return $request->query->has('lat')
            || $request->query->has('lng')
            || $request->query->has('radius')
            || $request->boolean('fresh');
    }
}

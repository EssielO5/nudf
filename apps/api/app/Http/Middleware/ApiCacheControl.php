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
 * stockables : la liste, le menu et les photos signées. La fiche met à jour
 * `views_count`, le lien magique est un secret porteur et les statistiques
 * sont privées : tout le reste sort en `no-store, private`, y compris les
 * erreurs.
 *
 * Une réponse qui porte un utilisateur authentifié, un en-tête
 * `Authorization`, un cookie de requête ou de réponse, une géolocalisation
 * (`lat`, `lng`, `radius`, jamais persistée par ADR-002) ou le filtre de
 * fraîcheur `fresh=1` n'est jamais publique : coordonnées, session et
 * fraîcheur ne doivent pas entrer dans un cache partagé. Même règle si sa
 * route est dans la liste. Les réponses publiques reçoivent en plus
 * `Vary: Cookie, Authorization` pour que la décision d'origine ne soit pas
 * contournée par un cache partagé.
 */
final class ApiCacheControl
{
    /** Forme rendue par Symfony (`ResponseHeaderBag` trie les directives). */
    public const PUBLIC_CACHE = 'max-age=60, public';

    public const PRIVATE_CACHE = 'no-store, private';

    /**
     * Une photo signée change de contenu au remplacement, et sa suppression
     * doit devenir opposable aux caches. Un TTL d'une heure avec revalidation
     * garde le bénéfice du cache sans immobiliser une photo supprimée pendant
     * un an.
     */
    public const PUBLIC_MEDIA_CACHE = 'max-age=3600, must-revalidate, public';

    public const MEDIA_ROUTE = 'api.v1.media.show';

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
        // Une photo signée est immuable et identique pour tous : le cache long
        // évite que Next réoptimise la même image à chaque visite. Une erreur
        // (404 de signature) retombe dans la règle privée ci-dessous.
        if (
            $request->isMethodCacheable()
            && $response->isSuccessful()
            && $request->route()?->getName() === self::MEDIA_ROUTE
        ) {
            $response->headers->set('Cache-Control', self::PUBLIC_MEDIA_CACHE);

            return $response;
        }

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

        if ($cacheable) {
            // Sans ces dimensions, un cache partagé resservirait la réponse
            // anonyme à une requête portant cookie ou Authorization sans
            // rappeler l'API : la décision d'origine serait contournée.
            $vary = $response->getVary();

            foreach (['Cookie', 'Authorization'] as $header) {
                if (! in_array($header, $vary, true)) {
                    $vary[] = $header;
                }
            }

            $response->headers->set('Vary', implode(', ', $vary));
        }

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

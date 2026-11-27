<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ApiCacheControl;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Politique de cache HTTP des GET publics (#54).
 *
 * Seules les lectures publiques qui ne portent aucune donnée personnelle et
 * aucun compteur sont stockables : la liste, le menu et les photos signées. La
 * fiche met à jour le compteur de vues, le lien magique est un secret porteur
 * et les statistiques sont privées : tous restent en `no-store, private`.
 */
class ApiCacheControlTest extends TestCase
{
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_public_list_is_publicly_cacheable(): void
    {
        $response = $this->getJson('/api/v1/restaurants?per_page=1');

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PUBLIC_CACHE);

        $vary = (string) $response->headers->get('Vary');

        $this->assertStringContainsString('Cookie', $vary);
        $this->assertStringContainsString('Authorization', $vary);
        $this->assertStringContainsString('Origin', $vary);
    }

    public function test_public_menu_is_publicly_cacheable(): void
    {
        $this->getJson('/api/v1/restaurants/le-palais-beninois/menu')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PUBLIC_CACHE);
    }

    /**
     * La géolocalisation est propre au visiteur et ne doit jamais entrer dans
     * un cache partagé (ADR-002 : jamais persistée).
     */
    public function test_geolocated_list_is_never_publicly_cacheable(): void
    {
        $this->getJson('/api/v1/restaurants?lat=6.3654&lng=2.4357&radius=5000')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
    }

    /**
     * `fresh=1` est la promesse de fraîcheur du produit (#44, ADR-016) : il ne
     * doit pas servir une réponse partagée d'une minute.
     */
    public function test_fresh_list_is_never_publicly_cacheable(): void
    {
        $this->getJson('/api/v1/restaurants?fresh=1')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
    }

    /**
     * La fiche incrémente le compteur de vues : la réponse n'est pas un GET
     * pur, elle ne doit pas être servie depuis un cache public.
     */
    public function test_public_view_is_never_publicly_cacheable(): void
    {
        $this->getJson('/api/v1/restaurants/le-palais-beninois')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
    }

    /**
     * Un média signé change au remplacement, mais une suppression doit devenir
     * opposable aux caches. Le TTL d'une heure avec revalidation garde le
     * bénéfice du cache sans immobiliser une photo supprimée pendant un an.
     */
    public function test_signed_media_response_is_publicly_cacheable_for_an_hour(): void
    {
        $request = Request::create('/api/v1/media/00000000-0000-0000-0000-000000000000/photo.webp', 'GET');
        $request->setRouteResolver(fn (): Route => new Route(
            ['GET'],
            'api/v1/media/{media}/{filename}',
            ['as' => 'api.v1.media.show'],
        ));
        $request->setUserResolver(fn () => null);

        $response = ApiCacheControl::apply(
            new StreamedResponse(
                static function (): void {},
                200,
                ['Content-Type' => 'image/webp'],
            ),
            $request,
        );

        $this->assertSame(
            ApiCacheControl::PUBLIC_MEDIA_CACHE,
            $response->headers->get('Cache-Control'),
        );
    }

    public function test_signed_magic_link_read_is_never_publicly_cacheable(): void
    {
        $url = URL::signedRoute('api.v1.r.show', [
            'restaurant' => 'le-palais-beninois',
        ], now()->addDay());

        $this->getJson($url)
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
    }

    /**
     * Une requête qui porte un cookie de session est traitée comme privée,
     * même si la route publique ne l'utilise pas aujourd'hui.
     */
    public function test_request_with_cookie_is_never_publicly_cacheable(): void
    {
        $this->withCredentials()
            ->withCookie('nudf_session', 'valeur-de-test')
            ->getJson('/api/v1/restaurants?per_page=1')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
    }

    /**
     * Un en-tête `Authorization` signale une réponse potentiellement
     * personnelle : elle reste hors du cache partagé.
     */
    public function test_request_with_authorization_is_never_publicly_cacheable(): void
    {
        $this->withHeader('Authorization', 'Bearer jeton-de-test')
            ->getJson('/api/v1/restaurants?per_page=1')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
    }

    /**
     * Cas défensifs impossibles à produire via une route publique : aucun
     * GET public n'authentifie ni ne pose de cookie aujourd'hui. On teste le
     * middleware directement pour verrouiller le comportement si une route
     * évolue plus tard.
     */
    public function test_authenticated_user_never_gets_a_public_cache(): void
    {
        $request = Request::create('/api/v1/restaurants?per_page=1', 'GET');
        $request->setRouteResolver(fn (): Route => new Route(
            ['GET'],
            'api/v1/restaurants',
            ['as' => 'api.v1.restaurants.index'],
        ));
        $request->setUserResolver(fn (): User => new User);

        $response = ApiCacheControl::apply(new JsonResponse(['data' => []]), $request);

        $this->assertSame(
            ApiCacheControl::PRIVATE_CACHE,
            $response->headers->get('Cache-Control'),
        );
    }

    public function test_response_that_sets_a_cookie_is_never_publicly_cacheable(): void
    {
        $request = Request::create('/api/v1/restaurants?per_page=1', 'GET');
        $request->setRouteResolver(fn (): Route => new Route(
            ['GET'],
            'api/v1/restaurants',
            ['as' => 'api.v1.restaurants.index'],
        ));
        $request->setUserResolver(fn () => null);

        $response = ApiCacheControl::apply(
            new JsonResponse(['data' => []], 200, ['Set-Cookie' => 'session=abc']),
            $request,
        );

        $this->assertSame(
            ApiCacheControl::PRIVATE_CACHE,
            $response->headers->get('Cache-Control'),
        );
    }
}

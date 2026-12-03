<?php

declare(strict_types=1);

use App\Http\Middleware\ApiCacheControl;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\RequireVerifiedEmail;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleAfterSignature;
use App\Http\Middleware\ThrottleSanctumCsrf;
use App\Http\TrustedProxies;
use App\Observability\ErrorRecorder;
use App\RateLimiting\RateLimitCounter;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Bootstrap Laravel 12.
 * Source : ADR-007a (auth stateful pour SPA) · ADR-005 (format d'erreur uniforme)
 *         · Charte §3 (lisibilité, séparation des responsabilités).
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxies de confiance (ticket #55) : sans liste explicite, l'IP
        // d'audit serait celle du proxy de déploiement. Vide par défaut.
        // En production, une valeur vide est refusée : elle rendrait tous les
        // quotas par IP globaux. `direct` déclare explicitement l'absence de
        // proxy (API exposée directement).
        $trustedProxiesValue = (string) env('TRUSTED_PROXIES', '');

        if (env('APP_ENV') === 'production' && ! TrustedProxies::isConfigured($trustedProxiesValue)) {
            throw new RuntimeException(
                'TRUSTED_PROXIES doit lister le proxy de déploiement ou valoir "direct" en production.',
            );
        }

        $trustedProxies = TrustedProxies::fromString($trustedProxiesValue);

        if ($trustedProxies !== []) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        // Identifiant de requête (ticket #55) : corrèle le journal d'audit
        // avec l'en-tête X-Request-Id renvoyé au client.
        $middleware->append(AssignRequestId::class);

        // /sanctum/csrf-cookie crée une session sans authentification (revue
        // sécurité #54) : le limiteur `auth` s'exécute dans le groupe `web`,
        // avant `StartSession` mais après `TrustProxies` (l'IP client est donc
        // déjà résolue), et un 429 ne crée aucune session. Les routes du SPA
        // n'utilisent pas encore cette route.
        $middleware->web(prepend: [ThrottleSanctumCsrf::class]);

        // En-têtes de sécurité des réponses API (#53, ADR-007a §4) : CSP sans
        // ressource, aucun cadrage, permissions navigateur refusées, referrer
        // aligné sur l'ADR et HSTS sur HTTPS ou en production.
        //
        // `prepend` est volontaire : `HandleCors` répond aux préflights avant
        // les middlewares ajoutés en fin de pile, et ces 204 sortiraient sans
        // en-têtes. En tête de pile, le middleware enveloppe ce short-circuit.
        // `TrustProxies` s'exécute dans `$next`, donc `isSecure()` est déjà
        // résolu quand `apply()` lit le schéma pour HSTS.
        $middleware->prepend(SecurityHeaders::class);

        // Sanctum stateful n'est plus global : les routes publiques et les
        // liens magiques signés ne doivent créer ni session ni cookie (#52,
        // revue sécurité). Le middleware est appliqué explicitement au groupe
        // authentifié `v1/restaurant` ; les futures routes de compte feront
        // de même (cf. ADR-007a §Authentification SPA).
        // ─────────────────────────────────────────────────────────────
        // Throttle API (#54, OWASP A07) : chaque route porte explicitement
        // `throttle:public-reads` (300 req/min), `throttle:public-clicks` (60),
        // un limiteur `magic-link-writes` après signature, `sanctum-csrf` (10)
        // ou `throttle:auth` (10) et `throttle:api` (60 authentifié).
        // `throttleApi()` n'est plus appelé, car il imposait 60 à toutes les
        // lectures, y compris le rendu SSR. `ApiRoutesThrottleTest` refuse une
        // route API sans limiteur nommé et vérifie qu'il existe.
        // ─────────────────────────────────────────────────────────────

        // Cache HTTP (#54) : `no-store, private` par défaut, `public` pour les
        // lectures publiques de liste et de menu. Les erreurs sont couvertes
        // par `$exceptions->respond()`.
        $middleware->api(append: [ApiCacheControl::class]);

        // ─────────────────────────────────────────────────────────────
        // CSRF - actif pour les routes stateful (session Sanctum). Les routes
        // publiques sont stateless depuis #52 ; les exceptions ci-dessous
        // couvrent le webhook serveur-à-serveur et les écritures publiques.
        // ─────────────────────────────────────────────────────────────
        $middleware->validateCsrfTokens(except: [
            // FedaPay webhook - appelé serveur-à-serveur, pas de cookie
            // (la signature est vérifiée en amont, cf. ADR-007b et ADR-032).
            'api/v1/webhooks/fedapay',
            // Routes publiques d'écriture sans session : elles sont
            // stateless depuis #52. Les URLs de paiement sont signées et
            // temporaires (ADR-032). Les exceptions restent une ceinture de
            // sécurité si un middleware stateful était réappliqué par erreur ;
            // le lien magique reste protégé par signature + expiration.
            'api/v1/payments/*',
            'api/v1/restaurants/*/click',
            'api/v1/r/*',
        ]);

        // ─────────────────────────────────────────────────────────────
        // Alias middleware (utilisables dans routes/api.php).
        // ─────────────────────────────────────────────────────────────
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'verified' => RequireVerifiedEmail::class,
            'throttle.after-signature' => ThrottleAfterSignature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Le handler rend les erreurs hors du pipeline de middlewares : sans
        // ce rappel, un 404, un 422 ou un 429 sortirait sans en-têtes de
        // sécurité (#53) ni politique de cache (#54).
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            if ($request->is('api/*')) {
                ApiCacheControl::apply($response, $request);
            }

            if ($response->getStatusCode() === 429) {
                RateLimitCounter::record($request);
            }

            return SecurityHeaders::apply($response, $request);
        });

        // ─────────────────────────────────────────────────────────────
        // Format d'erreur uniforme (cf. ADR-005 §Modèle d'erreur -
        // docs/annexes/error-codes.md).
        // Toute réponse d'erreur API renvoie :
        //   { "error": { "code": "...", "message": "...", "details": {} } }
        // ─────────────────────────────────────────────────────────────
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'VALIDATION_FAILED',
                    'message' => $e->getMessage(),
                    'details' => $e->errors(),
                ],
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'AUTH_UNAUTHENTICATED',
                    'message' => 'Authentification requise.',
                    'details' => [],
                ],
            ], 401);
        });

        $exceptions->render(function (UnauthorizedException $e, Request $request) {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'AUTH_FORBIDDEN',
                    'message' => 'Vous n\'avez pas les droits requis pour cette action.',
                    'details' => [],
                ],
            ], 403);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                return null;
            }
            $status = $e->getStatusCode();

            if ($e instanceof InvalidSignatureException) {
                if ($request->is('api/v1/auth/email/verify/*')) {
                    $code = 'AUTH_EMAIL_VERIFICATION_INVALID';
                    $message = 'Lien de vérification invalide ou expiré.';
                } elseif ($request->is('api/v1/payments/*')) {
                    Log::warning('payments.link_signature_invalid', [
                        'request_id' => $request->attributes->get(AssignRequestId::ATTRIBUTE),
                        'route' => $request->route()?->getName(),
                    ]);
                    $code = 'PAYMENT_LINK_INVALID';
                    $message = 'Lien de paiement invalide ou expiré.';
                } else {
                    $code = 'AUTH_MAGIC_LINK_INVALID';
                    $message = 'Lien invalide ou expiré.';
                }
            } elseif ($status >= 500) {
                // Un 500 explicite ne doit pas exposer son message interne
                // (SQL, chemin, détail d'infrastructure) au client.
                $code = $status === 503 ? 'SERVICE_UNAVAILABLE' : 'INTERNAL_ERROR';
                $message = $status === 503
                    ? 'Service temporairement indisponible.'
                    : 'Erreur interne. Réessayez.';
            } elseif ($status === 413) {
                // `ValidatePostSize` intercepte un corps au-delà de
                // `post_max_size` avant la route : on garde le code du
                // catalogue d'upload au lieu du générique HTTP_ERROR.
                $code = 'UPLOAD_FILE_TOO_LARGE';
                $message = 'Fichier trop volumineux.';
            } else {
                $code = match ($status) {
                    403 => 'AUTH_FORBIDDEN',
                    404 => 'RESOURCE_NOT_FOUND',
                    405 => 'METHOD_NOT_ALLOWED',
                    429 => 'RATE_LIMITED',
                    default => 'HTTP_ERROR',
                };
                $message = $e->getMessage() ?: 'Erreur HTTP.';
            }

            // Les en-têtes de l'exception portent `Retry-After` et
            // `X-RateLimit-*` sur un 429 (#54) : sans ce report, le format
            // d'erreur uniforme les perdrait.
            return response()->json([
                'error' => [
                    'code' => $code,
                    'message' => $message,
                    'details' => [],
                ],
            ], $status, $e->getHeaders());
        });

        // Fallback des exceptions non gérées (ticket #56) : la réponse reste
        // générique même avec APP_DEBUG=true. Aucun message, fichier, ligne ni
        // trace de l'exception ne sort vers le client. L'API est pure JSON :
        // une exception non HTTP reçoit aussi ce format hors préfixe `api/`.
        // Les 4xx, la validation, l'authentification et les réponses portées
        // par une HttpResponseException gardent leur rendu framework.
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof HttpResponseException
                || $e instanceof ValidationException
                || $e instanceof AuthenticationException) {
                return null;
            }

            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            if ($status < 500) {
                return null;
            }

            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

            return response()->json([
                'error' => [
                    'code' => $status === 503 ? 'SERVICE_UNAVAILABLE' : 'INTERNAL_ERROR',
                    'message' => $status === 503
                        ? 'Service temporairement indisponible.'
                        : 'Erreur interne. Réessayez.',
                    'details' => [],
                ],
            ], $status, $headers);
        });

        // Journal d'erreurs (ticket #56, ADR-021) : chaque exception non gérée
        // est préparée et expurgée ici, puis mise en file. Enregistré en
        // dernier pour que les autres rapports éventuels s'exécutent avant.
        // `false` remplace le logger brut de Laravel par une entrée expurgée :
        // aucun secret ni PII non masquée n'atteint le fichier de log. Le
        // service absorbe ses propres échecs : une panne du journal ne doit
        // jamais empêcher la réponse d'erreur de partir.
        //
        // `HttpException` est ignorée par défaut par Laravel, y compris pour un
        // 500. On la sort de la liste pour que le journal voie les 5xx ;
        // `ErrorRecorder` supprime les 4xx sans les logger. Une
        // `HttpResponseException` est une réponse déjà construite, pas une
        // erreur non gérée : `Route::run()` la rend avant le handler.
        $exceptions->stopIgnoring(HttpException::class);

        $exceptions->report(function (Throwable $e): ?bool {
            return app(ErrorRecorder::class)->record($e);
        });
    })
    ->create();

<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\SecurityHeaders;
use App\Http\TrustedProxies;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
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
        $trustedProxies = TrustedProxies::fromString((string) env('TRUSTED_PROXIES', ''));

        if ($trustedProxies !== []) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        // Identifiant de requête (ticket #55) : corrèle le journal d'audit
        // avec l'en-tête X-Request-Id renvoyé au client.
        $middleware->append(AssignRequestId::class);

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
        // Throttle API (OWASP A07) : 60 req/min par IP sur tout /api/*
        // (cf. docs/annexes/owasp-mitigations-v1.md). Sans cet appel, le
        // groupe `api` du framework n'applique aucun throttle et les
        // limiteurs `auth` / `api` d'AppServiceProvider restent orphelins.
        // Aucune route /auth/* n'existe encore : `throttle:auth` (10 req/min)
        // sera branché à leur création.
        // ─────────────────────────────────────────────────────────────
        $middleware->throttleApi();

        // ─────────────────────────────────────────────────────────────
        // CSRF - actif pour les routes stateful (session Sanctum). Les routes
        // publiques sont stateless depuis #52 ; les exceptions ci-dessous
        // couvrent le webhook serveur-à-serveur et les écritures publiques.
        // ─────────────────────────────────────────────────────────────
        $middleware->validateCsrfTokens(except: [
            // FedaPay webhook - appelé serveur-à-serveur, pas de cookie
            // (la signature est vérifiée en amont, cf. ADR-007b).
            'api/v1/payment/webhook',
            // Routes publiques d'écriture sans session : elles sont
            // stateless depuis #52. Les exceptions restent une ceinture de
            // sécurité si un middleware stateful était réappliqué par erreur ;
            // le lien magique reste protégé par signature + expiration.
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
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Le handler rend les erreurs hors du pipeline de middlewares : sans
        // ce rappel, un 404, un 422 ou un 429 sortirait sans en-têtes de
        // sécurité (#53).
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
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
                $code = 'AUTH_MAGIC_LINK_INVALID';
                $message = 'Lien invalide ou expiré.';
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

            return response()->json([
                'error' => [
                    'code' => $code,
                    'message' => $message,
                    'details' => [],
                ],
            ], $status);
        });
    })
    ->create();

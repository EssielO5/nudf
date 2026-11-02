<?php

declare(strict_types=1);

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
        // ─────────────────────────────────────────────────────────────
        // Sanctum stateful - active la session cookie + CSRF pour SPA.
        // Sans cela, GET /api/v1/* perd la session et les requêtes auth
        // mobiles (Authorization: Bearer) restent OK ; le web non.
        // Cf. ADR-007a §Authentification SPA.
        // ─────────────────────────────────────────────────────────────
        $middleware->statefulApi();

        // ─────────────────────────────────────────────────────────────
        // CORS - origines autorisées par défaut (Next.js local).
        // Les origins sont définies dans config/cors.php (lu depuis CORS_ALLOWED_ORIGINS).
        // ─────────────────────────────────────────────────────────────
        $middleware->validateCsrfTokens(except: [
            // FedaPay webhook - appelé serveur-à-serveur, pas de cookie
            // (la signature est vérifiée en amont, cf. ADR-007b).
            'api/v1/payment/webhook',
            // Endpoints publics d'écriture SANS session ni cookie : la vérif
            // CSRF (activée pour le frontend stateful Sanctum) rejetterait
            // en 419 des requêtes anonymes légitimes. Le lien magique reste
            // protégé par signature + expiration (cf. ADR-010).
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
            $code = match (true) {
                $e instanceof InvalidSignatureException => 'AUTH_MAGIC_LINK_INVALID',
                $status === 403 => 'AUTH_FORBIDDEN',
                $status === 404 => 'RESOURCE_NOT_FOUND',
                $status === 405 => 'METHOD_NOT_ALLOWED',
                $status === 429 => 'RATE_LIMITED',
                default => 'HTTP_ERROR',
            };
            $message = $e instanceof InvalidSignatureException
                ? 'Lien invalide ou expiré.'
                : ($e->getMessage() ?: 'Erreur HTTP.');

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

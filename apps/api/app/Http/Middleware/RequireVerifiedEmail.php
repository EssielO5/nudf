<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocage de l'onboarding tant que l'email n'est pas vérifié (ticket #59).
 *
 * Remplace le middleware `verified` de Laravel pour renvoyer le code du
 * catalogue (`AUTH_EMAIL_NOT_VERIFIED`) au lieu d'un 403 générique. La
 * vérification est faite côté serveur, jamais uniquement côté web.
 */
final class RequireVerifiedEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            return response()->json([
                'error' => [
                    'code' => 'AUTH_EMAIL_NOT_VERIFIED',
                    'message' => 'Adresse e-mail non vérifiée.',
                    'details' => [],
                ],
            ], 403);
        }

        return $next($request);
    }
}

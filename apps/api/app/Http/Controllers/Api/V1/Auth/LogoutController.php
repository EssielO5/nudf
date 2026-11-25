<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Déconnexion (ticket #59).
 *
 * La session est invalidée et le token courant révoqué. Le jeton CSRF est
 * régénéré pour qu'un cookie volé ne puisse pas rejouer un formulaire.
 */
final class LogoutController extends Controller
{
    public function __invoke(Request $request, AuditRecorder $audit): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $audit->authLogout($user);
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['ok' => true]);
    }
}

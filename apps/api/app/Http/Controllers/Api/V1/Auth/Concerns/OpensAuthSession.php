<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth\Concerns;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ouverture de session ou émission de token (ticket #59).
 *
 * Le navigateur reçoit une session Sanctum ; un client sans session (futur
 * mobile) reçoit un token révocable à la place. Point unique pour que
 * l'inscription et la connexion ne divergent jamais sur ce choix.
 */
trait OpensAuthSession
{
    private function openSessionOrIssueToken(Request $request, User $user): ?string
    {
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return null;
        }

        return $user->createToken((string) $request->input('device_name', 'api'))->plainTextToken;
    }

    private function authSessionResponse(User $user, ?string $token, int $status = 200): JsonResponse
    {
        return response()->json(array_filter([
            'user' => new UserResource($user),
            'token' => $token,
        ], static fn (mixed $value): bool => $value !== null), $status);
    }
}

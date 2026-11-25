<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Demande de réinitialisation (ticket #59).
 *
 * La réponse est toujours `{ok:true}`, que l'email existe ou non : aucun
 * message, code ou temps de réponse ne doit permettre d'énumérer les comptes.
 */
final class ForgotPasswordController extends Controller
{
    public function __invoke(ForgotPasswordRequest $request, AuditRecorder $audit): JsonResponse
    {
        $email = (string) $request->validated('email');
        $user = User::where('email', $email)->first();

        if ($user !== null) {
            $audit->authPasswordResetRequested($user);

            // Un échec SMTP ne change pas la réponse, qui reste identique
            // pour ne pas révéler l'existence du compte.
            try {
                Password::sendResetLink(['email' => $email]);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return response()->json(['ok' => true]);
    }
}

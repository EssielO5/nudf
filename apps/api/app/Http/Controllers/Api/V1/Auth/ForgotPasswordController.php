<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;
use Throwable;

/**
 * Demande de réinitialisation (ticket #59).
 *
 * La réponse est toujours `{ok:true}`, que l'email existe ou non : aucun
 * message, code ou temps de réponse ne doit permettre d'énumérer les comptes.
 */
final class ForgotPasswordController extends Controller
{
    /**
     * Fenêtre de réponse uniforme. Le broker Laravel a déjà un Timebox de
     * 200 ms, mais le chemin connu ajoute le jeton, l'audit et la mise en
     * file de l'email. Une fenêtre plus large couvre ce travail et empêche
     * de distinguer un compte existant par la latence.
     */
    private const RESPONSE_TIME_MICROSECONDS = 1_000_000;

    public function __invoke(ForgotPasswordRequest $request, AuditRecorder $audit): JsonResponse
    {
        return (new Timebox)->call(static function () use ($request, $audit): JsonResponse {
            $email = (string) $request->validated('email');
            $user = User::whereRaw('lower(email) = ?', [$email])->first();

            // Le broker porte aussi son propre Timebox : il doit être appelé
            // pour tout email, connu ou non. Pour un compte historique en
            // casse mixte, on lui passe la valeur réellement stockée.
            try {
                Password::sendResetLink(['email' => $user?->email ?? $email]);
            } catch (Throwable $exception) {
                report($exception);
            }

            if ($user !== null) {
                $audit->authPasswordResetRequested($user);
            }

            return response()->json(['ok' => true]);
        }, self::RESPONSE_TIME_MICROSECONDS);
    }
}

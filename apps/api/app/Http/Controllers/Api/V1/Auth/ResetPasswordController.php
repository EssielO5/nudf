<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * Réinitialisation effective du mot de passe (ticket #59).
 *
 * Le jeton Laravel est à usage unique. Un succès révoque tous les tokens
 * Sanctum et toutes les sessions du compte : un attaquant qui détenait une
 * session volée perd l'accès.
 */
final class ResetPasswordController extends Controller
{
    use AbortsWithErrorCode;

    public function __invoke(ResetPasswordRequest $request, AuditRecorder $audit): JsonResponse
    {
        $credentials = $request->only('email', 'token', 'password', 'password_confirmation');
        $email = (string) $credentials['email'];
        $target = User::whereRaw('lower(email) = ?', [$email])->first();

        // Le broker Laravel compare l'email au caractère près : un compte
        // historique en casse mixte doit lui être présenté sous sa forme
        // stockée, sinon un jeton valide serait refusé.
        $credentials['email'] = $target?->email ?? $email;

        $status = Password::reset(
            $credentials,
            static function (User $user, string $password) use ($audit): void {
                $user->forceFill(['password' => $password])->save();

                $user->tokens()->delete();

                // Le driver database est purgé ici ; pour redis/file,
                // AuthenticateSession compare le hash du mot de passe et
                // déconnecte la session au prochain appel stateful.
                DB::table('sessions')->where('user_id', $user->id)->delete();

                $audit->authPasswordReset($user);
            },
        );

        if ($status === PasswordBroker::PASSWORD_RESET) {
            return response()->json(['ok' => true]);
        }

        if ($status === PasswordBroker::RESET_THROTTLED) {
            $this->abortWithErrorCode(
                'RATE_LIMITED',
                'Trop de requêtes. Réessayez plus tard.',
                429,
            );
        }

        // Jeton invalide, expiré ou email inconnu : même code et même message.
        $this->abortWithErrorCode(
            'AUTH_RESET_TOKEN_INVALID',
            'Lien de réinitialisation invalide ou expiré.',
            400,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Vérification de l'email par lien signé (ticket #59).
 *
 * Le middleware `signed` garantit la signature et l'expiration. Le hash de
 * l'email est revérifié ici : un identifiant modifié dans l'URL ne suffit
 * jamais. Un navigateur est redirigé vers la page web, un client JSON reçoit
 * `{ok:true}`.
 */
final class VerifyEmailController extends Controller
{
    use AbortsWithErrorCode;

    public function __invoke(Request $request, int $id, string $hash, AuditRecorder $audit): JsonResponse|RedirectResponse
    {
        $user = User::find($id);

        if (! $user instanceof User
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            $this->abortWithErrorCode(
                'AUTH_EMAIL_VERIFICATION_INVALID',
                'Lien de vérification invalide ou expiré.',
                403,
            );
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();

            event(new Verified($user));

            $audit->authEmailVerified($user);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->away(sprintf(
            '%s/%s/auth/verify-email?status=verified',
            rtrim((string) config('app.frontend_url'), '/'),
            trim((string) config('app.frontend_locale', 'fr'), '/'),
        ));
    }
}

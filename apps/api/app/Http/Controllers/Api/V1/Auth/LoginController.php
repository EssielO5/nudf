<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Api\V1\Auth\Concerns\OpensAuthSession;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

/**
 * Connexion par email ou téléphone (ticket #59).
 *
 * Le même mot de passe est vérifié quel que soit l'identifiant. Un compte
 * inconnu et un mauvais mot de passe renvoient exactement la même réponse et
 * exécutent un seul `Hash::check` : le hash factice est constant, donc le
 * temps de réponse ne révèle pas l'existence du compte (revue sécurité #59).
 */
final class LoginController extends Controller
{
    use AbortsWithErrorCode;
    use OpensAuthSession;

    /**
     * Hash argon2id d'un mot de passe qui n'est jamais attribué à personne.
     * Sert uniquement à garder un coût de vérification identique quand le
     * compte est inconnu. Ce n'est pas un secret.
     */
    private const DUMMY_PASSWORD_HASH = '$argon2id$v=19$m=65536,t=4,p=1$N1JIL0M2ZzJMZU1STU1TWA$gT/k4pr9KAYICsBJL6VXNnQ90bWTrRN9q4CclrwItQA';

    public function __invoke(LoginRequest $request, AuditRecorder $audit): JsonResponse
    {
        $data = $request->validated();
        $identifier = $data['identifier'];
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false ? 'email' : 'phone';

        $user = $field === 'email'
            ? User::whereRaw('lower(email) = ?', [$identifier])->first()
            : User::where('phone', $identifier)->first();
        $passwordHash = $user?->password ?? self::DUMMY_PASSWORD_HASH;
        $passwordMatches = Hash::check($data['password'], $passwordHash);

        if ($user === null || ! $passwordMatches) {
            $audit->authLoginFailed($user, $field);
            $this->abortInvalidCredentials();
        }

        $token = $this->openSessionOrIssueToken($request, $user);

        $audit->authLoginSucceeded($user, $field);

        return $this->authSessionResponse($user, $token);
    }

    private function abortInvalidCredentials(): never
    {
        $this->abortWithErrorCode(
            'AUTH_INVALID_CREDENTIALS',
            'Identifiants incorrects.',
            401,
        );
    }
}

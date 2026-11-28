<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Api\V1\Auth\Concerns\OpensAuthSession;
use App\Http\Controllers\Concerns\ManagesAccountIdentifiers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Inscription publique (tickets #59 et #74, ADR-026 et ADR-030).
 *
 * Le compte est créé en `restaurant` par défaut ou en `client` sur demande,
 * puis le web ouvre une session Sanctum. Un client sans session reçoit un
 * token révocable à la place. Un client n'a pas besoin de vérifier son email
 * pour commander ; un restaurateur, si.
 */
final class RegisterController extends Controller
{
    use ManagesAccountIdentifiers;
    use OpensAuthSession;

    public function __invoke(RegisterRequest $request, AuditRecorder $audit): JsonResponse
    {
        $data = $request->validated();
        $role = (string) ($data['role'] ?? 'restaurant');
        $email = $data['email'] ?? null;
        $phone = $data['phone'] ?? null;

        $this->assertEmailAvailable($email);
        $this->assertPhoneAvailable($phone);

        try {
            $user = DB::transaction(static function () use ($data, $role, $email, $phone): User {
                $user = new User([
                    'name' => $data['name'],
                    'email' => $email,
                    'phone' => $phone,
                    'locale' => $data['locale'] ?? 'fr',
                    'password' => $data['password'],
                ]);

                // `role` n'est pas mass-assignable : il est posé ici, côté
                // serveur, après validation d'une liste fermée par la requête.
                $user->role = $role;
                $user->save();

                return $user;
            });
        } catch (QueryException $exception) {
            $this->abortForDuplicateKey($exception);
        }

        // Une panne SMTP ne doit pas annuler un compte déjà créé : le compte
        // peut demander un nouveau lien depuis la page de vérification.
        // Un client sans email n'a évidemment rien à vérifier.
        if ($email !== null) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $token = $this->openSessionOrIssueToken($request, $user);

        $audit->authRegistered($user);

        return $this->authSessionResponse($user, $token, 201);
    }
}

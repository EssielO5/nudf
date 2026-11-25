<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Api\V1\Auth\Concerns\OpensAuthSession;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Inscription restaurateur (ticket #59).
 *
 * Le compte est créé en `restaurant`, l'email de vérification part aussitôt,
 * et le web ouvre une session Sanctum. Un client mobile sans session reçoit
 * un token révocable à la place.
 */
final class RegisterController extends Controller
{
    use AbortsWithErrorCode;
    use OpensAuthSession;

    public function __invoke(RegisterRequest $request, AuditRecorder $audit): JsonResponse
    {
        $data = $request->validated();

        if (User::whereRaw('lower(email) = ?', [$data['email']])->exists()) {
            $this->abortEmailAlreadyUsed();
        }

        if (User::where('phone', $data['phone'])->exists()) {
            $this->abortPhoneAlreadyUsed();
        }

        try {
            $user = DB::transaction(static function () use ($data): User {
                $user = new User([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'password' => $data['password'],
                ]);

                // `role` n'est pas mass-assignable : il est posé ici, côté
                // serveur, quelle que soit la valeur envoyée par le client.
                $user->role = 'restaurant';
                $user->save();

                return $user;
            });
        } catch (QueryException $exception) {
            $this->abortForDuplicateKey($exception);
        }

        // Une panne SMTP ne doit pas annuler un compte déjà créé : le
        // restaurateur peut demander un nouveau lien depuis la page de
        // vérification. L'erreur reste dans le journal, expurgée.
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
        }

        $token = $this->openSessionOrIssueToken($request, $user);

        $audit->authRegistered($user);

        return $this->authSessionResponse($user, $token, 201);
    }

    private function abortEmailAlreadyUsed(): never
    {
        $this->abortWithErrorCode(
            'AUTH_EMAIL_ALREADY_USED',
            'Cette adresse e-mail est déjà utilisée.',
            409,
            ['email' => ['Cette adresse e-mail est déjà utilisée.']],
        );
    }

    private function abortPhoneAlreadyUsed(): never
    {
        $this->abortWithErrorCode(
            'AUTH_PHONE_ALREADY_USED',
            'Ce numéro de téléphone est déjà utilisé.',
            409,
            ['phone' => ['Ce numéro de téléphone est déjà utilisé.']],
        );
    }

    private function abortForDuplicateKey(QueryException $exception): never
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'users_email_unique')
            || str_contains($message, 'users_email_lower_unique')) {
            $this->abortEmailAlreadyUsed();
        }

        if (str_contains($message, 'users_phone_unique')) {
            $this->abortPhoneAlreadyUsed();
        }

        throw $exception;
    }
}

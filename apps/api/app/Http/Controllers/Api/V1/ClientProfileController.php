<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\ManagesAccountIdentifiers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClientProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\AccountIdentifierChangedNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Profil et préférences du compte client (ticket #74, ADR-030).
 *
 * La cible est toujours le compte de la session : aucune route ne porte
 * d'identifiant utilisateur. Changer l'email ou le téléphone exige le mot de
 * passe actuel, invalide la vérification de l'email, alerte l'ancienne adresse
 * et révoque les autres sessions et tokens. Le journal d'audit ne reçoit que
 * les noms des champs modifiés.
 */
final class ClientProfileController extends Controller
{
    use ManagesAccountIdentifiers;

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('view', $user)) {
            $this->abortForbidden();
        }

        return response()->json(['user' => new UserResource($user)]);
    }

    public function update(ClientProfileRequest $request, AuditRecorder $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('update', $user)) {
            $this->abortForbidden();
        }

        $data = $request->validated();
        $changed = $this->changedFields($user, $data);
        $emailChanged = in_array('email', $changed, true);
        $phoneChanged = in_array('phone', $changed, true);
        $oldEmail = $user->email;

        if ($emailChanged || $phoneChanged) {
            $currentPassword = (string) ($data['current_password'] ?? '');

            if (! Hash::check($currentPassword, $user->password)) {
                $audit->clientProfileUpdateRejected($user, 'current_password');

                $this->abortWithErrorCode(
                    'VALIDATION_FAILED',
                    'Le mot de passe actuel est incorrect.',
                    422,
                    ['current_password' => ['Le mot de passe actuel est incorrect.']],
                );
            }
        }

        $this->assertEmailAvailable($emailChanged ? $data['email'] : null, (int) $user->getKey());
        $this->assertPhoneAvailable($phoneChanged ? $data['phone'] : null, (int) $user->getKey());

        try {
            DB::transaction(function () use ($user, $data, $emailChanged): void {
                $user->fill($data);

                if ($emailChanged) {
                    // Le nouvel email n'est pas prouvé : un lien de vérification
                    // pourra être demandé depuis le compte.
                    $user->email_verified_at = null;
                }

                $user->save();
            });
        } catch (QueryException $exception) {
            $this->abortForDuplicateKey($exception);
        }

        if ($changed !== []) {
            $audit->clientProfileUpdated($user, $changed);
        }

        if ($emailChanged || $phoneChanged) {
            $this->revokeOtherCredentials($request, $user);
            $this->notifyIdentifierChange($user, $oldEmail, $changed);
        }

        return response()->json(['user' => new UserResource($user->refresh())]);
    }

    /**
     * Révoque les autres sessions et tokens après un changement d'identifiant
     * de connexion. La session ou le token courant reste valide pour ne pas
     * déconnecter l'appareil qui vient de faire la modification.
     */
    private function revokeOtherCredentials(Request $request, User $user): void
    {
        try {
            $currentSessionId = $request->hasSession()
                ? $request->session()->getId()
                : null;

            $sessions = DB::table('sessions')->where('user_id', $user->getKey());

            if ($currentSessionId !== null) {
                $sessions->where('id', '<>', $currentSessionId);
            }

            $sessions->delete();

            $tokens = $user->tokens();
            $currentToken = $user->currentAccessToken();

            if ($currentToken instanceof PersonalAccessToken) {
                $tokens->whereKeyNot($currentToken->getKey());
            }

            $tokens->delete();
        } catch (Throwable $exception) {
            // La mise à jour du profil est déjà commitée : une panne de
            // révocation est signalée sans annuler le changement demandé.
            report($exception);
        }
    }

    /**
     * Alerte l'ancienne adresse email quand elle existe. La nouvelle adresse
     * n'est pas encore vérifiée et ne reçoit rien.
     *
     * @param  list<string>  $changed
     */
    private function notifyIdentifierChange(
        User $user,
        ?string $oldEmail,
        array $changed,
    ): void {
        $identifierFields = array_values(
            array_intersect($changed, ['email', 'phone']),
        );

        if ($oldEmail === null || $identifierFields === []) {
            return;
        }

        try {
            Notification::route('mail', $oldEmail)->notify(
                new AccountIdentifierChangedNotification(
                    $user->name,
                    $identifierFields,
                ),
            );
        } catch (Throwable $exception) {
            // Une panne SMTP ne doit pas annuler un profil déjà enregistré.
            report($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function changedFields(User $user, array $data): array
    {
        $changed = [];

        foreach (['name', 'email', 'phone', 'locale'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== $user->getAttribute($field)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\ManagesAccountIdentifiers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClientProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

/**
 * Profil et préférences du compte client (ticket #74, ADR-030).
 *
 * La cible est toujours le compte de la session : aucune route ne porte
 * d'identifiant utilisateur. Changer l'email ou le téléphone exige le mot de
 * passe actuel et invalide la vérification de l'email. Le journal d'audit ne
 * reçoit que les noms des champs modifiés.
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

        return response()->json(['user' => new UserResource($user->refresh())]);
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

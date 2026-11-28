<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Database\QueryException;

/**
 * Disponibilité des identifiants de connexion (tickets #59 et #74).
 *
 * L'inscription publique et la mise à jour du profil client doivent refuser un
 * email ou un téléphone déjà pris avec le même code 409. Le point unique évite
 * que les deux parcours divergent sur la casse de l'email ou le nom de
 * l'index PostgreSQL.
 */
trait ManagesAccountIdentifiers
{
    use AbortsWithErrorCode;

    private function assertEmailAvailable(?string $email, ?int $exceptUserId = null): void
    {
        if ($email === null) {
            return;
        }

        $query = User::whereRaw('lower(email) = ?', [$email]);

        if ($exceptUserId !== null) {
            $query->whereKeyNot($exceptUserId);
        }

        if ($query->exists()) {
            $this->abortEmailAlreadyUsed();
        }
    }

    private function assertPhoneAvailable(?string $phone, ?int $exceptUserId = null): void
    {
        if ($phone === null) {
            return;
        }

        $query = User::where('phone', $phone);

        if ($exceptUserId !== null) {
            $query->whereKeyNot($exceptUserId);
        }

        if ($query->exists()) {
            $this->abortPhoneAlreadyUsed();
        }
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

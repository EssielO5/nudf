<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Autorisation du compte client (ticket #74, ADR-022 et ADR-030).
 *
 * Un compte ne lit et ne modifie que son propre profil, et uniquement avec le
 * rôle `client`. Les routes portent déjà `role:client` ; cette Policy est la
 * seconde barrière si une route future oublie le middleware.
 */
final class UserPolicy
{
    public function view(User $user, User $account): bool
    {
        return $user->is($account) && $user->role === 'client';
    }

    public function update(User $user, User $account): bool
    {
        return $this->view($user, $account);
    }
}

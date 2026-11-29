<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Autorisation des reversements (ticket #84, ADR-022).
 */
final class SettlementPolicy
{
    public function record(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function viewAnyAsAdmin(User $user): bool
    {
        return $user->hasRole('admin');
    }
}

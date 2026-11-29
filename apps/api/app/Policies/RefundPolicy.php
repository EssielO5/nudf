<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Refund;
use App\Models\User;

/**
 * Autorisation du cycle d'un remboursement (ticket #84, ADR-022).
 */
final class RefundPolicy
{
    public function process(User $user, Refund $refund): bool
    {
        return $user->hasRole('admin');
    }
}

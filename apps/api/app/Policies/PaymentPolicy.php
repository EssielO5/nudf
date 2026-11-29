<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/**
 * Autorisation des paiements (ticket #84, ADR-022).
 *
 * Le middleware `role:admin` est la première barrière ; cette Policy est la
 * seconde. Aucun client ni restaurateur ne peut demander ou clôturer un
 * remboursement.
 */
final class PaymentPolicy
{
    public function refund(User $user, Payment $payment): bool
    {
        return $user->hasRole('admin');
    }

    public function viewAnyAsAdmin(User $user): bool
    {
        return $user->hasRole('admin');
    }
}

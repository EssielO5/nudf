<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Catalogue des plans réservé au back-office (ADR-033).
 *
 * Un restaurateur ou un client ne liste jamais les offres : la lecture même
 * du catalogue est une action admin.
 */
final class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }
}

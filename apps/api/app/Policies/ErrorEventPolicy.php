<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ErrorEvent;
use App\Models\User;

/**
 * Journal d'erreurs réservé au back-office (ticket #58, ADR-022).
 *
 * Lecture seule : aucune capacité d'écriture, de modification ni de
 * suppression n'existe. `reveal` expose le contexte de requête et la trace,
 * plus sensibles que le reste de la ligne ; il reste admin et sera toujours
 * journalisé par le contrôleur.
 */
final class ErrorEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function view(User $user, ErrorEvent $event): bool
    {
        return $user->hasRole('admin');
    }

    public function reveal(User $user, ErrorEvent $event): bool
    {
        return $user->hasRole('admin');
    }
}

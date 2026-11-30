<?php

declare(strict_types=1);

namespace App\Subscriptions;

use App\Models\Subscription;

/**
 * Résultat atomique d'une assignation de plan (ticket #85, ADR-033).
 *
 * Le service capture l'état avant et après sous le verrou de la fiche, puis
 * retourne les trois objets ensemble. Le contrôleur journalise exactement cet
 * instantané : une assignation concurrente ne peut pas fausser le payload
 * d'audit ni la réponse.
 */
final readonly class SubscriptionAssignment
{
    public function __construct(
        public Subscription $subscription,
        public CurrentSubscription $before,
        public CurrentSubscription $after,
    ) {}
}

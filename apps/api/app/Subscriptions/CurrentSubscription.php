<?php

declare(strict_types=1);

namespace App\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use Carbon\CarbonInterface;

/**
 * Vue courante d'un abonnement, avec le plan gratuit de secours (ADR-033).
 *
 * Une fiche sans abonnement actif reçoit le plan gratuit sans créer de ligne à
 * la lecture : les endpoints renvoient toujours un plan et un statut.
 */
final readonly class CurrentSubscription
{
    public function __construct(
        public Plan $plan,
        public SubscriptionStatus $status,
        public bool $isActive,
        public ?CarbonInterface $startsAt,
        public ?CarbonInterface $endsAt,
    ) {}
}

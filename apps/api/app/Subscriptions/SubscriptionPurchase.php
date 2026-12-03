<?php

declare(strict_types=1);

namespace App\Subscriptions;

use App\Models\SubscriptionPayment;

/**
 * Résultat d'une souscription payée en mode démo (ADR-035).
 */
final readonly class SubscriptionPurchase
{
    public function __construct(
        public SubscriptionPayment $payment,
        public CurrentSubscription $subscription,
        public bool $created,
    ) {}
}

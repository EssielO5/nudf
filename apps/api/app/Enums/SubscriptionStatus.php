<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Statut d'un abonnement restaurant (ADR-020, ADR-033).
 *
 * Pendant le pilote, l'activation reste manuelle : aucun statut ne bloque une
 * fonctionnalité et aucune facturation automatique ne le fait évoluer.
 */
enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}

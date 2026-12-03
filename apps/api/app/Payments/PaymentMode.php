<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Lecture unique du mode démo (ADR-035).
 *
 * Seul `PAYMENT_PROVIDER=demo` l'active ; `DeploymentGuards` le refuse en
 * staging et production, donc le drapeau ne peut pas être vrai là-bas.
 */
final class PaymentMode
{
    public static function isDemo(): bool
    {
        return strtolower(trim((string) config('payments.provider'))) === 'demo';
    }
}

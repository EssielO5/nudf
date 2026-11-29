<?php

declare(strict_types=1);

namespace App\Payments;

use DateTimeImmutable;

/**
 * Réponse normalisée d'une initiation de paiement (ticket #82, ADR-032).
 */
final class PaymentInitiation
{
    public function __construct(
        public readonly string $providerReference,
        public readonly string $checkoutUrl,
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly ?string $providerCurrencyId = null,
    ) {}
}

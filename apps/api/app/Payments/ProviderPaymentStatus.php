<?php

declare(strict_types=1);

namespace App\Payments;

use DateTimeImmutable;

/**
 * Statut de paiement relu auprès du prestataire (ticket #82, ADR-032).
 */
final class ProviderPaymentStatus
{
    public function __construct(
        public readonly string $providerReference,
        public readonly PaymentStatus $status,
        public readonly ?int $amount = null,
        public readonly ?string $currency = null,
        public readonly ?string $merchantReference = null,
        public readonly ?DateTimeImmutable $paidAt = null,
        public readonly ?string $providerCurrencyId = null,
        public readonly ?PaymentMethod $method = null,
    ) {}
}

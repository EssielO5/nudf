<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Demande de remboursement transmise au prestataire (ticket #84).
 *
 * Le moyen et le montant viennent du paiement relu en base. Les coordonnées
 * client ne servent qu'au prestataire pour créditer le wallet : elles ne sont
 * jamais recopiées dans la table `refunds` ni dans le journal d'audit.
 */
final class RefundIntent
{
    public function __construct(
        public readonly string $providerReference,
        public readonly string $merchantReference,
        public readonly string $orderReference,
        public readonly int $amount,
        public readonly string $currency,
        public readonly PaymentMethod $method,
        public readonly string $reason,
        public readonly ?string $customerName = null,
        public readonly ?string $customerPhone = null,
    ) {}
}

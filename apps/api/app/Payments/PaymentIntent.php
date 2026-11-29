<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Intention de paiement transmise au prestataire (ticket #82, ADR-032).
 *
 * Tous les montants viennent de la commande relue par le serveur. Le nom et
 * le téléphone sont nécessaires à l'ouverture du parcours Mobile Money chez
 * FedaPay ; ils ne sont jamais stockés dans les événements de paiement.
 */
final class PaymentIntent
{
    public function __construct(
        public readonly string $orderReference,
        public readonly string $merchantReference,
        public readonly int $amount,
        public readonly string $currency,
        public readonly string $returnUrl,
        public readonly ?string $customerName = null,
        public readonly ?string $customerPhone = null,
    ) {}
}

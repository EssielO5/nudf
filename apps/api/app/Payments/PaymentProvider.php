<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Contrat du prestataire de paiement (ticket #82, ADR-032).
 *
 * FedaPay est l'implémentation de production ; le faux provider couvre les
 * tests sans réseau. Aucune donnée carte ne traverse cette interface.
 */
interface PaymentProvider
{
    public function name(): string;

    public function initiate(PaymentIntent $intent): PaymentInitiation;

    public function fetch(string $providerReference): ProviderPaymentStatus;

    /**
     * Tente un remboursement chez le prestataire. MTN uniquement en
     * automatique (ticket #84, ADR-019) ; un refus lève `PaymentRejected`.
     */
    public function refund(RefundIntent $intent): ProviderRefundResult;

    /**
     * Vérifie la signature et normalise le webhook. Un refus lève
     * `PaymentRejected` avec le code du catalogue d'erreurs.
     */
    public function parseWebhook(string $payload, ?string $signature): ProviderEvent;
}

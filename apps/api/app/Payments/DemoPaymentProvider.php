<?php

declare(strict_types=1);

namespace App\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Prestataire de démonstration : le paiement est simulé et validé tout de
 * suite (ticket mode démo, ADR-035).
 *
 * Aucun appel réseau, aucune donnée carte, aucune page de checkout : la
 * tentative est approuvée à l'initiation avec le montant et la devise de
 * l'intention serveur, puis relue par le service comme n'importe quel statut.
 * Refusé en staging et production par `DeploymentGuards`.
 */
final class DemoPaymentProvider implements ImmediatelyApprovingProvider
{
    private const CACHE_PREFIX = 'demo-payment:';

    private const CACHE_TTL_HOURS = 24;

    public function name(): string
    {
        return 'demo';
    }

    public function initiate(PaymentIntent $intent): PaymentInitiation
    {
        $providerReference = 'DEMO-'.strtoupper(Str::random(12));

        Cache::put(self::CACHE_PREFIX.$providerReference, [
            'provider_reference' => $providerReference,
            'merchant_reference' => $intent->merchantReference,
            'amount' => $intent->amount,
            'currency' => $intent->currency,
            'paid_at' => now()->toDateTimeString(),
        ], now()->addHours(self::CACHE_TTL_HOURS));

        return new PaymentInitiation(
            providerReference: $providerReference,
            // Pas de checkout externe : le navigateur est ramené à la page de
            // retour configurée côté serveur.
            checkoutUrl: $intent->returnUrl,
            expiresAt: null,
            providerCurrencyId: $intent->currency,
        );
    }

    public function fetch(string $providerReference): ProviderPaymentStatus
    {
        $entry = Cache::get(self::CACHE_PREFIX.$providerReference);

        if (! is_array($entry)) {
            throw new PaymentRejected(
                'PAYMENT_STATUS_FETCH_FAILED',
                'Échec de récupération du statut. Réessayez.',
                502,
            );
        }

        return new ProviderPaymentStatus(
            providerReference: (string) $entry['provider_reference'],
            status: PaymentStatus::Approved,
            amount: (int) $entry['amount'],
            currency: (string) $entry['currency'],
            merchantReference: (string) $entry['merchant_reference'],
            paidAt: new \DateTimeImmutable((string) $entry['paid_at']),
            providerCurrencyId: (string) $entry['currency'],
            method: PaymentMethod::Demo,
        );
    }

    public function refund(RefundIntent $intent): ProviderRefundResult
    {
        // Aucun remboursement automatique : le traitement reste manuel.
        throw new PaymentRejected(
            'REFUND_AUTOMATIC_UNSUPPORTED',
            'Le remboursement automatique n\'est pas disponible en mode démo.',
            422,
        );
    }

    public function parseWebhook(string $payload, ?string $signature): ProviderEvent
    {
        // Le mode démo ne reçoit aucun webhook : toute requête est refusée,
        // sans jamais créditer une commande.
        throw new PaymentRejected(
            'PAYMENT_WEBHOOK_SIGNATURE_INVALID',
            'Signature invalide.',
            401,
        );
    }
}

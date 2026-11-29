<?php

declare(strict_types=1);

namespace App\Payments;

use FedaPay\Error\SignatureVerification;
use FedaPay\WebhookSignature;

/**
 * Vérification HMAC des webhooks de paiement (ticket #82, ADR-032).
 *
 * FedaPay signe `timestamp.payload` en SHA-256 et transmet l'en-tête
 * `X-FEDAPAY-SIGNATURE` au format `t=...,s=...`. Le faux provider réutilise
 * exactement le même algorithme et le même contrôle de timestamp.
 */
final class PaymentWebhookSignature
{
    /**
     * @return array<string, mixed>
     */
    public static function verify(
        string $payload,
        ?string $signature,
        string $secret,
        int $toleranceSeconds,
    ): array {
        if ($secret === '' || $signature === null || trim($signature) === '') {
            throw self::invalid();
        }

        try {
            WebhookSignature::verifyHeader(
                $payload,
                $signature,
                $secret,
                max(0, $toleranceSeconds),
            );
        } catch (SignatureVerification|\UnexpectedValueException) {
            throw self::invalid();
        }

        $data = json_decode($payload, true);

        if (! is_array($data)) {
            throw new PaymentRejected(
                'PAYMENT_WEBHOOK_PAYLOAD_INVALID',
                'Le contenu du webhook est invalide.',
                400,
            );
        }

        return $data;
    }

    private static function invalid(): PaymentRejected
    {
        return new PaymentRejected(
            'PAYMENT_WEBHOOK_SIGNATURE_INVALID',
            'Signature du webhook invalide.',
            401,
        );
    }
}

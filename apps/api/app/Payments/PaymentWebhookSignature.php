<?php

declare(strict_types=1);

namespace App\Payments;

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

        // FedaPay envoie `t=<timestamp>,s=<hmac>` et le SDK officiel indexe
        // `s` sans vérifier sa forme. Un en-tête tronqué (`t=123,s`) produit
        // un warning puis un TypeError : on valide la forme avant l'appel.
        $header = trim($signature);

        if (! preg_match('/(?:^|,)t=\d+(?:,|$)/', $header)
            || ! preg_match('/(?:^|,)s=[0-9a-fA-F]{64}(?:,|$)/', $header)) {
            throw self::invalid();
        }

        try {
            WebhookSignature::verifyHeader(
                $payload,
                $signature,
                $secret,
                max(1, $toleranceSeconds),
            );
        } catch (\Throwable) {
            // Toute anomalie du SDK (signature, en-tête malformé, TypeError
            // sur un champ absent) reste un refus de signature, jamais un 500.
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

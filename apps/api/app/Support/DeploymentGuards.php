<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Garde-fous de configuration de déploiement (revue sécurité #59).
 *
 * Le bootstrap refuse deux réglages qui transformeraient une erreur
 * d'exploitation en fuite de jeton : un mailer de log et une URL publique en
 * HTTP. Les valeurs restent libres en local et en test.
 */
final class DeploymentGuards
{
    /**
     * Un mailer `log` ou `array` ne remet pas l'email au destinataire.
     * `log` écrit en plus le jeton et le lien signé dans un fichier.
     */
    public static function assertSecureMailTransport(string $environment, ?string $mailer): void
    {
        if (! self::isDeployed($environment)) {
            return;
        }

        if ($mailer === null || in_array($mailer, ['log', 'array'], true)) {
            throw new RuntimeException(
                'MAIL_MAILER doit utiliser un transport réel en staging/production.',
            );
        }
    }

    /**
     * Vérifie la configuration du paiement en ligne avant tout démarrage
     * (revue sécurité #82, ADR-032).
     *
     * Le faux provider, le mode démo et les secrets FedaPay incomplets sont refusés hors
     * local/testing. Un sandbox en production exige un opt-in explicite, et
     * l'URL de retour doit être HTTPS.
     */
    public static function assertPaymentConfiguration(
        string $environment,
        string $provider,
        ?string $secretKey,
        ?string $webhookSecret,
        ?string $fedapayEnvironment,
        bool $allowSandbox,
        ?string $returnUrl,
    ): void {
        $provider = strtolower(trim($provider));

        if (! in_array($provider, ['fedapay', 'fake', 'demo'], true)) {
            throw new RuntimeException(
                'PAYMENT_PROVIDER doit valoir fedapay, fake ou demo.',
            );
        }

        if (! self::isDeployed($environment)) {
            return;
        }

        if ($provider === 'demo') {
            throw new RuntimeException(
                'PAYMENT_PROVIDER=demo est interdit en staging/production.',
            );
        }

        if ($provider === 'fake') {
            throw new RuntimeException(
                'PAYMENT_PROVIDER=fake est interdit en staging/production.',
            );
        }

        if (trim((string) $secretKey) === '') {
            throw new RuntimeException(
                'FEDAPAY_SECRET_KEY est obligatoire en staging/production avec le provider FedaPay.',
            );
        }

        if (trim((string) $webhookSecret) === '') {
            throw new RuntimeException(
                'FEDAPAY_WEBHOOK_SECRET est obligatoire en staging/production avec le provider FedaPay.',
            );
        }

        if ($environment === 'production'
            && strtolower(trim((string) $fedapayEnvironment)) === 'sandbox'
            && ! $allowSandbox) {
            throw new RuntimeException(
                'FEDAPAY_ENV=sandbox est interdit en production sans PAYMENTS_ALLOW_SANDBOX=true.',
            );
        }

        self::assertHttpsUrl($environment, 'PAYMENTS_RETURN_URL', $returnUrl);
    }

    /**
     * Les liens de vérification et de réinitialisation portent un secret :
     * ils ne doivent jamais partir en HTTP hors local/testing.
     */
    public static function assertHttpsUrl(string $environment, string $key, ?string $url): void
    {
        if (! self::isDeployed($environment)) {
            return;
        }

        $normalized = $url === null ? '' : trim($url);
        $parts = parse_url($normalized);

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || ! isset($parts['host'])
            || $parts['host'] === '') {
            throw new RuntimeException(
                sprintf('%s doit être une URL HTTPS en staging/production.', $key),
            );
        }
    }

    public static function isDeployed(string $environment): bool
    {
        return in_array($environment, ['production', 'staging'], true);
    }
}

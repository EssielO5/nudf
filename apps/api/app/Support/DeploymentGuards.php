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

    private static function isDeployed(string $environment): bool
    {
        return in_array($environment, ['production', 'staging'], true);
    }
}

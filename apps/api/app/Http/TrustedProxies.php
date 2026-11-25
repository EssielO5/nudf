<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Liste des proxies de confiance lue depuis `TRUSTED_PROXIES`.
 *
 * Sans proxy de confiance explicite, Laravel ignore `X-Forwarded-For` et
 * `$request->ip()` renvoie l'adresse du pair direct. Derrière Render ou un
 * nginx, le journal d'audit enregistrerait alors l'IP du proxy pour toutes les
 * actions. La valeur reste vide par défaut : aucune confiance implicite.
 */
final class TrustedProxies
{
    /**
     * @return list<string>
     */
    public static function fromString(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $proxies = [];

        foreach (explode(',', $value) as $entry) {
            $entry = trim($entry);

            if ($entry === '') {
                continue;
            }

            if (filter_var($entry, FILTER_VALIDATE_IP) !== false) {
                $proxies[] = $entry;

                continue;
            }

            if (preg_match('/^([0-9a-fA-F:.]+)\/(\d{1,3})$/', $entry, $matches) !== 1) {
                continue;
            }

            if (filter_var($matches[1], FILTER_VALIDATE_IP) === false) {
                continue;
            }

            $prefix = (int) $matches[2];
            $maxPrefix = str_contains($matches[1], ':') ? 128 : 32;

            // Un /0 ferait confiance à tout client : X-Forwarded-For devient
            // falsifiable et les quotas par IP perdent tout sens.
            if ($prefix > 0 && $prefix <= $maxPrefix) {
                $proxies[] = $entry;
            }
        }

        return $proxies;
    }

    /**
     * Une configuration de production doit soit lister un proxy, soit dire
     * explicitement `direct` quand l'API est exposée sans proxy.
     */
    public static function isConfigured(?string $value): bool
    {
        $value = trim((string) $value);

        return $value !== '' && (strtolower($value) === 'direct' || self::fromString($value) !== []);
    }
}

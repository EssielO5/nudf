<?php

declare(strict_types=1);

namespace App\RateLimiting;

use App\Http\TrustedProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Clé de service des appels SSR de confiance (#54).
 *
 * Le serveur Next rend les pages publiques côté serveur : sans clé, tous ses
 * visiteurs partagent le quota public d'une seule IP. La clé est un secret
 * d'environnement (`SSR_SERVICE_KEY`), comparée à temps constant, et n'est
 * lue que sur les lectures publiques. Une valeur vide ou plus courte que
 * `MINIMUM_LENGTH` désactive le contournement : une clé faible ne doit jamais
 * ouvrir le quota.
 *
 * La clé n'est jamais renvoyée au navigateur : l'en-tête est posé par le client
 * HTTP serveur de Next (`apps/web/src/lib/api-client.ts`), jamais par un
 * composant client ni par une variable `NEXT_PUBLIC_*`.
 *
 * `SSR_ALLOWED_IPS` restreint facultativement la source de la clé (IP ou CIDR
 * du serveur Next). Vide = aucune restriction, pour le développement local.
 * Une fuite de clé ne suffit alors pas depuis n'importe quelle IP.
 */
final class SsrServiceKey
{
    public const HEADER = 'X-NuDF-SSR-Key';

    /** IP visiteur transmise par Next, utilisée pour le quota SSR par visiteur. */
    public const CLIENT_IP_HEADER = 'X-NuDF-Client-IP';

    /** 32 caractères : un secret aléatoire d'au moins 128 bits en hexadécimal. */
    public const MINIMUM_LENGTH = 32;

    public static function matches(Request $request): bool
    {
        $expected = self::configured();

        if ($expected === null) {
            return false;
        }

        $allowed = TrustedProxies::fromString((string) config('services.ssr.allowed_ips', ''));

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            return false;
        }

        $provided = $request->headers->get(self::HEADER);

        return is_string($provided)
            && $provided !== ''
            && hash_equals($expected, $provided);
    }

    /**
     * IP visiteuse posée par le serveur Next sur une lecture SSR. La valeur
     * n'est utilisée par le limiteur qu'après validation de la clé.
     */
    public static function clientIp(Request $request): ?string
    {
        $ip = $request->headers->get(self::CLIENT_IP_HEADER);

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false
            ? $ip
            : null;
    }

    private static function configured(): ?string
    {
        $key = config('services.ssr.key');

        if (! is_string($key)) {
            return null;
        }

        $key = trim($key);

        return strlen($key) >= self::MINIMUM_LENGTH ? $key : null;
    }
}

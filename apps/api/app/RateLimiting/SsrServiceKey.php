<?php

declare(strict_types=1);

namespace App\RateLimiting;

use Illuminate\Http\Request;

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
 */
final class SsrServiceKey
{
    public const HEADER = 'X-NuDF-SSR-Key';

    /** 32 caractères : un secret aléatoire d'au moins 128 bits en hexadécimal. */
    public const MINIMUM_LENGTH = 32;

    public static function matches(Request $request): bool
    {
        $expected = self::configured();

        if ($expected === null) {
            return false;
        }

        $provided = $request->headers->get(self::HEADER);

        return is_string($provided)
            && $provided !== ''
            && hash_equals($expected, $provided);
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

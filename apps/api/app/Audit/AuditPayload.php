<?php

declare(strict_types=1);

namespace App\Audit;

/**
 * Préparation des payloads `before` et `after` du journal d'audit.
 *
 * Les clés sensibles sont remplacées avant l'encodage ; le JSON produit est
 * borné par `audit.max_payload_bytes`. Un payload hors limite devient un
 * marqueur de troncature, jamais une ligne géante en base.
 */
final class AuditPayload
{
    /**
     * Clés dont la valeur n'est jamais journalisée (secrets et PII de
     * contact). La comparaison est une recherche insensible à la casse sur le
     * nom de la clé.
     */
    private const SENSITIVE_KEY_PATTERN = '/(password|passwd|secret|token|api[_-]?key|authorization|cookie|session|card|credit|cvv|cvc|iban|signature|phone|email|address)/i';

    /**
     * Valeur posée à la place d'un champ sensible.
     */
    public const REDACTED = '[REDACTED]';

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function encode(?array $payload, int $maxBytes): ?string
    {
        if ($payload === null) {
            return null;
        }

        $sanitized = self::sanitize($payload);
        $encoded = json_encode(
            $sanitized,
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($encoded === false) {
            return self::truncated(null);
        }

        if (strlen($encoded) > $maxBytes) {
            return self::truncated(strlen($encoded));
        }

        return $encoded;
    }

    /**
     * Réapplique l'expurgation et la borne à un payload déjà encodé.
     *
     * Le job d'écriture est le dernier rempart : même si un producteur le
     * dispatche directement avec du JSON brut, aucun secret ne doit atteindre
     * la table. Un JSON invalide ou non-objet devient un marqueur de
     * troncature, jamais une valeur brute.
     */
    public static function ensure(string|array|null $payload, int $maxBytes): ?string
    {
        if ($payload === null) {
            return null;
        }

        if (is_array($payload)) {
            return self::encode($payload, $maxBytes);
        }

        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return self::truncated(null);
        }

        return self::encode($decoded, $maxBytes);
    }

    /**
     * Nettoie une chaîne courte (request id, IP, user agent) avant stockage.
     */
    public static function cleanString(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $maxLength);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    private static function sanitize(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY_PATTERN, $key) === 1) {
                $payload[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $payload[$key] = self::sanitize($value);
            }
        }

        return $payload;
    }

    private static function truncated(?int $bytes): string
    {
        $marker = ['_truncated' => true];

        if ($bytes !== null) {
            $marker['_bytes'] = $bytes;
        }

        return json_encode($marker, JSON_THROW_ON_ERROR);
    }
}

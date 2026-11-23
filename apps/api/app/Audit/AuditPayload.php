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
     * Clés dont la valeur n'est jamais journalisée. La comparaison est une
     * recherche insensible à la casse sur le nom de la clé.
     */
    private const SENSITIVE_KEY_PATTERN = '/(password|passwd|secret|token|api[_-]?key|authorization|cookie|session|card|credit|cvv|cvc|iban|signature)/i';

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
        $encoded = json_encode($sanitized, JSON_INVALID_UTF8_SUBSTITUTE);

        if ($encoded === false) {
            return self::truncated(null);
        }

        if (strlen($encoded) > $maxBytes) {
            return self::truncated(strlen($encoded));
        }

        return $encoded;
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

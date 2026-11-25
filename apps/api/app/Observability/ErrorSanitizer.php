<?php

declare(strict_types=1);

namespace App\Observability;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Expurgation et bornage des données du journal d'erreurs (ticket #56).
 *
 * Les secrets peuvent être dans une clé de payload, dans un message
 * d'exception (mot de passe, jeton, carte) ou dans une URL de requête. Le
 * nettoyage est donc double : clés sensibles remplacées récursivement, puis
 * motifs sensibles retirés du texte libre. Un payload trop long devient un
 * marqueur de troncature, jamais une ligne non bornée.
 *
 * Volontairement distinct d'`AuditPayload` : un payload d'audit est un tableau
 * métier contrôlé (le nom d'un restaurant y reste utile), alors qu'un
 * événement d'erreur porte du texte et une requête bruts, avec des noms, de
 * l'UTF-8 invalide et des bindings SQL. Partager la même politique
 * affaiblirait l'un ou sur-expurgerait l'autre.
 */
final class ErrorSanitizer
{
    /**
     * Valeur posée à la place d'une donnée sensible.
     */
    public const REDACTED = '[REDACTED]';

    /**
     * Clés dont la valeur n'est jamais journalisée (secrets et PII).
     */
    private const SENSITIVE_KEY_PATTERN = '/(password|passwd|pwd|secret|token|api[_-]?key|authorization|cookie|session|card|credit|cvv|cvc|iban|signature|phone|email|address|otp|name)/i';

    /**
     * Profondeur maximale d'un tableau de contexte.
     */
    private const MAX_DEPTH = 8;

    /**
     * Nombre maximal d'entrées par niveau de contexte.
     */
    private const MAX_ITEMS = 100;

    /**
     * Longueur maximale d'une valeur de contexte.
     */
    private const MAX_VALUE_CHARS = 2000;

    /**
     * Nettoie une chaîne courte (message, URL, fichier, request id) avant
     * stockage.
     */
    public static function text(?string $value, int $maxChars): ?string
    {
        if ($value === null || $maxChars <= 0) {
            return null;
        }

        $value = self::validText(trim($value));

        if ($value === '') {
            return null;
        }

        // Borne le travail des expressions régulières sur un message ou une
        // URL pathologiquement longs. Quatre octets par caractère UTF-8 au
        // maximum : la valeur reste ensuite tronquée à la taille demandée.
        if ($maxChars > 0 && strlen($value) > 4 * $maxChars) {
            $value = mb_strcut($value, 0, 4 * $maxChars, 'UTF-8');
        }

        $value = self::scrub($value);

        if (mb_strlen($value) > $maxChars) {
            $marker = ' [truncated]';

            if ($maxChars <= mb_strlen($marker)) {
                return mb_substr($value, 0, $maxChars);
            }

            return mb_substr($value, 0, $maxChars - mb_strlen($marker)).$marker;
        }

        return $value;
    }

    /**
     * Relativise le chemin applicatif puis expurge et tronque la trace.
     */
    public static function trace(?string $trace, int $maxBytes): ?string
    {
        if ($trace === null || $maxBytes <= 0 || trim($trace) === '') {
            return null;
        }

        $trace = self::validText(str_replace(base_path(), '[app]', $trace));

        if ($maxBytes > 0 && strlen($trace) > 2 * $maxBytes) {
            $trace = mb_strcut($trace, 0, 2 * $maxBytes, 'UTF-8');
        }

        $trace = self::scrub($trace);

        if (strlen($trace) > $maxBytes) {
            $marker = "\n[truncated]";

            return mb_strcut($trace, 0, max(0, $maxBytes - strlen($marker)), 'UTF-8').$marker;
        }

        return $trace;
    }

    /**
     * Trace construite sans les arguments des appels : `getTraceAsString()`
     * peut inclure un mot de passe ou un jeton passé en argument quand
     * `zend.exception_ignore_args` est désactivé. Seuls les cadres (fichier,
     * ligne, fonction) sont conservés.
     */
    public static function exceptionTrace(Throwable $exception, int $maxBytes): ?string
    {
        $lines = [];

        foreach (array_slice($exception->getTrace(), 0, 50) as $index => $frame) {
            $file = is_string($frame['file'] ?? null) ? $frame['file'] : '[internal]';
            $line = is_numeric($frame['line'] ?? null) ? (int) $frame['line'] : 0;
            $function = is_string($frame['function'] ?? null) ? $frame['function'] : '{unknown}';

            if (is_string($frame['class'] ?? null) && $frame['class'] !== '') {
                $function = $frame['class'].($frame['type'] ?? '::').$function;
            }

            $lines[] = sprintf('#%d %s(%d): %s()', $index, $file, $line, $function);
        }

        if ($lines === []) {
            return null;
        }

        return self::trace(implode("\n", $lines), $maxBytes);
    }

    /**
     * Relativise le chemin d'un fichier avant stockage.
     */
    public static function file(?string $file, int $maxChars): ?string
    {
        if ($file === null) {
            return null;
        }

        return self::text(str_replace(base_path(), '[app]', $file), $maxChars);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public static function payload(array $payload, int $depth = 0): array
    {
        if ($depth > self::MAX_DEPTH) {
            return ['_truncated' => true];
        }

        $sanitized = [];
        $count = 0;

        foreach ($payload as $key => $value) {
            if ($count >= self::MAX_ITEMS) {
                $sanitized['_truncated'] = true;

                break;
            }

            $count++;

            if (is_string($key) && preg_match(self::SENSITIVE_KEY_PATTERN, $key) === 1) {
                $sanitized[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::payload($value, $depth + 1);

                continue;
            }

            if (is_string($value)) {
                $sanitized[$key] = self::text($value, self::MAX_VALUE_CHARS) ?? '';

                continue;
            }

            if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $sanitized[$key] = $value;

                continue;
            }

            if ($value instanceof UploadedFile) {
                $sanitized[$key] = '[FILE]';

                continue;
            }

            $sanitized[$key] = '[UNSERIALIZABLE]';
        }

        return $sanitized;
    }

    /**
     * @param  array<array-key, mixed>|null  $payload
     */
    public static function encode(?array $payload, int $maxBytes): ?string
    {
        if ($payload === null) {
            return null;
        }

        $encoded = json_encode(
            self::payload($payload),
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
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
     * Dernier rempart du job d'écriture : toutes les colonnes sont nettoyées,
     * complétées et bornées, même si un producteur dispatche une ligne brute.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function row(array $row): array
    {
        $maxMessageChars = (int) config('errors.max_message_chars', 2000);
        $maxTraceBytes = (int) config('errors.max_trace_bytes', 8192);
        $maxPayloadBytes = (int) config('errors.max_payload_bytes', 8192);

        $message = is_string($row['message'] ?? null) ? $row['message'] : '';
        $trace = is_string($row['trace'] ?? null) ? $row['trace'] : null;
        $file = is_string($row['file'] ?? null) ? $row['file'] : null;

        $row['level'] = self::shortString($row['level'] ?? null, 20) ?? 'error';
        $row['type'] = self::shortString($row['type'] ?? null, 120) ?? 'Throwable';
        $row['exception'] = self::shortString($row['exception'] ?? null, 255) ?? $row['type'];
        $row['message'] = self::text($message, $maxMessageChars) ?? '';
        $row['file'] = self::file($file, 500);
        $row['line'] = max(0, (int) ($row['line'] ?? 0));
        $row['trace'] = self::trace($trace, $maxTraceBytes);
        $row['request'] = self::ensure($row['request'] ?? null, $maxPayloadBytes);
        $row['user_id'] = isset($row['user_id']) && is_numeric($row['user_id'])
            ? (int) $row['user_id']
            : null;
        $row['url'] = self::text(is_string($row['url'] ?? null) ? $row['url'] : null, 1000);
        $row['request_id'] = self::shortString($row['request_id'] ?? null, 64);
        $row['fingerprint'] = self::shortString($row['fingerprint'] ?? null, 64)
            ?? hash('sha256', $row['type'].'|'.$row['file'].'|'.$row['line']);

        $now = now()->toDateTimeString();
        $occurredAt = $row['occurred_at'] ?? $now;
        $row['occurred_at'] = is_string($occurredAt) ? $occurredAt : $now;
        $row['created_at'] = is_string($row['created_at'] ?? null) ? $row['created_at'] : $now;
        $row['updated_at'] = is_string($row['updated_at'] ?? null) ? $row['updated_at'] : $now;

        return $row;
    }

    /**
     * Contexte HTTP borné : méthode, chemin, route, requête et corps.
     *
     * @return array<string, mixed>
     */
    public static function requestContext(Request $request): array
    {
        $route = $request->route();

        $body = [];

        if ($request->isJson()) {
            try {
                $body = $request->json()->all();
            } catch (Throwable) {
                $body = [];
            }
        } else {
            $body = $request->request->all();
        }

        return [
            'method' => $request->getMethod(),
            'path' => '/'.ltrim($request->path(), '/'),
            'route' => $route instanceof Route ? $route->getName() : null,
            'query' => self::payload($request->query->all()),
            'body' => self::payload($body),
        ];
    }

    /**
     * URL complète expurgée ; les paramètres sensibles sont masqués avant
     * l'encodage, la query d'origine n'est jamais recopiée.
     */
    public static function requestUrl(Request $request): ?string
    {
        $url = $request->url();
        $query = self::payload($request->query->all());

        if ($query !== []) {
            $url .= '?'.Arr::query($query);
        }

        return self::text($url, 1000);
    }

    /**
     * Remplace les motifs sensibles dans un texte libre.
     */
    private static function scrub(string $value): string
    {
        // Numéros de carte d'abord : un PAN avec espaces serait sinon
        // partiellement conservé par la règle clé/valeur.
        $value = preg_replace_callback(
            '/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/',
            static function (array $match): string {
                $digits = (string) preg_replace('/\D/', '', $match[0]);

                return self::passesLuhn($digits) ? self::REDACTED : $match[0];
            },
            $value,
        ) ?? $value;

        $value = preg_replace(
            '/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/]+=*/i',
            '$1 '.self::REDACTED,
            $value,
        ) ?? $value;

        $value = preg_replace(
            '/\b(password|passwd|pwd|secret|token|api[_-]?key|access[_-]?token|refresh[_-]?token|authorization|signature|card[_-]?number|cvv|cvc|iban|otp|pin|name)\b\s*[=:]\s*([^\s,;&]+)/i',
            '$1='.self::REDACTED,
            $value,
        ) ?? $value;

        $value = preg_replace(
            '/([a-z][a-z0-9+.-]*:\/\/)[^\/\s:@]+:[^\/\s@]+@/i',
            '$1'.self::REDACTED.'@',
            $value,
        ) ?? $value;

        $value = preg_replace(
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
            self::REDACTED,
            $value,
        ) ?? $value;

        $value = preg_replace('/\+\d[\d\s().-]{7,}\d/', self::REDACTED, $value) ?? $value;

        return $value;
    }

    private static function shortString(mixed $value, int $maxChars): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = self::validText(trim($value));

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $maxChars);
    }

    /**
     * PostgreSQL refuse les octets nuls et l'UTF-8 invalide : une exception
     * binaire ne doit pas faire échouer l'écriture du journal.
     */
    private static function validText(string $value): string
    {
        $value = str_replace("\0", '', $value);

        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        if (! function_exists('iconv')) {
            return '';
        }

        $cleaned = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

        return is_string($cleaned) ? $cleaned : '';
    }

    private static function passesLuhn(string $digits): bool
    {
        $length = strlen($digits);

        if ($length < 13 || $length > 19) {
            return false;
        }

        $sum = 0;
        $double = false;

        for ($i = $length - 1; $i >= 0; $i--) {
            $digit = (int) $digits[$i];

            if ($double) {
                $digit *= 2;

                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
            $double = ! $double;
        }

        return $sum % 10 === 0;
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

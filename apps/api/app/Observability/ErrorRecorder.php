<?php

declare(strict_types=1);

namespace App\Observability;

use App\Http\Middleware\AssignRequestId;
use App\Jobs\WriteErrorEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Point d'écriture du journal d'erreurs (ticket #56, ADR-021).
 *
 * Le handler d'exceptions appelle `record()` pour chaque exception non gérée.
 * Le contexte est préparé, borné et expurgé dans la requête, puis un job est
 * mis en file : la réponse ne paie pas l'insertion en base. Le corps est
 * plafonné et le parcours du contexte a un budget global. Les erreurs
 * attendues (validation, authentification, 4xx HTTP) ne sont pas journalisées.
 */
final class ErrorRecorder
{
    /**
     * Garde de récursion : une erreur survenue pendant l'écriture du journal
     * ne doit pas déclencher une nouvelle écriture.
     */
    private static bool $recording = false;

    /**
     * @return bool|null `false` arrête le logger brut de Laravel : le fichier
     *                   reçoit une entrée expurgée par ce service. `null` rend
     *                   la main au logger par défaut pour une exception non
     *                   journalisée.
     */
    public function record(Throwable $exception): ?bool
    {
        // Une erreur pendant l'écriture du journal ne doit ni relancer une
        // écriture, ni laisser le logger brut recopier des bindings ou un
        // message potentiellement sensible.
        if (self::$recording || $this->isJournalDatabaseFailure($exception)) {
            return false;
        }

        // Les 4xx sortis de la liste `dontReport` pour voir les 5xx ne doivent
        // pas retomber dans le logger brut : ils sont attendus et silencieux.
        if ($exception instanceof HttpExceptionInterface
            && $exception->getStatusCode() < 500) {
            return false;
        }

        $row = null;

        try {
            if (! $this->shouldRecord($exception)) {
                return null;
            }

            self::$recording = true;

            $row = $this->row($exception);

            // Le logger par défaut écrirait le message et la trace bruts, donc
            // d'éventuels secrets. On le remplace par une entrée expurgée et
            // compacte ; la trace complète reste dans `error_events`. Le canal
            // dédié `errors` est conservé 90 jours, comme la table.
            try {
                Log::channel('errors')->log($row['level'], 'errors.unhandled', [
                    'type' => $row['type'],
                    'exception' => $row['exception'],
                    'message' => $row['message'],
                    'file' => $row['file'],
                    'line' => $row['line'],
                    'trace' => $row['trace'],
                    'request_id' => $row['request_id'],
                ]);
            } catch (Throwable) {
                // Le journal en base reste la source de diagnostic.
            }

            WriteErrorEvent::dispatch([$row]);

            return false;
        } catch (Throwable $failure) {
            // Même si la file ou la base est indisponible, le fichier de log
            // reçoit les données déjà expurgées. L'exception d'origine ne
            // remplace jamais la réponse HTTP.
            try {
                Log::channel('errors')->critical('errors.dispatch_failed', array_filter([
                    'exception' => $failure::class,
                    'type' => $row['type'] ?? null,
                    'message' => $row['message'] ?? null,
                    'file' => $row['file'] ?? null,
                    'line' => $row['line'] ?? null,
                    'trace' => $row['trace'] ?? null,
                    'request_id' => $row['request_id'] ?? null,
                ], static fn (mixed $value): bool => $value !== null));
            } catch (Throwable) {
                // Dernier recours : ne jamais propager l'échec du journal.
            }

            return false;
        } finally {
            self::$recording = false;
        }
    }

    private function shouldRecord(Throwable $exception): bool
    {
        // Une `HttpResponseException` est une réponse déjà construite : elle
        // est rendue par le routeur avant le handler et n'est pas journalisée,
        // même en 5xx. Un 5xx explicite passe par `abort()` et `HttpException`.
        if ($exception instanceof HttpResponseException) {
            return false;
        }

        if ($exception instanceof ValidationException
            || $exception instanceof AuthenticationException
            || $exception instanceof AuthorizationException
            || $exception instanceof ModelNotFoundException
            || $exception instanceof RecordsNotFoundException
            || $exception instanceof BackedEnumCaseNotFoundException
            || $exception instanceof SuspiciousOperationException) {
            return false;
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode() >= 500;
        }

        return true;
    }

    /**
     * Une erreur SQL sur le journal lui-même ne doit pas créer de boucle de
     * dispatch. Elle est absorbée sans logger brut : le message d'une
     * `QueryException` interpole ses bindings, donc le contexte de la ligne
     * qui vient d'échouer.
     */
    private function isJournalDatabaseFailure(Throwable $exception): bool
    {
        return $exception instanceof QueryException
            && str_contains(strtolower($exception->getSql()), 'error_events');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Throwable $exception): array
    {
        $request = request();
        $requestIdValue = $request->attributes->get(AssignRequestId::ATTRIBUTE);
        $hasHttpContext = is_string($requestIdValue);
        $requestId = $hasHttpContext ? ErrorSanitizer::text($requestIdValue, 64) : null;

        $file = ErrorSanitizer::file($exception->getFile(), 500);
        $type = ErrorSanitizer::text(class_basename($exception), 120) ?? 'Throwable';
        $exceptionClass = ErrorSanitizer::text($exception::class, 255) ?? $type;
        $now = now()->toDateTimeString();

        return [
            'level' => $this->level($exception),
            'type' => $type,
            'exception' => $exceptionClass,
            'message' => ErrorSanitizer::text(
                $this->message($exception),
                (int) config('errors.max_message_chars', 2000),
            ) ?? '',
            'file' => $file,
            'line' => max(0, $exception->getLine()),
            'trace' => ErrorSanitizer::exceptionTrace(
                $exception,
                (int) config('errors.max_trace_bytes', 8192),
            ),
            'request' => $hasHttpContext ? $this->requestPayload($request) : null,
            'user_id' => $hasHttpContext ? $this->userId($request) : null,
            'url' => $hasHttpContext ? $this->requestUrl($request) : null,
            'request_id' => $hasHttpContext ? $requestId : null,
            'fingerprint' => hash('sha256', implode('|', [$type, (string) $file, (string) $exception->getLine()])),
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * Laravel interpole les bindings SQL dans le message d'une
     * `QueryException` : un nom, un email ou un téléphone de requête pourrait
     * donc y apparaître. On garde le SQL avec ses marqueurs et le SQLSTATE,
     * jamais les valeurs liées ni le détail du driver.
     */
    private function message(Throwable $exception): string
    {
        if ($exception instanceof QueryException) {
            $code = (string) $exception->getCode();
            $prefix = $code === ''
                ? 'Database query failed'
                : 'Database query failed (SQLSTATE '.$code.')';

            return $prefix.': '.$exception->getSql();
        }

        return $exception->getMessage();
    }

    private function requestUrl(Request $request): ?string
    {
        try {
            return ErrorSanitizer::requestUrl($request);
        } catch (Throwable) {
            return null;
        }
    }

    private function requestPayload(Request $request): ?string
    {
        try {
            return ErrorSanitizer::encode(
                ErrorSanitizer::requestContext(
                    $request,
                    (int) config('errors.max_context_bytes', 65536),
                ),
                (int) config('errors.max_payload_bytes', 8192),
            );
        } catch (Throwable) {
            return null;
        }
    }

    private function userId(Request $request): ?int
    {
        try {
            $id = $request->user()?->getAuthIdentifier();
        } catch (Throwable) {
            return null;
        }

        return is_numeric($id) ? (int) $id : null;
    }

    private function level(Throwable $exception): string
    {
        if ($exception instanceof \Error) {
            return 'critical';
        }

        if ($exception instanceof \ErrorException) {
            return in_array(
                $exception->getSeverity(),
                [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR],
                true,
            ) ? 'critical' : 'warning';
        }

        return 'error';
    }
}

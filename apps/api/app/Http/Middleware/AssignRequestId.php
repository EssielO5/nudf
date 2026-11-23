<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifiant de requête pour la corrélation et le journal d'audit (#55).
 *
 * L'identifiant entrant est repris seulement s'il est borné et sûr ; sinon un
 * ULID est généré. Il est posé sur la requête pour le journal, puis renvoyé
 * dans l'en-tête `X-Request-Id` pour que le support puisse recouper.
 */
final class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    public const ATTRIBUTE = 'request_id';

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $this->incomingId($request->headers->get(self::HEADER))
            ?? (string) Str::ulid();

        $request->attributes->set(self::ATTRIBUTE, $requestId);

        $response = $next($request);
        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }

    private function incomingId(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $value) === 1
            ? $value
            : null;
    }
}

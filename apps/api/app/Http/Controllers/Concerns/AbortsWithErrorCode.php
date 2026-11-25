<?php

namespace App\Http\Controllers\Concerns;

/**
 * Enveloppe d'erreur uniforme des routes API (ADR-005,
 * docs/annexes/error-codes.md).
 *
 * Centralise la forme `{error:{code,message,details}}` pour que les
 * garde-fous partagés et les contrôleurs ne la réassemblent pas chacun de
 * leur côté.
 */
trait AbortsWithErrorCode
{
    /**
     * Interrompt la requête avec une erreur au format du catalogue.
     *
     * @param  array<string, mixed>  $details
     */
    protected function abortWithErrorCode(string $code, string $message, int $status, array $details = []): never
    {
        abort(response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
        ], $status));
    }

    /**
     * Refus d'autorisation uniforme des routes privées (`AUTH_FORBIDDEN`).
     */
    protected function abortForbidden(): never
    {
        $this->abortWithErrorCode(
            'AUTH_FORBIDDEN',
            'Vous n\'avez pas les droits requis pour cette action.',
            403,
        );
    }
}

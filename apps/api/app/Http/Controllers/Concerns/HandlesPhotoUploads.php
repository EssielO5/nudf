<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Support\Media\ImageRejected;

/**
 * Traduction d'un refus de photo en erreur API uniforme (ticket #63).
 *
 * Le service de contrôle ne connaît pas HTTP ; le contrôleur convertit son
 * exception en `{error:{code,message,details}}` avec le statut du catalogue.
 */
trait HandlesPhotoUploads
{
    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    protected function withPhotoErrors(callable $action): mixed
    {
        try {
            return $action();
        } catch (ImageRejected $exception) {
            $this->abortWithErrorCode(
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
                $exception->details,
            );
        }
    }
}

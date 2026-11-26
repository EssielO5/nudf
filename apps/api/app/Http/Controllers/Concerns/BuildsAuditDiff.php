<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Construit le payload d'audit d'un modèle avant et après sauvegarde.
 *
 * Les valeurs passent par les casts du modèle, comme `RestaurantAuditObserver`.
 * L'appelant peut exclure un champ traité par un événement dédié (par exemple
 * `is_available` avec `dish_availability_toggled`).
 */
trait BuildsAuditDiff
{
    /**
     * @param  list<string>  $except
     * @return array<string, mixed>
     */
    protected function dirtyPayload(
        Model $model,
        bool $original,
        array $except = [],
    ): array {
        $payload = [];

        foreach (array_keys($model->getDirty()) as $field) {
            if (in_array($field, $except, true)) {
                continue;
            }

            $payload[$field] = $original
                ? $model->getOriginal($field)
                : $model->getAttribute($field);
        }

        return $payload;
    }
}

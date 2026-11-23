<?php

declare(strict_types=1);

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;

/**
 * Builder du journal d'audit (ticket #55, ADR-021).
 *
 * Les écritures massives passent par Eloquent : elles doivent être refusées
 * comme les écritures unitaires. La purge utilise `DB::table`, seule
 * exception documentée à l'append-only.
 */
final class AuditEventBuilder extends Builder
{
    public function update(array $values)
    {
        throw new \LogicException('Le journal d\'audit est append-only.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new \LogicException('Le journal d\'audit est append-only.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new \LogicException('Le journal d\'audit est append-only.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new \LogicException('Le journal d\'audit est append-only.');
    }

    public function truncate()
    {
        throw new \LogicException('Le journal d\'audit est append-only.');
    }

    public function delete()
    {
        throw new \LogicException('Le journal d\'audit est append-only.');
    }

    public function forceDelete()
    {
        throw new \LogicException('Le journal d\'audit est append-only.');
    }
}

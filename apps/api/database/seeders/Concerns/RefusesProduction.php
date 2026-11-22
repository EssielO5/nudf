<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

/**
 * Garde-fou commun aux seeders de démonstration (#49) : ils ne doivent
 * jamais s'exécuter en production, même appelés directement par
 * `db:seed --class=...`.
 */
trait RefusesProduction
{
    protected function refuseProduction(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException(
                'Les seeders de démonstration sont interdits en production.'
            );
        }
    }
}

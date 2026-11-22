<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

/**
 * Garde-fou commun aux seeders de démonstration (#49) : ils ne doivent
 * s'exécuter que sur un poste local ou dans les tests, jamais sur un
 * environnement partagé (staging, préproduction, production), même appelés
 * directement par `db:seed --class=...`.
 *
 * Liste blanche volontaire : un `APP_ENV` mal orthographié ou un nom
 * d'environnement non prévu échoue fermé.
 */
trait RefusesNonLocalEnvironment
{
    protected function guardDemoSeed(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException(sprintf(
                'Les seeders de démonstration sont interdits dans l\'environnement "%s" : local ou testing uniquement.',
                app()->environment(),
            ));
        }
    }
}

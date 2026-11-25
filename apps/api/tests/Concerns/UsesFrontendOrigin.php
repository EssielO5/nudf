<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * Origine du SPA Next pour les routes Sanctum stateful (#59).
 *
 * `EnsureFrontendRequestsAreStateful` n'ouvre une session que si l'origine
 * (ou le referer) figure dans `sanctum.stateful`. Les tests Feature simulent
 * donc le navigateur du SPA, comme le fera le formulaire web.
 */
trait UsesFrontendOrigin
{
    protected function fromFrontend(): static
    {
        return $this->withHeader('Origin', (string) config('app.frontend_url'))
            ->withCredentials();
    }
}

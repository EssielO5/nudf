<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * Épuise le budget public de lectures (300 req/min par IP, ticket #54).
 *
 * La suite partage l'IP de test : les tests qui prouvent un 429 doivent
 * d'abord consommer le quota d'une seule route de lecture, sans dupliquer la
 * boucle. Le chemin signé est accepté pour les tests du lien magique.
 */
trait ExhaustsPublicReadQuota
{
    protected function exhaustPublicReadQuota(
        string $path = '/api/v1/restaurants?per_page=1',
    ): void {
        for ($i = 0; $i < 300; $i++) {
            $this->getJson($path)
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '300');
        }
    }
}

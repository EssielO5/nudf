<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Vérifications communes des refus de validation (#47).
 *
 * Une réponse 422 doit garder l'enveloppe d'erreur du contrat et ne jamais
 * laisser fuir un détail SQL (SQLSTATE, pilote, fragment de requête).
 */
trait AssertsValidationFailure
{
    private function assertValidationFailureWithoutSqlLeak(TestResponse $response, string $field): void
    {
        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => [$field]]]);

        $body = $response->getContent();
        $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $body);
        $this->assertStringNotContainsStringIgnoringCase('pgsql', $body);
        $this->assertStringNotContainsStringIgnoringCase('select ', $body);
    }
}

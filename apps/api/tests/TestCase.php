<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Garde-fou (#89) : les tests écrivent dans la base (seed, fixtures,
     * nettoyages). Ils refusent de tourner ailleurs que sur la base dédiée,
     * pour ne jamais toucher la base de développement.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertDedicatedDatabase();
    }

    protected function assertDedicatedDatabase(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($database !== 'nudutin_test') {
            throw new RuntimeException(
                "Les tests exigent la base dédiée nudutin_test (base courante : {$database}).",
            );
        }
    }
}

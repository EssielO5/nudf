<?php

declare(strict_types=1);

namespace Tests\Feature;

use RuntimeException;
use Tests\TestCase;

/**
 * Isolation de la base de test (#89) : le garde-fou de `TestCase` refuse toute
 * base autre que `nudutin_test`.
 */
class TestDatabaseGuardTest extends TestCase
{
    public function test_suite_runs_on_the_dedicated_test_database(): void
    {
        $this->assertSame('nudutin_test', config('database.connections.pgsql.database'));
    }

    public function test_guard_refuses_another_database(): void
    {
        config(['database.connections.pgsql.database' => 'nudutin']);

        $this->expectException(RuntimeException::class);

        $this->assertDedicatedDatabase();
    }
}

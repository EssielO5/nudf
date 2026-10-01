<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

trait SeedsTestDatabase
{
    protected function migrateAndSeedOnce(): void
    {
        // Base de test dédiée (phpunit.xml : nudutin_test). Migrate SANS fresh
        // (consigne projet) + seed idempotent (seedé une seule fois).
        Artisan::call('migrate', ['--force' => true]);

        if (DB::table('restaurants')->count() === 0) {
            Artisan::call('db:seed', ['--force' => true]);
        }
    }
}

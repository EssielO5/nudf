<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Index plein de `restaurants.onboarding_reviewed_by` (ticket #60).
 *
 * La migration 000005 a créé un index partiel `WHERE ... IS NOT NULL`. Le
 * garde-fou des clés étrangères attend un index btree plein pour les nouvelles
 * clés (`ApplicationDatabaseIndexTest::test_added_foreign_key_indexes_are_full_btree`).
 * Cette migration additive remplace donc l'index partiel par un index plein,
 * sans toucher à la migration déjà appliquée.
 */
return new class extends Migration
{
    private const INDEX = 'idx_restaurants_onboarding_reviewed_by';

    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::INDEX);
        DB::statement('CREATE INDEX '.self::INDEX.' ON restaurants(onboarding_reviewed_by)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::INDEX);
        DB::statement(
            'CREATE INDEX '.self::INDEX.' ON restaurants(onboarding_reviewed_by) WHERE onboarding_reviewed_by IS NOT NULL'
        );
    }
};

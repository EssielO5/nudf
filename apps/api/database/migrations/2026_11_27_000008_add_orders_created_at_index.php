<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Index de la liste admin des commandes (ticket #75).
 *
 * Les index existants `(status, created_at)` et `(restaurant_id, created_at)`
 * servent les filtres combinés. Une période seule reste possible depuis le
 * back-office : cet index partiel, aligné sur les commandes non supprimées,
 * évite un parcours complet de la table.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX idx_orders_created_at ON orders(created_at DESC) WHERE deleted_at IS NULL',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_orders_created_at');
    }
};

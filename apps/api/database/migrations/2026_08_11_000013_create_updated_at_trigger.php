<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : déclencheur global `set_updated_at()`
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Réplique la fonction et le trigger `trg_*_updated_at` du schéma SQL
 * pour toutes les tables portant `updated_at`. Équivalent Laravel :
 * `$table->timestamps()` - mais PG ne déclenche pas automatiquement.
 *
 * Tables concernées : users, restaurants, categories, dishes, orders,
 * order_items, reviews, conversations, subscriptions, payment_gateways.
 * (favorites, messages : créés avec timestamp statique / pas d'updated_at.)
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION set_updated_at() RETURNS TRIGGER AS $$
            BEGIN
                NEW.updated_at = NOW();
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        $tables = [
            'users', 'restaurants', 'categories', 'dishes', 'orders',
            'order_items', 'reviews', 'conversations', 'subscriptions', 'payment_gateways',
        ];

        foreach ($tables as $table) {
            DB::unprepared("
                DROP TRIGGER IF EXISTS trg_{$table}_updated_at ON {$table};
                CREATE TRIGGER trg_{$table}_updated_at
                BEFORE UPDATE ON {$table}
                FOR EACH ROW
                EXECUTE FUNCTION set_updated_at();
            ");
        }
    }

    public function down(): void
    {
        $tables = [
            'users', 'restaurants', 'categories', 'dishes', 'orders',
            'order_items', 'reviews', 'conversations', 'subscriptions', 'payment_gateways',
        ];

        foreach ($tables as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS trg_{$table}_updated_at ON {$table}");
        }

        DB::unprepared('DROP FUNCTION IF EXISTS set_updated_at()');
    }
};

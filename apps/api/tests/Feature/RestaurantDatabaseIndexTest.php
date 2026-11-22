<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Index attendus du socle public (#47).
 *
 * Les colonnes de filtre de la liste et les clés étrangères des tables
 * applicatives doivent avoir un index utilisable. Les tables vendor
 * (permissions, activité, médias) sont hors périmètre.
 */
class RestaurantDatabaseIndexTest extends TestCase
{
    use SeedsTestDatabase;

    /** @var list<string> */
    private const APPLICATION_TABLES = [
        'restaurants',
        'categories',
        'dishes',
        'orders',
        'order_items',
        'reviews',
        'favorites',
        'conversations',
        'messages',
        'subscriptions',
        'payment_gateways',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_public_filter_columns_have_an_index(): void
    {
        $indexes = $this->indexDefinitions();

        foreach ([
            'idx_restaurants_city',
            'idx_restaurants_cuisine',
            'idx_restaurants_price_range',
            'idx_restaurants_menu_updated_at',
            'idx_restaurants_active',
        ] as $index) {
            $this->assertArrayHasKey($index, $indexes, "Index de filtre manquant : {$index}.");
        }

        // `is_verified` n'a pas d'index seul : le filtre réel s'exécute
        // toujours avec `is_active = true`, couvert par cet index composite.
        $this->assertStringContainsString('is_active, is_verified', $indexes['idx_restaurants_active']);
    }

    public function test_every_application_foreign_key_has_a_leading_index(): void
    {
        $foreignKeys = DB::select(<<<'SQL'
            SELECT c.conrelid::regclass::text AS table_name, a.attname AS column_name
            FROM pg_constraint c
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
            WHERE c.contype = 'f'
              AND array_length(c.conkey, 1) = 1
            ORDER BY 1, 2
        SQL);

        $indexed = DB::select(<<<'SQL'
            SELECT i.indrelid::regclass::text AS table_name, a.attname AS column_name
            FROM pg_index i
            JOIN pg_class t ON t.oid = i.indrelid
            JOIN pg_namespace n ON n.oid = t.relnamespace
            JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = (i.indkey::smallint[])[0]
            WHERE i.indisvalid AND n.nspname = 'public'
        SQL);

        $covered = [];
        foreach ($indexed as $row) {
            $covered[$row->table_name.'.'.$row->column_name] = true;
        }

        $missing = [];
        foreach ($foreignKeys as $row) {
            if (! in_array($row->table_name, self::APPLICATION_TABLES, true)) {
                continue;
            }

            $key = $row->table_name.'.'.$row->column_name;
            if (! isset($covered[$key])) {
                $missing[] = $key;
            }
        }

        $this->assertSame([], $missing, 'Clés étrangères sans index : '.implode(', ', $missing));
    }

    /**
     * @return array<string, string>
     */
    private function indexDefinitions(): array
    {
        $definitions = [];

        foreach (DB::select("SELECT indexname, indexdef FROM pg_indexes WHERE schemaname = 'public'") as $row) {
            $definitions[$row->indexname] = $row->indexdef;
        }

        return $definitions;
    }
}

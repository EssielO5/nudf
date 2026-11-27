<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Index attendus du socle public (#47).
 *
 * Les colonnes de filtre de la liste et les clés étrangères des tables
 * applicatives doivent avoir un index btree utilisable. Seules les tables
 * vendor de permissions sont exclues : toute nouvelle table applicative est
 * contrôlée automatiquement.
 */
class ApplicationDatabaseIndexTest extends TestCase
{
    use SeedsTestDatabase;

    /** @var list<string> */
    private const NON_APPLICATION_TABLES = [
        'model_has_permissions',
        'model_has_roles',
        'role_has_permissions',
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

    public function test_added_foreign_key_indexes_are_full_btree(): void
    {
        $indexes = $this->indexDefinitions();

        foreach ([
            'idx_favorites_restaurant',
            'idx_messages_sender',
            'idx_restaurants_onboarding_reviewed_by',
        ] as $index) {
            $this->assertArrayHasKey($index, $indexes, "Index de clé étrangère manquant : {$index}.");
            $this->assertStringContainsString('USING btree', $indexes[$index]);
            $this->assertStringNotContainsString(' WHERE ', $indexes[$index]);
        }
    }

    public function test_orders_idempotency_key_has_a_partial_unique_index(): void
    {
        $indexes = $this->indexDefinitions();

        $this->assertArrayHasKey('orders_idempotency_key_unique', $indexes);
        $this->assertStringContainsString(
            'UNIQUE INDEX',
            $indexes['orders_idempotency_key_unique'],
        );
        $this->assertStringContainsString(
            'WHERE (idempotency_key IS NOT NULL)',
            $indexes['orders_idempotency_key_unique'],
        );
    }

    public function test_orders_created_at_has_a_partial_index_for_admin_lists(): void
    {
        $indexes = $this->indexDefinitions();

        $this->assertArrayHasKey('idx_orders_created_at', $indexes);
        $this->assertStringContainsString('created_at', $indexes['idx_orders_created_at']);
        $this->assertStringContainsString(
            'WHERE (deleted_at IS NULL)',
            $indexes['idx_orders_created_at'],
        );
    }

    public function test_users_phone_has_a_partial_unique_index(): void
    {
        $indexes = $this->indexDefinitions();

        $this->assertArrayHasKey('users_phone_unique', $indexes);
        $this->assertStringContainsString('UNIQUE INDEX', $indexes['users_phone_unique']);
        $this->assertStringContainsString('WHERE (phone IS NOT NULL)', $indexes['users_phone_unique']);
    }

    public function test_users_email_has_a_case_insensitive_unique_index(): void
    {
        $indexes = $this->indexDefinitions();

        $this->assertArrayHasKey('users_email_lower_unique', $indexes);
        $this->assertStringContainsString('UNIQUE INDEX', $indexes['users_email_lower_unique']);
        $this->assertStringContainsString('lower', $indexes['users_email_lower_unique']);
    }

    public function test_every_application_foreign_key_has_a_leading_btree_index(): void
    {
        $foreignKeys = DB::select(<<<'SQL'
            SELECT c.conrelid::regclass::text AS table_name, a.attname AS column_name
            FROM pg_constraint c
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
            WHERE c.contype = 'f'
              AND array_length(c.conkey, 1) = 1
            ORDER BY 1, 2
        SQL);

        $foreignKeyKeys = array_map(
            static fn (object $row): string => $row->table_name.'.'.$row->column_name,
            $foreignKeys,
        );

        // Garde-fou de la garde : une requête qui ne rendrait aucune ligne ne
        // doit pas faire passer le test à vide.
        $this->assertContains('restaurants.owner_id', $foreignKeyKeys);
        $this->assertContains('favorites.restaurant_id', $foreignKeyKeys);
        $this->assertContains('messages.sender_id', $foreignKeyKeys);

        $indexed = DB::select(<<<'SQL'
            SELECT i.indrelid::regclass::text AS table_name, a.attname AS column_name
            FROM pg_index i
            JOIN pg_class t ON t.oid = i.indrelid
            JOIN pg_class idx ON idx.oid = i.indexrelid
            JOIN pg_am am ON am.oid = idx.relam
            JOIN pg_namespace n ON n.oid = t.relnamespace
            JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = (i.indkey::smallint[])[0]
            WHERE i.indisvalid AND n.nspname = 'public' AND am.amname = 'btree'
        SQL);

        $covered = [];
        foreach ($indexed as $row) {
            $covered[$row->table_name.'.'.$row->column_name] = true;
        }

        $missing = [];
        foreach ($foreignKeys as $row) {
            if (in_array($row->table_name, self::NON_APPLICATION_TABLES, true)) {
                continue;
            }

            $key = $row->table_name.'.'.$row->column_name;
            if (! isset($covered[$key])) {
                $missing[] = $key;
            }
        }

        $this->assertSame([], $missing, 'Clés étrangères sans index btree : '.implode(', ', $missing));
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

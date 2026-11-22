<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : index du socle public (ticket #47).
 *
 * Audit des requêtes de la liste, de la fiche et du menu :
 * - `price_range` est un filtre public exact sans index dédié ;
 * - PostgreSQL n'indexe pas automatiquement le côté référençant d'une clé
 *   étrangère : `favorites.restaurant_id` et `messages.sender_id` manquaient.
 *
 * `is_verified` n'a pas d'index seul : le filtre public s'exécute toujours
 * avec `is_active = true`, déjà couvert par `idx_restaurants_active`.
 * `menu_updated_at` est déjà indexé depuis ADR-010.
 */
return new class extends Migration
{
    /**
     * CREATE INDEX CONCURRENTLY ne peut pas s'exécuter dans une transaction.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        // Un build CONCURRENTLY interrompu laisse un index invalide qui
        // bloquerait le rejeu : on repart d'un nom propre avant chaque création.
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS idx_restaurants_price_range');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS idx_favorites_restaurant');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS idx_messages_sender');

        DB::statement('CREATE INDEX CONCURRENTLY idx_restaurants_price_range ON restaurants(price_range) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX CONCURRENTLY idx_favorites_restaurant    ON favorites(restaurant_id)');
        DB::statement('CREATE INDEX CONCURRENTLY idx_messages_sender         ON messages(sender_id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_messages_sender');
        DB::statement('DROP INDEX IF EXISTS idx_favorites_restaurant');
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_price_range');
    }
};

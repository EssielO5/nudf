<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : instantané du nom du plat (ADR-028, ticket #72).
 *
 * Une ligne de commande garde le nom et le prix du plat au moment de la
 * commande. Une modification ou un retrait ultérieur du menu ne change donc
 * jamais l'historique d'une commande. Le prix existe déjà dans
 * `order_items.unit_price`; cette migration ajoute le nom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('dish_name', 180)->nullable()->after('dish_id');
        });

        DB::statement(<<<'SQL'
            UPDATE order_items
            SET dish_name = COALESCE(
                (SELECT dishes.name FROM dishes WHERE dishes.id = order_items.dish_id),
                'Plat supprimé'
            )
            WHERE dish_name IS NULL
        SQL);

        DB::statement('ALTER TABLE order_items ALTER COLUMN dish_name SET NOT NULL');
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('dish_name');
        });
    }
};

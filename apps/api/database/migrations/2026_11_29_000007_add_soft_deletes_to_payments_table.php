<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : soft delete des tentatives de paiement (#82).
 *
 * La règle projet impose `timestamps` et soft delete sur les tables métier.
 * L'index partiel de tentative active exclut désormais les lignes supprimées
 * logiquement, pour qu'une ancienne tentative archivée ne bloque pas une
 * nouvelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->softDeletes();
        });

        DB::statement('DROP INDEX IF EXISTS payments_one_active_per_order');
        DB::statement("
            CREATE UNIQUE INDEX payments_one_active_per_order
            ON payments(order_id)
            WHERE status IN ('pending', 'approved') AND deleted_at IS NULL
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_one_active_per_order');
        DB::statement("
            CREATE UNIQUE INDEX payments_one_active_per_order
            ON payments(order_id)
            WHERE status IN ('pending', 'approved')
        ");

        Schema::table('payments', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

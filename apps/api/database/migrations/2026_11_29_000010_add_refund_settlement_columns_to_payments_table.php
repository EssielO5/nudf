<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration additive : moyen réel et reversement des paiements (ticket #84).
 *
 * `method` est renseigné par la lecture du prestataire, jamais par le client.
 * `settlement_id` rattache un paiement à un seul reversement ; NULL signifie
 * qu'il reste à reverser. Aucune donnée carte n'est ajoutée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('method', 30)->nullable()->after('provider_reference');
            $table->foreignId('settlement_id')
                ->nullable()
                ->after('method')
                ->constrained('settlements')
                ->nullOnDelete();
            $table->index('settlement_id');
        });

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT chk_payments_method
            CHECK (method IS NULL OR method IN ('mtn_mobile_money', 'moov_money', 'celtiis_cash', 'card', 'other'))
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS chk_payments_method');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('settlement_id');
            $table->dropColumn('method');
        });
    }
};

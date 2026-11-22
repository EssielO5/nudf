<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : agregats quotidiens par restaurant (ticket #48).
 *
 * Recalculables depuis `analytics_events` par la commande
 * `analytics:aggregate`. Montants en centimes XOF (ADR-004). La contrainte
 * d'unicite (restaurant, date) rend l'agregation idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('orders')->default(0);
            $table->unsignedBigInteger('revenue')->default(0);
            $table->timestamps();

            $table->unique(['restaurant_id', 'date'], 'ux_restaurant_daily_stats_restaurant_date');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE restaurant_daily_stats
            ADD CONSTRAINT chk_restaurant_daily_stats_non_negative
            CHECK (views >= 0 AND clicks >= 0 AND orders >= 0 AND revenue >= 0)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_daily_stats');
    }
};

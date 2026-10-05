<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : mini-stats restaurateur (ADR-013).
 *
 * Compteurs dénormalisés (pas de table d'events, pas de PII) : vues fiche
 * (`show`) + clics (`POST .../click`, fire-and-forget). DEFAULT 0 pour les
 * lignes existantes. Pas d'index (jamais filtrés/triés).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->integer('views_count')->default(0)->after('rating_count');
            $table->integer('clicks_count')->default(0)->after('views_count');
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn(['views_count', 'clicks_count']);
        });
    }
};

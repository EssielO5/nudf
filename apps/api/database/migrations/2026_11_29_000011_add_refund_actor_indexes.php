<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index des acteurs de remboursement et de reversement (ticket #84).
 *
 * Chaque clé étrangère applicative porte un index btree en tête, comme le
 * reste du schéma (revue #82). Les suppressions d'utilisateurs ne doivent pas
 * balayer les tables refunds et settlements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->index('requested_by');
            $table->index('processed_by');
        });

        Schema::table('settlements', function (Blueprint $table) {
            $table->index('recorded_by');
        });
    }

    public function down(): void
    {
        Schema::table('settlements', function (Blueprint $table) {
            $table->dropIndex(['recorded_by']);
        });

        Schema::table('refunds', function (Blueprint $table) {
            $table->dropIndex(['processed_by']);
            $table->dropIndex(['requested_by']);
        });
    }
};

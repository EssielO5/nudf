<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motif de refus ou d'annulation d'une commande (ticket #73, ADR-028).
 *
 * Le motif est affiché au client dans le suivi. Il reste sur la commande après
 * la transition ; l'historique complet vit dans `order_status_events`. Aucune
 * migration appliquée n'est modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('cancellation_reason', 500)->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('cancellation_reason');
        });
    }
};

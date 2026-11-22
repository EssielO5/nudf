<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : journal d'evenements d'analyse (ticket #48).
 *
 * Evenements append-only, rattaches a un restaurant. Aucune donnee
 * personnelle, adresse IP ni token : seules des metadonnees utiles a
 * l'agregation sont conservees (cible du clic, montant, statut).
 *
 * L'index unique partiel rend idempotents les evenements de cycle de vie
 * (creation de commande, paiement reussi, remboursement) : un rejeu ou un
 * double webhook ne cree pas de doublon.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('subject_type', 20)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['restaurant_id', 'occurred_at'], 'idx_analytics_events_restaurant_date');
            $table->index(['type', 'occurred_at'], 'idx_analytics_events_type_date');
            $table->index(['subject_type', 'subject_id'], 'idx_analytics_events_subject');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX ux_analytics_events_lifecycle
            ON analytics_events (restaurant_id, subject_type, subject_id, type)
            WHERE subject_id IS NOT NULL
              AND type IN ('order_created', 'payment_succeeded', 'payment_refunded')
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ux_analytics_events_lifecycle');
        Schema::dropIfExists('analytics_events');
    }
};

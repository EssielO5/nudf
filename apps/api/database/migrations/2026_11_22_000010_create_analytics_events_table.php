<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : journal d'événements d'analyse (ticket #48).
 *
 * Événements append-only, rattachés à un restaurant. Aucune donnée
 * personnelle, adresse IP ni token : seules des métadonnées utiles à
 * l'agrégation sont conservées (cible du clic, montant, statut).
 *
 * L'index unique partiel rend idempotents les événements de cycle de vie
 * (création de commande, paiement réussi, remboursement) : un rejeu ou un
 * double webhook ne crée pas de doublon.
 *
 * Le restaurant ne peut pas être supprimé physiquement tant que son journal
 * existe (`restrictOnDelete`) : l'append-only ne doit pas être contourné par
 * une suppression en cascade. Le soft delete reste possible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->restrictOnDelete();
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

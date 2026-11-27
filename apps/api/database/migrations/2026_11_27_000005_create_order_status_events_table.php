<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des transitions de commande (ticket #73, ADR-028).
 *
 * Chaque transition porte son action métier, le statut avant et après,
 * l'acteur (client, restaurant ou système) et un motif facultatif. Les
 * identifiants d'acteur ne sont pas des clés étrangères : l'historique doit
 * survivre à l'anonymisation ou à la suppression du compte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->index(['order_id', 'id'], 'idx_order_status_events_order');
            $table->index(['to_status', 'created_at'], 'idx_order_status_events_status_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_events');
    }
};

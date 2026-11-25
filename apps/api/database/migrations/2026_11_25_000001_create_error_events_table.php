<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'erreurs (ticket #56, ADR-021).
 *
 * Aucune clé étrangère : l'utilisateur peut être anonymisé ou supprimé sans
 * effacer l'erreur. Les traces sont tronquées et les données sensibles sont
 * expurgées par `ErrorSanitizer` avant l'insertion. Les index couvrent la
 * date, le niveau, le type d'exception et le regroupement des erreurs
 * répétées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_events', function (Blueprint $table) {
            $table->id();
            $table->string('level', 20);
            $table->string('type', 120);
            $table->string('exception', 255);
            $table->text('message');
            $table->string('file', 500)->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->text('trace')->nullable();
            $table->jsonb('request')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('url', 1000)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->string('fingerprint', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index('occurred_at', 'idx_error_events_occurred_at');
            $table->index('level', 'idx_error_events_level');
            $table->index('type', 'idx_error_events_type');
            $table->index(['fingerprint', 'occurred_at'], 'idx_error_events_fingerprint_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_events');
    }
};

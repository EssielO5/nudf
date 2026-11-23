<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'audit métier append-only (ticket #55, ADR-021).
 *
 * Aucune clé étrangère : le journal doit survivre à la suppression ou à
 * l'anonymisation d'un acteur, d'un restaurant ou d'une commande. Les
 * identifiants restent des références historiques, jamais des cascades.
 *
 * Les payloads `before` et `after` sont bornés par le service d'écriture
 * (`audit.max_payload_bytes`) et expurgés des secrets avant insertion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 30);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('type', 80);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index('occurred_at', 'idx_audit_events_occurred_at');
            $table->index(['type', 'occurred_at'], 'idx_audit_events_type_date');
            $table->index(['subject_type', 'subject_id'], 'idx_audit_events_subject');
            $table->index(['actor_type', 'actor_id'], 'idx_audit_events_actor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};

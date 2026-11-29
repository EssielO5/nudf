<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : payment_events (ticket #82, ADR-032).
 *
 * Journal des webhooks reçus. L'identifiant d'événement du prestataire est
 * unique par prestataire : un rejeu ne crée pas de seconde ligne et ne
 * retraite rien. Le payload stocké est déjà expurgé par l'adaptateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->cascadeOnDelete();
            $table->string('provider', 40)->default('fedapay');
            $table->string('provider_event_id', 120);
            $table->string('event_type', 80);
            $table->string('provider_reference', 120)->nullable();
            $table->string('merchant_reference', 80)->nullable();
            $table->string('status', 20)->nullable();
            $table->integer('amount')->nullable();
            $table->char('currency', 3)->nullable();
            $table->jsonb('payload');
            $table->string('rejection_reason', 80)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_event_id']);
            $table->index('merchant_reference');
        });

        DB::statement("
            ALTER TABLE payment_events
            ADD CONSTRAINT chk_payment_events_status
            CHECK (status IS NULL OR status IN ('pending', 'approved', 'declined', 'cancelled', 'expired', 'refunded'))
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : refunds (ticket #84, ADR-019).
 *
 * Une demande de remboursement par paiement, avec son motif et son montant.
 * MTN suit le canal automatique, les autres moyens le canal manuel. La clé
 * d'idempotence est stockée sous forme d'empreinte unique : un rejeu ne peut
 * pas créer un second remboursement. Aucune donnée carte n'est stockée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->string('reference', 80)->unique();
            $table->char('idempotency_key_hash', 64)->unique();
            $table->string('status', 20);
            $table->string('channel', 20);
            $table->string('method', 30);
            $table->integer('amount');
            $table->char('currency', 3)->default('XOF');
            $table->string('reason', 500);
            $table->string('provider_reference', 120)->nullable();
            $table->string('failure_reason', 80)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['payment_id', 'created_at']);
            $table->index('status');
        });

        DB::statement("
            ALTER TABLE refunds
            ADD CONSTRAINT chk_refunds_status
            CHECK (status IN ('processing', 'manual', 'completed', 'failed'))
        ");
        DB::statement("
            ALTER TABLE refunds
            ADD CONSTRAINT chk_refunds_channel
            CHECK (channel IN ('automatic', 'manual'))
        ");
        DB::statement("
            ALTER TABLE refunds
            ADD CONSTRAINT chk_refunds_method
            CHECK (method IN ('mtn_mobile_money', 'moov_money', 'celtiis_cash', 'card', 'other'))
        ");
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT chk_refunds_amount_positive CHECK (amount > 0)');
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT chk_refunds_currency_xof CHECK (currency = 'XOF')");
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};

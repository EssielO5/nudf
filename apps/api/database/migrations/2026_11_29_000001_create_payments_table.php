<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : payments (ticket #82, ADR-032).
 *
 * Une ligne par tentative de paiement. Le montant et la devise sont toujours
 * recopiés depuis la commande par le serveur. `merchant_reference` est unique
 * et transmise au prestataire ; l'index partiel n'autorise qu'une tentative
 * active (`pending` ou `approved`) par commande.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('provider', 40)->default('fedapay');
            $table->string('merchant_reference', 80)->unique();
            $table->string('provider_reference', 120)->nullable();
            $table->string('status', 20)->default('pending');
            $table->integer('amount');
            $table->char('currency', 3)->default('XOF');
            $table->string('checkout_url', 2048)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('refund_required_at')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT chk_payments_status
            CHECK (status IN ('pending', 'approved', 'declined', 'cancelled', 'expired', 'refunded'))
        ");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount_positive CHECK (amount > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT chk_payments_currency_xof CHECK (currency = 'XOF')");
        DB::statement('
            CREATE UNIQUE INDEX payments_provider_reference_unique
            ON payments(provider, provider_reference)
            WHERE provider_reference IS NOT NULL
        ');
        DB::statement("
            CREATE UNIQUE INDEX payments_one_active_per_order
            ON payments(order_id)
            WHERE status IN ('pending', 'approved')
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_one_active_per_order');
        DB::statement('DROP INDEX IF EXISTS payments_provider_reference_unique');
        Schema::dropIfExists('payments');
    }
};

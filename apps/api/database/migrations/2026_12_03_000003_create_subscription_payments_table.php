<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : subscription_payments (mode démo, ADR-035).
 *
 * Une ligne par paiement d'abonnement restaurateur. Le montant et la devise
 * sont recopiés du plan par le serveur, en centimes XOF. Additive : aucune
 * table existante n'est modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('provider', 40);
            $table->string('merchant_reference', 80)->unique();
            $table->string('status', 20)->default('pending');
            $table->integer('amount');
            $table->char('currency', 3)->default('XOF');
            $table->string('method', 30)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restaurant_id', 'plan_id', 'status'], 'idx_subscription_payments_lookup');
            $table->index('subscription_id');
            $table->index('plan_id');
        });

        DB::statement("ALTER TABLE subscription_payments ADD CONSTRAINT chk_subscription_payments_status CHECK (status IN ('pending', 'approved', 'declined'))");
        DB::statement('ALTER TABLE subscription_payments ADD CONSTRAINT chk_subscription_payments_amount CHECK (amount > 0)');
        DB::statement("ALTER TABLE subscription_payments ADD CONSTRAINT chk_subscription_payments_currency CHECK (currency = 'XOF')");
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};

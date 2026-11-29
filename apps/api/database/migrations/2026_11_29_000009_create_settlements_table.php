<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : settlements (ticket #84, ADR-019).
 *
 * Un reversement restaurant enregistre le brut, les frais FedaPay et le net.
 * Les frais viennent de la configuration, jamais d'une valeur en dur. Le
 * rattachement des paiements se fait par `payments.settlement_id` (migration
 * suivante) : un paiement ne peut entrer que dans un seul reversement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('reference', 80)->unique();
            $table->integer('gross_amount');
            $table->integer('fee_amount');
            $table->integer('net_amount');
            $table->char('currency', 3)->default('XOF');
            $table->unsignedInteger('payment_count');
            $table->date('period_start');
            $table->date('period_end');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restaurant_id', 'created_at']);
        });

        DB::statement('ALTER TABLE settlements ADD CONSTRAINT chk_settlements_gross_nonnegative CHECK (gross_amount >= 0)');
        DB::statement('ALTER TABLE settlements ADD CONSTRAINT chk_settlements_fee_nonnegative CHECK (fee_amount >= 0)');
        DB::statement('ALTER TABLE settlements ADD CONSTRAINT chk_settlements_net_nonnegative CHECK (net_amount >= 0)');
        DB::statement('ALTER TABLE settlements ADD CONSTRAINT chk_settlements_net_consistent CHECK (net_amount = gross_amount - fee_amount)');
        DB::statement('ALTER TABLE settlements ADD CONSTRAINT chk_settlements_payment_count CHECK (payment_count > 0)');
        DB::statement('ALTER TABLE settlements ADD CONSTRAINT chk_settlements_period CHECK (period_end >= period_start)');
        DB::statement("ALTER TABLE settlements ADD CONSTRAINT chk_settlements_currency_xof CHECK (currency = 'XOF')");
    }

    public function down(): void
    {
        Schema::dropIfExists('settlements');
    }
};

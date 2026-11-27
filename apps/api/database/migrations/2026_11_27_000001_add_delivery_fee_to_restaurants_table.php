<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : frais de livraison du restaurant (ADR-028, ticket #72).
 *
 * ADR-028 fixe `restaurants.delivery_fee` au montant en centimes XOF que le
 * restaurant facture pour sa propre livraison. Nùdutin ne prend aucune
 * commission. La valeur vaut 0 par défaut : le retrait ne facture jamais de
 * frais et un restaurant qui ne livre pas n'a rien à configurer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table): void {
            $table->integer('delivery_fee')->default(0)->after('price_range');
        });

        DB::statement('ALTER TABLE restaurants ADD CONSTRAINT chk_restaurants_delivery_fee_non_negative CHECK (delivery_fee >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE restaurants DROP CONSTRAINT IF EXISTS chk_restaurants_delivery_fee_non_negative');
        Schema::table('restaurants', function (Blueprint $table): void {
            $table->dropColumn('delivery_fee');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : orders.paid_at (ticket #82, ADR-032).
 *
 * Date du premier succès de paiement d'une commande en ligne. Elle sert de
 * point de départ au délai d'acceptation et à la visibilité restaurant, sans
 * renommer ni étendre l'ENUM payment_status historique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('cancelled_at');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['paid_at']);
            $table->dropColumn('paid_at');
        });
    }
};

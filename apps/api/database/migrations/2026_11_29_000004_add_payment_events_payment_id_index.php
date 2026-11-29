<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : index de la clé étrangère payment_events.payment_id (#82).
 *
 * La contrainte de clé étrangère ne crée pas d'index PostgreSQL. Le journal
 * des webhooks est lu par paiement pour l'audit et le support, et la règle
 * projet exige un index sur chaque FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_events', function (Blueprint $table) {
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('payment_events', function (Blueprint $table) {
            $table->dropIndex(['payment_id']);
        });
    }
};

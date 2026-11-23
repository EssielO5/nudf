<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index de lecture par date du journal d'analyse (ticket #48).
 *
 * L'agrégation charge les événements d'une journée par plage d'horodatage :
 * cet index évite un scan complet quand le journal grossit. Il est additif et
 * n'affecte pas les index existants par restaurant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics_events', function (Blueprint $table) {
            $table->index('occurred_at', 'idx_analytics_events_occurred_at');
        });
    }

    public function down(): void
    {
        Schema::table('analytics_events', function (Blueprint $table) {
            $table->dropIndex('idx_analytics_events_occurred_at');
        });
    }
};

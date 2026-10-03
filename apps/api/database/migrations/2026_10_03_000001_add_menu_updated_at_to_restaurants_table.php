<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : restaurants.menu_updated_at (ADR-010).
 *
 * Dernière vérification EXPLICITE du menu par le restaurateur (lien magique).
 * NULL = jamais vérifié. Posée uniquement par action métier, jamais par
 * migration/seed de prod (les seeders de dev utilisent des dates échelonnées
 * documentées). Ne pas confondre avec `updated_at` (trigger auto).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->timestamp('menu_updated_at')->nullable()->after('updated_at');
            $table->index('menu_updated_at', 'idx_restaurants_menu_updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropIndex('idx_restaurants_menu_updated_at');
            $table->dropColumn('menu_updated_at');
        });
    }
};

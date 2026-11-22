<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : variantes visuelles des fiches et des menus (#50).
 *
 * Deux champs additifs, contrôlés par une liste fermée côté base :
 * - card_variant : standard, featured, compact ;
 * - menu_variant : sections, columns, accordion.
 *
 * Défauts sûrs : une fiche créée sans choix reste lisible dans la mise en page
 * historique (carte standard, menu en sections). Aucun index : les variantes
 * sont lues avec la fiche, jamais filtrées en SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->string('card_variant', 20)->default('standard')->after('is_demo');
            $table->string('menu_variant', 20)->default('sections')->after('card_variant');
        });

        DB::statement(
            "ALTER TABLE restaurants ADD CONSTRAINT restaurants_card_variant_check
             CHECK (card_variant IN ('standard', 'featured', 'compact'))"
        );
        DB::statement(
            "ALTER TABLE restaurants ADD CONSTRAINT restaurants_menu_variant_check
             CHECK (menu_variant IN ('sections', 'columns', 'accordion'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE restaurants DROP CONSTRAINT IF EXISTS restaurants_card_variant_check');
        DB::statement('ALTER TABLE restaurants DROP CONSTRAINT IF EXISTS restaurants_menu_variant_check');

        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn(['card_variant', 'menu_variant']);
        });
    }
};

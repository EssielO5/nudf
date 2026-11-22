<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : restaurants.is_demo (ticket #49).
 *
 * Marque une fiche issue du jeu de démonstration. Les notes de ces fiches sont
 * fictives : elles restent exposées à l'API pour la démo, mais ne doivent
 * jamais produire d'`aggregateRating` JSON-LD (déjà garanti côté web).
 *
 * Défaut `false` : une fiche réelle créée plus tard n'est pas marquée par
 * erreur. Drapeau porté par le restaurant, pas de table dédiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};

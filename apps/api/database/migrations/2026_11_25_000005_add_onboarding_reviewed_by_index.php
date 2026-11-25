<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Index de la clé étrangère `restaurants.onboarding_reviewed_by` (ticket #60).
 *
 * Migration additive : la colonne a été livrée par
 * `2026_11_25_000004_add_onboarding_status_to_restaurants_table`, déjà
 * appliquée. L'index manquant est ajouté ici, jamais en modifiant la
 * migration précédente.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            CREATE INDEX idx_restaurants_onboarding_reviewed_by
            ON restaurants(onboarding_reviewed_by)
            WHERE onboarding_reviewed_by IS NOT NULL
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_onboarding_reviewed_by');
    }
};

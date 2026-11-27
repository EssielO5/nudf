<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : téléphone de contact nullable pour l'anonymisation (ADR-028).
 *
 * Une commande invitée conserve son téléphone le temps de la rétention
 * (`orders:anonymize`). Au-delà, les champs personnels sont effacés ; la
 * commande et ses montants restent la pièce comptable. Aucune migration
 * appliquée n'est modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders ALTER COLUMN delivery_phone DROP NOT NULL');
    }

    public function down(): void
    {
        $anonymous = DB::table('orders')
            ->whereNull('delivery_phone')
            ->exists();

        if ($anonymous) {
            throw new RuntimeException(
                'Retour arrière refusé : des commandes invitées sont anonymisées (téléphone nul).',
            );
        }

        DB::statement('ALTER TABLE orders ALTER COLUMN delivery_phone SET NOT NULL');
    }
};

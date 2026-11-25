<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Identifiant de connexion téléphone (ticket #59).
 *
 * Index unique partiel : deux comptes ne peuvent pas partager un téléphone,
 * mais plusieurs comptes sans téléphone restent autorisés (valeur NULL).
 * Additif : aucune migration appliquée n'est modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS users_phone_unique ON users (phone) WHERE phone IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_phone_unique');
    }
};

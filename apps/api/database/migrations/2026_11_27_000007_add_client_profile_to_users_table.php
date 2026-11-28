<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compte client et préférences (ticket #74, ADR-030).
 *
 * Un client peut s'inscrire avec un email, un téléphone, ou les deux : la
 * colonne `email` devient nullable et l'unicité existante reste valable
 * (PostgreSQL autorise plusieurs NULL dans un index unique). `locale` garde la
 * préférence de langue du compte, jamais la géolocalisation (ADR-002).
 *
 * Migration additive : aucune migration appliquée n'est modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ALTER COLUMN email DROP NOT NULL');

        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->default('fr')->after('phone');
        });
    }

    public function down(): void
    {
        // Un compte sans email ne peut pas revenir à l'ancien schéma NOT NULL :
        // on lui pose un identifiant local inerte, jamais utilisé pour la
        // connexion, avant de restaurer la contrainte.
        DB::table('users')
            ->whereNull('email')
            ->update(['email' => DB::raw("CONCAT('client-', id, '@invalid.local')")]);

        DB::statement('ALTER TABLE users ALTER COLUMN email SET NOT NULL');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};

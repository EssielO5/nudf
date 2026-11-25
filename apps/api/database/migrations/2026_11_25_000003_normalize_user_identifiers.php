<?php

declare(strict_types=1);

use App\Support\UserIdentifierNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Identifiants historiques et unicité insensible à la casse (revue #59).
 *
 * Les emails sont ramenés en minuscules et les téléphones au format canonique
 * avant l'ajout d'un index unique fonctionnel sur `lower(email)`. L'index
 * `users_email_unique` existant reste en place : il protège déjà l'égalité
 * exacte, le nouveau protège les variantes de casse.
 *
 * La normalisation des données n'est pas réversible ; `down()` ne retire que
 * l'index. Une collision canonique fait échouer la transaction et doit être
 * résolue manuellement, jamais fusionnée à l'aveugle. Un lien de vérification
 * encore en cours pour une adresse à casse mixte peut devenir invalide : le
 * renvoi depuis la page de vérification reste disponible.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            UserIdentifierNormalizer::normalizeAll();

            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS users_email_lower_unique ON users (lower(email))',
            );
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
    }
};

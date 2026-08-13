<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : users
 * Source    : docs/annexes/schema-v1.sql (ADR-004, désormais ARCHIVE)
 *
 * Note : cette migration étend la migration Laravel par défaut
 * (0001_01_01_000000_create_users_table.php) en ajoutant :
 *   - phone, role (user_role ENUM), phone_verified_at, deleted_at
 *   - contrainte role par défaut 'client' (DBA)
 *
 * Elle crée EN OUTRE les extensions PostgreSQL (postgis, uuid-ossp, pgcrypto)
 * qui étaient autrefois chargées via docs/annexes/schema-v1.sql monté dans
 * /docker-entrypoint-initdb.d/ (cf. docker-compose.yml). Cet auto-chargement
 * est désormais DÉSACTIVÉ : les migrations Laravel sont la source de vérité
 * applicative unique. Tout démarrage de base se fait via :
 *     docker compose down -v && docker compose up -d
 *     php artisan migrate
 *
 * Les tables password_reset_tokens + sessions (Laravel core) sont conservées
 * dans la migration par défaut (cf. ADR-007a §Sessions).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ─────────────────────────────────────────────────────────────────
        // Extensions PostgreSQL — DOIVENT précéder toute création de table
        // qui les utilise (PostGIS, uuid-ossp, pgcrypto).
        // Équivalent de l'ancien auto-chargement via docs/annexes/schema-v1.sql
        // (initdb.d/), désormais désactivé. La source de vérité applicative
        // est cette migration.
        // ─────────────────────────────────────────────────────────────────
        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
        DB::statement('CREATE EXTENSION IF NOT EXISTS "uuid-ossp"');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');

        // ENUM user_role
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE user_role AS ENUM ('client', 'restaurant', 'admin');
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        Schema::table('users', function (Blueprint $table) {
            // Passage BIGINT (le `id()` Laravel est UNSIGNED BIGINT — alignement
            // avec le schéma SQL `BIGSERIAL` via conversion PG).
            $table->string('phone', 20)->nullable()->after('email');
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->timestamp('deleted_at')->nullable()->after('remember_token');
        });

        // Colonne role en ENUM typé (PG) — contrainte + défaut.
        DB::statement("ALTER TABLE users ADD COLUMN role user_role NOT NULL DEFAULT 'client'");
        DB::statement('CREATE INDEX idx_users_role ON users(role) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_users_email_verified ON users(email_verified_at) WHERE email_verified_at IS NOT NULL');

        // Trigger updated_at — géré globalement dans migration dédiée
        // (database/migrations/2026_08_11_999999_create_updated_at_trigger.php).
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_users_email_verified');
        DB::statement('DROP INDEX IF EXISTS idx_users_role');
        DB::statement('ALTER TABLE users DROP COLUMN IF EXISTS role');
        DB::statement('ALTER TABLE users DROP COLUMN IF EXISTS deleted_at');
        DB::statement('ALTER TABLE users DROP COLUMN IF EXISTS phone_verified_at');
        DB::statement('ALTER TABLE users DROP COLUMN IF EXISTS phone');
        DB::statement('DROP TYPE IF EXISTS user_role');
        // Note : on ne supprime PAS les extensions (postgis, uuid-ossp,
        // pgcrypto) au down() : elles peuvent être partagées par d'autres
        // schémas applicatifs. Seul un DROP EXTENSION ... CASCADE manuel
        // les retire.
    }
};

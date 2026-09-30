<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : payment_gateways
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : restaurants
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE gateway_provider AS ENUM ('fedapay');
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE gateway_mode AS ENUM ('sandbox', 'live');
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            // On utilise DB::statement pour insérer les types ENUM directement dans la création
            // car Blueprint ne supporte pas nativement les ENUM Postgres de façon flexible
            $table->string('provider')->default('fedapay');
            $table->string('mode')->default('sandbox');
            $table->string('public_key', 255);
            $table->string('secret_key', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['restaurant_id', 'provider']);
        });

        // Correction : on supprime d'abord la valeur par défaut avant de changer le type
        // pour éviter l'erreur de cast automatique de Postgres.
        DB::statement('ALTER TABLE payment_gateways ALTER COLUMN provider DROP DEFAULT');
        DB::statement('ALTER TABLE payment_gateways ALTER COLUMN provider TYPE gateway_provider USING provider::gateway_provider');
        DB::statement("ALTER TABLE payment_gateways ALTER COLUMN provider SET DEFAULT 'fedapay'::gateway_provider");

        DB::statement('ALTER TABLE payment_gateways ALTER COLUMN mode DROP DEFAULT');
        DB::statement('ALTER TABLE payment_gateways ALTER COLUMN mode TYPE gateway_mode USING mode::gateway_mode');
        DB::statement("ALTER TABLE payment_gateways ALTER COLUMN mode SET DEFAULT 'sandbox'::gateway_mode");

        DB::statement('CREATE INDEX idx_payment_gateways_restaurant ON payment_gateways(restaurant_id, is_active) WHERE is_active = TRUE');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_payment_gateways_restaurant');
        Schema::dropIfExists('payment_gateways');
        DB::statement('DROP TYPE IF EXISTS gateway_mode');
        DB::statement('DROP TYPE IF EXISTS gateway_provider');
    }
};

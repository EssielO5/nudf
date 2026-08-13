<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : restaurants
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : users (FK owner_id)
 * Particularité : geography(Point, 4326) — colonne créée via SQL brut
 * car le Schema Builder Laravel ne supporte pas PostGIS nativement.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ENUM price_range (1, 2, 3, 4) — fourchette de prix.
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE price_range AS ENUM ('1','2','3','4');
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        // ENUM subscription_plan — DOIT être créé AVANT la colonne FK.
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE subscription_plan AS ENUM ('essentiel', 'pro', 'elite');
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        Schema::create('restaurants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 180);
            $table->string('slug', 200)->unique();
            $table->text('description')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->char('country', 2)->default('BJ');
            // location = geography(Point, 4326) — voir SQL brut ci-dessous.
            $table->string('cuisine_type', 80)->nullable();
            $table->string('price_range')->nullable(); // casté en ENUM via SQL.
            $table->string('cover_image', 500)->nullable();
            $table->string('logo', 500)->nullable();
            $table->json('opening_hours')->default('{}');
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_active')->default(true);
            // subscription_plan = ENUM subscription_plan (créé ci-dessus).
            $table->string('subscription_plan')->nullable(); // casté en ENUM via SQL.
            $table->decimal('rating_average', 3, 2)->default(0.00);
            $table->integer('rating_count')->default(0);
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        // Conversion en ENUM + PostGIS.
        DB::statement("ALTER TABLE restaurants ALTER COLUMN price_range TYPE price_range USING price_range::price_range");
        DB::statement("ALTER TABLE restaurants ALTER COLUMN subscription_plan TYPE subscription_plan USING subscription_plan::subscription_plan");
        DB::statement("SELECT AddGeometryColumn('restaurants', 'location', 4326, 'POINT', 2, true)");
        DB::statement('CREATE INDEX idx_restaurants_owner    ON restaurants(owner_id)        WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_restaurants_city     ON restaurants(city)            WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_restaurants_active   ON restaurants(is_active, is_verified) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_restaurants_location ON restaurants USING GIST(location)');
        DB::statement('CREATE INDEX idx_restaurants_cuisine  ON restaurants(cuisine_type)   WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_cuisine');
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_location');
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_active');
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_city');
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_owner');
        DB::statement("SELECT DropGeometryColumn('restaurants', 'location')");
        Schema::dropIfExists('restaurants');
        DB::statement('DROP TYPE IF EXISTS subscription_plan');
        DB::statement('DROP TYPE IF EXISTS price_range');
    }
};

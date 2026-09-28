<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : subscriptions
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : restaurants
 */
return new class extends Migration
{
    public function up(): void
    {
        // ENUM subscription_plan — déjà créé dans `create_restaurants_table`
        // (cf. cohérence : référencé par restaurants.subscription_plan).
        // Si on arrête à partir de zéro (migrate:fresh), il faut le recréer
        // ici APRÈS la suppression par `down()`.
        DB::statement("
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'subscription_plan') THEN
                    CREATE TYPE subscription_plan AS ENUM ('essentiel', 'pro', 'elite');
                END IF;
            END $$;
        ");

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            // plan = ENUM subscription_plan (créé en string ici, casté en ENUM juste après).
            $table->string('plan');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('is_active')->default(true);
            $table->string('payment_id', 120)->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        DB::statement("ALTER TABLE subscriptions ALTER COLUMN plan TYPE subscription_plan USING plan::subscription_plan");
        DB::statement("ALTER TABLE subscriptions ALTER COLUMN plan SET NOT NULL");
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT chk_subscriptions_period CHECK (ends_at > starts_at)');
        DB::statement('CREATE INDEX idx_subscriptions_restaurant ON subscriptions(restaurant_id, is_active) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_subscriptions_period     ON subscriptions(ends_at)                  WHERE is_active = TRUE AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_subscriptions_period');
        DB::statement('DROP INDEX IF EXISTS idx_subscriptions_restaurant');
        Schema::dropIfExists('subscriptions');
        DB::statement('DROP TYPE IF EXISTS subscription_plan');
    }
};

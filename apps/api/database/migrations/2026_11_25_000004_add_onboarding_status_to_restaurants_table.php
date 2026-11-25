<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Statut d'onboarding des restaurants (ticket #60, ADR-027).
 *
 * Migration additive : le type ENUM et les colonnes sont ajoutés, puis toutes
 * les fiches existantes passent en `approved` pour rester visibles. Les
 * nouvelles fiches démarrent en `pending`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE restaurant_onboarding_status AS ENUM ('pending', 'approved', 'rejected', 'suspended');
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        DB::statement("
            ALTER TABLE restaurants
            ADD COLUMN onboarding_status restaurant_onboarding_status NOT NULL DEFAULT 'pending'
        ");

        Schema::table('restaurants', function (Blueprint $table): void {
            $table->text('onboarding_reason')->nullable()->after('onboarding_status');
            $table->timestamp('onboarding_reviewed_at')->nullable()->after('onboarding_reason');
            $table->foreignId('onboarding_reviewed_by')
                ->nullable()
                ->after('onboarding_reviewed_at')
                ->constrained('users')
                ->nullOnDelete();
        });

        // Les fiches antérieures au ticket #60 restent publiques : le statut
        // par défaut ne s'applique qu'aux créations futures.
        DB::table('restaurants')->update(['onboarding_status' => 'approved']);

        DB::statement('
            CREATE INDEX idx_restaurants_onboarding
            ON restaurants(onboarding_status, is_active)
            WHERE deleted_at IS NULL
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_restaurants_onboarding');

        Schema::table('restaurants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('onboarding_reviewed_by');
            $table->dropColumn(['onboarding_reason', 'onboarding_reviewed_at']);
        });

        DB::statement('ALTER TABLE restaurants DROP COLUMN IF EXISTS onboarding_status');
        DB::statement('DROP TYPE IF EXISTS restaurant_onboarding_status');
    }
};

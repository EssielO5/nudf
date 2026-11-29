<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : plans (ticket #85, ADR-020 et ADR-033).
 *
 * Les offres restaurateur sont des données : code stable, nom et prix en
 * centimes, devise, période et limites informatives. Aucun nom ni prix
 * d'offre payante n'est créé ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            // Montant en centimes XOF (ADR-004).
            $table->integer('price')->default(0);
            $table->char('currency', 3)->default('XOF');
            $table->string('period', 20)->default('none');
            $table->jsonb('limits')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement("ALTER TABLE plans ALTER COLUMN limits SET DEFAULT '{}'::jsonb");
        DB::statement('ALTER TABLE plans ADD CONSTRAINT chk_plans_price_nonnegative CHECK (price >= 0)');
        DB::statement('ALTER TABLE plans ADD CONSTRAINT chk_plans_currency CHECK (char_length(currency) = 3 AND currency = upper(currency))');
        DB::statement("ALTER TABLE plans ADD CONSTRAINT chk_plans_period CHECK (period IN ('none', 'month', 'year'))");
        DB::statement('CREATE INDEX idx_plans_active ON plans(is_active) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_plans_active');
        Schema::dropIfExists('plans');
    }
};

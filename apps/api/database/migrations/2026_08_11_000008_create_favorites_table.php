<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : favorites
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : users, restaurants
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            // UNIQUE(client_id, restaurant_id) - assure l'idempotence du toggle.
            $table->unique(['client_id', 'restaurant_id']);
        });

        DB::statement('CREATE INDEX idx_favorites_client ON favorites(client_id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_favorites_client');
        Schema::dropIfExists('favorites');
    }
};

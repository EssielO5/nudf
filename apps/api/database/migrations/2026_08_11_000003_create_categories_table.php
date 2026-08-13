<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : categories (par restaurant)
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : restaurants (FK restaurant_id)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->integer('display_order')->default(0);
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
            $table->unique(['restaurant_id', 'name']);
        });

        DB::statement('CREATE INDEX idx_categories_restaurant ON categories(restaurant_id, display_order) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_categories_restaurant');
        Schema::dropIfExists('categories');
    }
};

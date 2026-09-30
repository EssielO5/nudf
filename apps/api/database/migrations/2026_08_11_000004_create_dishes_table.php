<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : dishes (plats)
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : restaurants, categories
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->integer('price'); // centimes XOF — CHECK constraint via SQL brut.
            $table->string('image', 500)->nullable();
            $table->jsonb('ingredients')->default('[]'); // JSONB (ADR-004) — pas json.
            $table->jsonb('allergens')->default('[]'); // idem.
            $table->boolean('is_available')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->integer('preparation_time')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        DB::statement('ALTER TABLE dishes ADD CONSTRAINT chk_dishes_price_positive CHECK (price >= 0)');
        DB::statement('CREATE INDEX idx_dishes_restaurant ON dishes(restaurant_id) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_dishes_category   ON dishes(category_id)   WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_dishes_featured   ON dishes(is_featured)   WHERE is_featured = TRUE AND deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_dishes_available  ON dishes(is_available)  WHERE is_available = TRUE AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_dishes_available');
        DB::statement('DROP INDEX IF EXISTS idx_dishes_featured');
        DB::statement('DROP INDEX IF EXISTS idx_dishes_category');
        DB::statement('DROP INDEX IF EXISTS idx_dishes_restaurant');
        Schema::dropIfExists('dishes');
    }
};

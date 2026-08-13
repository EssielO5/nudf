<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : reviews (1 max par commande)
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : orders, users, restaurants
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            // UNIQUE(order_id) assure 1 seul avis par commande.
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->smallInteger('rating');
            $table->text('comment')->nullable();
            $table->text('response_from_restaurant')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        DB::statement('ALTER TABLE reviews ADD CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)');
        DB::statement('CREATE INDEX idx_reviews_restaurant ON reviews(restaurant_id, created_at DESC) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_reviews_client     ON reviews(client_id, created_at DESC)     WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_reviews_client');
        DB::statement('DROP INDEX IF EXISTS idx_reviews_restaurant');
        Schema::dropIfExists('reviews');
    }
};

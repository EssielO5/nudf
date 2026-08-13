<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : order_items
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : orders, dishes
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('dish_id')->constrained('dishes')->restrictOnDelete();
            $table->integer('quantity');
            $table->integer('unit_price');
            $table->integer('total_price');
            $table->text('special_instructions')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT chk_orderitems_qty_positive   CHECK (quantity > 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT chk_orderitems_price_positive CHECK (unit_price >= 0 AND total_price >= 0)');
        DB::statement('CREATE INDEX idx_orderitems_order ON order_items(order_id)');
        DB::statement('CREATE INDEX idx_orderitems_dish  ON order_items(dish_id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_orderitems_dish');
        DB::statement('DROP INDEX IF EXISTS idx_orderitems_order');
        Schema::dropIfExists('order_items');
    }
};

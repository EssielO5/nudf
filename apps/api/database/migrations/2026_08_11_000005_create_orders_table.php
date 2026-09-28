<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : orders
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : users (FK client_id), restaurants (FK restaurant_id)
 */
return new class extends Migration
{
    public function up(): void
    {
        // ENUM order_status
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE order_status AS ENUM (
                    'pending', 'confirmed', 'preparing', 'ready', 'delivered', 'cancelled'
                );
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        // ENUM payment_status
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE payment_status AS ENUM (
                    'pending', 'authorized', 'captured', 'failed', 'refunded'
                );
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('client_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->restrictOnDelete();
            // status = ENUM order_status (créé en string ici, casté en ENUM juste après).
            $table->string('status')->default('pending');
            $table->integer('subtotal');
            $table->integer('delivery_fee')->default(0);
            $table->integer('total');
            $table->char('currency', 3)->default('XOF');
            $table->string('payment_method', 40)->nullable();
            // payment_status = ENUM payment_status (idem).
            $table->string('payment_status')->default('pending');
            $table->string('payment_id', 120)->nullable();
            $table->string('delivery_address', 255);
            $table->string('delivery_phone', 20);
            $table->text('delivery_notes')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        // Conversion status : varchar + DEFAULT 'pending' → enum order_status.
        // Le DEFAULT textuel ne peut être casté automatiquement vers order_status
        // par Postgres, d'où la séquence DROP DEFAULT → CAST → SET DEFAULT avec
        // cast explicite (cf. Postgres error 42804).
        // Idem pour payment_status (même cause).
        DB::statement("ALTER TABLE orders ALTER COLUMN status        DROP DEFAULT");
        DB::statement("ALTER TABLE orders ALTER COLUMN status        TYPE order_status   USING status::order_status");
        DB::statement("ALTER TABLE orders ALTER COLUMN status        SET DEFAULT 'pending'::order_status");
        DB::statement("ALTER TABLE orders ALTER COLUMN payment_status DROP DEFAULT");
        DB::statement("ALTER TABLE orders ALTER COLUMN payment_status TYPE payment_status USING payment_status::payment_status");
        DB::statement("ALTER TABLE orders ALTER COLUMN payment_status SET DEFAULT 'pending'::payment_status");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_totals_positive CHECK (subtotal >= 0 AND total >= 0)');
        DB::statement('CREATE INDEX idx_orders_client     ON orders(client_id, created_at DESC)     WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_orders_restaurant ON orders(restaurant_id, created_at DESC) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_orders_status     ON orders(status, created_at DESC)        WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_orders_reference  ON orders(reference)');
        DB::statement('CREATE INDEX idx_orders_payment    ON orders(payment_id) WHERE payment_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_orders_payment');
        DB::statement('DROP INDEX IF EXISTS idx_orders_reference');
        DB::statement('DROP INDEX IF EXISTS idx_orders_status');
        DB::statement('DROP INDEX IF EXISTS idx_orders_restaurant');
        DB::statement('DROP INDEX IF EXISTS idx_orders_client');
        Schema::dropIfExists('orders');
        DB::statement('DROP TYPE IF EXISTS order_status');
        DB::statement('DROP TYPE IF EXISTS payment_status');
    }
};

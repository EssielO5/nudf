<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : conversations
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : users, restaurants
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
            // UNIQUE(client_id, restaurant_id) - 1 fil par couple.
            $table->unique(['client_id', 'restaurant_id']);
        });

        DB::statement('CREATE INDEX idx_conversations_client     ON conversations(client_id, last_message_at DESC NULLS LAST)     WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX idx_conversations_restaurant ON conversations(restaurant_id, last_message_at DESC NULLS LAST) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_conversations_restaurant');
        DB::statement('DROP INDEX IF EXISTS idx_conversations_client');
        Schema::dropIfExists('conversations');
    }
};

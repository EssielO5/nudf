<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : messages
 * Source    : docs/annexes/schema-v1.sql (ADR-004)
 *
 * Dépendances : conversations, users
 */
return new class extends Migration
{
    public function up(): void
    {
        // ENUM sender_type
        DB::statement("
            DO $$
            BEGIN
                CREATE TYPE sender_type AS ENUM ('client', 'restaurant');
            EXCEPTION WHEN duplicate_object THEN NULL;
            END $$;
        ");

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            // sender_type = ENUM sender_type (créé en string ici, casté en ENUM juste après).
            $table->string('sender_type');
            $table->text('content');
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::statement('ALTER TABLE messages ALTER COLUMN sender_type TYPE sender_type USING sender_type::sender_type');
        DB::statement('ALTER TABLE messages ALTER COLUMN sender_type SET NOT NULL');
        DB::statement('ALTER TABLE messages ADD CONSTRAINT chk_messages_content_not_empty CHECK (length(content) > 0)');
        DB::statement('CREATE INDEX idx_messages_conversation ON messages(conversation_id, created_at DESC)');
        DB::statement('CREATE INDEX idx_messages_unread       ON messages(conversation_id, is_read) WHERE is_read = FALSE');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_messages_unread');
        DB::statement('DROP INDEX IF EXISTS idx_messages_conversation');
        Schema::dropIfExists('messages');
        DB::statement('DROP TYPE IF EXISTS sender_type');
    }
};

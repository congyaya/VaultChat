<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dedicated PostgreSQL sequence guarantees a monotonic ordering key
        // independent of wall-clock timestamps (chronological ordering enforced
        // at the database level).
        DB::statement('CREATE SEQUENCE IF NOT EXISTS message_sequence');

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('channels')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();

            // Monotonic ordering key (defaulted to nextval below).
            $table->bigInteger('sequence')->nullable();

            // Message type: text | image | voice | file | system | notification | task_card
            $table->string('type')->default('text')->index();

            // Encrypted body (AES-256-CBC). Stored as ciphertext + IV.
            $table->text('body_ciphertext')->nullable();
            $table->string('body_iv')->nullable();

            // Plain text length kept for validation/analytics (not the content).
            $table->unsignedInteger('body_length')->default(0);

            // Deduplication fingerprint (unique). Resends collapse to the original.
            $table->string('fingerprint', 64)->unique();

            // Delivery / lifecycle.
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable(); // tombstone marker

            // Risk scan outcome snapshot.
            $table->boolean('risk_flagged')->default(false);

            // Optional structured payload for system/notification/task cards.
            $table->jsonb('meta')->nullable();

            $table->timestamps();

            // Chronological ordering within a channel and globally.
            $table->index(['channel_id', 'sequence']);
            $table->index(['channel_id', 'id']);
            $table->index('created_at');
        });

        DB::statement("ALTER TABLE messages ALTER COLUMN sequence SET DEFAULT nextval('message_sequence')");
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        DB::statement('DROP SEQUENCE IF EXISTS message_sequence');
    }
};

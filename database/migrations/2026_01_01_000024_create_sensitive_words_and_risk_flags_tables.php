<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Configurable sensitive-word / risk-pattern dictionary (local, no third party).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensitive_words', function (Blueprint $table) {
            $table->id();
            $table->string('pattern');
            // category: wire_transfer | credential_request | off_platform | social_engineering | profanity
            $table->string('category')->index();
            // action: flag | suppress
            $table->string('action')->default('flag');
            $table->boolean('is_regex')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique('pattern');
        });

        Schema::create('risk_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained('messages')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sensitive_word_id')->nullable()->constrained('sensitive_words')->nullOnDelete();
            $table->string('matched_term');
            $table->string('category');
            $table->string('action');
            $table->timestamps();

            $table->index(['sender_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_flags');
        Schema::dropIfExists('sensitive_words');
    }
};

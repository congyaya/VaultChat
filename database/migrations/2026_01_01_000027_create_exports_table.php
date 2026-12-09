<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Legal-hold export jobs: filters, status, archive path, SHA-256 checksum.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();

            // Filter snapshot for reproducibility / audit.
            $table->jsonb('filters')->nullable();

            // status: pending | processing | completed | failed
            $table->string('status')->default('pending')->index();

            $table->string('file_path')->nullable();
            $table->string('checksum_sha256')->nullable();
            $table->unsignedInteger('message_count')->default(0);

            // Password protecting the ZIP (stored hashed for verification only).
            $table->string('archive_password_hint')->nullable();

            $table->text('error')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};

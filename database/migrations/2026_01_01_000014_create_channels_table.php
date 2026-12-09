<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // type: department | direct
            $table->string('type')->default('department')->index();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('description')->nullable();

            // Per-channel retention override; null means inherit organization policy.
            $table->unsignedInteger('retention_days')->nullable();
            // Distinguishes "inherit org" (false) from "explicitly indefinite" (true).
            $table->boolean('retention_indefinite')->default(false);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};

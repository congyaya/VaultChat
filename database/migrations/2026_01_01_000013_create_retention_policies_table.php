<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Retention policy: one row per organization-wide default plus per-channel
// overrides are stored on the channels table itself (retention_days).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_policies', function (Blueprint $table) {
            $table->id();
            $table->string('scope')->default('organization'); // organization | channel
            $table->foreignId('channel_id')->nullable();
            // retention_days null == indefinite.
            $table->unsignedInteger('retention_days')->nullable();
            $table->foreignId('updated_by')->nullable();
            $table->timestamps();

            $table->unique('scope'); // single organization-wide row
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_policies');
    }
};

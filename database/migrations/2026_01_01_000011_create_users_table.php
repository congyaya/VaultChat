<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('display_name');
            $table->string('email')->nullable()->unique();
            $table->string('password');

            // Role: super_admin | department_admin | member
            $table->string('role')->default('member')->index();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();

            // Account lifecycle / status.
            $table->string('status')->default('active')->index(); // active | deactivated

            // Presence tracking (online/away/offline derived from last_active_at).
            $table->timestamp('last_active_at')->nullable();

            // Password policy bookkeeping.
            $table->timestamp('password_changed_at')->nullable();

            // Lockout bookkeeping.
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();

            $table->rememberToken();
            $table->timestamps();

            $table->index(['role', 'department_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};

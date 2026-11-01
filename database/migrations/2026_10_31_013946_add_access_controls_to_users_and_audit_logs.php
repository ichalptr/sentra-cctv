<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('manager');
            $table->boolean('is_active')->default(true);
            $table->json('camera_permissions')->nullable();
            $table->boolean('can_view_recordings')->default(false);
        });
        DB::table('users')->update(['role' => 'admin']);
        Schema::create('security_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100);
            $table->string('target', 100)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_audit_logs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active', 'camera_permissions', 'can_view_recordings']);
        });
    }
};

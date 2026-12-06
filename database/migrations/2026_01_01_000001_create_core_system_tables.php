<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('role_jabatan', 50)->default('Pramuniaga')->after('email');
            $table->boolean('is_active')->default(true)->after('role_jabatan');
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->string('type', 30)->default('text');
            $table->string('group', 50)->default('general');
            $table->timestamps();
        });

        Schema::create('module_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('scope_type', 20); // 'role' or 'user'
            $table->string('scope_value', 100); // Jabatan name or user_id
            $table->string('module_key', 60);
            $table->boolean('can_view')->default(false);
            $table->boolean('can_create')->default(false);
            $table->boolean('can_edit')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->boolean('can_export')->default(false);
            $table->timestamps();

            $table->unique(['scope_type', 'scope_value', 'module_key'], 'mp_scope_module_unique');
        });

        Schema::create('user_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_id')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('current_url')->nullable();
            $table->string('current_page_title')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('device_type', 50)->nullable();
            $table->string('os_name', 60)->nullable();
            $table->string('browser_name', 60)->nullable();
            $table->string('network_type', 30)->default('Unknown');
            $table->timestamp('last_heartbeat_at')->nullable()->index();
            $table->boolean('force_logout')->default(false);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('target_type', 80)->nullable();
            $table->string('target_id', 80)->nullable();
            $table->text('description')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('user_sessions');
        Schema::dropIfExists('module_permissions');
        Schema::dropIfExists('app_settings');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'role_jabatan', 'is_active']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'last_seen_at')) {
                $table->timestamp('last_seen_at')->nullable()->after('is_active');
            }
            if (!Schema::hasColumn('users', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('last_seen_at');
            }
            if (!Schema::hasColumn('users', 'last_logout_at')) {
                $table->timestamp('last_logout_at')->nullable()->after('last_login_at');
            }
            if (!Schema::hasColumn('users', 'last_ip')) {
                $table->string('last_ip', 45)->nullable()->after('last_logout_at');
            }
            if (!Schema::hasColumn('users', 'last_isp')) {
                $table->string('last_isp')->nullable()->after('last_ip');
            }
            if (!Schema::hasColumn('users', 'last_device')) {
                $table->string('last_device')->nullable()->after('last_isp');
            }
        });

        Schema::table('user_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('user_sessions', 'isp_name')) {
                $table->string('isp_name')->nullable()->after('ip_address');
            }
            if (!Schema::hasColumn('user_sessions', 'connection_type')) {
                $table->string('connection_type', 40)->nullable()->after('isp_name');
            }
        });

        if (!Schema::hasTable('user_activity_logs')) {
            Schema::create('user_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 60)->index();
                $table->string('module', 80)->index();
                $table->text('description');
                $table->string('ip_address', 45)->nullable()->index();
                $table->string('isp_name')->nullable();
                $table->string('connection_type', 40)->nullable();
                $table->string('device_info')->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_logs');

        Schema::table('user_sessions', function (Blueprint $table) {
            foreach (['isp_name', 'connection_type'] as $col) {
                if (Schema::hasColumn('user_sessions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            foreach (['last_seen_at', 'last_login_at', 'last_logout_at', 'last_ip', 'last_isp', 'last_device'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_updates') && ! Schema::hasColumn('app_updates', 'log_path')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->string('log_path', 255)->nullable()->after('error_message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('app_updates') && Schema::hasColumn('app_updates', 'log_path')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->dropColumn('log_path');
            });
        }
    }
};

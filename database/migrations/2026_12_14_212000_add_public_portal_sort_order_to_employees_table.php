<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees') && ! Schema::hasColumn('employees', 'public_portal_sort_order')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->unsignedInteger('public_portal_sort_order')
                    ->default(0)
                    ->after('show_on_public_portal')
                    ->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'public_portal_sort_order')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('public_portal_sort_order');
            });
        }
    }
};

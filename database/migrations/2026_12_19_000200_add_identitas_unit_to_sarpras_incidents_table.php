<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sarpras_incidents') && ! Schema::hasColumn('sarpras_incidents', 'identitas_unit')) {
            Schema::table('sarpras_incidents', function (Blueprint $table) {
                $table->string('identitas_unit', 200)->nullable()->after('asset_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sarpras_incidents') && Schema::hasColumn('sarpras_incidents', 'identitas_unit')) {
            Schema::table('sarpras_incidents', function (Blueprint $table) {
                $table->dropColumn('identitas_unit');
            });
        }
    }
};

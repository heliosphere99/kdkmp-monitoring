<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('attendances', 'verification_hash')) {
                $table->string('verification_hash', 32)->nullable()->after('foto_selfie');
            }
            if (! Schema::hasColumn('attendances', 'ip_address')) {
                $table->string('ip_address', 64)->nullable()->after('verification_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $cols = array_filter(['verification_hash', 'ip_address'], fn ($c) => Schema::hasColumn('attendances', $c));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

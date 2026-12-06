<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_expenses', function (Blueprint $table) {
            $table->string('sumber_dana', 40)->default('kas_gerai')->after('expense_category_id');
            $table->string('id_pelanggan', 100)->nullable()->after('nominal');
            $table->string('kode_voucher', 120)->nullable()->after('id_pelanggan');
            $table->string('reimburse_status', 30)->nullable()->after('kode_voucher');
            $table->timestamp('reimburse_at')->nullable()->after('reimburse_status');
            $table->json('reimburse_photos')->nullable()->after('photos');
        });
    }

    public function down(): void
    {
        Schema::table('operational_expenses', function (Blueprint $table) {
            $table->dropColumn([
                'sumber_dana',
                'id_pelanggan',
                'kode_voucher',
                'reimburse_status',
                'reimburse_at',
                'reimburse_photos',
            ]);
        });
    }
};

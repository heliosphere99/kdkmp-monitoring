<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('tanpa_kadaluarsa')->default(false)->after('is_subsidi');
        });

        // Produk Gas LPG secara default tidak memiliki tanggal kedaluwarsa
        DB::table('products')->where('is_gas_lpg', true)->update(['tanpa_kadaluarsa' => true]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('tanpa_kadaluarsa');
        });
    }
};

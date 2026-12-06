<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('harga_beli', 15, 2)->nullable()->default(null)->change();
        });

        Schema::table('product_price_histories', function (Blueprint $table) {
            $table->decimal('harga_beli_lama', 15, 2)->nullable()->default(null)->change();
            $table->decimal('harga_beli_baru', 15, 2)->nullable()->default(null)->change();
        });

        Schema::table('stb_items', function (Blueprint $table) {
            $table->decimal('harga_beli_satuan', 15, 2)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('harga_beli', 15, 2)->default(0)->change();
        });

        Schema::table('product_price_histories', function (Blueprint $table) {
            $table->decimal('harga_beli_lama', 15, 2)->default(0)->change();
            $table->decimal('harga_beli_baru', 15, 2)->default(0)->change();
        });

        Schema::table('stb_items', function (Blueprint $table) {
            $table->decimal('harga_beli_satuan', 15, 2)->default(0)->change();
        });
    }
};

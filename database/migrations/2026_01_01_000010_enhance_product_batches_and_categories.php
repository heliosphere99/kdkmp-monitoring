<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('product_id')->constrained('suppliers')->nullOnDelete();
            $table->foreignId('stb_id')->nullable()->after('supplier_id')->constrained('stbs')->nullOnDelete();
            $table->text('notes')->nullable()->after('qty_sisa');
            $table->foreignId('created_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();
        });

        Schema::table('stb_items', function (Blueprint $table) {
            $table->string('kode_batch', 80)->nullable()->after('expired_date');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('kategori', 80)->nullable()->after('sumber_barang')->index();
        });

        // Backfill supplier_id & stb_id on existing product_batches linked to stb_items
        $batches = DB::table('product_batches')->whereNotNull('stb_item_id')->get();
        foreach ($batches as $batch) {
            $stbItem = DB::table('stb_items')->where('id', $batch->stb_item_id)->first();
            if ($stbItem) {
                $stb = DB::table('stbs')->where('id', $stbItem->stb_id)->first();
                if ($stb) {
                    DB::table('product_batches')->where('id', $batch->id)->update([
                        'stb_id' => $stb->id,
                        'supplier_id' => $stb->supplier_id,
                    ]);
                }
            }
        }

        // Backfill default categories on existing products when null
        DB::table('products')->whereNull('kategori')->where('is_gas_lpg', true)->update(['kategori' => 'Gas LPG']);
        DB::table('products')->whereNull('kategori')->where('is_pupuk_subsidi', true)->update(['kategori' => 'Pupuk']);
        DB::table('products')->whereNull('kategori')->update(['kategori' => 'Sembako']);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('kategori');
        });

        Schema::table('stb_items', function (Blueprint $table) {
            $table->dropColumn('kode_batch');
        });

        Schema::table('product_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('stb_id');
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn('notes');
        });
    }
};

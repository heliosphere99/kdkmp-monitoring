<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stbs', function (Blueprint $table) {
            $table->id();
            $table->string('no_stb', 60)->unique();
            $table->string('no_do', 80)->nullable();
            $table->string('no_po', 80)->nullable();
            $table->dateTime('tanggal_terima');
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->text('catatan')->nullable();
            $table->json('photos')->nullable();
            $table->string('qc_status', 30)->default('pending'); // pending, completed
            $table->timestamps();
        });

        Schema::create('stb_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stb_id')->constrained('stbs')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('qty_diterima', 15, 2);
            $table->decimal('harga_beli_satuan', 15, 2)->default(0);
            $table->date('expired_date')->nullable();
            $table->string('kondisi_gas', 40)->nullable(); // Tabung Isi, Tabung Kosong, Tabung Isi Rusak, Tabung Kosong Rusak
            $table->decimal('qty_baik', 15, 2)->default(0);
            $table->decimal('qty_rusak', 15, 2)->default(0);
            $table->boolean('qc_checked')->default(false);
            $table->timestamps();
        });

        Schema::create('product_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('stb_item_id')->nullable()->constrained('stb_items')->nullOnDelete();
            $table->string('kode_batch', 80);
            $table->date('expired_date')->nullable()->index();
            $table->decimal('qty_awal', 15, 2)->default(0);
            $table->decimal('qty_sisa', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('qc_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stb_id')->constrained('stbs')->cascadeOnDelete();
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('inspected_at');
            $table->text('catatan')->nullable();
            $table->json('photos')->nullable();
            $table->timestamps();
        });

        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->string('no_retur', 60)->unique();
            $table->foreignId('stb_id')->nullable()->constrained('stbs')->nullOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('qty', 15, 2);
            $table->text('alasan');
            $table->string('sumber_retur', 30)->default('mandiri'); // qc_droping, mandiri
            $table->string('status', 30)->default('menunggu'); // menunggu, diproses, selesai
            $table->string('jenis_penyelesaian', 50)->nullable(); // Ganti Barang Baru, Potong Tagihan
            $table->dateTime('tanggal_retur');
            $table->dateTime('tanggal_selesai')->nullable();
            $table->json('photos')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('gas_cylinder_balances', function (Blueprint $table) {
            $table->id();
            $table->string('ukuran_gas', 30)->unique();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->integer('isi_layak_jual')->default(0);
            $table->integer('kosong_layak_tukar')->default(0);
            $table->integer('tabung_rusak')->default(0);
            $table->timestamps();
        });

        Schema::create('gas_circulation_logs', function (Blueprint $table) {
            $table->id();
            $table->string('ukuran_gas', 30)->index();
            $table->string('tipe_aktivitas', 50); // masuk_stb, penjualan_isi_ke_kosong, pengambilan_agen, stock_opname, qc_gas
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->integer('qty_isi_delta')->default(0);
            $table->integer('qty_kosong_delta')->default(0);
            $table->integer('qty_rusak_delta')->default(0);
            $table->text('catatan')->nullable();
            $table->json('photos')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('tanggal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gas_circulation_logs');
        Schema::dropIfExists('gas_cylinder_balances');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('qc_inspections');
        Schema::dropIfExists('product_batches');
        Schema::dropIfExists('stb_items');
        Schema::dropIfExists('stbs');
    }
};

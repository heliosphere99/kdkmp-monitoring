<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('no_nota', 60)->unique();
            $table->dateTime('tanggal_transaksi')->index();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->string('tipe_pembayaran', 20)->default('tunai'); // tunai, non_tunai
            $table->decimal('total_agrinas', 15, 2)->default(0);
            $table->decimal('total_umkm', 15, 2)->default(0);
            $table->decimal('total_grand', 15, 2)->default(0);
            $table->decimal('uang_diterima', 15, 2)->default(0);
            $table->decimal('kembalian', 15, 2)->default(0);

            $table->boolean('has_pupuk_subsidi')->default(false);
            $table->string('musim_tanam', 20)->nullable(); // MT 1, MT 2, MT 3
            $table->string('status_pengambilan_pupuk', 40)->nullable(); // Diambil Langsung, Diwakilkan
            $table->string('nama_pengambil')->nullable();
            $table->json('foto_penyerahan_pupuk')->nullable();

            $table->boolean('shift_reconciled')->default(false);
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('sumber_barang', 30)->default('AGRINAS');
            $table->decimal('qty', 15, 2);
            $table->decimal('harga_satuan', 15, 2);
            $table->decimal('subtotal', 15, 2);
            $table->timestamps();
        });

        Schema::create('shift_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->index();
            $table->string('shift_nama', 60)->default('Shift Harian');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('total_penjualan_sistem', 15, 2)->default(0);
            $table->decimal('total_tunai_sistem', 15, 2)->default(0);
            $table->decimal('total_non_tunai_sistem', 15, 2)->default(0);
            $table->decimal('tunai_fisik_laci', 15, 2)->default(0);
            $table->decimal('selisih', 15, 2)->default(0);
            $table->text('catatan')->nullable();
            $table->dateTime('closed_at');
            $table->timestamps();
        });

        Schema::create('agrinas_transfers', function (Blueprint $table) {
            $table->id();
            $table->dateTime('tanggal_transfer')->index();
            $table->decimal('nominal', 15, 2);
            $table->string('bank_tujuan', 100);
            $table->string('nomor_rekening', 80)->nullable();
            $table->string('nomor_referensi', 100)->nullable();
            $table->text('catatan')->nullable();
            $table->json('photos')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('status_verifikasi', 30)->default('tercatat'); // tercatat, terverifikasi
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('operational_expenses', function (Blueprint $table) {
            $table->id();
            $table->dateTime('tanggal')->index();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->decimal('nominal', 15, 2);
            $table->text('keterangan');
            $table->string('penanggung_jawab');
            $table->json('photos')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('visit_logs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('tanggal')->index();
            $table->string('tujuan', 80);
            $table->string('nama_instansi');
            $table->string('pic_nama');
            $table->string('pic_hp', 30)->nullable();
            $table->text('hasil_output');
            $table->json('photos')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('coop_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kode_dokumen', 60)->unique();
            $table->string('judul');
            $table->string('kategori', 80);
            $table->string('nomor_dokumen', 100)->nullable();
            $table->date('tanggal_terbit')->nullable();
            $table->date('tanggal_berlaku_sampai')->nullable()->index();
            $table->text('keterangan')->nullable();
            $table->string('file_type', 20)->default('images'); // pdf, images
            $table->json('pdf_file')->nullable();
            $table->json('photos')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('wa_templates', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 60)->unique();
            $table->string('nama', 120);
            $table->string('kategori', 30)->default('stb'); // stb, retur, umum
            $table->longText('isi_template');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('gallery_photos', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->text('keterangan')->nullable();
            $table->json('photo');
            $table->integer('urutan')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_photos');
        Schema::dropIfExists('wa_templates');
        Schema::dropIfExists('coop_documents');
        Schema::dropIfExists('visit_logs');
        Schema::dropIfExists('operational_expenses');
        Schema::dropIfExists('agrinas_transfers');
        Schema::dropIfExists('shift_reconciliations');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};

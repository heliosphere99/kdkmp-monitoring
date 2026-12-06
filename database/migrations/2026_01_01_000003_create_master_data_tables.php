<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 80);
            $table->string('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 40)->unique();
            $table->string('nama');
            $table->string('kategori', 40)->default('AGRINAS'); // AGRINAS, PERTAMINA_LPG, UMKM, LAINNYA
            $table->string('pic_nama')->nullable();
            $table->string('no_whatsapp', 30)->nullable();
            $table->text('alamat')->nullable();
            $table->text('catatan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 80);
            $table->string('tipe', 20)->default('non_tunai'); // tunai, non_tunai
            $table->boolean('is_locked')->default(false);
            $table->string('nomor_rekening', 80)->nullable();
            $table->string('atas_nama', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 60)->unique();
            $table->string('barcode', 80)->nullable()->index();
            $table->string('qr_payload')->nullable();
            $table->string('nama');
            $table->string('sumber_barang', 30)->default('AGRINAS'); // AGRINAS, UMKM
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('keterangan_kemasan')->nullable();
            $table->decimal('isi_konversi', 12, 2)->default(1);
            $table->string('satuan_kecil_info', 60)->nullable();
            $table->boolean('is_gas_lpg')->default(false);
            $table->string('ukuran_gas', 30)->nullable();
            $table->boolean('is_pupuk_subsidi')->default(false);
            $table->decimal('harga_beli', 15, 2)->default(0);
            $table->decimal('harga_jual', 15, 2)->default(0);
            $table->decimal('stok_gudang', 15, 2)->default(0);
            $table->decimal('stok_jual', 15, 2)->default(0);
            $table->decimal('stok_kritis', 15, 2)->default(5);
            $table->json('photos')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('harga_beli_lama', 15, 2)->default(0);
            $table->decimal('harga_beli_baru', 15, 2)->default(0);
            $table->decimal('harga_jual_lama', 15, 2)->default(0);
            $table->decimal('harga_jual_baru', 15, 2)->default(0);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('catatan')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('asal_wilayah', 30)->default('Warga Desa'); // Warga Desa, Luar Desa
            $table->string('no_whatsapp', 30)->nullable();
            $table->text('nik_encrypted')->nullable();
            $table->string('nik_hash', 64)->nullable()->index();
            $table->string('nik_masked', 32)->nullable();
            $table->text('kk_encrypted')->nullable();
            $table->string('kk_masked', 32)->nullable();
            $table->text('alamat_singkat')->nullable();

            $table->boolean('is_anggota_koperasi')->default(false);
            $table->date('tanggal_bergabung')->nullable();
            $table->string('nomor_anggota', 60)->nullable();

            $table->boolean('is_petani_erdkk')->default(false);
            $table->string('nama_poktan')->nullable();
            $table->string('no_reg_erdkk', 80)->nullable();
            $table->decimal('luas_lahan_ha', 8, 2)->nullable();
            $table->decimal('kuota_pupuk_kg', 12, 2)->nullable();
            $table->json('dokumen_petani')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('product_price_histories');
        Schema::dropIfExists('products');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('units');
    }
};

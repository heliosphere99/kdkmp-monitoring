<?php

use App\Models\WaTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sarpras_handovers')) {
            Schema::create('sarpras_handovers', function (Blueprint $table) {
                $table->id();
                $table->string('nomor_dokumen', 60)->unique();
                $table->enum('jenis_aktivitas', ['penerimaan', 'pengambilan'])->default('penerimaan')->index();
                $table->date('tanggal_serah_terima')->index();
                $table->string('jam_wib', 10);
                $table->string('nomor_referensi', 120)->nullable();
                $table->string('perusahaan_pengirim', 180);
                $table->string('asal_pengambilan', 200)->nullable();
                $table->string('plat_kendaraan_pengantar', 30)->nullable();
                $table->string('nama_kurir', 140);
                $table->string('wa_kurir', 25);
                $table->string('nama_penerima', 140);
                $table->string('jabatan_penerima', 120)->nullable();
                $table->string('wa_penerima', 25);
                $table->text('keterangan')->nullable();
                $table->json('photos')->nullable();
                // Link Publik Aman UUID + metadata seragam share modal
                $table->uuid('public_token')->nullable()->unique();
                $table->timestamp('public_token_expires_at')->nullable();
                $table->integer('share_duration_days')->nullable();
                $table->boolean('share_show_notes')->default(true);
                $table->string('share_logo_mode', 20)->default('both');
                $table->unsignedInteger('share_views_count')->default(0);
                $table->timestamp('share_last_viewed_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sarpras_handover_items')) {
            Schema::create('sarpras_handover_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('handover_id')->constrained('sarpras_handovers')->cascadeOnDelete();
                $table->foreignId('asset_id')->nullable()->constrained('sarpras_assets')->nullOnDelete();
                $table->string('kode_aset_snapshot', 60);
                $table->string('nama_aset_snapshot', 180);
                $table->string('identitas_unit', 120)->nullable();
                $table->unsignedInteger('qty')->default(1);
                $table->enum('kondisi', ['baik', 'rusak_ringan', 'rusak_berat', 'kurang_tidak_lengkap'])->default('baik');
                $table->string('catatan_item', 255)->nullable();
                $table->timestamps();

                $table->index(['handover_id', 'asset_id']);
            });
        }

        if (Schema::hasTable('wa_templates')) {
            WaTemplate::firstOrCreate(
                ['kode' => 'penerimaan-sarpras-link-publik'],
                [
                    'nama' => 'Bagikan Berita Acara Penerimaan / Pengambilan SARPRAS',
                    'kategori' => 'penerimaan_sarpras',
                    'isi_template' => "*BERITA ACARA SERAH TERIMA SARPRAS*\n{NAMA_KDKMP}\n\nNo. Dokumen: *{NO_BAST}*\nJenis Aktivitas: {JENIS_AKTIVITAS}\nTanggal / Jam: {TANGGAL} ({JAM_WIB})\nPengirim / Vendor: {PERUSAHAAN_PENGIRIM}\nKurir: {NAMA_KURIR}\nPenerima: {NAMA_PENERIMA}\n\n*Daftar Barang:*\n{DAFTAR_BARANG}\n\nLampiran Foto: {JUMLAH_FOTO} foto\nSilakan buka Berita Acara & unduh PDF A4 melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                    'is_active' => true,
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_handover_items');
        Schema::dropIfExists('sarpras_handovers');
    }
};

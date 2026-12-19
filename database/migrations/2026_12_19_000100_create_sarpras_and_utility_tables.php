<?php

use App\Models\SarprasCategory;
use App\Models\WaTemplate;
use App\Services\AccessControlService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Kategori SARPRAS
        if (! Schema::hasTable('sarpras_categories')) {
            Schema::create('sarpras_categories', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 100)->unique();
                $table->boolean('is_vehicle')->default(false)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        // Seed 6 kategori bawaan secara idempotent
        $defaultCats = [
            ['nama' => 'Kendaraan', 'is_vehicle' => true],
            ['nama' => 'Elektronik/IT', 'is_vehicle' => false],
            ['nama' => 'Pendingin', 'is_vehicle' => false],
            ['nama' => 'Furnitur', 'is_vehicle' => false],
            ['nama' => 'Bangunan/Instalasi', 'is_vehicle' => false],
            ['nama' => 'Lainnya', 'is_vehicle' => false],
        ];
        foreach ($defaultCats as $cat) {
            SarprasCategory::firstOrCreate(
                ['nama' => $cat['nama']],
                ['is_vehicle' => $cat['is_vehicle'], 'is_active' => true]
            );
        }

        // 2. Buku Induk Aset SARPRAS
        if (! Schema::hasTable('sarpras_assets')) {
            Schema::create('sarpras_assets', function (Blueprint $table) {
                $table->id();
                $table->string('kode_aset', 60)->unique();
                $table->foreignId('category_id')->constrained('sarpras_categories')->restrictOnDelete();
                $table->string('nama_aset', 180);
                $table->string('tipe_aset', 20)->default('unit'); // unit | massal
                $table->unsignedInteger('qty')->default(1);
                $table->string('merk_tipe', 150)->nullable();
                $table->string('nomor_seri_atau_plat', 100)->nullable();
                $table->string('lokasi_penempatan', 160)->nullable();
                $table->string('penanggung_jawab', 120)->nullable();
                $table->string('sumber_perolehan', 60)->default('Agrinas'); // Agrinas | Hibah Desa | Pembelian Sendiri
                $table->date('tanggal_perolehan')->nullable();
                $table->decimal('nilai_perolehan', 15, 2)->nullable();
                $table->string('kondisi_saat_ini', 40)->default('Baik')->index(); // Baik, Rusak Ringan, Rusak Berat, Dalam Perbaikan, Hilang, Dihapuskan
                $table->json('photos')->nullable();
                $table->text('catatan')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // 3. Laporan Kejadian, Kerusakan & Bencana (+ Link Publik UUID)
        if (! Schema::hasTable('sarpras_incidents')) {
            Schema::create('sarpras_incidents', function (Blueprint $table) {
                $table->id();
                $table->string('kode_laporan', 60)->unique();
                $table->foreignId('asset_id')->nullable()->constrained('sarpras_assets')->nullOnDelete();
                $table->string('cakupan_laporan', 40)->default('aset_sarpras')->index(); // aset_sarpras, bangunan_fasilitas, bencana_keamanan
                $table->string('bagian_atau_lokasi', 180)->nullable();
                $table->dateTime('tanggal_kejadian')->index();
                $table->string('jenis_kejadian', 80); // Kerusakan Ringan, Kerusakan Berat, Kehilangan / Kemalingan, Bencana Alam / Banjir, Kerusakan Bangunan, Servis Berkala, Lainnya
                $table->string('prioritas', 20)->default('normal')->index(); // normal, penting, darurat
                $table->string('dampak_operasional', 30)->default('buka_normal'); // buka_normal, terbatas, tutup_sementara
                $table->string('pihak_terkait', 180)->nullable();
                $table->text('deskripsi_kejadian');
                $table->string('status_penanganan', 40)->default('Dilaporkan')->index(); // Dilaporkan, Diverifikasi, Dalam Penanganan / Perbaikan, Selesai, Dihapuskan
                $table->text('tindakan_perbaikan')->nullable();
                $table->dateTime('tanggal_selesai')->nullable();
                // Nominal internal saja (dilarang muncul di publik & PDF publik)
                $table->decimal('estimasi_kerugian', 15, 2)->nullable();
                $table->decimal('biaya_perbaikan', 15, 2)->nullable();
                $table->json('photos_before')->nullable();
                $table->json('photos_after')->nullable();
                $table->text('catatan')->nullable();
                $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                // Link Publik Aman UUID
                $table->string('share_token', 64)->nullable()->unique();
                $table->timestamp('share_expires_at')->nullable();
                $table->integer('share_duration_days')->nullable();
                $table->boolean('share_show_notes')->default(false);
                $table->string('share_logo_mode', 20)->default('both');
                $table->unsignedInteger('share_views_count')->default(0);
                $table->timestamp('share_last_viewed_at')->nullable();
                $table->timestamps();
            });
        }

        // 4. Akun & ID Utilitas (Listrik, Wi-Fi & Air)
        if (! Schema::hasTable('utility_accounts')) {
            Schema::create('utility_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('utility_type', 40)->index(); // listrik_prabayar, listrik_pascabayar, wifi_internet, air_pdam, air_sumur_listrik
                $table->string('nama_akun', 150);
                $table->string('nomor_pelanggan_atau_meter', 100)->nullable();
                $table->string('daya_atau_paket', 100)->nullable();
                $table->foreignId('linked_utility_account_id')->nullable()->constrained('utility_accounts')->nullOnDelete();
                $table->boolean('is_active')->default(true)->index();
                $table->text('catatan')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // 5. Log Pengisian / Tagihan / Voucher Utilitas
        if (! Schema::hasTable('utility_logs')) {
            Schema::create('utility_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('utility_account_id')->constrained('utility_accounts')->restrictOnDelete();
                $table->dateTime('tanggal_transaksi')->index();
                $table->string('periode_bulan', 20)->nullable(); // YYYY-MM atau label bulan
                $table->string('sumber_biaya', 30)->default('kas_sendiri')->index(); // kas_sendiri, voucher_bantuan
                $table->decimal('nominal_bayar', 15, 2)->default(0);
                $table->decimal('biaya_admin', 15, 2)->default(0);
                $table->decimal('nominal_nilai_voucher', 15, 2)->nullable();
                $table->string('pemberi_voucher', 120)->nullable();
                // Khusus Listrik
                $table->decimal('jumlah_kwh', 10, 2)->nullable();
                $table->string('kode_token', 80)->nullable();
                $table->decimal('meter_sebelum', 12, 2)->nullable();
                $table->decimal('meter_sesudah', 12, 2)->nullable();
                // Khusus Wi-Fi
                $table->string('kode_voucher_atau_paket', 120)->nullable();
                $table->date('masa_aktif_sampai')->nullable();
                // Khusus Air PDAM
                $table->decimal('meter_m3_sebelum', 12, 2)->nullable();
                $table->decimal('meter_m3_sesudah', 12, 2)->nullable();
                $table->decimal('pemakaian_m3', 12, 2)->nullable();
                $table->json('photo_struk')->nullable();
                $table->text('catatan')->nullable();
                $table->foreignId('expense_id')->nullable()->constrained('operational_expenses')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // 6. Log BBM Kendaraan Operasional
        if (! Schema::hasTable('sarpras_fuel_logs')) {
            Schema::create('sarpras_fuel_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('asset_id')->constrained('sarpras_assets')->restrictOnDelete();
                $table->dateTime('tanggal_isi')->index();
                $table->string('jenis_bbm', 60); // Pertalite, Pertamax, Bio Solar, Dexlite, dll
                $table->string('keperluan', 255); // Wajib / field utama
                $table->decimal('liter', 10, 2);
                $table->decimal('total_biaya', 15, 2)->default(0);
                $table->decimal('harga_per_liter', 15, 2)->default(0);
                $table->unsignedInteger('odometer_km')->nullable();
                $table->string('spbu_lokasi', 150)->nullable();
                $table->string('petugas_nama', 120);
                $table->string('metode_bayar', 30)->default('Tunai'); // Tunai, QRIS, Transfer
                $table->string('sumber_biaya', 30)->default('kas_sendiri')->index(); // kas_sendiri, voucher_bantuan
                $table->decimal('nominal_nilai_voucher', 15, 2)->nullable();
                $table->string('pemberi_voucher', 120)->nullable();
                $table->json('photo_struk')->nullable();
                $table->text('catatan')->nullable();
                $table->foreignId('expense_id')->nullable()->constrained('operational_expenses')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // 7. Penanda Auto Sync pada tabel operational_expenses
        if (Schema::hasTable('operational_expenses')) {
            Schema::table('operational_expenses', function (Blueprint $table) {
                if (! Schema::hasColumn('operational_expenses', 'auto_source')) {
                    $table->string('auto_source', 30)->nullable()->after('reimburse_photos')->index();
                }
                if (! Schema::hasColumn('operational_expenses', 'auto_source_id')) {
                    $table->unsignedBigInteger('auto_source_id')->nullable()->after('auto_source')->index();
                }
            });
        }

        // 8. RBAC Permissions modul 'sarpras' untuk seluruh role bawaan
        if (Schema::hasTable('module_permissions')) {
            $matrix = AccessControlService::defaultRoleMatrix();
            $now = now();

            foreach ($matrix as $role => $modules) {
                $abilities = $modules['sarpras'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'sarpras',
                    ],
                    [
                        'can_view' => (bool) ($abilities[0] ?? false),
                        'can_create' => (bool) ($abilities[1] ?? false),
                        'can_edit' => (bool) ($abilities[2] ?? false),
                        'can_delete' => (bool) ($abilities[3] ?? false),
                        'can_export' => (bool) ($abilities[4] ?? false),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        // 9. Template WA Link Publik Kejadian SARPRAS
        if (Schema::hasTable('wa_templates')) {
            WaTemplate::firstOrCreate(
                ['kode' => 'kejadian-link-publik'],
                [
                    'nama' => 'Bagikan Link Publik Berita Acara Kejadian SARPRAS',
                    'kategori' => 'kejadian',
                    'isi_template' => "*BERITA ACARA KEJADIAN / KERUSAKAN SARPRAS*\n{NAMA_KDKMP}\n\nNo. Laporan: *{NO_LAPORAN}*\nWaktu Kejadian: {TANGGAL} ({JAM_WIB})\nObjek / Lokasi: {OBJEK_KEJADIAN}\nJenis & Prioritas: {JENIS_KEJADIAN} ({PRIORITAS})\nStatus: {STATUS_KEJADIAN}\n\nSilakan buka Berita Acara & unduh PDF A4 / foto bukti melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                    'is_active' => true,
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wa_templates')) {
            WaTemplate::where('kode', 'kejadian-link-publik')->delete();
        }

        if (Schema::hasTable('module_permissions')) {
            DB::table('module_permissions')->where('module_key', 'sarpras')->delete();
        }

        if (Schema::hasTable('operational_expenses')) {
            $dropCols = array_values(array_filter(
                ['auto_source', 'auto_source_id'],
                fn (string $col) => Schema::hasColumn('operational_expenses', $col)
            ));
            if ($dropCols !== []) {
                Schema::table('operational_expenses', function (Blueprint $table) use ($dropCols) {
                    $table->dropColumn($dropCols);
                });
            }
        }

        Schema::dropIfExists('sarpras_fuel_logs');
        Schema::dropIfExists('utility_logs');
        Schema::dropIfExists('utility_accounts');
        Schema::dropIfExists('sarpras_incidents');
        Schema::dropIfExists('sarpras_assets');
        Schema::dropIfExists('sarpras_categories');
    }
};

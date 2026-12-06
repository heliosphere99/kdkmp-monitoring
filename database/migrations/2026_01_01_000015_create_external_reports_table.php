<?php

use App\Services\AccessControlService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('external_reports')) {
            Schema::create('external_reports', function (Blueprint $table) {
                $table->id();
                $table->string('judul');
                $table->string('url', 500);
                $table->string('kategori', 60)->nullable();
                $table->text('deskripsi')->nullable();
                $table->string('pic_nama', 120)->nullable();
                $table->string('pic_wa', 40)->nullable();
                $table->unsignedInteger('urutan')->default(0);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        $now = now();

        if (Schema::hasTable('module_permissions')) {
            $matrix = AccessControlService::defaultRoleMatrix();
            foreach ($matrix as $role => $modules) {
                $abilities = $modules['laporan_eksternal'] ?? [false, false, false, false, false];
                DB::table('module_permissions')->updateOrInsert(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => 'laporan_eksternal',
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

        if (DB::table('external_reports')->count() === 0) {
            DB::table('external_reports')->insert([
                [
                    'judul' => 'Aplikasi iPubers (Pembelian Pupuk Subsidi)',
                    'url' => 'https://ipubers.pupuk-indonesia.com',
                    'kategori' => 'Pupuk Subsidi',
                    'deskripsi' => 'Aplikasi resmi penebusan dan pencatatan pembelian pupuk bersubsidi e-RDKK oleh petani.',
                    'pic_nama' => null,
                    'pic_wa' => null,
                    'urutan' => 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'judul' => 'Pertamina (Pencatatan Pembelian Gas Subsidi & Konsumen)',
                    'url' => 'https://subsiditepatlpg.mypertamina.id',
                    'kategori' => 'Gas LPG / Pertamina',
                    'deskripsi' => 'Portal Pertamina untuk pencatatan pembelian gas LPG subsidi dan riwayat pembelian konsumen.',
                    'pic_nama' => null,
                    'pic_wa' => null,
                    'urutan' => 2,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'judul' => 'Link Pencatatan Pembelian Gas Subsidi',
                    'url' => 'https://docs.google.com/spreadsheets',
                    'kategori' => 'Gas LPG / Pertamina',
                    'deskripsi' => 'Link pencatatan eksternal pembelian & distribusi gas LPG bersubsidi gerai.',
                    'pic_nama' => null,
                    'pic_wa' => null,
                    'urutan' => 3,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'judul' => 'Google Sheet Laporan ke Agrinas',
                    'url' => 'https://docs.google.com/spreadsheets',
                    'kategori' => 'Agrinas',
                    'deskripsi' => 'Spreadsheet pelaporan rutin stok, penjualan, dan setoran produk PT. Agrinas Pangan Nusantara.',
                    'pic_nama' => null,
                    'pic_wa' => null,
                    'urutan' => 4,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'judul' => 'Google Sheet Laporan kepada Kodim',
                    'url' => 'https://docs.google.com/spreadsheets',
                    'kategori' => 'Kodim / Instansi',
                    'deskripsi' => 'Spreadsheet pelaporan perkembangan operasional gerai KDKMP kepada Kodim.',
                    'pic_nama' => null,
                    'pic_wa' => null,
                    'urutan' => 5,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('module_permissions')) {
            DB::table('module_permissions')->where('module_key', 'laporan_eksternal')->delete();
        }
        Schema::dropIfExists('external_reports');
    }
};

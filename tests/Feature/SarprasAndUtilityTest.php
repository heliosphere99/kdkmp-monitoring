<?php

namespace Tests\Feature;

use App\Models\OperationalExpense;
use App\Models\SarprasAsset;
use App\Models\SarprasCategory;
use App\Models\SarprasFuelLog;
use App\Models\SarprasIncident;
use App\Models\User;
use App\Models\UtilityAccount;
use App\Models\UtilityLog;
use App\Services\DataResetService;
use App\Services\DynamicConfigService;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SarprasAndUtilityTest extends TestCase
{
    use RefreshDatabase;

    private string $lockFile;
    private bool $createdLockFile = false;

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitialDataSeeder::class);
        $this->lockFile = storage_path('installed.lock');
        if (! file_exists($this->lockFile)) {
            file_put_contents($this->lockFile, json_encode(['test' => true]));
            $this->createdLockFile = true;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $abs) {
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
        if ($this->createdLockFile && file_exists($this->lockFile)) {
            @unlink($this->lockFile);
        }
        parent::tearDown();
    }

    private function makeUser(string $role = 'Manajer'): User
    {
        return User::factory()->create([
            'role_jabatan' => $role,
            'is_active' => true,
        ]);
    }

    private function makeTempPng(string $folder, string $name): string
    {
        $rel = "uploads/{$folder}/test/{$name}";
        $abs = public_path($rel);
        if (! is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0777, true);
        }
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        file_put_contents($abs, $png);
        $this->tempFiles[] = $abs;

        return $rel;
    }

    public function test_tab1_categories_assets_editable_code_and_orphan_safe_delete(): void
    {
        $manager = $this->makeUser('Manajer');

        // 6 kategori bawaan termasuk Kendaraan (is_vehicle = true)
        $this->assertSame(6, SarprasCategory::count());
        $vehicleCat = SarprasCategory::where('nama', 'Kendaraan')->firstOrFail();
        $this->assertTrue($vehicleCat->is_vehicle);

        // Tambah & edit kategori kustom
        $this->actingAs($manager)->post(route('sarpras.kategori.store'), [
            'nama' => 'Generator & Panel',
            'is_vehicle' => 0,
            'is_active' => 1,
        ])->assertRedirect(route('sarpras.index', ['tab' => 'aset']));

        $customCat = SarprasCategory::where('nama', 'Generator & Panel')->firstOrFail();

        // Buat aset dengan kode bebas (SRP-2026-001) -> lalu edit kode ke kode resmi Agrinas
        $this->actingAs($manager)->post(route('sarpras.aset.store'), [
            'kode_aset' => 'SRP-2026-001',
            'category_id' => $customCat->id,
            'nama_aset' => 'Genset 5000 Watt',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'merk_tipe' => 'Honda EU50',
            'lokasi_penempatan' => 'Gudang Belakang',
            'penanggung_jawab' => 'Wahyu',
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'aset']));

        $asset = SarprasAsset::where('kode_aset', 'SRP-2026-001')->firstOrFail();

        // Orphan-safe: kategori masih dipakai aset tidak boleh dihapus
        $this->actingAs($manager)
            ->deleteJson(route('sarpras.kategori.destroy', $customCat))
            ->assertStatus(422);
        $this->assertDatabaseHas('sarpras_categories', ['id' => $customCat->id]);

        // Edit kode aset menjadi kode resmi Agrinas
        $this->actingAs($manager)->put(route('sarpras.aset.update', $asset), [
            'kode_aset' => 'AGR-INV-2026-88',
            'category_id' => $customCat->id,
            'nama_aset' => 'Genset 5000 Watt Silent',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'aset']));

        $this->assertSame('AGR-INV-2026-88', $asset->fresh()->kode_aset);

        // Tab 1 dapat dirender bersih
        $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'aset']))
            ->assertOk()
            ->assertSee('AGR-INV-2026-88')
            ->assertSee('Genset 5000 Watt Silent');
    }

    public function test_tab2_incidents_sync_asset_non_asset_public_share_410_and_zero_nominal_leak(): void
    {
        $manager = $this->makeUser('Manajer');
        $pendingin = SarprasCategory::where('nama', 'Pendingin')->firstOrFail();

        $asset = SarprasAsset::create([
            'kode_aset' => 'SRP-2026-010',
            'category_id' => $pendingin->id,
            'nama_aset' => 'Freezer Box 200L',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
            'created_by' => $manager->id,
        ]);

        // Foto sebelum (lokal) & sesudah (Telegram fallback)
        $beforeRel = $this->makeTempPng('sarpras_incidents', 'before.png');
        $beforeB64 = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path($beforeRel)));

        $beforeCountExpenses = OperationalExpense::count();

        // 1. Kejadian aset SARPRAS dengan nominal internal (Rp 2.500.000 & Rp 450.000)
        $this->actingAs($manager)->post(route('sarpras.kejadian.store'), [
            'kode_laporan' => 'KJD-20261219-001',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $asset->id,
            'bagian_atau_lokasi' => 'Area Kasir Kiri',
            'tanggal_kejadian' => now()->format('Y-m-d H:i:s'),
            'jenis_kejadian' => 'Kerusakan Berat',
            'prioritas' => 'darurat',
            'dampak_operasional' => 'terbatas',
            'pihak_terkait' => 'Teknisi Resmi Sharp',
            'deskripsi_kejadian' => 'Kompresor freezer mati total akibat korsleting',
            'status_penanganan' => 'Dalam Penanganan / Perbaikan',
            'tindakan_perbaikan' => 'Sudah dicek teknisi, menunggu sparepart kompresor',
            'estimasi_kerugian' => 2500000,
            'biaya_perbaikan' => 450000,
            'catatan' => 'Catatan Internal Rahasia Teknisi KJD',
            'photos_before' => [
                ['data_url' => $beforeB64, 'name' => 'kompresor-rusak.png'],
            ],
        ])->assertRedirect(route('sarpras.index', ['tab' => 'kejadian']));

        $incident = SarprasIncident::where('kode_laporan', 'KJD-20261219-001')->firstOrFail();

        // Pastikan kondisi aset tersinkronisasi otomatis ke Dalam Perbaikan & TIDAK auto-insert ke /operasional
        $this->assertSame('Dalam Perbaikan', $asset->fresh()->kondisi_saat_ini);
        $this->assertSame($beforeCountExpenses, OperationalExpense::count());

        // Orphan-safe: aset yang punya laporan kejadian tidak boleh dihapus
        $this->actingAs($manager)->deleteJson(route('sarpras.aset.destroy', $asset))->assertStatus(422);

        // 2. Kejadian Non-Aset (Bangunan / Bencana, asset_id null)
        $this->actingAs($manager)->post(route('sarpras.kejadian.store'), [
            'kode_laporan' => 'KJD-20261219-002',
            'cakupan_laporan' => 'bencana_keamanan',
            'asset_id' => '',
            'bagian_atau_lokasi' => 'Rolling Door & Atap Gerai Depan',
            'tanggal_kejadian' => now()->format('Y-m-d H:i:s'),
            'jenis_kejadian' => 'Bencana Alam / Banjir',
            'prioritas' => 'darurat',
            'dampak_operasional' => 'tutup_sementara',
            'pihak_terkait' => 'Pemdes Lawatan & Polsek',
            'deskripsi_kejadian' => 'Banjir rob menggenangi teras depan gerai',
            'status_penanganan' => 'Dilaporkan',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'kejadian']));

        $this->assertDatabaseHas('sarpras_incidents', [
            'kode_laporan' => 'KJD-20261219-002',
            'asset_id' => null,
            'cakupan_laporan' => 'bencana_keamanan',
        ]);

        // PDF internal tampil beserta nominal internal
        $this->actingAs($manager)->get(route('sarpras.kejadian.pdf', $incident))
            ->assertOk()
            ->assertSee('KJD-20261219-001')
            ->assertSee('2.500.000')
            ->assertSee('450.000');

        // Link publik Berita Acara Kejadian (hide notes, logo_1)
        app(DynamicConfigService::class)->setMany([
            'app_name' => 'KDKMP Monitoring Pro',
            'app_version' => '1.9.0',
        ], 'general');

        $shareRes = $this->actingAs($manager)->postJson(route('sarpras.kejadian.share.save', $incident), [
            'expiry_preset' => '3',
            'show_notes' => 0,
            'logo_mode' => 'logo_1',
            'action_mode' => 'save',
        ])->assertOk();

        $token = $shareRes->json('share.token');
        $this->assertStringContainsString("/bukti-kejadian/{$token}", $shareRes->json('share.wa_text'));

        // Halaman publik & PDF publik DILARANG memunculkan nominal estimasi kerugian / biaya perbaikan & catatan tersembunyi
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])
            ->get(route('public.incident.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('KJD-20261219-001')
            ->assertSee('Kompresor freezer mati total')
            ->assertSee('KDKMP Monitoring Pro v1.9.0')
            ->assertDontSee('2.500.000')
            ->assertDontSee('450.000')
            ->assertDontSee('Catatan Internal Rahasia Teknisi KJD');

        $this->assertSame(1, $incident->fresh()->share_views_count);

        $this->get(route('public.incident.pdf', ['token' => $token]))
            ->assertOk()
            ->assertSee('BERITA ACARA KEJADIAN / KERUSAKAN')
            ->assertDontSee('2.500.000')
            ->assertDontSee('450.000');

        // Download foto sebelum via endpoint publik aman
        $this->get(route('public.incident.photo', ['token' => $token, 'photo' => 'before-0', 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Tambahkan foto sesudah via Telegram fallback & test stream + update show_notes=1
        $incident->update([
            'status_penanganan' => 'Selesai',
            'photos_after' => [
                ['local_path' => 'uploads/sarpras_incidents/missing.jpg', 'telegram_file_id' => 'tg_after_01', 'original_name' => 'selesai-perbaikan.jpg'],
            ],
        ]);
        app(\App\Services\SarprasService::class)->syncAssetConditionFromIncident($incident->fresh());
        $this->assertSame('Baik', $asset->fresh()->kondisi_saat_ini);

        app(DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '123:TG_TOKEN_TEST',
            'telegram_chat_id' => '-100112233',
        ], 'telegram');
        $fakeJpg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
        Http::fake([
            'https://api.telegram.org/bot*/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/after.jpg']], 200),
            'https://api.telegram.org/file/bot*/photos/after.jpg' => Http::response($fakeJpg, 200),
        ]);

        $this->get(route('public.incident.photo', ['token' => $token, 'photo' => 'after-0']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Cabut link -> langsung 410 Gone untuk halaman, PDF, & foto
        $this->actingAs($manager)->deleteJson(route('sarpras.kejadian.share.revoke', $incident))->assertOk();
        $this->get(route('public.incident.show', ['token' => $token]))->assertStatus(410);
        $this->get(route('public.incident.pdf', ['token' => $token]))->assertStatus(410);
        $this->get(route('public.incident.photo', ['token' => $token, 'photo' => 'before-0']))->assertStatus(410);
    }

    public function test_tab3_utility_two_way_sync_kas_vs_voucher_rp0_and_operasional_lock(): void
    {
        $manager = $this->makeUser('Manajer');

        // Akun PLN Prabayar + Sumur Listrik tertaut
        $this->actingAs($manager)->post(route('sarpras.utilitas.akun.store'), [
            'utility_type' => 'listrik_prabayar',
            'nama_akun' => 'PLN Gerai Utama',
            'nomor_pelanggan_atau_meter' => '531234567890',
            'daya_atau_paket' => '2200 VA',
            'is_active' => 1,
        ])->assertRedirect(route('sarpras.index', ['tab' => 'utilitas']));

        $pln = UtilityAccount::where('nama_akun', 'PLN Gerai Utama')->firstOrFail();

        $this->actingAs($manager)->post(route('sarpras.utilitas.akun.store'), [
            'utility_type' => 'air_sumur_listrik',
            'nama_akun' => 'Pompa Air Sumur Bor',
            'linked_utility_account_id' => $pln->id,
            'is_active' => 1,
        ])->assertRedirect(route('sarpras.index', ['tab' => 'utilitas']));

        // 1. Catat Token PLN via kas_sendiri (Rp 200.000 + Admin Rp 3.000 = Rp 203.000)
        $strukRel = $this->makeTempPng('sarpras_utilitas', 'struk-pln.png');
        $strukB64 = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path($strukRel)));

        $this->actingAs($manager)->post(route('sarpras.utilitas.log.store'), [
            'utility_account_id' => $pln->id,
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'periode_bulan' => now()->format('Y-m'),
            'sumber_biaya' => 'kas_sendiri',
            'nominal_bayar' => 200000,
            'biaya_admin' => 3000,
            'jumlah_kwh' => 135.4,
            'kode_token' => '1234-5678-9012-3456-7890',
            'catatan' => 'Beli token bulanan',
            'photo_struk' => [['data_url' => $strukB64, 'name' => 'struk-pln.png']],
        ])->assertRedirect(route('sarpras.index', ['tab' => 'utilitas']));

        $log = UtilityLog::firstOrFail();
        $expense = OperationalExpense::findOrFail($log->expense_id);

        $this->assertSame('utility_log', $expense->auto_source);
        $this->assertSame('kas_gerai', $expense->sumber_dana);
        $this->assertSame(203000.0, (float) $expense->nominal);
        $this->assertStringContainsString('[Utilitas - PLN]', $expense->keterangan);
        $this->assertCount(1, $expense->photos ?? []);

        // Token di tabel Tab 3 tersamar (masked), tidak menampilkan 20 digit penuh
        $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'utilitas']))
            ->assertOk()
            ->assertSee('XXXX-XXXX-••••-7890')
            ->assertDontSee('1234-5678-9012-3456-7890');

        // Di /operasional tampil badge Auto: Utilitas & tombol terkunci
        $this->actingAs($manager)->get(route('operasional.index', ['tab' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Auto: Utilitas');

        // Upaya edit / hapus langsung dari /operasional harus ditolak (422)
        $this->actingAs($manager)->putJson(route('operasional.pengeluaran.update', $expense), [
            'tanggal' => now()->format('Y-m-d H:i:s'),
            'expense_category_id' => $expense->expense_category_id,
            'sumber_dana' => 'kas_gerai',
            'nominal' => 500000,
            'penanggung_jawab' => 'Hacker',
            'keterangan' => 'Ubah paksa',
        ])->assertStatus(422);
        $this->actingAs($manager)->deleteJson(route('operasional.pengeluaran.destroy', $expense))->assertStatus(422);

        // Di Laporan Keuangan, pengeluaran kas tercatat Rp 203.000
        $laporanRes = $this->actingAs($manager)->get(route('laporan.index', ['tab' => 'keuangan']))->assertOk();
        $this->assertSame(203000.0, (float) $laporanRes->viewData('summary')['pengeluaran']);

        // 2. Ubah log Utilitas ke voucher_bantuan -> expense terupdate menjadi nominal 0 & sumber voucher_bantuan
        $this->actingAs($manager)->put(route('sarpras.utilitas.log.update', $log), [
            'utility_account_id' => $pln->id,
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'periode_bulan' => now()->format('Y-m'),
            'sumber_biaya' => 'voucher_bantuan',
            'nominal_nilai_voucher' => 100000,
            'pemberi_voucher' => 'PT Agrinas',
            'jumlah_kwh' => 67,
            'kode_token' => '9999-8888-7777-6666',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'utilitas']));

        $expense->refresh();
        $this->assertSame('voucher_bantuan', $expense->sumber_dana);
        $this->assertSame(0.0, (float) $expense->nominal);
        $this->assertStringContainsString('Voucher/Bantuan', $expense->keterangan);
        $this->assertStringContainsString('Kas Keluar: Rp 0', $expense->keterangan);

        // Di Laporan Keuangan, voucher_bantuan bernilai 0 dan tidak membengkakkan kas
        $laporanAfter = $this->actingAs($manager)->get(route('laporan.index', ['tab' => 'keuangan']))->assertOk();
        $this->assertSame(0.0, (float) $laporanAfter->viewData('summary')['pengeluaran']);

        // Di /operasional tampil Voucher / Bantuan & Voucher (Rp 0)
        $this->actingAs($manager)->get(route('operasional.index', ['tab' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Voucher / Bantuan')
            ->assertSee('Voucher (Rp 0)');

        // 3. Hapus UtilityLog -> menghapus baris di operational_expenses juga
        $this->actingAs($manager)->delete(route('sarpras.utilitas.log.destroy', $log))->assertRedirect();
        $this->assertDatabaseMissing('utility_logs', ['id' => $log->id]);
        $this->assertDatabaseMissing('operational_expenses', ['id' => $expense->id]);
    }

    public function test_tab4_bbm_vehicle_filter_odometer_warning_km_per_liter_and_sync(): void
    {
        $manager = $this->makeUser('Manajer');
        $vehicleCat = SarprasCategory::where('nama', 'Kendaraan')->firstOrFail();
        $itCat = SarprasCategory::where('nama', 'Elektronik/IT')->firstOrFail();

        $pickup = SarprasAsset::create([
            'kode_aset' => 'SRP-2026-002',
            'category_id' => $vehicleCat->id,
            'nama_aset' => 'Pick-Up L300',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'nomor_seri_atau_plat' => 'G 8123 WP',
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
            'created_by' => $manager->id,
        ]);

        $printer = SarprasAsset::create([
            'kode_aset' => 'SRP-2026-003',
            'category_id' => $itCat->id,
            'nama_aset' => 'Printer Kasir',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Pembelian Sendiri',
            'kondisi_saat_ini' => 'Baik',
            'created_by' => $manager->id,
        ]);

        // Tolak aset non-kendaraan di Tab 4 BBM
        $this->actingAs($manager)->postJson(route('sarpras.bbm.store'), [
            'asset_id' => $printer->id,
            'tanggal_isi' => now()->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Tes salah aset',
            'liter' => 10,
            'total_biaya' => 100000,
            'petugas_nama' => 'Supir',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertStatus(422)->assertJsonValidationErrors(['asset_id']);

        // Pengisian 1 (odometer 10.000 km, 20 L @ Rp10.000 = Rp200.000)
        $this->actingAs($manager)->post(route('sarpras.bbm.store'), [
            'asset_id' => $pickup->id,
            'tanggal_isi' => now()->subDays(2)->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Antar barang droping Poktan',
            'liter' => 20,
            'total_biaya' => 200000,
            'odometer_km' => 10000,
            'petugas_nama' => 'Budi Supir',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'bbm']));

        // Pengisian 2 (odometer 10.200 km, 20 L -> selisih 200 km / 20 L = 10 km/L)
        $this->actingAs($manager)->post(route('sarpras.bbm.store'), [
            'asset_id' => $pickup->id,
            'tanggal_isi' => now()->subDay()->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Operasional angkut gabah',
            'liter' => 20,
            'total_biaya' => 200000,
            'odometer_km' => 10200,
            'petugas_nama' => 'Budi Supir',
            'metode_bayar' => 'QRIS',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'bbm']));

        // Pengisian 3 dengan odometer lebih kecil (9.900 km < 10.200 km) -> tetap tersimpan & memberi flash warning
        $warnRes = $this->actingAs($manager)->post(route('sarpras.bbm.store'), [
            'asset_id' => $pickup->id,
            'tanggal_isi' => now()->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Pengiriman mendesak',
            'liter' => 10,
            'total_biaya' => 100000,
            'odometer_km' => 9900,
            'petugas_nama' => 'Budi Supir',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ]);
        $warnRes->assertRedirect(route('sarpras.index', ['tab' => 'bbm']))
            ->assertSessionHas('warning');

        $fuel1 = SarprasFuelLog::firstOrFail();
        $exp1 = OperationalExpense::findOrFail($fuel1->expense_id);
        $this->assertSame('fuel_log', $exp1->auto_source);
        $this->assertStringContainsString('[BBM]', $exp1->keterangan);
        $this->assertStringContainsString('Antar barang droping Poktan', $exp1->keterangan);

        // Cek ringkasan km/L dan total di halaman Tab 4 & Auto: BBM di /operasional
        $bbmPage = $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'bbm']))->assertOk();
        $summary = $bbmPage->viewData('fuelSummary');
        $this->assertSame(50.0, (float) $summary['total_liter']);
        $this->assertSame(500000.0, (float) $summary['kas_biaya']);
        $this->assertSame(10.0, (float) $summary['estimasi_km_per_liter']);

        $this->actingAs($manager)->get(route('operasional.index', ['tab' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Auto: BBM');
    }

    public function test_rbac_default_permissions_and_data_reset_behavior(): void
    {
        $supir = $this->makeUser('Supir');
        $keamanan = $this->makeUser('Keamanan');

        // Supir bisa melihat /sarpras, Keamanan diblokir (403)
        $this->actingAs($supir)->get(route('sarpras.index'))->assertOk();
        $this->actingAs($keamanan)->get(route('sarpras.index'))->assertForbidden();

        // DataResetService: transactions hanya hapus logs, fresh hapus assets+accounts tapi pertahankan sarpras_categories
        $cat = SarprasCategory::firstOrFail();
        $asset = SarprasAsset::create([
            'kode_aset' => 'SRP-RST-01',
            'category_id' => $cat->id,
            'nama_aset' => 'Aset Reset Test',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ]);
        SarprasIncident::create([
            'kode_laporan' => 'KJD-RST-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $asset->id,
            'tanggal_kejadian' => now(),
            'jenis_kejadian' => 'Kerusakan Ringan',
            'prioritas' => 'normal',
            'dampak_operasional' => 'buka_normal',
            'deskripsi_kejadian' => 'Test reset',
            'status_penanganan' => 'Dilaporkan',
        ]);

        $manager = $this->makeUser('Manajer');
        $resetSvc = app(DataResetService::class);
        $metrics = $resetSvc->getOverviewMetrics();
        $this->assertSame(6, $metrics['counts']['sarpras_categories']);
        $this->assertSame(1, $metrics['counts']['sarpras_assets']);
        $this->assertSame(1, $metrics['counts']['sarpras_logs']);

        $this->actingAs($manager)
            ->get(route('pengaturan.reset-data.index'))
            ->assertOk()
            ->assertSee('Kategori SARPRAS')
            ->assertSee('Aset SARPRAS')
            ->assertSee('Log Kejadian, Utilitas');

        $this->actingAs($manager)
            ->get(route('pengaturan.index', ['tab' => 'sistem']))
            ->assertOk()
            ->assertSee('Ringkasan Status Sistem')
            ->assertSee('v' . kdkmp_app_version());

        $resetSvc->resetTransactionsAndZeroStocks($manager);
        $this->assertSame(0, SarprasIncident::count());
        $this->assertSame(1, SarprasAsset::count());
        $this->assertSame(6, SarprasCategory::count());

        $resetSvc->resetForFreshCooperative($manager);
        $this->assertSame(0, SarprasAsset::count());
        $this->assertSame(6, SarprasCategory::count());
    }

    public function test_tab1_excel_templates_export_minimal_import_update_without_losing_photos_and_txt_log(): void
    {
        $manager = $this->makeUser('Manajer');

        // 1. Download Template Kosong & Template Resmi Verval Kemenkop 70 Sub-Item
        $blankRes = $this->actingAs($manager)->get(route('sarpras.aset.template'))->assertOk();
        $blankFile = $blankRes->getFile();
        $blankSheet = IOFactory::load($blankFile->getPathname())->getSheet(0);
        $this->assertSame('kode_aset', $blankSheet->getCell('A1')->getValue());
        $this->assertSame('nama_aset', $blankSheet->getCell('B1')->getValue());
        $this->assertSame('qty', $blankSheet->getCell('D1')->getValue());

        $kemenkopRes = $this->actingAs($manager)->get(route('sarpras.aset.template-kemenkop'))->assertOk();
        $kemenkopFile = $kemenkopRes->getFile();
        $kemenkopSpreadsheet = IOFactory::load($kemenkopFile->getPathname());
        $kemenkopSheet = $kemenkopSpreadsheet->getSheet(0);
        $this->assertSame(71, $kemenkopSheet->getHighestDataRow()); // 1 header + 70 sub-item

        $allNames = [];
        for ($r = 2; $r <= 71; $r++) {
            $allNames[] = (string) $kemenkopSheet->getCell("B{$r}")->getValue();
        }
        $this->assertContains('Truk 6 ban bak kayu/besi', $allNames);
        $this->assertContains('Laci Dorong (Furniture Gerai)', $allNames);
        $this->assertContains('Laci Dorong (Klinik)', $allNames);
        $this->assertCount(70, array_unique($allNames));

        // 2. Uji Import XLSX minimalis (Hanya kolom nama_aset & qty) dengan baris valid & error
        $minWorkbook = new Spreadsheet();
        $s = $minWorkbook->getActiveSheet();
        $s->fromArray([
            ['nama_aset', 'qty'],
            ['Mesin Laminating Gerai', 2],     // Baru, qty 2 -> massal
            ['Rak Arsip Besi', ''],             // Baru, qty kosong -> default 1 (unit)
            ['', 3],                            // Error: nama_aset kosong
            ['Printer Kasir Cadangan', 0],      // Error: qty < 1
        ], null, 'A1', true);

        $tmpDir = storage_path('app/temp_exports');
        @mkdir($tmpDir, 0777, true);
        $minPath = $tmpDir.'/test_minimal_sarpras_'.uniqid().'.xlsx';
        (new Xlsx($minWorkbook))->save($minPath);
        $this->tempFiles[] = $minPath;

        $upload = new UploadedFile($minPath, 'minimal_sarpras.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        // Preview TIDAK boleh menulis ke DB
        $previewRes = $this->actingAs($manager)->postJson(route('sarpras.aset.import.preview'), [
            'file' => $upload,
        ])->assertOk();

        $previewRes->assertJsonPath('summary.total', 4);
        $previewRes->assertJsonPath('summary.new', 2);
        $previewRes->assertJsonPath('summary.update', 0);
        $previewRes->assertJsonPath('summary.error', 2);
        $this->assertSame(0, SarprasAsset::count());

        $token = $previewRes->json('token');

        // Commit dengan skip_errors=true & verifikasi log .txt
        $commitRes = $this->actingAs($manager)->postJson(route('sarpras.aset.import.commit'), [
            'token' => $token,
            'skip_errors' => true,
        ])->assertOk();

        $commitRes->assertJsonPath('result.inserted', 2);
        $commitRes->assertJsonPath('result.updated', 0);
        $commitRes->assertJsonPath('result.skipped', 2);

        $laminating = SarprasAsset::where('nama_aset', 'Mesin Laminating Gerai')->firstOrFail();
        $rakArsip = SarprasAsset::where('nama_aset', 'Rak Arsip Besi')->firstOrFail();
        $this->assertSame(2, $laminating->qty);
        $this->assertSame('massal', $laminating->tipe_aset);
        $this->assertSame('Lainnya', $laminating->category?->nama);
        $this->assertSame(1, $rakArsip->qty);
        $this->assertSame('unit', $rakArsip->tipe_aset);

        // Verifikasi unduh langsung log .txt
        $logFilename = $commitRes->json('log_filename');
        $this->tempFiles[] = storage_path('app/import_logs/'.$logFilename);
        $logRes = $this->actingAs($manager)->get(route('sarpras.aset.import.log', ['filename' => $logFilename]))->assertOk();
        $logBody = file_get_contents($logRes->getFile()->getPathname());
        $this->assertStringContainsString('STATUS: BARU', $logBody);
        $this->assertStringContainsString('STATUS: ERROR', $logBody);
        $this->assertStringContainsString('Mesin Laminating Gerai', $logBody);

        // 3. Tambahkan foto & insiden pada aset, Export XLSX, lalu Re-import Update tanpa menghapus foto/insiden
        $photoRel = $this->makeTempPng('sarpras_assets', 'keep-photo.png');
        $laminating->update(['photos' => [['local_path' => $photoRel, 'original_name' => 'keep-photo.png']]]);
        SarprasIncident::create([
            'kode_laporan' => 'KJD-KEEP-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $laminating->id,
            'identitas_unit' => 'Unit dekat kasir 1',
            'tanggal_kejadian' => now(),
            'jenis_kejadian' => 'Servis Berkala',
            'prioritas' => 'normal',
            'dampak_operasional' => 'buka_normal',
            'deskripsi_kejadian' => 'Perawatan rutin roller',
            'status_penanganan' => 'Selesai',
        ]);

        // Export Data SARPRAS
        $expRes = $this->actingAs($manager)->get(route('sarpras.aset.export'))->assertOk();
        $expSpreadsheet = IOFactory::load($expRes->getFile()->getPathname());
        $expSheet = $expSpreadsheet->getSheet(0);
        $this->assertSame(3, $expSheet->getHighestDataRow()); // 1 header + 2 asset

        // Edit file hasil export: ubah qty Laminating -> 5 & lokasi -> Gudang B, dan uji match case-insensitive nama_aset pada Rak Arsip -> qty 3
        for ($r = 2; $r <= 3; $r++) {
            $kodeCell = (string) $expSheet->getCell("A{$r}")->getValue();
            if ($kodeCell === $laminating->kode_aset) {
                $expSheet->setCellValue("D{$r}", 5);
                $expSheet->setCellValue("G{$r}", 'Gudang Belakang');
            } else {
                // Kosongkan kode_aset untuk uji matching nama_aset case-insensitive
                $expSheet->setCellValue("A{$r}", '');
                $expSheet->setCellValue("B{$r}", 'rak arsip besi');
                $expSheet->setCellValue("D{$r}", 3);
            }
        }

        $reimportPath = $tmpDir.'/test_reimport_sarpras_'.uniqid().'.xlsx';
        (new Xlsx($expSpreadsheet))->save($reimportPath);
        $this->tempFiles[] = $reimportPath;

        $reUpload = new UploadedFile($reimportPath, 'reimport_sarpras.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $prev2 = $this->actingAs($manager)->postJson(route('sarpras.aset.import.preview'), [
            'file' => $reUpload,
        ])->assertOk();

        $prev2->assertJsonPath('summary.new', 0);
        $prev2->assertJsonPath('summary.update', 2);
        $prev2->assertJsonPath('summary.error', 0);

        $commit2 = $this->actingAs($manager)->postJson(route('sarpras.aset.import.commit'), [
            'token' => $prev2->json('token'),
            'skip_errors' => true,
        ])->assertOk();
        $commit2->assertJsonPath('result.updated', 2);
        $this->tempFiles[] = storage_path('app/import_logs/'.$commit2->json('log_filename'));

        $laminating->refresh();
        $rakArsip->refresh();
        $this->assertSame(5, $laminating->qty);
        $this->assertSame('Gudang Belakang', $laminating->lokasi_penempatan);
        $this->assertCount(1, $laminating->photos ?? []); // Foto tetap utuh!
        $this->assertSame(1, $laminating->incidents()->count()); // Riwayat insiden tetap utuh!
        $this->assertSame(3, $rakArsip->qty);
        $this->assertSame('massal', $rakArsip->tipe_aset);
    }

    public function test_tab2_identitas_unit_visible_in_internal_public_and_pdf(): void
    {
        $manager = $this->makeUser('Manajer');
        $cat = SarprasCategory::where('nama', 'Kendaraan')->firstOrFail();

        $motor = SarprasAsset::create([
            'kode_aset' => 'SRP-2026-888',
            'category_id' => $cat->id,
            'nama_aset' => 'Motor bak roda 3',
            'tipe_aset' => 'massal',
            'qty' => 2,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ]);

        $this->actingAs($manager)->post(route('sarpras.kejadian.store'), [
            'kode_laporan' => 'KJD-UNIT-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $motor->id,
            'identitas_unit' => 'Plat G 9876 XY (Bak Kanan)',
            'bagian_atau_lokasi' => 'Area Parkir Gerai',
            'tanggal_kejadian' => now()->format('Y-m-d H:i:s'),
            'jenis_kejadian' => 'Kerusakan Ringan',
            'prioritas' => 'penting',
            'dampak_operasional' => 'terbatas',
            'deskripsi_kejadian' => 'Ban belakang kiri bocor parah.',
            'status_penanganan' => 'Dilaporkan',
            'estimasi_kerugian' => 350000,
        ])->assertRedirect(route('sarpras.index', ['tab' => 'kejadian']));

        $incident = SarprasIncident::where('kode_laporan', 'KJD-UNIT-01')->firstOrFail();
        $this->assertSame('Plat G 9876 XY (Bak Kanan)', $incident->identitas_unit);

        // Tabel Tab 2 internal & PDF A4 internal menampilkan identitas_unit
        $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'kejadian']))
            ->assertOk()
            ->assertSee('Plat G 9876 XY (Bak Kanan)');

        $this->actingAs($manager)->get(route('sarpras.kejadian.pdf', $incident))
            ->assertOk()
            ->assertSee('Plat G 9876 XY (Bak Kanan)');

        // Link publik & PDF A4 publik menampilkan identitas_unit TANPA nominal kerugian
        $shareRes = $this->actingAs($manager)->postJson(route('sarpras.kejadian.share.save', $incident), [
            'expiry_preset' => '3',
            'logo_mode' => 'both',
            'show_notes' => 0,
            'action_mode' => 'save',
        ])->assertOk();

        $token = $shareRes->json('share.token');
        $this->get(route('public.incident.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Plat G 9876 XY (Bak Kanan)')
            ->assertDontSee('350.000');

        $this->get(route('public.incident.pdf', ['token' => $token]))
            ->assertOk()
            ->assertSee('Plat G 9876 XY (Bak Kanan)')
            ->assertDontSee('350.000');
    }

    public function test_ajax_partial_zones_date_range_filtering_and_summary_cards(): void
    {
        $manager = $this->makeUser('Manajer');
        $cat = SarprasCategory::where('nama', 'Kendaraan')->firstOrFail();

        // 1. Buat aset via AJAX modal headers -> pastikan partial_refresh: true & 422 pada input tidak valid
        $ajaxHeaders = [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Kdkmp-Modal-Ajax' => '1',
            'X-Kdkmp-Modal-Partial' => '1',
        ];

        $this->actingAs($manager)->post(route('sarpras.aset.store'), [
            'kode_aset' => '',
            'nama_aset' => '',
        ], $ajaxHeaders)->assertStatus(422)->assertJsonValidationErrors(['kode_aset', 'nama_aset']);

        $this->actingAs($manager)->post(route('sarpras.aset.store'), [
            'kode_aset' => 'SRP-AJAX-001',
            'category_id' => $cat->id,
            'nama_aset' => 'Pick-up Operasional AJAX',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ], $ajaxHeaders)->assertOk()->assertJsonPath('ok', true)->assertJsonPath('partial_refresh', true);

        $vehicle = SarprasAsset::where('kode_aset', 'SRP-AJAX-001')->firstOrFail();

        // 2. Pastikan struktur AJAX partial zone & swap slots ada di ke-4 tab
        foreach (['aset', 'kejadian', 'utilitas', 'bbm'] as $tabKey) {
            $res = $this->actingAs($manager)->get(route('sarpras.index', ['tab' => $tabKey]))->assertOk();
            $res->assertSee('data-kdkmp-partial-zone="sarpras-'.$tabKey.'"', false);
            $res->assertSee('data-sarpras-swap="summary"', false);
            $res->assertSee('data-sarpras-swap="table"', false);
            $res->assertSee('data-sarpras-filter', false);
        }

        // 3. Date Range Picker Tab 2 (Kejadian) — 2 bulan berbeda
        $lastMonth = now()->subMonthNoOverflow();
        SarprasIncident::create([
            'kode_laporan' => 'KJD-OLD-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $vehicle->id,
            'tanggal_kejadian' => $lastMonth->copy()->setDay(10),
            'jenis_kejadian' => 'Kerusakan Ringan',
            'prioritas' => 'normal',
            'dampak_operasional' => 'buka_normal',
            'deskripsi_kejadian' => 'Kejadian bulan lalu',
            'status_penanganan' => 'Selesai',
        ]);
        SarprasIncident::create([
            'kode_laporan' => 'KJD-NEW-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $vehicle->id,
            'tanggal_kejadian' => now(),
            'jenis_kejadian' => 'Kerusakan Berat',
            'prioritas' => 'darurat',
            'dampak_operasional' => 'terbatas',
            'deskripsi_kejadian' => 'Kejadian bulan ini',
            'status_penanganan' => 'Dilaporkan',
        ]);

        $this->actingAs($manager)->get(route('sarpras.index', [
            'tab' => 'kejadian',
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
        ]))->assertOk()
            ->assertSee('KJD-NEW-01')
            ->assertDontSee('KJD-OLD-01')
            ->assertSee('data-sarpras-share-map', false);

        // 4. Date Range Picker + jenis filter Tab 3 (Utilitas)
        $pln = UtilityAccount::create([
            'utility_type' => 'listrik_prabayar',
            'nama_akun' => 'PLN AJAX',
            'is_active' => true,
        ]);
        $wifi = UtilityAccount::create([
            'utility_type' => 'wifi_internet',
            'nama_akun' => 'WiFi AJAX',
            'is_active' => true,
        ]);
        UtilityLog::create([
            'utility_account_id' => $pln->id,
            'tanggal_transaksi' => $lastMonth->copy()->setDay(5),
            'sumber_biaya' => 'kas_sendiri',
            'nominal_bayar' => 100000,
            'biaya_admin' => 2500,
            'jumlah_kwh' => 60,
        ]);
        UtilityLog::create([
            'utility_account_id' => $wifi->id,
            'tanggal_transaksi' => now(),
            'sumber_biaya' => 'kas_sendiri',
            'nominal_bayar' => 250000,
            'biaya_admin' => 0,
            'kode_voucher_atau_paket' => 'Fiber 50Mbps',
        ]);

        $utilNow = $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'utilitas']))->assertOk();
        $utilNow->assertSee('Fiber 50Mbps')->assertDontSee('60 kWh');

        $utilAll = $this->actingAs($manager)->get(route('sarpras.index', [
            'tab' => 'utilitas',
            'start_date' => '',
            'end_date' => '',
            'all_time' => 1,
            'utility_type' => 'listrik_prabayar',
        ]))->assertOk();
        $utilAll->assertSee('PLN AJAX')->assertDontSee('Fiber 50Mbps');

        // 5. Date Range Picker + jenis_bbm filter Tab 4 (BBM)
        SarprasFuelLog::create([
            'asset_id' => $vehicle->id,
            'tanggal_isi' => $lastMonth->copy()->setDay(12),
            'jenis_bbm' => 'Bio Solar',
            'keperluan' => 'Angkut Beras Bulan Lalu',
            'liter' => 20,
            'total_biaya' => 136000,
            'harga_per_liter' => 6800,
            'petugas_nama' => 'Supir A',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ]);
        SarprasFuelLog::create([
            'asset_id' => $vehicle->id,
            'tanggal_isi' => now(),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Kirim Pupuk Hari Ini',
            'liter' => 10,
            'total_biaya' => 100000,
            'harga_per_liter' => 10000,
            'petugas_nama' => 'Supir B',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ]);

        $bbmFilter = $this->actingAs($manager)->get(route('sarpras.index', [
            'tab' => 'bbm',
            'start_date' => '',
            'end_date' => '',
            'all_time' => 1,
            'jenis_bbm' => 'Bio Solar',
        ]))->assertOk();
        $bbmFilter->assertSee('Angkut Beras Bulan Lalu')->assertDontSee('Kirim Pupuk Hari Ini');

        // 6. Hapus via AJAX partial headers
        $this->actingAs($manager)->delete(route('sarpras.aset.destroy', $vehicle), [], $ajaxHeaders)
            ->assertStatus(422)
            ->assertJsonPath('ok', false); // Orphan-safe guard menolak!
    }

    public function test_tab1_orphan_safe_bulk_delete_permissions_and_photo_cleanup(): void
    {
        $manager = $this->makeUser('Manajer');
        $supir = $this->makeUser('Supir'); // Hanya view & create, TIDAK punya can_delete
        $catVeh = SarprasCategory::where('nama', 'Kendaraan')->firstOrFail();
        $catOther = SarprasCategory::where('nama', 'Lainnya')->firstOrFail();

        // Supir TIDAK melihat checkbox/bulk-delete dan ditolak 403 saat memanggil endpoint
        $this->actingAs($supir)->get(route('sarpras.index', ['tab' => 'aset']))
            ->assertOk()
            ->assertDontSee('Hapus Terpilih');

        $this->actingAs($supir)->postJson(route('sarpras.aset.bulk-destroy'), ['ids' => [999]])
            ->assertForbidden();

        // Manajer melihat checkbox Select All & script data-sarpras-page-ids
        $photoRel = $this->makeTempPng('sarpras_assets', 'bulk-clean.png');
        $photoAbs = public_path($photoRel);

        $cleanAsset = SarprasAsset::create([
            'kode_aset' => 'SRP-BLK-001',
            'category_id' => $catOther->id,
            'nama_aset' => 'Aset Bersih Dihapus',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
            'photos' => [['local_path' => $photoRel, 'original_name' => 'bulk-clean.png']],
        ]);

        $incAsset = SarprasAsset::create([
            'kode_aset' => 'SRP-BLK-002',
            'category_id' => $catOther->id,
            'nama_aset' => 'Aset Punya Insiden',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ]);
        SarprasIncident::create([
            'kode_laporan' => 'KJD-BLK-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $incAsset->id,
            'tanggal_kejadian' => now(),
            'jenis_kejadian' => 'Kerusakan Ringan',
            'prioritas' => 'normal',
            'dampak_operasional' => 'buka_normal',
            'deskripsi_kejadian' => 'Masih ada laporan',
            'status_penanganan' => 'Dilaporkan',
        ]);

        $fuelAsset = SarprasAsset::create([
            'kode_aset' => 'SRP-BLK-003',
            'category_id' => $catVeh->id,
            'nama_aset' => 'Kendaraan Punya Log BBM',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ]);
        SarprasFuelLog::create([
            'asset_id' => $fuelAsset->id,
            'tanggal_isi' => now(),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Pengiriman',
            'liter' => 10,
            'total_biaya' => 100000,
            'harga_per_liter' => 10000,
            'petugas_nama' => 'Supir',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ]);

        $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'aset']))
            ->assertOk()
            ->assertSee('data-sarpras-page-ids', false)
            ->assertSee('Hapus Terpilih');

        // Validasi payload kosong -> 422
        $this->actingAs($manager)->postJson(route('sarpras.aset.bulk-destroy'), ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);

        // Bulk delete campuran: 1 bersih + 1 punya insiden + 1 punya log BBM
        $res = $this->actingAs($manager)->postJson(route('sarpras.aset.bulk-destroy'), [
            'ids' => [$cleanAsset->id, $incAsset->id, $fuelAsset->id],
        ])->assertOk();

        $res->assertJsonPath('ok', true)
            ->assertJsonPath('deleted_count', 1)
            ->assertJsonPath('skipped_count', 2);

        $skipped = $res->json('skipped_items');
        $this->assertCount(2, $skipped);
        $this->assertStringContainsString('laporan kejadian', $skipped[0]['reason']);
        $this->assertStringContainsString('log BBM', $skipped[1]['reason']);

        // Aset bersih terhapus beserta foto lokalnya; aset berelasi tetap utuh (tidak berubah kondisi/dihapus)
        $this->assertDatabaseMissing('sarpras_assets', ['id' => $cleanAsset->id]);
        $this->assertFileDoesNotExist($photoAbs);
        $this->assertDatabaseHas('sarpras_assets', ['id' => $incAsset->id, 'kondisi_saat_ini' => 'Baik']);
        $this->assertDatabaseHas('sarpras_assets', ['id' => $fuelAsset->id, 'kondisi_saat_ini' => 'Baik']);
    }

    public function test_operasional_compact_table_daterangepicker_pdf_and_laporan_expenses_table(): void
    {
        $manager = $this->makeUser('Manajer');
        $catPln = \App\Models\ExpenseCategory::firstOrCreate(['nama' => 'Listrik & Air'], ['is_active' => true]);
        $catAtk = \App\Models\ExpenseCategory::firstOrCreate(['nama' => 'ATK & Perlengkapan'], ['is_active' => true]);
        $vehicleCat = SarprasCategory::where('is_vehicle', true)->firstOrFail();

        $today = now('Asia/Jakarta');
        $lastMonth = $today->copy()->subMonthNoOverflow();

        // 1. Akun PLN & Log Utilitas Kas + Voucher
        $pln = UtilityAccount::create([
            'utility_type' => 'listrik_prabayar',
            'nama_akun' => 'PLN Gerai Utama',
            'nomor_pelanggan_atau_meter' => '531234567890',
            'daya_atau_paket' => '2200 VA',
            'is_active' => true,
            'created_by' => $manager->id,
        ]);

        $this->actingAs($manager)->post(route('sarpras.utilitas.log.store'), [
            'utility_account_id' => $pln->id,
            'tanggal_transaksi' => $today->format('Y-m-d H:i:s'),
            'periode_bulan' => $today->format('Y-m'),
            'sumber_biaya' => 'kas_sendiri',
            'nominal_bayar' => 200000,
            'biaya_admin' => 3000,
            'jumlah_kwh' => 135.4,
            'kode_token' => '1111-2222-3333-4444',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'utilitas']));
        $utilExpense = OperationalExpense::where('auto_source', 'utility_log')->latest('id')->firstOrFail();

        $this->actingAs($manager)->post(route('sarpras.utilitas.log.store'), [
            'utility_account_id' => $pln->id,
            'tanggal_transaksi' => $today->format('Y-m-d H:i:s'),
            'periode_bulan' => $today->format('Y-m'),
            'sumber_biaya' => 'voucher_bantuan',
            'nominal_nilai_voucher' => 100000,
            'pemberi_voucher' => 'PT Agrinas',
            'jumlah_kwh' => 67.0,
            'kode_token' => '5555-6666-7777-8888',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'utilitas']));
        $voucherExpense = OperationalExpense::where('sumber_dana', 'voucher_bantuan')->latest('id')->firstOrFail();

        // 2. Kendaraan & Log BBM
        $motor = SarprasAsset::create([
            'kode_aset' => 'SRP-PDF-01',
            'category_id' => $vehicleCat->id,
            'nama_aset' => 'Motor bak roda 3',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'nomor_seri_atau_plat' => 'G 5678 BB',
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ]);
        $this->actingAs($manager)->post(route('sarpras.bbm.store'), [
            'asset_id' => $motor->id,
            'tanggal_isi' => $today->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Antar droping',
            'liter' => 5,
            'total_biaya' => 50000,
            'odometer_km' => 12345,
            'petugas_nama' => 'Slamet',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'bbm']));
        $fuelExpense = OperationalExpense::where('auto_source', 'fuel_log')->latest('id')->firstOrFail();

        // 3. Pengeluaran Manual hari ini & bulan lalu (untuk uji filter Date Range Picker)
        $manualToday = OperationalExpense::create([
            'tanggal' => $today,
            'expense_category_id' => $catAtk->id,
            'sumber_dana' => 'kas_gerai',
            'nominal' => 25000,
            'keterangan' => 'Kertas thermal kasir',
            'penanggung_jawab' => 'Dimas',
            'created_by' => $manager->id,
        ]);
        OperationalExpense::create([
            'tanggal' => $lastMonth,
            'expense_category_id' => $catPln->id,
            'sumber_dana' => 'kas_gerai',
            'nominal' => 99999,
            'keterangan' => 'Pengeluaran Bulan Lalu',
            'penanggung_jawab' => 'Dimas',
            'created_by' => $manager->id,
        ]);

        // 4. Uji /operasional?tab=pengeluaran ringkas + filter tanggal + AJAX markers
        $opsRes = $this->actingAs($manager)->get(route('operasional.index', [
            'tab' => 'pengeluaran',
            'start_date' => $today->toDateString(),
            'end_date' => $today->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('data-kdkmp-ajax-root', false)
            ->assertSee('Memuat data...')
            ->assertSee('PLN Gerai Utama')
            ->assertSee('Auto: Utilitas')
            ->assertSee('ID: 531234567890')
            ->assertSee('135,4 kWh')
            ->assertSee('BBM Motor bak roda 3 (G 5678 BB)')
            ->assertSee('Auto: BBM')
            ->assertSee('Pertalite 5 L')
            ->assertSee('Antar droping')
            ->assertSee('Manual')
            ->assertSee('Kertas thermal kasir')
            ->assertDontSee('Pengeluaran Bulan Lalu')
            ->assertSee(route('operasional.pengeluaran.pdf', $utilExpense), false);

        // Total kas hari ini: 203.000 + 50.000 + 25.000 = 278.000 (voucher dikecualikan)
        $this->assertSame(278000.0, (float) $opsRes->viewData('expenseSummary')['total_kas']);
        $this->assertSame(1, (int) $opsRes->viewData('expenseSummary')['voucher_count']);

        // 5. Uji Cetak PDF A4 untuk semua jenis entri
        $this->actingAs($manager)->get(route('operasional.pengeluaran.pdf', $manualToday))
            ->assertOk()
            ->assertSee('BUKTI PENGELUARAN / KUITANSI KAS OPERASIONAL')
            ->assertSee($manualToday->proofNumber())
            ->assertSee('Manual')
            ->assertSee('Rp 25.000');

        $this->actingAs($manager)->get(route('operasional.pengeluaran.pdf', $utilExpense))
            ->assertOk()
            ->assertSee('Auto: Utilitas')
            ->assertSee('PLN Gerai Utama')
            ->assertSee('XXXX-XXXX-••••-4444')
            ->assertSee('135,4 kWh')
            ->assertSee('Rp 203.000');

        $this->actingAs($manager)->get(route('operasional.pengeluaran.pdf', $fuelExpense))
            ->assertOk()
            ->assertSee('Auto: BBM')
            ->assertSee('G 5678 BB')
            ->assertSee('12.345 km')
            ->assertSee('Rp 50.000');

        $this->actingAs($manager)->get(route('operasional.pengeluaran.pdf', $voucherExpense))
            ->assertOk()
            ->assertSee('Rp 0 (Voucher / Bantuan)')
            ->assertSee('PT Agrinas');

        // 6. Uji Date Range Picker di /operasional?tab=kunjungan (Operasional & Mitra)
        \App\Models\VisitLog::create([
            'tanggal' => $today,
            'tujuan' => 'Balai Desa',
            'nama_instansi' => 'Kantor Desa Lawatan',
            'pic_nama' => 'Pak Kades',
            'hasil_output' => 'Koordinasi hari ini',
            'created_by' => $manager->id,
        ]);
        \App\Models\VisitLog::create([
            'tanggal' => $lastMonth,
            'tujuan' => 'PT. Agrinas',
            'nama_instansi' => 'Kantor Regional Lama',
            'pic_nama' => 'Bu Dina',
            'hasil_output' => 'Kunjungan bulan lalu',
            'created_by' => $manager->id,
        ]);
        $visitRes = $this->actingAs($manager)->get(route('operasional.index', [
            'tab' => 'kunjungan',
            'start_date' => $today->toDateString(),
            'end_date' => $today->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('data-kdkmp-ajax-root', false)
            ->assertSee('Memuat data...')
            ->assertSee('Kantor Desa Lawatan')
            ->assertDontSee('Kantor Regional Lama');
        $this->assertSame(1, (int) $visitRes->viewData('visitSummary')['total_visits']);

        // 7. Uji tabel Daftar Seluruh Pengeluaran di /laporan?tab=keuangan & PDF
        $laporan = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'keuangan',
            'start_date' => $today->toDateString(),
            'end_date' => $today->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('Daftar Seluruh Pengeluaran Operasional')
            ->assertSee('PLN Gerai Utama')
            ->assertSee('BBM Motor bak roda 3 (G 5678 BB)')
            ->assertSee('Kertas thermal kasir')
            ->assertSee('Voucher (Rp 0)')
            ->assertSee('Total Pengeluaran Kas (Tidak Termasuk Voucher / Bantuan)')
            ->assertDontSee('Pengeluaran Bulan Lalu');
        $this->assertSame(278000.0, (float) $laporan->viewData('summary')['pengeluaran']);

        $this->actingAs($manager)->get(route('laporan.pdf', [
            'tab' => 'keuangan',
            'start_date' => $today->toDateString(),
            'end_date' => $today->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('Daftar Seluruh Pengeluaran Operasional')
            ->assertSee('Voucher (Rp 0)')
            ->assertSee('Rp 278.000');
    }

    public function test_laporan_peringkat_and_stok_pagination_and_sarpras_style_ui(): void
    {
        $manager = $this->makeUser('Manajer');
        $unit = \App\Models\Unit::firstOrCreate(['kode' => 'PCS'], ['nama' => 'Pcs', 'is_active' => true]);
        $today = now('Asia/Jakarta');
        $start = $today->copy()->startOfMonth()->toDateString();
        $end = $today->copy()->endOfMonth()->toDateString();

        $existingActiveProducts = \App\Models\Product::where('is_active', true)->count();

        for ($i = 1; $i <= 12; $i++) {
            \App\Models\Customer::create([
                'nama_lengkap' => sprintf('Warga Peringkat %02d', $i),
                'asal_wilayah' => 'Warga Desa',
                'rt' => '001',
                'rw' => '002',
                'is_anggota_koperasi' => $i <= 5,
            ]);

            \App\Models\Product::create([
                'sku' => sprintf('STK-PG-%02d', $i),
                'nama' => sprintf('Barang Stok Paginasi %02d', $i),
                'sumber_barang' => $i <= 6 ? 'AGRINAS' : 'UMKM',
                'kategori' => 'Sembako',
                'is_subsidi' => $i <= 3,
                'is_pupuk_subsidi' => false,
                'unit_id' => $unit->id,
                'stok_gudang' => 10,
                'stok_jual' => $i <= 2 ? 2 : 15,
                'stok_kritis' => 5,
                'harga_beli' => 10000,
                'harga_jual' => 12000,
                'is_active' => true,
            ]);
        }

        // Peringkat halaman 1 & 2 (10 baris per halaman)
        $p1 = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'peringkat',
            'start_date' => $start,
            'end_date' => $end,
            'per_page' => 10,
            'page' => 1,
        ]))
            ->assertOk()
            ->assertSee('data-kdkmp-ajax-root', false)
            ->assertSee('Memuat data...')
            ->assertSee('Total Konsumen')
            ->assertSee('#1')
            ->assertSee('#10');
        $this->assertCount(10, $p1->viewData('rankingsPage')->items());
        $this->assertSame(12, $p1->viewData('peringkatSummary')['total_konsumen']);
        $this->assertSame(5, $p1->viewData('peringkatSummary')['anggota_count']);

        $p2 = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'peringkat',
            'start_date' => $start,
            'end_date' => $end,
            'per_page' => 10,
            'page' => 2,
        ]))
            ->assertOk()
            ->assertSee('#11')
            ->assertSee('#12');
        $this->assertCount(2, $p2->viewData('rankingsPage')->items());

        // Pencarian q pada peringkat
        $pSearch = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'peringkat',
            'start_date' => $start,
            'end_date' => $end,
            'q' => 'Peringkat 12',
        ]))->assertOk()->assertSee('Warga Peringkat 12');
        $this->assertCount(1, $pSearch->viewData('rankingsPage')->items());

        // Stok halaman 1 & 2 + filter sumber_barang + PDF/Excel tetap bisa diakses
        $s1 = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'stok',
            'start_date' => $start,
            'end_date' => $end,
            'q' => 'STK-PG-',
            'per_page' => 10,
            'page' => 1,
        ]))
            ->assertOk()
            ->assertSee('data-kdkmp-ajax-root', false)
            ->assertSee('Memuat data...')
            ->assertSee('Total SKU Aktif')
            ->assertSee('Stok Kritis / Minus')
            ->assertSee('Subsidi')
            ->assertSee('Non Subsidi');
        $this->assertCount(10, $s1->viewData('productsPage')->items());
        $this->assertSame(12, $s1->viewData('stokSummary')['total_sku']);
        $this->assertSame(2, $s1->viewData('stokSummary')['stok_kritis']);

        // Tanpa filter q, total SKU ikut mencakup produk bawaan seeder
        $sAll = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'stok',
            'start_date' => $start,
            'end_date' => $end,
            'per_page' => 10,
            'page' => 1,
        ]))->assertOk();
        $this->assertSame($existingActiveProducts + 12, $sAll->viewData('stokSummary')['total_sku']);

        $s2 = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'stok',
            'start_date' => $start,
            'end_date' => $end,
            'q' => 'STK-PG-',
            'per_page' => 10,
            'page' => 2,
        ]))->assertOk()->assertSee('Barang Stok Paginasi 12');
        $this->assertCount(2, $s2->viewData('productsPage')->items());

        $sFilter = $this->actingAs($manager)->get(route('laporan.index', [
            'tab' => 'stok',
            'start_date' => $start,
            'end_date' => $end,
            'q' => 'STK-PG-',
            'sumber_barang' => 'UMKM',
        ]))->assertOk();
        $this->assertSame(6, $sFilter->viewData('stokSummary')['total_sku']);

        $this->actingAs($manager)->get(route('laporan.pdf', ['tab' => 'peringkat', 'start_date' => $start, 'end_date' => $end]))->assertOk();
        $this->actingAs($manager)->get(route('laporan.pdf', ['tab' => 'stok', 'start_date' => $start, 'end_date' => $end]))->assertOk();
    }

    public function test_vehicle_per_unit_plates_tab1_tab2_tab4_operasional_and_historical_snapshot(): void
    {
        $manager = $this->makeUser('Manajer');
        $vehicleCat = SarprasCategory::where('is_vehicle', true)->firstOrFail();

        // 1. Validasi duplikat & wajib isi di Tab 1 (qty = 2)
        $this->actingAs($manager)->postJson(route('sarpras.aset.store'), [
            'kode_aset' => 'SRP-DUP-01',
            'category_id' => $vehicleCat->id,
            'nama_aset' => 'Motor bak roda 3',
            'tipe_aset' => 'massal',
            'qty' => 2,
            'plat_nomor_list' => ['g5678bb', 'G 5678 BB'],
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ])->assertStatus(422)->assertJsonValidationErrors(['plat_nomor_list.1']);

        $this->actingAs($manager)->postJson(route('sarpras.aset.store'), [
            'kode_aset' => 'SRP-EMPTY-01',
            'category_id' => $vehicleCat->id,
            'nama_aset' => 'Motor bak roda 3',
            'tipe_aset' => 'massal',
            'qty' => 2,
            'plat_nomor_list' => ['g5678bb', ''],
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ])->assertStatus(422)->assertJsonValidationErrors(['plat_nomor_list.1']);

        // Simpan 2 unit dengan auto-normalize (g5678bb -> G 5678 BB, g9012cc -> G 9012 CC)
        $this->actingAs($manager)->post(route('sarpras.aset.store'), [
            'kode_aset' => 'SRP-MTR-02',
            'category_id' => $vehicleCat->id,
            'nama_aset' => 'Motor bak roda 3',
            'tipe_aset' => 'massal',
            'qty' => 2,
            'plat_nomor_list' => ['g5678bb', 'g9012cc'],
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'aset']));

        $motor = SarprasAsset::where('kode_aset', 'SRP-MTR-02')->firstOrFail();
        $this->assertSame(['G 5678 BB', 'G 9012 CC'], $motor->plat_nomor_list);

        // Kedua unit belum ada plat diperbolehkan (tidak dianggap duplikat)
        $this->actingAs($manager)->post(route('sarpras.aset.store'), [
            'kode_aset' => 'SRP-NOP-02',
            'category_id' => $vehicleCat->id,
            'nama_aset' => 'Motor Baru',
            'tipe_aset' => 'massal',
            'qty' => 2,
            'plat_belum_ada' => [1, 1],
            'plat_nomor_list' => ['', ''],
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'aset']));
        $noPlateAsset = SarprasAsset::where('kode_aset', 'SRP-NOP-02')->firstOrFail();
        $this->assertSame(['BELUM ADA PLAT', 'BELUM ADA PLAT'], $noPlateAsset->plat_nomor_list);

        // Tampilan Tab 1 menampilkan badge kedua plat dan tidak ada atribut x-data terpotong tanda kutip ganda
        $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'aset']))
            ->assertOk()
            ->assertSee('G 5678 BB')
            ->assertSee('G 9012 CC')
            ->assertDontSee('`Plat "${val}"', false);

        // Export Excel mengandung kedua plat dipisahkan ';'
        $expRes = $this->actingAs($manager)->get(route('sarpras.aset.export', ['q' => 'SRP-MTR-02']))->assertOk();
        $sheet = IOFactory::load($expRes->getFile()->getPathname())->getSheet(0);
        $this->assertSame('G 5678 BB; G 9012 CC', $sheet->getCell('F2')->getValue());

        // 2. Tab 2: Wajib pilih unit plat terdampak untuk qty > 1
        $this->actingAs($manager)->postJson(route('sarpras.kejadian.store'), [
            'kode_laporan' => 'KJD-PLT-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $motor->id,
            'identitas_unit' => '',
            'tanggal_kejadian' => now()->format('Y-m-d H:i:s'),
            'jenis_kejadian' => 'Kerusakan Ringan',
            'prioritas' => 'normal',
            'dampak_operasional' => 'buka_normal',
            'deskripsi_kejadian' => 'Ban bocor',
            'status_penanganan' => 'Dilaporkan',
        ])->assertStatus(422)->assertJsonValidationErrors(['identitas_unit']);

        $this->actingAs($manager)->post(route('sarpras.kejadian.store'), [
            'kode_laporan' => 'KJD-PLT-01',
            'cakupan_laporan' => 'aset_sarpras',
            'asset_id' => $motor->id,
            'identitas_unit' => 'g5678bb',
            'tanggal_kejadian' => now()->format('Y-m-d H:i:s'),
            'jenis_kejadian' => 'Kerusakan Ringan',
            'prioritas' => 'normal',
            'dampak_operasional' => 'buka_normal',
            'deskripsi_kejadian' => 'Ban belakang bocor',
            'status_penanganan' => 'Dilaporkan',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'kejadian']));

        $incident = SarprasIncident::where('kode_laporan', 'KJD-PLT-01')->firstOrFail();
        $this->assertSame('G 5678 BB', $incident->identitas_unit);

        // Buat share link publik & cek tampil di internal, publik, dan PDF A4
        $this->actingAs($manager)->post(route('sarpras.kejadian.share.save', $incident), [
            'action' => 'save',
            'expiry_preset' => '3',
            'logo_mode' => 'both',
        ])->assertOk();
        $incident->refresh();

        $this->actingAs($manager)->get(route('sarpras.index', ['tab' => 'kejadian']))->assertOk()->assertSee('G 5678 BB');
        $this->actingAs($manager)->get(route('sarpras.kejadian.pdf', $incident))->assertOk()->assertSee('G 5678 BB');
        $this->get(route('public.incident.show', $incident->share_token))->assertOk()->assertSee('G 5678 BB');

        // 3. Tab 4 BBM: chip plat wajib untuk qty > 1, odometer & km/L terpisah per unit plat
        $this->actingAs($manager)->postJson(route('sarpras.bbm.store'), [
            'asset_id' => $motor->id,
            'plat_nomor' => '',
            'tanggal_isi' => now()->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Antar barang droping',
            'liter' => 5,
            'total_biaya' => 50000,
            'odometer_km' => 1000,
            'petugas_nama' => 'Slamet',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertStatus(422)->assertJsonValidationErrors(['plat_nomor']);

        // Unit G 5678 BB: isi 1000 km (5 L), lalu 1100 km (5 L) -> 20 km/L
        $this->actingAs($manager)->post(route('sarpras.bbm.store'), [
            'asset_id' => $motor->id,
            'plat_nomor' => 'G 5678 BB',
            'tanggal_isi' => now()->subDay()->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Antar barang droping',
            'liter' => 5,
            'total_biaya' => 50000,
            'odometer_km' => 1000,
            'petugas_nama' => 'Slamet',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'bbm']));

        $this->actingAs($manager)->post(route('sarpras.bbm.store'), [
            'asset_id' => $motor->id,
            'plat_nomor' => 'G 5678 BB',
            'tanggal_isi' => now()->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Antar barang droping',
            'liter' => 5,
            'total_biaya' => 50000,
            'odometer_km' => 1100,
            'petugas_nama' => 'Slamet',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'bbm']))
            ->assertSessionMissing('warning');

        // Unit G 9012 CC: odo 200 km -> TIDAK memicu warning terhadap odo 1100 km milik G 5678 BB
        $this->actingAs($manager)->post(route('sarpras.bbm.store'), [
            'asset_id' => $motor->id,
            'plat_nomor' => 'G 9012 CC',
            'tanggal_isi' => now()->format('Y-m-d H:i:s'),
            'jenis_bbm' => 'Pertalite',
            'keperluan' => 'Ambil barang UMKM',
            'liter' => 4,
            'total_biaya' => 40000,
            'odometer_km' => 200,
            'petugas_nama' => 'Rudi',
            'metode_bayar' => 'Tunai',
            'sumber_biaya' => 'kas_sendiri',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'bbm']))
            ->assertSessionMissing('warning');

        // Filter Tab 4 per unit plat G 5678 BB -> 20 km/L, 10 L
        $bbmFiltered = $this->actingAs($manager)->get(route('sarpras.index', [
            'tab' => 'bbm',
            'vehicle_key' => $motor->id.'|G 5678 BB',
        ]))->assertOk()->assertSee('G 5678 BB')->assertDontSee('Ambil barang UMKM');
        $this->assertSame(10.0, (float) $bbmFiltered->viewData('fuelSummary')['total_liter']);
        $this->assertSame(20.0, (float) $bbmFiltered->viewData('fuelSummary')['estimasi_km_per_liter']);

        // Auto-sync deskripsi di /operasional menyertakan plat nomor (G 5678 BB)
        $fuelExp = OperationalExpense::where('auto_source', 'fuel_log')->where('keterangan', 'like', '%G 5678 BB%')->firstOrFail();
        $this->assertStringContainsString('[BBM] Motor bak roda 3 (G 5678 BB)', $fuelExp->keterangan);
        $this->actingAs($manager)->get(route('operasional.index', ['tab' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('BBM Motor bak roda 3 (G 5678 BB)');

        // 4. Snapshot historis: ubah plat di Tab 1 menjadi 1 unit G 1111 ZZ -> log lama & incident lama tetap G 5678 BB
        $this->actingAs($manager)->put(route('sarpras.aset.update', $motor), [
            'kode_aset' => 'SRP-MTR-02',
            'category_id' => $vehicleCat->id,
            'nama_aset' => 'Motor bak roda 3',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'plat_nomor_list' => ['G 1111 ZZ'],
            'sumber_perolehan' => 'Agrinas',
            'kondisi_saat_ini' => 'Baik',
        ])->assertRedirect(route('sarpras.index', ['tab' => 'aset']));

        $motor->refresh();
        $incident->refresh();
        $this->assertSame(['G 1111 ZZ'], $motor->plat_nomor_list);
        $this->assertSame('G 5678 BB', $incident->identitas_unit);
        $this->assertSame(2, SarprasFuelLog::where('asset_id', $motor->id)->where('plat_nomor', 'G 5678 BB')->count());
        $this->assertSame(1, SarprasFuelLog::where('asset_id', $motor->id)->where('plat_nomor', 'G 9012 CC')->count());
    }
}

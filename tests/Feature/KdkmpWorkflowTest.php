<?php

namespace Tests\Feature;

use App\Models\AgrinasTransfer;
use App\Models\Customer;
use App\Models\GasCylinderBalance;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\ShiftReconciliation;
use App\Models\Stb;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\JsonBackupRestoreService;
use App\Services\SecurityCryptoService;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KdkmpWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private string $lockFile;
    private bool $createdLockFile = false;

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
        if ($this->createdLockFile && file_exists($this->lockFile)) {
            @unlink($this->lockFile);
        }
        parent::tearDown();
    }

    public function test_installer_is_locked_when_installed_and_no_public_register(): void
    {
        $this->get('/install')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
        $this->get('/login')->assertStatus(200)->assertSee('Simkopdes');
    }

    public function test_crypto_aes256_masking_and_manager_reveal_audit(): void
    {
        $crypto = app(SecurityCryptoService::class);
        $nik = '3328091203900004';
        $enc = $crypto->encrypt($nik);

        $this->assertNotEquals($nik, $enc);
        $this->assertEquals($nik, $crypto->decrypt($enc));
        $this->assertEquals('332809******0004', $crypto->mask($nik));

        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer1']);
        $customer = Customer::create([
            'nama_lengkap' => 'Budi Petani',
            'asal_wilayah' => 'Warga Desa',
            'nik_encrypted' => $enc,
            'nik_hash' => $crypto->hash($nik),
            'nik_masked' => $crypto->mask($nik),
        ]);

        $this->actingAs($manager)
            ->postJson(route('master.konsumen.reveal', $customer))
            ->assertOk()
            ->assertJson(['ok' => true, 'nik' => $nik]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $manager->id,
            'target_type' => 'Customer',
            'target_id' => (string) $customer->id,
        ]);
    }

    public function test_core_modules_end_to_end_stb_qc_retur_sale_and_agrinas(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_e2e']);
        $this->actingAs($manager);

        // 1. All core pages load 200 OK
        foreach ([
            '/dashboard',
            '/absensi',
            '/sdm',
            '/master?tab=produk',
            '/master?tab=satuan',
            '/master?tab=penyalur',
            '/master?tab=konsumen',
            '/master?tab=pembayaran',
            '/stb',
            '/qc-gudang?tab=qc',
            '/qc-gudang?tab=stok',
            '/qc-gudang?tab=retur',
            '/qc-gudang?tab=gas',
            '/penjualan?tab=penjualan',
            '/penjualan?tab=tutup-shift',
            '/penjualan?tab=setoran-agrinas',
            '/operasional?tab=pengeluaran',
            '/operasional?tab=kunjungan',
            '/dokumen',
            '/laporan?tab=keuangan',
            '/laporan?tab=peringkat',
            '/pengaturan?tab=identitas',
            '/pengaturan?tab=wa',
            '/pengaturan?tab=akses',
            '/pengaturan?tab=sistem',
        ] as $url) {
            $this->get($url)->assertStatus(200);
        }

        // 2. STB & QC Droping (with damaged qty creating auto return)
        $supplier = Supplier::first();
        $beras = Product::where('sku', 'AGR-SPHP-5KG')->first();
        $awalGudang = (float) $beras->stok_gudang;

        $this->post(route('stb.store'), [
            'no_stb' => 'STB-TEST-001',
            'no_do' => 'DO-100',
            'tanggal_terima' => now()->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'items' => [
                [
                    'product_id' => $beras->id,
                    'qty_diterima' => 10,
                    'harga_beli_satuan' => 58000,
                    'expired_date' => now()->addDays(15)->toDateString(),
                    'kode_batch' => 'BCH-STB-001',
                ],
            ],
        ])->assertRedirect(route('stb.index'));

        $stb = Stb::where('no_stb', 'STB-TEST-001')->firstOrFail();
        $stbItem = $stb->items->first();

        // Filter tanggal, Select2 penyalur & Detail STB
        $this->get(route('stb.index', [
            'supplier_id' => $supplier->id,
            'tanggal_dari' => now()->toDateString(),
            'tanggal_sampai' => now()->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('STB-TEST-001')
            ->assertSee('Jumlah Item')
            ->assertSee('1 Item')
            ->assertDontSee('Rincian Item Barang')
            ->assertSee('Cari nama / kode penyalur')
            ->assertSee('Modal Detail STB')
            ->assertSee('paginatedDetailItems');

        $this->get(route('stb.index', [
            'tanggal_dari' => '2099-01-01',
        ]))
            ->assertOk()
            ->assertDontSee('STB-TEST-001');

        $this->post(route('qc.submit', $stb), [
            'items' => [
                $stbItem->id => [
                    'qty_baik' => 8,
                    'qty_rusak' => 2,
                    'kode_batch' => 'BCH-STB-001',
                    'expired_date' => now()->addDays(15)->toDateString(),
                    'alasan_rusak' => 'Karung robek 2 sak',
                ],
            ],
        ])->assertRedirect();

        $beras->refresh();
        $this->assertEquals($awalGudang + 8, (float) $beras->stok_gudang);
        $this->assertDatabaseHas('returns', ['stb_id' => $stb->id, 'qty' => 2, 'status' => 'menunggu']);
        $this->assertDatabaseHas('product_batches', [
            'product_id' => $beras->id,
            'supplier_id' => $supplier->id,
            'stb_id' => $stb->id,
            'kode_batch' => 'BCH-STB-001',
            'qty_awal' => 8,
            'qty_sisa' => 8,
        ]);

        // Pencatatan Mandiri Batch Kedaluwarsa, Edit, Dashboard FEFO, Export Excel Berfilter, Ajukan Retur & Hapus
        $this->post(route('qc.batches.store'), [
            'product_id' => $beras->id,
            'supplier_id' => $supplier->id,
            'qty' => 12,
            'expired_date' => now()->subDays(2)->toDateString(),
            'notes' => 'Rak B-03 Gudang Belakang',
        ])->assertRedirect(route('qc.index', ['tab' => 'kadaluwarsa']));

        $manualBatch = ProductBatch::whereNull('stb_id')->latest('id')->firstOrFail();
        $this->assertStringStartsWith('BCH-', $manualBatch->kode_batch);
        $this->assertEquals('kadaluwarsa', $manualBatch->expiryStatus());

        // Edit batch
        $this->put(route('qc.batches.update', $manualBatch), [
            'product_id' => $beras->id,
            'supplier_id' => $supplier->id,
            'kode_batch' => $manualBatch->kode_batch,
            'qty' => 12,
            'qty_sisa' => 10,
            'expired_date' => now()->addDays(10)->toDateString(),
            'notes' => 'Dipindah ke display depan FEFO',
        ])->assertRedirect(route('qc.index', ['tab' => 'kadaluwarsa']));
        $this->assertEquals('mendekati', $manualBatch->fresh()->expiryStatus());

        // Dashboard FEFO alert shows near-expiry batches
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Peringatan Batch Kedaluwarsa')
            ->assertSee('BCH-STB-001');

        // Filtered Kadaluwarsa page & Filtered Excel export
        $filterParams = [
            'tab' => 'kadaluwarsa',
            'supplier_id' => $supplier->id,
            'kategori' => 'Sembako',
            'sumber_barang' => 'AGRINAS',
            'expiry_status' => 'mendekati',
            'expired_from' => now()->toDateString(),
            'expired_to' => now()->addDays(30)->toDateString(),
        ];
        $this->get(route('qc.index', $filterParams))
            ->assertOk()
            ->assertSee('BCH-STB-001')
            ->assertSee($manualBatch->kode_batch);

        $exportResp = $this->get(route('qc.batches.export', $filterParams));
        $exportResp->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $exportResp->headers->get('content-type')
        );

        // Quick Retur from batch
        $this->post(route('qc.batches.retur', $manualBatch), [
            'qty' => 4,
            'alasan' => 'Mendekati kedaluwarsa, ajukan tukar ke penyalur',
        ])->assertRedirect(route('qc.index', ['tab' => 'retur']));
        $this->assertEquals(6, (int) $manualBatch->fresh()->qty_sisa);

        // Delete manual batch
        $this->delete(route('qc.batches.destroy', $manualBatch))
            ->assertRedirect(route('qc.index', ['tab' => 'kadaluwarsa']));
        $this->assertDatabaseMissing('product_batches', ['id' => $manualBatch->id]);

        // Tanpa Kedaluwarsa (Non-Expired) — Gas LPG & batch tanpa expired_date
        $lpg = Product::where('sku', 'AGR-LPG-3KG')->firstOrFail();
        $this->assertTrue($lpg->tanpa_kadaluarsa);

        $this->post(route('qc.batches.store'), [
            'product_id' => $lpg->id,
            'supplier_id' => $supplier->id,
            'kode_batch' => 'BCH-LPG-NONEXP',
            'qty' => 15,
            'tanpa_kadaluarsa' => '1',
            'notes' => 'Tabung LPG non-expired',
        ])->assertRedirect(route('qc.index', ['tab' => 'kadaluwarsa']));

        $this->assertDatabaseHas('product_batches', [
            'kode_batch' => 'BCH-LPG-NONEXP',
            'expired_date' => null,
        ]);

        $this->get(route('qc.index', ['tab' => 'kadaluwarsa', 'expiry_status' => 'non_expired']))
            ->assertOk()
            ->assertSee('BCH-LPG-NONEXP')
            ->assertSee('Tanpa Kedaluwarsa');

        // Dashboard FEFO alert should NOT show non-expiring LPG batch
        $this->get('/dashboard')
            ->assertOk()
            ->assertDontSee('BCH-LPG-NONEXP');

        $this->get(route('qc.batches.export', ['expiry_status' => 'non_expired']))
            ->assertOk();

        // Resolve Retur with Ganti Barang Baru
        $retur = ReturnItem::where('stb_id', $stb->id)->firstOrFail();
        $this->post(route('qc.retur.resolve', $retur), ['jenis_penyelesaian' => 'Ganti Barang Baru'])->assertRedirect();
        $beras->refresh();
        $this->assertEquals($awalGudang + 10, (float) $beras->stok_gudang);

        // 3. Wajib Open Shift sebelum Penjualan + DateRangePicker default Hari Ini + Struk WA + Edit/Koreksi
        $gas = Product::where('sku', 'AGR-LPG-3KG')->first();
        $pupuk = Product::where('sku', 'AGR-UREA-50KG')->first();
        $tunai = PaymentMethod::where('tipe', 'tunai')->first();
        $nonTunai = PaymentMethod::where('tipe', 'non_tunai')->first();

        $this->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Wajib Open Shift Terlebih Dahulu');

        // Ditolak sebelum Open Shift
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-BLOCKED-001',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $tunai->id,
            'items' => [['product_id' => $gas->id, 'qty' => 1]],
        ])->assertSessionHas('error');
        $this->assertDatabaseMissing('sales', ['no_nota' => 'INV-BLOCKED-001']);

        $this->post(route('penjualan.shift.open'), [
            'tanggal' => now()->toDateString(),
        ])->assertRedirect(route('penjualan.index', ['tab' => 'tutup-shift']));

        $openShift = ShiftReconciliation::where('status', 'open')->whereDate('tanggal', now()->toDateString())->firstOrFail();

        $gasBalBefore = GasCylinderBalance::where('ukuran_gas', '3 kg')->first();
        $isiBefore = $gasBalBefore->isi_layak_jual;
        $kosongBefore = $gasBalBefore->kosong_layak_tukar;

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-TEST-001',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $tunai->id,
            'uang_diterima' => 200000,
            'musim_tanam' => 'MT 1',
            'status_pengambilan_pupuk' => 'Diambil Langsung',
            'items' => [
                // Pass tampered harga_satuan = 1 to verify server locks price to Master Produk
                ['product_id' => $gas->id, 'qty' => 2, 'harga_satuan' => 1],
                ['product_id' => $pupuk->id, 'qty' => 1, 'harga_satuan' => 1],
            ],
        ])->assertRedirect();

        // Non-tunai sale to test automatic non-tunai breakdown & close shift profit
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-TEST-NT-02',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $nonTunai->id,
            'items' => [
                ['product_id' => $beras->id, 'qty' => 1, 'harga_satuan' => 1],
            ],
        ])->assertRedirect();

        $sale = Sale::where('no_nota', 'INV-TEST-001')->firstOrFail();
        $this->assertEquals(149500.0, (float) $sale->total_agrinas);
        $this->assertEquals($openShift->id, $sale->shift_reconciliation_id);
        $this->assertTrue($sale->has_pupuk_subsidi);

        $gasBalAfter = GasCylinderBalance::where('ukuran_gas', '3 kg')->first();
        $this->assertEquals($isiBefore - 2, $gasBalAfter->isi_layak_jual);
        $this->assertEquals($kosongBefore + 2, $gasBalAfter->kosong_layak_tukar);

        // Tabel penjualan: tanpa kolom Item Barang panjang, tampilkan Detail + Cetak Struk + WA + Edit
        $this->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('INV-TEST-001')
            ->assertSee('2 Item')
            ->assertDontSee('<th class="px-3.5 py-3 text-left">Item Barang</th>', false)
            ->assertSee('Detail Transaksi')
            ->assertSee('Cetak Struk Penjualan')
            ->assertSee('wa.me');

        // Preview Struk Penjualan & WhatsApp wa.me
        $this->get(route('penjualan.struk', $sale))
            ->assertOk()
            ->assertSee('Struk Penjualan')
            ->assertSee('INV-TEST-001')
            ->assertSee('wa.me');

        // Edit / Koreksi Penjualan + Hapus Penjualan (uji dengan transaksi sementara agar total shift utama tetap akurat)
        $stokBerasAwal = (float) $beras->fresh()->stok_jual;
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-KOREKSI-01',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $tunai->id,
            'uang_diterima' => 70000,
            'items' => [['product_id' => $beras->id, 'qty' => 2]],
        ])->assertRedirect();

        $tempSale = Sale::where('no_nota', 'INV-KOREKSI-01')->firstOrFail();
        $this->put(route('penjualan.update', $tempSale), [
            'no_nota' => 'INV-KOREKSI-01-FIX',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $nonTunai->id,
            'catatan' => 'Koreksi harga & qty rekap',
            'items' => [['product_id' => $beras->id, 'qty' => 1, 'harga_satuan' => 60000]],
        ])->assertRedirect()->assertSessionHas('success');

        $tempSale->refresh();
        $this->assertEquals('INV-KOREKSI-01-FIX', $tempSale->no_nota);
        $this->assertEquals(60000.0, (float) $tempSale->total_grand);
        $this->assertEquals($stokBerasAwal - 1, (float) $beras->fresh()->stok_jual);

        $this->delete(route('penjualan.destroy', $tempSale))->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('sales', ['id' => $tempSale->id]);
        $this->assertEquals($stokBerasAwal, (float) $beras->fresh()->stok_jual);

        // Verify live Non-Tunai automatic table appears before closing shift
        $this->get(route('penjualan.index', ['tab' => 'tutup-shift']))
            ->assertOk()
            ->assertSee('INV-TEST-NT-02')
            ->assertSee('SHIFT HARIAN SEDANG BUKA');

        // Close daily shift -> automatically calculates tunai, non_tunai, agrinas, total_keuntungan
        $this->post(route('penjualan.shift.close'), [
            'tanggal' => now()->toDateString(),
            'tunai_fisik_laci' => 149500,
        ])->assertRedirect(route('penjualan.index', ['tab' => 'tutup-shift']));

        $openShift->refresh();
        $this->assertEquals('closed', $openShift->status);
        $this->assertEquals(149500.0, (float) $openShift->total_tunai_sistem);
        $this->assertEquals(62500.0, (float) $openShift->total_non_tunai_sistem);
        $this->assertEquals(212000.0, (float) $openShift->total_agrinas);
        $this->assertEquals(17000.0, (float) $openShift->total_keuntungan); // (2*2500) + (1*7500) + (1*4500)

        // Riwayat Close Shift full-width + Modal Detail Per Barang/Konsumen + Cetak Sales Per Day
        $this->get(route('penjualan.index', ['tab' => 'tutup-shift']))
            ->assertOk()
            ->assertSee('Sales/Barang')
            ->assertSee('Sales/Konsumen')
            ->assertSee('Rekap Barang Keluar')
            ->assertSee('Rekap Per Konsumen');

        $this->get(route('penjualan.shift.print', ['shift' => $openShift, 'mode' => 'barang']))
            ->assertOk()
            ->assertSee('DAFTAR BARANG KELUAR / TERJUAL')
            ->assertSee('Stok Jual Sistem')
            ->assertSee('Cek Fisik')
            ->assertSee('AGR-LPG-3KG')
            ->assertSee('AGR-UREA-50KG');

        $this->get(route('penjualan.shift.print', ['shift' => $openShift, 'mode' => 'konsumen']))
            ->assertOk()
            ->assertSee('BERDASARKAN KONSUMEN')
            ->assertSee('Pembeli Umum');

        // Reminder on setoran-agrinas shows unpaid closed shift before transfer
        $this->get(route('penjualan.index', ['tab' => 'setoran-agrinas']))
            ->assertOk()
            ->assertSee('Pengingat Kewajiban Setoran Harian Agrinas')
            ->assertSee('Setor Sekarang');

        // 4. Agrinas Transfer linked to Close Shift + Laporan Keuangan Otomatis + JSON Backup/Restore
        $this->post(route('penjualan.agrinas.store'), [
            'shift_reconciliation_id' => $openShift->id,
            'tanggal_transfer' => now()->format('Y-m-d H:i:s'),
            'nominal' => 100000,
            'bank_tujuan' => 'Bank BRI',
            'nomor_referensi' => 'REF-9988',
        ])->assertRedirect();

        $this->assertEquals(100000.0, (float) AgrinasTransfer::sum('nominal'));
        $tf = AgrinasTransfer::latest('id')->firstOrFail();
        $this->assertEquals($openShift->id, $tf->shift_reconciliation_id);
        $this->assertEquals(now()->toDateString(), $tf->tanggal_shift?->toDateString());

        // Laporan Keuangan otomatis includes Close Shift + Tabel Khusus Non-Tunai
        $this->get(route('laporan.index', ['tab' => 'keuangan']))
            ->assertOk()
            ->assertSee('Laporan Otomatis Close Shift Harian')
            ->assertSee('Tabel Khusus Transaksi Non-Tunai')
            ->assertSee('INV-TEST-NT-02');

        $backup = app(JsonBackupRestoreService::class);
        $json = $backup->exportDatabaseJson();
        $restored = $backup->restoreDatabaseJson($json);
        $this->assertArrayHasKey('sales', $restored);
        $this->assertEquals(1, Sale::where('no_nota', 'INV-TEST-001')->count());

        // 5. Front-End A4 Print (JS window.print, tanpa DomPDF) & Excel Export endpoints return 200
        $this->get(route('stb.pdf', $stb))->assertOk()->assertSee('window.print()');
        $retPdf = \App\Models\ReturnItem::latest('id')->first();
        if ($retPdf) {
            $this->get(route('qc.retur.pdf', $retPdf))->assertOk()->assertSee('window.print()');
        }
        $this->get(route('penjualan.nota-pdf', $sale))->assertOk()->assertSee('window.print()');
        $this->get(route('penjualan.agrinas.pdf'))->assertOk()->assertSee('window.print()');
        $this->get(route('laporan.pdf', ['tab' => 'keuangan']))->assertOk()->assertSee('window.print()');
        $this->get(route('penjualan.agrinas.excel'))->assertStatus(200);
        $this->get(route('laporan.excel', ['tab' => 'sdm']))->assertStatus(200);

        // 6. Access Control: Kasir blocked (403) from /pengaturan & /sdm
        $kasir = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_test']);
        $this->actingAs($kasir)->get('/pengaturan')->assertStatus(403);
        $this->actingAs($kasir)->get('/sdm')->assertStatus(403);
        $this->actingAs($kasir)->get('/penjualan')->assertStatus(200);
    }

    public function test_master_product_price_history_sdm_absensi_and_maintenance(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_extra']);
        $this->actingAs($manager);

        $unit = Unit::where('kode', 'SAK')->first();
        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $this->post(route('master.produk.store'), [
            'sku' => 'TEST-BRS-01',
            'nama' => 'Beras Uji Coba',
            'sumber_barang' => 'UMKM',
            'is_subsidi' => '1',
            'unit_id' => $unit->id,
            'harga_jual' => 55000,
            'stok_gudang' => 10,
            'stok_jual' => 5,
            'photos' => [
                ['data_url' => $tinyPng, 'name' => 'beras.png'],
            ],
        ])->assertRedirect();

        $prod = Product::where('sku', 'TEST-BRS-01')->firstOrFail();
        $this->assertTrue($prod->is_subsidi);
        $this->assertNull($prod->harga_beli);
        $this->assertCount(1, $prod->photos);
        $this->assertNull($prod->photos[0]['telegram_file_id']);
        $localPath = $prod->photos[0]['local_path'];
        $this->assertFileExists(public_path($localPath));

        // Filter Master Produk bersubsidi + Detail Modal Produk, Konsumen & SDM
        $this->get(route('master.index', ['tab' => 'produk', 'khusus' => 'subsidi']))
            ->assertOk()
            ->assertSee('TEST-BRS-01')
            ->assertSee('Detail Produk / Barang');
        $this->get(route('master.index', ['tab' => 'konsumen']))
            ->assertOk()
            ->assertSee('Detail Konsumen / Anggota');
        $this->get(route('sdm.index'))
            ->assertOk()
            ->assertSee('Modal Detail Karyawan / SDM')
            ->assertSee('openDetail');
        $this->get(route('stb.index'))
            ->assertOk()
            ->assertSee('Ketik nama penyalur')
            ->assertSee('Ketik nama produk, SKU, barcode');

        // Reject product photo > 500 KB
        $oversizedB64 = 'data:image/png;base64,'.base64_encode(str_repeat('A', 520 * 1024));
        $this->post(route('master.produk.store'), [
            'sku' => 'TEST-BIG-01',
            'nama' => 'Produk Foto Kebesaran',
            'sumber_barang' => 'UMKM',
            'unit_id' => $unit->id,
            'harga_jual' => 10000,
            'photos' => [['data_url' => $oversizedB64, 'name' => 'big.png']],
        ])->assertSessionHasErrors('photos');

        // Update price without harga_beli -> records ProductPriceHistory with null beli
        $this->put(route('master.produk.update', $prod), [
            'sku' => 'TEST-BRS-01',
            'nama' => 'Beras Uji Coba',
            'sumber_barang' => 'UMKM',
            'unit_id' => $unit->id,
            'harga_jual' => 58000,
            'photos' => $prod->photos,
        ])->assertRedirect();

        $this->assertDatabaseHas('product_price_histories', [
            'product_id' => $prod->id,
            'harga_jual_lama' => 55000,
            'harga_jual_baru' => 58000,
        ]);
        $this->assertFalse($prod->fresh()->is_subsidi);

        // Shelf Label Paginated List, 1D Barcode (Code 128), & Front-End A4 Print
        $barcodeSvc = app(\App\Services\Barcode1DService::class);
        $svgMarkup = $barcodeSvc->toSvg('TEST-BRS-01');
        $this->assertStringContainsString('<svg', $svgMarkup);
        $this->assertStringContainsString('<rect', $svgMarkup);
        $this->assertStringContainsString('TEST-BRS-01', $svgMarkup);

        $this->get(route('master.produk.label-rak', ['q' => 'TEST-BRS-01']))
            ->assertOk()
            ->assertSee('Barcode 1D (Garis-Garis)')
            ->assertSee('TEST-BRS-01')
            ->assertSee('data:image/svg+xml;base64,', false);

        $this->get(route('master.produk.label-rak', [
            'qty' => [$prod->id => 2],
            'attrs' => ['nama', 'harga', 'barcode'],
            'pdf' => 1,
        ]))
            ->assertOk()
            ->assertSee('LABEL HARGA RAK')
            ->assertSee('Barcode 1D (Code 128)')
            ->assertSee('data:image/svg+xml;base64,', false)
            ->assertSee('window.print()');

        // Pengaturan Jadwal Buka Gerai, Reset 04:00, Toleransi 30 Menit, Off Karyawan & Libur Resmi
        $this->get(route('pengaturan.index', ['tab' => 'jadwal']))
            ->assertOk()
            ->assertSee('Aturan Tombol Cek In')
            ->assertSee('Jadwal Operasional Buka Gerai KDKMP')
            ->assertSee('Jadwal Off Resmi Gerai')
            ->assertSee('Jadwal Off Karyawan');

        $this->post(route('pengaturan.general'), [
            'group' => 'jadwal',
            'settings' => [
                'jam_reset_absensi' => '04:00',
                'toleransi_terlambat_menit' => '30',
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $daysPayload = [];
        foreach (range(1, 7) as $d) {
            $daysPayload[$d] = [
                'is_open' => 1,
                'open_time' => '08:00',
                'close_time' => '17:00',
                'notes' => $d === 7 ? 'Shift Minggu' : '',
            ];
        }
        $this->post(route('pengaturan.jadwal.save'), ['days' => $daysPayload])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('store_schedules', [
            'day_of_week' => 7,
            'is_open' => true,
            'notes' => 'Shift Minggu',
        ]);

        $dayOne = now('Asia/Jakarta')->startOfMonth()->addDays(2);
        $dayTwo = $dayOne->copy()->addDay();
        $dayThree = $dayOne->copy()->addDays(2);

        // Absensi GPS: Sebelum jam reset 04:00 WIB -> Cek In Terkunci
        $this->travelTo($dayOne->copy()->setTime(3, 30, 0));
        $this->post(route('absensi.store'), [
            'tipe' => 'masuk',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.915230,
            'longitude' => 109.113410,
            'accuracy_meters' => 10,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie-early.png']],
        ])->assertSessionHas('error');

        // Jam 08:15 WIB (dalam toleransi 30 menit dari buka 08:00) -> Halaman pakai Kamera Live + info backup
        $this->travelTo($dayOne->copy()->setTime(8, 15, 0));
        $this->get(route('absensi.index'))
            ->assertOk()
            ->assertSee('Hanya Sebagai Backup')
            ->assertSee('aplikasi utama')
            ->assertSee('Buka Kamera Live')
            ->assertSee('Ambil Foto')
            ->assertDontSee('type="file"', false);

        // Absensi GPS: Di Kantor (di luar area) -> Ditolak
        $this->post(route('absensi.store'), [
            'tipe' => 'masuk',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.950000,
            'longitude' => 109.150000,
            'accuracy_meters' => 10,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie2.png']],
        ])->assertSessionHas('error');

        // Absensi GPS: Cek In Di Kantor (dalam area, jam 08:15) -> Berhasil
        $this->post(route('absensi.store'), [
            'tipe' => 'masuk',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.915230,
            'longitude' => 109.113410,
            'accuracy_meters' => 10,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie.png']],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertTrue(\App\Models\Attendance::where('user_id', $manager->id)
            ->whereDate('tanggal', $dayOne->toDateString())
            ->where('tipe', 'masuk')
            ->where('lokasi_absen', 'kantor')
            ->where('status_area', 'Dalam Area Gerai')
            ->where('status_ketepatan', 'Terlambat')
            ->exists());

        // Cek Out sebelum jam tutup gerai (16:00 < 17:00) -> Ditolak
        $this->travelTo($dayOne->copy()->setTime(16, 0, 0));
        $this->post(route('absensi.store'), [
            'tipe' => 'pulang',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.915230,
            'longitude' => 109.113410,
            'accuracy_meters' => 10,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie-early-out.png']],
        ])->assertSessionHas('error');

        // Cek Out setelah jam tutup gerai (17:05 >= 17:00, Di Luar Kantor) -> Diizinkan
        $this->travelTo($dayOne->copy()->setTime(17, 5, 0));
        $this->post(route('absensi.store'), [
            'tipe' => 'pulang',
            'lokasi_absen' => 'luar',
            'latitude' => -6.950000,
            'longitude' => 109.150000,
            'accuracy_meters' => 10,
            'catatan' => 'Dinas luar Balai Desa',
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie3.png']],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertTrue(\App\Models\Attendance::where('user_id', $manager->id)
            ->whereDate('tanggal', $dayOne->toDateString())
            ->where('tipe', 'pulang')
            ->where('lokasi_absen', 'luar')
            ->where('status_area', 'Di Luar Area')
            ->exists());

        // Hari ke-2 lewat batas toleransi (08:35 > 08:30) -> Cek In Terkunci
        $this->travelTo($dayTwo->copy()->setTime(8, 35, 0));
        $this->post(route('absensi.store'), [
            'tipe' => 'masuk',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.915230,
            'longitude' => 109.113410,
            'accuracy_meters' => 10,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie-late.png']],
        ])->assertSessionHas('error');

        // Hari ke-2 jam 07:55 WIB dengan Jadwal Off Karyawan -> Absensi TIDAK dinonaktifkan & tercatat Masuk Saat Off
        $mgrEmp = \App\Models\Employee::firstOrCreate(
            ['user_id' => $manager->id],
            [
                'no_pegawai' => 'KDKMP-TST-01',
                'jabatan' => 'Manajer',
                'nama_lengkap' => $manager->name,
                'is_active' => true,
            ]
        );
        $this->travelTo($dayTwo->copy()->setTime(7, 55, 0));
        $this->post(route('pengaturan.off.store'), [
            'employee_id' => $mgrEmp->id,
            'tipe' => 'tanggal',
            'tanggal_mulai' => $dayTwo->toDateString(),
            'tanggal_selesai' => $dayTwo->toDateString(),
            'keterangan' => 'Giliran Off Test',
        ])->assertRedirect()->assertSessionHas('success');

        $this->get(route('absensi.index'))
            ->assertOk()
            ->assertSee('Info Jadwal Off Karyawan')
            ->assertDontSee('Fitur Absensi Sedang Dinonaktifkan');

        $this->get(route('sdm.index'))
            ->assertOk()
            ->assertSee('Off:');

        // Reset jam 04:00 sudah berlalu sehingga bisa Cek In baru di Day 2 (tanpa Cek Out -> tidak dihitung Hadir Lengkap di Rekap!)
        $this->post(route('absensi.store'), [
            'tipe' => 'masuk',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.915230,
            'longitude' => 109.113410,
            'accuracy_meters' => 10,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie-off.png']],
        ])->assertRedirect()->assertSessionHas('success');

        $latestAtt = \App\Models\Attendance::where('user_id', $manager->id)->latest('id')->first();
        $this->assertNotNull($latestAtt->employee_day_off_id);
        $this->assertStringContainsString('Masuk Saat Off', (string) $latestAtt->status_jadwal);

        // Rekap Kehadiran di /laporan?tab=sdm -> Hadir hanya jika Cek In DAN Cek Out (1 Hari hadir, 1 hari belum Cek Out)
        $this->get(route('laporan.index', ['tab' => 'sdm']))
            ->assertOk()
            ->assertSee('Rekap Kehadiran Karyawan')
            ->assertSee('1 Hari')
            ->assertSee('1 hari belum Cek Out')
            ->assertSee('Detail')
            ->assertSee('Cetak')
            ->assertSee(route('laporan.sdm.employee.pdf', ['employee' => $mgrEmp->id]), false);

        // Preview & Cetak A4 Front-End Rekap Kehadiran & Detail Kehadiran Per Karyawan (dengan Kop & Gambar)
        $this->get(route('laporan.pdf', ['tab' => 'sdm']))
            ->assertOk()
            ->assertSee('LAPORAN REKAP KEHADIRAN KARYAWAN')
            ->assertSee('size: A4 portrait', false)
            ->assertSee('window.print()', false);

        $this->get(route('laporan.sdm.employee.pdf', ['employee' => $mgrEmp->id]))
            ->assertOk()
            ->assertSee('LAPORAN KEHADIRAN KARYAWAN')
            ->assertSee($mgrEmp->nama_lengkap)
            ->assertSee('size: A4 portrait', false)
            ->assertSee('window.print()', false)
            ->assertSee('Selfie Cek In');

        // Papan Kehadiran Harian pada Day 1 -> Hadir Lengkap
        $this->get(route('absensi.board', ['tanggal' => $dayOne->toDateString()]))
            ->assertOk()
            ->assertSee('Hadir Lengkap')
            ->assertSee($manager->name);

        // Papan Kehadiran Harian pada Day 3 (jadwal Off Karyawan untuk manager tanpa absensi)
        $this->post(route('pengaturan.off.store'), [
            'employee_id' => $mgrEmp->id,
            'tipe' => 'tanggal',
            'tanggal_mulai' => $dayThree->toDateString(),
            'tanggal_selesai' => $dayThree->toDateString(),
            'keterangan' => 'Off Rutin Papan Info',
        ])->assertRedirect()->assertSessionHas('success');

        $this->get(route('absensi.board', ['tanggal' => $dayThree->toDateString()]))
            ->assertOk()
            ->assertSee('Jadwal Off Karyawan')
            ->assertSee('Off Rutin Papan Info');

        // Jadwal Off Resmi (Libur Natal / Lebaran) pada Day 3 -> Absensi DINONAKTIFKAN & tampil di Papan Kehadiran
        $this->travelTo($dayThree->copy()->setTime(9, 0, 0));
        $this->post(route('pengaturan.libur.store'), [
            'nama_libur' => 'Libur Natal & Tahun Baru',
            'tanggal_mulai' => $dayThree->toDateString(),
            'tanggal_selesai' => $dayThree->toDateString(),
            'disable_absensi' => 1,
            'keterangan' => 'Tutup Libur Nasional',
        ])->assertRedirect()->assertSessionHas('success');

        $this->get(route('absensi.index'))
            ->assertOk()
            ->assertSee('Fitur Absensi Sedang Dinonaktifkan')
            ->assertSee('Libur Natal & Tahun Baru');

        $this->get(route('absensi.board', ['tanggal' => $dayThree->toDateString()]))
            ->assertOk()
            ->assertSee('Libur Natal & Tahun Baru');

        $this->post(route('absensi.store'), [
            'tipe' => 'masuk',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.915230,
            'longitude' => 109.113410,
            'accuracy_meters' => 10,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'selfie-holiday.png']],
        ])->assertSessionHas('error');

        $holiday = \App\Models\StoreHoliday::where('nama_libur', 'Libur Natal & Tahun Baru')->first();
        if ($holiday) {
            $this->delete(route('pengaturan.libur.destroy', $holiday))->assertRedirect();
        }
        $this->travelBack();

        // Maintenance mode returns 503 for non-manager and 200 for manager
        app(\App\Services\DynamicConfigService::class)->set('maintenance_mode', '1');
        $this->actingAs($manager)->get('/dashboard')->assertStatus(200);

        $staff = User::factory()->create(['role_jabatan' => 'Pramuniaga', 'username' => 'staff_maint']);
        $this->actingAs($staff)->get('/dashboard')->assertStatus(503);

        // Wilayah API proxy endpoints (code + name format from api.kodewilayah.web.id)
        \Illuminate\Support\Facades\Http::fake([
            'https://api.kodewilayah.web.id/provinces*' => \Illuminate\Support\Facades\Http::response([
                'success' => true,
                'data' => [['code' => 33, 'name' => 'Jawa Tengah']],
            ]),
            'https://api.kodewilayah.web.id/regencies/33*' => \Illuminate\Support\Facades\Http::response([
                'success' => true,
                'data' => [['code' => 3328, 'name' => 'Kabupaten Tegal']],
            ]),
        ]);

        $this->actingAs($manager)->getJson(route('wilayah.provinces'))
            ->assertOk()
            ->assertJsonFragment(['code' => '33', 'name' => 'Jawa Tengah']);

        $this->actingAs($manager)->getJson(route('wilayah.regencies', '33'))
            ->assertOk()
            ->assertJsonFragment(['code' => '3328', 'name' => 'Kabupaten Tegal']);

        // Shapefile (.shp inside .zip) upload & parse endpoint
        $ring = [
            [109.11352418, -6.91537756],
            [109.11326396, -6.91535186],
            [109.11328634, -6.91507692],
            [109.11356364, -6.91510969],
            [109.11352418, -6.91537756],
        ];
        $recBody = pack('VddddVV', 5, 109.11326, -6.91538, 109.11357, -6.91507, 1, 5).pack('V', 0);
        foreach ($ring as $pt) {
            $recBody .= pack('dd', $pt[0], $pt[1]);
        }
        $recHdr = pack('NN', 1, intdiv(strlen($recBody), 2));
        $totalLenWords = intdiv(100 + strlen($recHdr) + strlen($recBody), 2);
        $shpHdr = pack('NNNNNNN', 9994, 0, 0, 0, 0, 0, $totalLenWords)
            .pack('VVdddddddd', 1000, 5, 109.11326, -6.91538, 109.11357, -6.91507, 0, 0, 0, 0);
        $shpBinary = $shpHdr.$recHdr.$recBody;

        $zipTmp = tempnam(sys_get_temp_dir(), 'shp').'.zip';
        $zip = new \ZipArchive();
        $zip->open($zipTmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('Polygon.shp', $shpBinary);
        $zip->close();

        $uploadedZip = new \Illuminate\Http\UploadedFile($zipTmp, 'Polygon.zip', 'application/zip', null, true);
        $polyResp = $this->actingAs($manager)->post(route('pengaturan.parse-polygon'), [
            'polygon_files' => [$uploadedZip],
            'auto_save' => 1,
        ]);
        $polyResp->assertOk()->assertJsonPath('ok', true);
        $this->assertGreaterThan(800, $polyResp->json('data.luas_m2'));
        $this->assertEqualsWithDelta(-6.91523, $polyResp->json('data.centroid_lat'), 0.0005);
        $this->assertEqualsWithDelta(109.11341, $polyResp->json('data.centroid_lng'), 0.0005);
        @unlink($zipTmp);

        // Logo upload (PNG), replace, and delete (both direct delete endpoint & uploader clear)
        $origPublicPath = public_path();
        $testPublicPath = storage_path('framework/testing/public-logos');
        @mkdir($testPublicPath, 0777, true);
        app()->usePublicPath($testPublicPath);

        $cfgService = app(\App\Services\DynamicConfigService::class);
        $this->actingAs($manager)->post(route('pengaturan.logo-galeri'), [
            'logo_utama__submitted' => '1',
            'logo_utama' => [['data_url' => $tinyPng, 'name' => 'logo1.png']],
            'logo_kop_kiri__submitted' => '1',
            'logo_kop_kiri' => [['data_url' => $tinyPng, 'name' => 'kiri.png']],
        ])->assertRedirect();

        $logoPath1 = $cfgService->localPathFromSetting('logo_utama');
        $kiriPath = $cfgService->localPathFromSetting('logo_kop_kiri');
        $this->assertNotNull($logoPath1);
        $this->assertStringEndsWith('.png', $logoPath1);
        $this->assertFileExists(public_path($logoPath1));
        $this->assertNotNull($kiriPath);

        // Replace logo_utama -> removes previous file
        $this->actingAs($manager)->post(route('pengaturan.logo-galeri'), [
            'logo_utama__submitted' => '1',
            'logo_utama' => [['data_url' => $tinyPng, 'name' => 'logo2.png']],
        ])->assertRedirect();
        $logoPath2 = $cfgService->localPathFromSetting('logo_utama');
        $this->assertNotNull($logoPath2);
        $this->assertNotEquals($logoPath1, $logoPath2);
        $this->assertFileDoesNotExist(public_path($logoPath1));
        $this->assertFileExists(public_path($logoPath2));

        // Direct delete button endpoint
        $this->actingAs($manager)->delete(route('pengaturan.logo.destroy', 'logo_utama'))->assertRedirect();
        $this->assertNull($cfgService->localPathFromSetting('logo_utama'));
        $this->assertFileDoesNotExist(public_path($logoPath2));

        // Removing via uploader trash button + Simpan (__submitted = 1 with empty slot)
        $this->actingAs($manager)->post(route('pengaturan.logo-galeri'), [
            'logo_kop_kiri__submitted' => '1',
        ])->assertRedirect();
        $this->assertNull($cfgService->localPathFromSetting('logo_kop_kiri'));
        $this->assertFileDoesNotExist(public_path($kiriPath));

        // Kop Surat Otomatis: ambil data otomatis dari pengaturan?tab=identitas & pengaturan?tab=logo + preview & PDF
        $this->actingAs($manager)->post(route('pengaturan.general'), [
            'group' => 'identitas',
            'settings' => [
                'gerai_name' => 'KDKMP Lawatan Jaya',
                'badan_hukum' => 'AHU-999999.AH.01.26.TAHUN 2026',
                'telepon_wa' => '081999888777',
                'kop_surat_header' => 'KOPERASI MERAH PUTIH DESA LAWATAN TEST',
                'kop_surat_footer' => 'Footer Resmi Kop Otomatis Test',
            ],
        ])->assertRedirect();

        $this->actingAs($manager)->post(route('pengaturan.logo-galeri'), [
            'logo_kop_kiri__submitted' => '1',
            'logo_kop_kiri' => [['data_url' => $tinyPng, 'name' => 'kop-kiri-test.png']],
            'logo_kop_kanan__submitted' => '1',
            'logo_kop_kanan' => [['data_url' => $tinyPng, 'name' => 'kop-kanan-test.png']],
        ])->assertRedirect();

        $this->withoutVite();

        $this->get(route('pengaturan.index', ['tab' => 'identitas']))
            ->assertOk()
            ->assertSee('Lihat Preview Kop Surat Otomatis');
        $this->get(route('pengaturan.index', ['tab' => 'logo']))
            ->assertOk()
            ->assertSee('Lihat Preview Kop Surat Otomatis');

        $this->get(route('kop-surat.index'))
            ->assertOk()
            ->assertSee('Kop Surat Otomatis')
            ->assertSee('LIVE PREVIEW A4')
            ->assertSee('KOPERASI MERAH PUTIH DESA LAWATAN TEST')
            ->assertSee('AHU-999999.AH.01.26.TAHUN 2026')
            ->assertSee('081999888777')
            ->assertSee('Footer Resmi Kop Otomatis Test')
            ->assertSee('Slot Logo Kiri Kop (tab=logo)');

        // Simpan tata letak kop surat default
        $this->post(route('kop-surat.settings.save'), [
            'kop_layout_alignment' => 'left',
            'kop_border_style' => 'modern',
            'kop_accent_color' => '#0F3D4C',
            'kop_logo_size' => 72,
            'kop_show_badan_hukum' => 1,
            'kop_show_telepon' => 1,
            'kop_show_website' => 0,
            'kop_show_logo_kanan' => 1,
            'kop_show_footer' => 1,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertEquals('left', $cfgService->get('kop_layout_alignment'));
        $this->assertEquals('modern', $cfgService->get('kop_border_style'));
        $this->assertEquals('#0F3D4C', $cfgService->get('kop_accent_color'));

        // Preview & Cetak A4 Front-End Kop Surat
        $this->get(route('kop-surat.pdf'))
            ->assertOk()
            ->assertSee('window.print()');
        $this->post(route('kop-surat.pdf'), [
            'nomor_surat' => '009/KDKMP/XII/2026',
            'perihal' => 'Undangan Rapat Anggota',
            'kepada' => 'Seluruh Pengurus KDKMP',
            'isi_surat' => 'Isi simulasi surat resmi kop otomatis.',
            'jabatan_ttd' => 'Manajer',
            'nama_ttd' => $manager->name,
        ])
            ->assertOk()
            ->assertSee('Undangan Rapat Anggota')
            ->assertSee('window.print()');

        // Preview & Cetak A4 Front-End Kehadiran SDM dengan Kop Surat (Logo Kiri + Logo Kanan tampil otomatis)
        $mgrEmp = \App\Models\Employee::where('user_id', $manager->id)->firstOrFail();
        $this->get(route('laporan.sdm.employee.pdf', ['employee' => $mgrEmp->id]))
            ->assertOk()
            ->assertSee('KOPERASI MERAH PUTIH DESA LAWATAN TEST')
            ->assertSee('alt="Logo Kiri"', false)
            ->assertSee('alt="Logo Kanan"', false);
        $this->get(route('laporan.pdf', ['tab' => 'sdm']))
            ->assertOk()
            ->assertSee('KOPERASI MERAH PUTIH DESA LAWATAN TEST')
            ->assertSee('alt="Logo Kiri"', false);

        $this->delete(route('pengaturan.logo.destroy', 'logo_kop_kiri'))->assertRedirect();
        $this->delete(route('pengaturan.logo.destroy', 'logo_kop_kanan'))->assertRedirect();

        $this->withVite();
        app()->usePublicPath($origPublicPath);

        // Operasional: Pengeluaran (Edit, Voucher Agrinas, ID Pelanggan, Biaya Pribadi & Reimburse 2 Foto Telegram)
        $cfgService->setMany([
            'telegram_bot_token' => 'test-bot-token',
            'telegram_chat_id' => '123456789',
        ], 'integrasi');

        \Illuminate\Support\Facades\Http::fake([
            'https://api.telegram.org/*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => ['photo' => [['file_id' => 'tg-photo-test-id']]],
            ]),
        ]);

        $expCat = \App\Models\ExpenseCategory::firstOrFail();

        // Tolak jika foto nota pengeluaran lebih dari 2 foto
        $this->actingAs($manager)->post(route('operasional.pengeluaran.store'), [
            'tanggal' => now()->format('Y-m-d H:i:s'),
            'expense_category_id' => $expCat->id,
            'sumber_dana' => 'kas_gerai',
            'nominal' => 50000,
            'penanggung_jawab' => 'Budi',
            'keterangan' => 'Kebanyakan Foto',
            'photos' => [
                ['data_url' => $tinyPng, 'name' => 'p1.png'],
                ['data_url' => $tinyPng, 'name' => 'p2.png'],
                ['data_url' => $tinyPng, 'name' => 'p3.png'],
            ],
        ])->assertSessionHasErrors('photos');

        // 1. Pengeluaran Voucher / Token Agrinas (WiFi / Listrik langsung voucher) + ID Pelanggan + 2 Foto Nota Telegram
        $this->post(route('operasional.pengeluaran.store'), [
            'tanggal' => now()->format('Y-m-d H:i:s'),
            'expense_category_id' => $expCat->id,
            'sumber_dana' => 'voucher_agrinas',
            'nominal' => 0,
            'id_pelanggan' => '142233445566',
            'kode_voucher' => 'VCR-WIFI-AGR-01',
            'penanggung_jawab' => 'Budi',
            'keterangan' => 'Token Listrik & WiFi Agrinas',
            'photos' => [
                ['data_url' => $tinyPng, 'name' => 'nota-1.png'],
                ['data_url' => $tinyPng, 'name' => 'nota-2.png'],
            ],
        ])->assertRedirect(route('operasional.index', ['tab' => 'pengeluaran']));

        $voucherExp = \App\Models\OperationalExpense::latest('id')->firstOrFail();
        $this->assertEquals('voucher_agrinas', $voucherExp->sumber_dana);
        $this->assertEquals('142233445566', $voucherExp->id_pelanggan);
        $this->assertEquals('VCR-WIFI-AGR-01', $voucherExp->kode_voucher);
        $this->assertCount(2, $voucherExp->photos);
        $this->assertEquals('tg-photo-test-id', $voucherExp->photos[0]['telegram_file_id']);

        // 2. Pengeluaran Pembayaran Sementara (Biaya Pribadi) -> Edit ke Sudah Reimburse + 2 Foto Bukti Telegram
        $this->post(route('operasional.pengeluaran.store'), [
            'tanggal' => now()->format('Y-m-d H:i:s'),
            'expense_category_id' => $expCat->id,
            'sumber_dana' => 'dana_pribadi',
            'nominal' => 50000,
            'id_pelanggan' => 'INDH-998877',
            'reimburse_status' => 'belum',
            'penanggung_jawab' => 'Budi',
            'keterangan' => 'Token Listrik Gerai',
            'photos' => [['data_url' => $tinyPng, 'name' => 'nota-pribadi.png']],
        ])->assertRedirect(route('operasional.index', ['tab' => 'pengeluaran']));

        $exp = \App\Models\OperationalExpense::latest('id')->firstOrFail();
        $this->assertEquals('belum', $exp->reimburse_status);

        $this->get(route('operasional.index', ['tab' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Token Listrik Gerai')
            ->assertSee('142233445566')
            ->assertSee('VCR-WIFI-AGR-01')
            ->assertSee('Belum Reimburse')
            ->assertSee('Detail Pengeluaran Operasional')
            ->assertSee('Edit Pengeluaran');

        // Edit pengeluaran + tandai Sudah Reimburse dengan 2 foto bukti reimburse (Telegram)
        $this->put(route('operasional.pengeluaran.update', $exp), [
            'tanggal' => now()->format('Y-m-d H:i:s'),
            'expense_category_id' => $expCat->id,
            'sumber_dana' => 'dana_pribadi',
            'nominal' => 75000,
            'id_pelanggan' => 'INDH-998877',
            'reimburse_status' => 'sudah',
            'penanggung_jawab' => 'Budi Santoso',
            'keterangan' => 'Token Listrik Gerai Updated',
            'photos' => $exp->photos,
            'reimburse_photos' => [
                ['data_url' => $tinyPng, 'name' => 'reimb-1.png'],
                ['data_url' => $tinyPng, 'name' => 'reimb-2.png'],
            ],
        ])->assertRedirect(route('operasional.index', ['tab' => 'pengeluaran']));

        $exp->refresh();
        $this->assertEquals(75000.0, (float) $exp->nominal);
        $this->assertEquals('sudah', $exp->reimburse_status);
        $this->assertNotNull($exp->reimburse_at);
        $this->assertCount(2, $exp->reimburse_photos);
        $this->assertEquals('tg-photo-test-id', $exp->reimburse_photos[0]['telegram_file_id']);

        $this->get(route('operasional.index', ['tab' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Sudah Reimburse')
            ->assertSee('INDH-998877');

        // Clean up test expense uploaded images
        foreach ([$voucherExp, $exp] as $eClean) {
            foreach (array_merge($eClean->photos ?? [], $eClean->reimburse_photos ?? []) as $phClean) {
                if (! empty($phClean['local_path'])) {
                    @unlink(public_path($phClean['local_path']));
                }
            }
        }

        $this->post(route('operasional.kunjungan.store'), [
            'tanggal' => now()->format('Y-m-d H:i:s'),
            'tujuan' => 'Balai Desa',
            'nama_instansi' => 'Pemdes Lawatan',
            'pic_nama' => 'Pak Kades',
            'pic_hp' => '628123456789',
            'hasil_output' => 'Koordinasi penyaluran beras',
        ])->assertRedirect(route('operasional.index', ['tab' => 'kunjungan']));

        $visit = \App\Models\VisitLog::latest('id')->firstOrFail();
        $this->get(route('operasional.index', ['tab' => 'kunjungan']))
            ->assertOk()
            ->assertSee('Pemdes Lawatan')
            ->assertSee('Detail Kunjungan')
            ->assertSee('Edit Kunjungan');

        $this->put(route('operasional.kunjungan.update', $visit), [
            'tanggal' => now()->format('Y-m-d H:i:s'),
            'tujuan' => 'PT. Agrinas',
            'nama_instansi' => 'PT Agrinas Cabang Tegal',
            'pic_nama' => 'Ibu Sari',
            'pic_hp' => '628987654321',
            'hasil_output' => 'Sinkronisasi stok & setoran harian',
        ])->assertRedirect(route('operasional.index', ['tab' => 'kunjungan']));
        $this->assertEquals('PT Agrinas Cabang Tegal', $visit->fresh()->nama_instansi);

        // Clean up test-uploaded image files
        @unlink(public_path($localPath));
        foreach (\App\Models\Attendance::where('user_id', $manager->id)->get() as $absen) {
            if (! empty($absen->foto_selfie['local_path'])) {
                @unlink(public_path($absen->foto_selfie['local_path']));
            }
        }
    }

    public function test_sebaran_barang_subsidi_customer_history_and_penjualan_barang(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_analytics']);
        $this->actingAs($manager);

        $unitKg = Unit::where('kode', 'KG')->first() ?: Unit::firstOrFail();
        $unitSak = Unit::where('kode', 'SAK')->first() ?: $unitKg;
        $pm = PaymentMethod::where('tipe', 'tunai')->first() ?: PaymentMethod::firstOrFail();

        $subsidiBeras = Product::create([
            'sku' => 'SUB-BERAS-01',
            'barcode' => '899000111001',
            'nama' => 'Beras SPHP Subsidi 5Kg',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'is_subsidi' => true,
            'is_pupuk_subsidi' => false,
            'unit_id' => $unitKg->id,
            'stok_gudang' => 100,
            'stok_jual' => 100,
            'harga_beli' => 55000,
            'harga_jual' => 62000,
            'is_active' => true,
        ]);

        $pupukUrea = Product::create([
            'sku' => 'SUB-UREA-01',
            'barcode' => '899000111002',
            'nama' => 'Pupuk Urea e-RDKK',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Pupuk',
            'is_subsidi' => true,
            'is_pupuk_subsidi' => true,
            'unit_id' => $unitSak->id,
            'stok_gudang' => 50,
            'stok_jual' => 50,
            'harga_beli' => 95000,
            'harga_jual' => 112500,
            'is_active' => true,
        ]);

        $snackUmkm = Product::create([
            'sku' => 'UMKM-KRP-01',
            'barcode' => '899000111003',
            'nama' => 'Keripik Singkong Desa',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Makanan & Minuman',
            'is_subsidi' => false,
            'is_pupuk_subsidi' => false,
            'unit_id' => $unitKg->id,
            'stok_gudang' => 80,
            'stok_jual' => 80,
            'harga_beli' => 8000,
            'harga_jual' => 12000,
            'is_active' => true,
        ]);

        $wargaPetani = Customer::create([
            'nama_lengkap' => 'Slamet Petani Desa',
            'asal_wilayah' => 'Warga Desa',
            'is_anggota_koperasi' => true,
            'is_petani_erdkk' => true,
            'nama_poktan' => 'Tani Makmur I',
            'is_active' => true,
        ]);

        $wargaLuar = Customer::create([
            'nama_lengkap' => 'Rudi Pembeli Luar',
            'asal_wilayah' => 'Luar Desa',
            'is_anggota_koperasi' => false,
            'is_petani_erdkk' => false,
            'is_active' => true,
        ]);

        $this->post(route('penjualan.shift.open'), [
            'tanggal' => now()->toDateString(),
        ])->assertRedirect();

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-ANA-001',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $wargaPetani->id,
            'payment_method_id' => $pm->id,
            'uang_diterima' => 400000,
            'musim_tanam' => 'MT 1',
            'status_pengambilan_pupuk' => 'Diambil Langsung',
            'items' => [
                ['product_id' => $subsidiBeras->id, 'qty' => 4, 'harga_satuan' => 62000],
                ['product_id' => $pupukUrea->id, 'qty' => 1, 'harga_satuan' => 112500],
            ],
        ])->assertRedirect();

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-ANA-002',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $wargaLuar->id,
            'payment_method_id' => $pm->id,
            'uang_diterima' => 150000,
            'items' => [
                ['product_id' => $subsidiBeras->id, 'qty' => 1, 'harga_satuan' => 62000],
                ['product_id' => $snackUmkm->id, 'qty' => 5, 'harga_satuan' => 12000],
            ],
        ])->assertRedirect();

        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();

        // 1. Laporan Sebaran Barang Subsidi + Grafik + Searchable Product + Segment Filters
        $this->get(route('laporan.index', ['tab' => 'subsidi', 'start_date' => $start, 'end_date' => $end]))
            ->assertOk()
            ->assertSee('Grafik Verifikasi Penerima Subsidi')
            ->assertSee('Grafik Sebaran per Barang Subsidi')
            ->assertSee('Beras SPHP Subsidi 5Kg')
            ->assertSee('Pupuk Urea e-RDKK')
            ->assertSee('Slamet Petani Desa')
            ->assertSee('Rudi Pembeli Luar')
            ->assertSee('Cetak Riwayat');

        $this->get(route('laporan.index', [
            'tab' => 'subsidi',
            'start_date' => $start,
            'end_date' => $end,
            'product_id' => $pupukUrea->id,
            'status_konsumen' => 'petani',
            'asal_wilayah' => 'Warga Desa',
        ]))
            ->assertOk()
            ->assertSee('Slamet Petani Desa')
            ->assertDontSee('Rudi Pembeli Luar');

        $this->get(route('laporan.subsidi.customer-print', [
            'start_date' => $start,
            'end_date' => $end,
            'key' => 'cust-'.$wargaPetani->id,
        ]))
            ->assertOk()
            ->assertSee('RIWAYAT PENERIMAAN BARANG SUBSIDI')
            ->assertSee('Slamet Petani Desa')
            ->assertSee('window.print()');

        $this->get(route('laporan.pdf', ['tab' => 'subsidi', 'start_date' => $start, 'end_date' => $end]))
            ->assertOk()
            ->assertSee('LAPORAN SEBARAN & VERIFIKASI PENERIMA BARANG SUBSIDI');

        $this->get(route('laporan.excel', ['tab' => 'subsidi', 'start_date' => $start, 'end_date' => $end]))
            ->assertStatus(200);

        // 2. Penjualan: Filter Segmen & Wilayah + Riwayat Pembelian Customer
        $this->get(route('penjualan.index', [
            'tab' => 'penjualan',
            'start_date' => $start,
            'end_date' => $end,
            'status_konsumen' => 'anggota',
            'asal_wilayah' => 'Warga Desa',
        ]))
            ->assertOk()
            ->assertSee('INV-ANA-001')
            ->assertDontSee('INV-ANA-002');

        $this->get(route('penjualan.index', [
            'tab' => 'riwayat-konsumen',
            'start_date' => $start,
            'end_date' => $end,
            'asal_wilayah' => 'Luar Desa',
        ]))
            ->assertOk()
            ->assertSee('Rudi Pembeli Luar')
            ->assertDontSee('Slamet Petani Desa');

        $this->get(route('penjualan.konsumen.print', [
            'start_date' => $start,
            'end_date' => $end,
            'key' => 'cust-'.$wargaPetani->id,
        ]))
            ->assertOk()
            ->assertSee('RIWAYAT PEMBELIAN CUSTOMER')
            ->assertSee('Slamet Petani Desa')
            ->assertSee('INV-ANA-001');

        // 3. Penjualan Barang (Terlaris): Filter Jenis Barang, Front-End A4 Print & Excel
        $this->get(route('penjualan.index', [
            'tab' => 'penjualan-barang',
            'start_date' => $start,
            'end_date' => $end,
            'kategori' => 'Makanan & Minuman',
        ]))
            ->assertOk()
            ->assertSee('Keripik Singkong Desa')
            ->assertDontSee('Pupuk Urea e-RDKK');

        $this->get(route('penjualan.barang.print', [
            'start_date' => $start,
            'end_date' => $end,
            'kategori' => 'Sembako',
        ]))
            ->assertOk()
            ->assertSee('LAPORAN PENJUALAN & PERINGKAT BARANG TERLARIS')
            ->assertSee('Beras SPHP Subsidi 5Kg')
            ->assertSee('window.print()');

        $this->get(route('penjualan.barang.excel', [
            'start_date' => $start,
            'end_date' => $end,
        ]))->assertStatus(200);
    }

    public function test_sales_statistics_and_agrinas_non_tunai_settlement(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_stats_agr']);
        $this->actingAs($manager);

        $unit = Unit::where('kode', 'KG')->first() ?: Unit::firstOrFail();
        $pmTunai = PaymentMethod::where('tipe', 'tunai')->firstOrFail();
        $pmNonTunai = PaymentMethod::where('tipe', 'non_tunai')->firstOrFail();

        $agrProduct = Product::create([
            'sku' => 'AGR-STAT-01',
            'barcode' => '899888777001',
            'nama' => 'Gula Agrinas 1Kg',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'stok_gudang' => 200,
            'stok_jual' => 200,
            'harga_beli' => 15000,
            'harga_jual' => 16000,
            'is_active' => true,
        ]);

        $agrProduct2 = Product::create([
            'sku' => 'AGR-STAT-02',
            'barcode' => '899888777002',
            'nama' => 'Beras Agrinas Premium',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'stok_gudang' => 100,
            'stok_jual' => 100,
            'harga_beli' => 22000,
            'harga_jual' => 25000,
            'is_active' => true,
        ]);

        $this->post(route('penjualan.shift.open'), [
            'tanggal' => now()->toDateString(),
        ])->assertRedirect();

        // Penjualan Tunai Agrinas: 64 x 16.000 = 1.024.000
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-AGR-TUNAI',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $pmTunai->id,
            'uang_diterima' => 1024000,
            'items' => [
                ['product_id' => $agrProduct->id, 'qty' => 64, 'harga_satuan' => 16000],
            ],
        ])->assertRedirect();

        // Penjualan Non-Tunai Agrinas: 5 x 25.000 = 125.000 (masuk rekening otomatis)
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-AGR-NONTUNAI',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $pmNonTunai->id,
            'items' => [
                ['product_id' => $agrProduct2->id, 'qty' => 5, 'harga_satuan' => 25000],
            ],
        ])->assertRedirect();

        // Setor seluruh porsi Tunai (1.024.000)
        $this->post(route('penjualan.agrinas.store'), [
            'tanggal_transfer' => now()->format('Y-m-d H:i:s'),
            'nominal' => 1024000,
            'bank_tujuan' => 'Bank BRI Agrinas',
        ])->assertRedirect();

        // Dashboard: sisa wajib setor harus 0 & Non-Tunai 125.000 tampil sebagai Non-Tunai (Otomatis)
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Setoran Tunai Lunas (Non-Tunai Otomatis)')
            ->assertSee('Non-Tunai (Otomatis):')
            ->assertSee('Rp 125.000')
            ->assertDontSee('Dana Tunai Belum Disetor');

        // Halaman Setoran Agrinas juga memisahkan Non-Tunai (Otomatis) vs Tunai Wajib Setor
        $this->get(route('penjualan.index', ['tab' => 'setoran-agrinas']))
            ->assertOk()
            ->assertSee('Agrinas Non-Tunai (Otomatis)')
            ->assertSee('Kewajiban Tunai Lunas (Non-Tunai Otomatis)');

        // Tambah data tgl 14 & 15 bulan ini + tgl 10, 11 & 15 bulan lalu untuk uji % hari-ke-hari per kolom (2 desimal, naik hijau / turun merah)
        $currM = now()->startOfMonth();
        $prevM = $currM->copy()->subMonthNoOverflow()->startOfMonth();
        Sale::create([
            'no_nota' => 'INV-STAT-CURR-14',
            'tanggal_transaksi' => $currM->copy()->day(14)->format('Y-m-d 10:00:00'),
            'user_id' => $manager->id,
            'payment_method_id' => $pmTunai->id,
            'tipe_pembayaran' => 'tunai',
            'subtotal_umkm' => 800000,
            'total_grand' => 800000,
        ]);
        Sale::create([
            'no_nota' => 'INV-STAT-CURR-15',
            'tanggal_transaksi' => $currM->copy()->day(15)->format('Y-m-d 10:00:00'),
            'user_id' => $manager->id,
            'payment_method_id' => $pmTunai->id,
            'tipe_pembayaran' => 'tunai',
            'subtotal_umkm' => 1000000,
            'total_grand' => 1000000,
        ]);
        Sale::create([
            'no_nota' => 'INV-STAT-PREV-10',
            'tanggal_transaksi' => $prevM->copy()->day(10)->format('Y-m-d 10:00:00'),
            'user_id' => $manager->id,
            'payment_method_id' => $pmTunai->id,
            'tipe_pembayaran' => 'tunai',
            'subtotal_umkm' => 500000,
            'total_grand' => 500000,
        ]);
        Sale::create([
            'no_nota' => 'INV-STAT-PREV-11',
            'tanggal_transaksi' => $prevM->copy()->day(11)->format('Y-m-d 10:00:00'),
            'user_id' => $manager->id,
            'payment_method_id' => $pmTunai->id,
            'tipe_pembayaran' => 'tunai',
            'subtotal_umkm' => 400000,
            'total_grand' => 400000,
        ]);
        Sale::create([
            'no_nota' => 'INV-STAT-PREV-15',
            'tanggal_transaksi' => $prevM->copy()->day(15)->format('Y-m-d 10:00:00'),
            'user_id' => $manager->id,
            'payment_method_id' => $pmTunai->id,
            'tipe_pembayaran' => 'tunai',
            'subtotal_umkm' => 700000,
            'total_grand' => 700000,
        ]);

        // Statistik Penjualan: Mode Bulanan (Sumbu X Tanggal) dengan paginasi mencakup tgl 10-16
        $this->get(route('penjualan.index', [
            'tab' => 'statistik',
            'periode' => 'bulanan',
            'tahun' => now()->year,
            'bulan' => now()->month,
            'per_page' => 50,
        ]))
            ->assertOk()
            ->assertSee('Statistik & Perbandingan Penjualan')
            ->assertSee('Tanggal (1 s/d')
            // Omzet tgl 15 (1.000.000) vs tgl 14 (800.000) = (+25,00%)
            ->assertSee('(+25,00%)')
            // Pembanding tgl 11 (400.000) vs tgl 10 (500.000) = (-20,00%)
            ->assertSee('(-20,00%)')
            // Kolom Pertumbuhan tgl 15 (1.000.000 vs 700.000) = +42,86%
            ->assertSee('+42,86%')
            ->assertSee('text-emerald-600')
            ->assertSee('text-rose-600');

        // Statistik Penjualan: Mode Tahunan (Sumbu X Bulan)
        $this->get(route('penjualan.index', [
            'tab' => 'statistik',
            'periode' => 'tahunan',
            'tahun' => now()->year,
        ]))
            ->assertOk()
            ->assertSee('Bulan (Jan s/d Des)');

        // Export PDF Front-End A4 & Excel Statistik Penjualan (Bulanan & Tahunan)
        $this->get(route('penjualan.statistik.print', [
            'periode' => 'bulanan',
            'tahun' => now()->year,
            'bulan' => now()->month,
        ]))
            ->assertOk()
            ->assertSee('LAPORAN STATISTIK & PERBANDINGAN PENJUALAN (BULANAN)')
            ->assertSee('window.print()');

        $this->get(route('penjualan.statistik.print', [
            'periode' => 'tahunan',
            'tahun' => now()->year,
        ]))
            ->assertOk()
            ->assertSee('LAPORAN STATISTIK & PERBANDINGAN PENJUALAN (TAHUNAN)')
            ->assertSee('Bulan (Jan s/d Des)');

        $this->get(route('penjualan.statistik.excel', [
            'periode' => 'bulanan',
            'tahun' => now()->year,
            'bulan' => now()->month,
        ]))->assertStatus(200);

        $this->get(route('penjualan.statistik.excel', [
            'periode' => 'tahunan',
            'tahun' => now()->year,
        ]))->assertStatus(200);

        // Verifikasi paginasi independen FEFO batch pada /qc-gudang?tab=stok dan paginasi /absensi
        $this->get(route('qc.index', ['tab' => 'stok']))
            ->assertOk()
            ->assertSee('Ringkasan Batch')
            ->assertSee('name="batch_per_page"', false)
            ->assertSee('name="batch_q"', false);

        $this->get(route('absensi.index'))
            ->assertOk()
            ->assertSee('Log & Pemantauan Absensi Karyawan', false)
            ->assertSee('name="per_page"', false);

        // Verifikasi 20 Google Fonts + 12 Font Klasik (total 32 font) dengan Select2 di Pengaturan Identitas
        $fonts = collect(\App\Services\DynamicConfigService::availableFonts());
        $this->assertCount(32, $fonts);
        $this->assertEquals(20, $fonts->where('type', 'google')->count());
        $this->assertEquals(12, $fonts->where('type', 'classic')->count());
        foreach (['Arial', 'Tahoma', 'Verdana', 'Times New Roman', 'Inter', 'Merriweather'] as $expectedFont) {
            $this->assertNotNull($fonts->firstWhere('name', $expectedFont));
        }

        $this->get(route('pengaturan.index', ['tab' => 'identitas']))
            ->assertOk()
            ->assertSee('Google Fonts (20)')
            ->assertSee('Font Klasik (12)');

        // Simpan Font Klasik (Times New Roman) -> tidak memuat Google Fonts API & terapkan ke layout + print-a4
        $this->post(route('pengaturan.general'), [
            'group' => 'identitas',
            'settings' => [
                'google_font' => 'Times New Roman',
            ],
        ])->assertRedirect();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee("'Times New Roman', Times, serif", false)
            ->assertDontSee('fonts.googleapis.com');

        $this->get(route('kop-surat.pdf'))
            ->assertOk()
            ->assertSee("'Times New Roman', Times, serif", false);

        // Kembalikan ke Google Font (Inter) -> link fonts.googleapis.com dimuat
        $this->post(route('pengaturan.general'), [
            'group' => 'identitas',
            'settings' => [
                'google_font' => 'Inter',
            ],
        ])->assertRedirect();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('fonts.googleapis.com/css2?family=Inter', false);

        // Fitur Baru: Laporan Eksternal (Buka Link, Tambah, Edit, Hapus, PIC & No WA PIC Opsional + Hak Akses)
        $this->get(route('laporan-eksternal.index'))
            ->assertOk()
            ->assertSee('Aplikasi iPubers')
            ->assertSee('Google Sheet Laporan kepada Kodim')
            ->assertSee('Buka Link');

        $this->post(route('laporan-eksternal.store'), [
            'judul' => 'GSheet Laporan Harian Agrinas',
            'url' => 'docs.google.com/spreadsheets/d/agrinas-demo',
            'kategori' => 'Agrinas',
            'deskripsi' => 'Laporan rekonsiliasi stok & setoran Agrinas',
            'pic_nama' => 'Pak Hendro',
            'pic_wa' => '081234567890',
        ])->assertRedirect(route('laporan-eksternal.index'));

        $extRep = \App\Models\ExternalReport::where('judul', 'GSheet Laporan Harian Agrinas')->firstOrFail();
        $this->assertEquals('https://docs.google.com/spreadsheets/d/agrinas-demo', $extRep->url);
        $this->assertEquals('https://wa.me/6281234567890', $extRep->wa_url);

        $this->get(route('laporan-eksternal.index', ['q' => 'Hendro']))
            ->assertOk()
            ->assertSee('GSheet Laporan Harian Agrinas')
            ->assertSee('https://wa.me/6281234567890', false);

        $this->put(route('laporan-eksternal.update', $extRep), [
            'judul' => 'GSheet Laporan Bulanan Kodim',
            'url' => 'https://docs.google.com/spreadsheets/d/kodim-demo',
            'kategori' => 'Kodim / Instansi',
            'deskripsi' => 'Update deskripsi laporan Kodim tanpa PIC',
            'pic_nama' => null,
            'pic_wa' => null,
        ])->assertRedirect(route('laporan-eksternal.index'));

        $extRep->refresh();
        $this->assertEquals('GSheet Laporan Bulanan Kodim', $extRep->judul);
        $this->assertNull($extRep->pic_nama);
        $this->assertNull($extRep->wa_url);

        // Kasir boleh lihat & buka link, tapi tidak boleh create/delete Laporan Eksternal
        $kasir = \App\Models\User::where('role_jabatan', 'Kasir')->first();
        if ($kasir) {
            $this->actingAs($kasir)->get(route('laporan-eksternal.index'))->assertOk();
            $this->actingAs($kasir)->delete(route('laporan-eksternal.destroy', $extRep))->assertStatus(403);
        }

        $this->actingAs($manager);
        $this->delete(route('laporan-eksternal.destroy', $extRep))->assertRedirect(route('laporan-eksternal.index'));
        $this->assertDatabaseMissing('external_reports', ['id' => $extRep->id]);

        // Segmentasi Agrinas Subsidi vs Agrinas Non-Subsidi vs UMKM + Metode Pembayaran spesifik
        $subsidiItem = Product::create([
            'sku' => 'SEG-SUB-01',
            'nama' => 'Beras Subsidi Segmen',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'is_subsidi' => true,
            'unit_id' => $unit->id,
            'stok_gudang' => 50,
            'stok_jual' => 50,
            'harga_jual' => 60000,
            'is_active' => true,
        ]);

        $umkmSegItem = Product::create([
            'sku' => 'SEG-UMKM-01',
            'nama' => 'Kopi Lokal Segmen',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Makanan & Minuman',
            'is_subsidi' => false,
            'unit_id' => $unit->id,
            'stok_gudang' => 50,
            'stok_jual' => 50,
            'harga_jual' => 15000,
            'is_active' => true,
        ]);

        $this->assertEquals('agrinas_subsidi', $subsidiItem->segment_key);
        $this->assertEquals('agrinas_non_subsidi', $agrProduct->segment_key);
        $this->assertEquals('umkm', $umkmSegItem->segment_key);

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-SEG-SUB',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $pmNonTunai->id,
            'items' => [
                ['product_id' => $subsidiItem->id, 'qty' => 2],
            ],
        ])->assertRedirect();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Segmentasi Produk Terlaris Bulan Ini')
            ->assertSee('Segmentasi Metode Pembayaran Bulan Ini')
            ->assertSee('Agrinas Subsidi')
            ->assertSee('Agrinas Non-Subsidi');

        $this->get(route('master.index', ['tab' => 'produk', 'segmen_barang' => 'agrinas_subsidi']))
            ->assertOk()
            ->assertSee('Beras Subsidi Segmen')
            ->assertDontSee('Kopi Lokal Segmen');

        $this->get(route('qc.index', ['tab' => 'stok', 'segmen_barang' => 'umkm']))
            ->assertOk()
            ->assertSee('Kopi Lokal Segmen')
            ->assertDontSee('Beras Subsidi Segmen');

        $this->get(route('penjualan.index', [
            'tab' => 'penjualan',
            'segmen_barang' => 'agrinas_subsidi',
            'payment_method_id' => $pmNonTunai->id,
        ]))
            ->assertOk()
            ->assertSee('INV-SEG-SUB')
            ->assertDontSee('INV-AGR-TUNAI');

        $this->get(route('penjualan.index', [
            'tab' => 'penjualan-barang',
            'segmen_barang' => 'agrinas_subsidi',
        ]))
            ->assertOk()
            ->assertSee('Beras Subsidi Segmen')
            ->assertDontSee('Gula Agrinas 1Kg');

        $this->get(route('penjualan.index', [
            'tab' => 'statistik',
            'segmen_barang' => 'agrinas_subsidi',
            'payment_method_id' => $pmNonTunai->id,
        ]))
            ->assertOk()
            ->assertSee('Subsidi:')
            ->assertSee('Non-Sub:');

        $this->get(route('laporan.index', [
            'tab' => 'keuangan',
            'segmen_barang' => 'agrinas_subsidi',
            'payment_method_id' => $pmNonTunai->id,
        ]))
            ->assertOk()
            ->assertSee('Rincian Omzet per Metode Pembayaran')
            ->assertSee('INV-SEG-SUB')
            ->assertDontSee('INV-AGR-TUNAI');
    }

    public function test_manajemen_rak_display_stock_opname_and_optional_toggle(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_rak']);
        $kasir = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_rak']);
        $this->actingAs($manager);

        $unit = Unit::where('kode', 'PCS')->first() ?: Unit::firstOrFail();

        $productA = Product::create([
            'sku' => 'RAK-PROD-01',
            'barcode' => '899123450001',
            'nama' => 'Susu UHT Kotak 1L',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Makanan & Minuman',
            'unit_id' => $unit->id,
            'keterangan_kemasan' => '1 Dus = 12 Kotak',
            'harga_jual' => 19500,
            'stok_gudang' => 24,
            'stok_jual' => 15,
            'is_active' => true,
        ]);

        $productB = Product::create([
            'sku' => 'RAK-PROD-02',
            'barcode' => '899123450002',
            'nama' => 'Minyak Telon Apotek',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Lainnya',
            'unit_id' => $unit->id,
            'harga_jual' => 28000,
            'stok_gudang' => 5,
            'stok_jual' => 8,
            'is_active' => true,
        ]);

        // Batch FEFO terdekat untuk productA
        ProductBatch::create([
            'product_id' => $productA->id,
            'kode_batch' => 'BCH-RAK-EXP',
            'expired_date' => now()->addDays(12)->format('Y-m-d'),
            'qty_awal' => 15,
            'qty_sisa' => 15,
            'created_by' => $manager->id,
        ]);

        // 1. Uji toggle enable_rack_module (matikan lalu aktifkan kembali)
        $this->post(route('pengaturan.general'), [
            'group' => 'sistem',
            'rack_module_toggle_present' => '1',
            'settings' => [],
        ])->assertRedirect();

        $this->assertEquals('0', kdkmp_setting('enable_rack_module'));
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Manajemen Rak')
            ->assertDontSee('Display &amp; SO Rak', false);
        $this->get(route('rak.index'))->assertForbidden();

        // Aktifkan kembali modul rak
        $this->post(route('pengaturan.general'), [
            'group' => 'sistem',
            'rack_module_toggle_present' => '1',
            'settings' => ['enable_rack_module' => '1'],
        ])->assertRedirect();

        $this->assertEquals('1', kdkmp_setting('enable_rack_module'));
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Manajemen Rak')
            ->assertSee('Display &amp; SO Rak', false);

        // 2. Uji validasi Master Rak: wajib pilih minimal 1 sisi
        $this->post(route('rak.store'), [
            'name' => 'Rak Gagal Tanpa Sisi',
            'has_side_a' => '0',
            'has_side_b' => '0',
            'levels' => 4,
        ])->assertSessionHasErrors('has_side_a');

        // Buat Rak 2 sisi dengan foto lokal (tanpa Telegram)
        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $this->post(route('rak.store'), [
            'name' => 'Gondola Tengah 1',
            'has_side_a' => '1',
            'has_side_b' => '1',
            'levels' => 4,
            'location_detail' => 'Lorong tengah deretan kedua dari pintu masuk',
            'photo_items__submitted' => '1',
            'photo_items' => [
                ['data_url' => $tinyPng, 'name' => 'gondola.png'],
            ],
        ])->assertRedirect();

        $gondola = \App\Models\Rack::where('name', 'Gondola Tengah 1')->firstOrFail();
        $this->assertEquals('RAK-01', $gondola->code);
        $this->assertEquals(2, $gondola->sides_count);
        $this->assertNotNull($gondola->photo_path);
        $this->assertStringStartsWith('uploads/rak/', $gondola->photo_path);
        $this->assertFileExists(public_path($gondola->photo_path));

        // Buat Rak 1 sisi (Apotek / Dinding)
        $this->post(route('rak.store'), [
            'name' => 'Rak Apotek Dinding',
            'has_side_a' => '1',
            'has_side_b' => '0',
            'levels' => 5,
            'location_detail' => 'Dinding sebelah kanan kasir',
        ])->assertRedirect();

        $apotekRack = \App\Models\Rack::where('name', 'Rak Apotek Dinding')->firstOrFail();
        $this->assertEquals('RAK-02', $apotekRack->code);
        $this->assertEquals(['A'], $apotekRack->sides_list);

        $this->get(route('rak.index'))
            ->assertOk()
            ->assertSee('Gondola Tengah 1')
            ->assertSee('2 Sisi: Sisi A &amp; B', false)
            ->assertSee('Rak Apotek Dinding')
            ->assertSee('1 Sisi: Sisi A');

        // 3. Susun Barang ke Rak: tolak Sisi B pada rak yg hanya punya Sisi A
        $this->post(route('rak.display.store'), [
            'rack_id' => $apotekRack->id,
            'product_id' => $productB->id,
            'side' => 'B',
            'level_number' => 2,
        ])->assertSessionHasErrors('side');

        // Tolak level > rack.levels
        $this->post(route('rak.display.store'), [
            'rack_id' => $gondola->id,
            'product_id' => $productA->id,
            'side' => 'A',
            'level_number' => 6,
        ])->assertSessionHasErrors('level_number');

        // Simpan penempatan valid
        $this->post(route('rak.display.store'), [
            'rack_id' => $gondola->id,
            'product_id' => $productA->id,
            'side' => 'B',
            'level_number' => 2,
            'sort_order' => 1,
            'notes' => 'Baris depan label merah',
        ])->assertRedirect();

        $this->post(route('rak.display.store'), [
            'rack_id' => $apotekRack->id,
            'product_id' => $productB->id,
            'side' => 'A',
            'level_number' => 3,
        ])->assertRedirect();

        // Susun banyak barang sekaligus: barang duplikat di posisi sama dilewati, urutan otomatis
        $this->post(route('rak.display.store'), [
            'rack_id' => $gondola->id,
            'product_ids' => [$productA->id, $productB->id],
            'side' => 'B',
            'level_number' => 2,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertEquals(2, \App\Models\RackItem::where('rack_id', $gondola->id)->where('side', 'B')->where('level_number', 2)->count());
        $bulkB = \App\Models\RackItem::where('rack_id', $gondola->id)->where('product_id', $productB->id)->firstOrFail();
        $this->assertEquals(2, $bulkB->sort_order);

        // Semua sudah ada -> peringatan, tanpa data baru
        $this->post(route('rak.display.store'), [
            'rack_id' => $gondola->id,
            'product_ids' => [$productA->id],
            'side' => 'B',
            'level_number' => 2,
        ])->assertRedirect()->assertSessionHas('warning');

        // Edit posisi ke posisi yang sudah berisi barang sama -> ditolak
        $this->put(route('rak.display.update', $bulkB), [
            'rack_id' => $apotekRack->id,
            'product_id' => $productB->id,
            'side' => 'A',
            'level_number' => 3,
        ])->assertSessionHasErrors('product_id');
        $bulkB->delete();

        // Tambah rak dari halaman display -> langsung diarahkan ke rak baru
        $this->post(route('rak.store'), [
            'name' => 'Rak Minuman Dingin',
            'has_side_a' => '1',
            'has_side_b' => '0',
            'levels' => 3,
            'redirect_to' => 'display',
        ])->assertRedirect();
        $minumanRack = \App\Models\Rack::where('name', 'Rak Minuman Dingin')->firstOrFail();
        $this->get(route('rak.display.index', ['rack_id' => $minumanRack->id]))
            ->assertOk()
            ->assertSee('Denah Rak')
            ->assertSee('Rak Minuman Dingin');

        $this->get(route('rak.display.index'))
            ->assertOk()
            ->assertSee('Pilih Rak untuk Melihat Denah')
            ->assertSee('Tambah Rak')
            ->assertSee('Progres SO')
            ->assertSee('productPaginationPages()')
            ->assertSee('toggleCurrentPageProducts()');

        // Uji filter Select2 + Kartu Info Rak + FEFO + Stok + Kemasan
        $this->get(route('rak.display.index', ['rack_id' => $gondola->id, 'side' => 'B', 'level_number' => 2]))
            ->assertOk()
            ->assertViewHas('rackItems', fn ($items) => $items->count() === 1 && $items->first()->product_id === $productA->id)
            ->assertSee('SUSU UHT KOTAK 1L')
            ->assertSee('899123450001')
            ->assertSee('1 Dus = 12 Kotak')
            ->assertSee('19.500')
            ->assertSee('BCH-RAK-EXP')
            ->assertSee('Lorong tengah deretan kedua dari pintu masuk');

        // 4. Uji Print A4 Frontend (logo kop dari Pengaturan, nama Manajer dari SDM, window.print, 3 kolom kosong pulpen) & Excel Export (.xlsx)
        \App\Models\Employee::create([
            'user_id' => $manager->id,
            'no_pegawai' => 'KDKMP-MGR-01',
            'jabatan' => 'Manajer',
            'is_active' => true,
            'nama_lengkap' => 'Bapak Hendra Manajer',
        ]);

        $cfgService = app(\App\Services\DynamicConfigService::class);
        $cfgService->setMany([
            'logo_kop_kiri' => json_encode(['local_path' => 'uploads/logos/test-kiri.png']),
            'logo_kop_kanan' => json_encode(['local_path' => 'uploads/logos/test-kanan.png']),
            'kop_show_logo_kanan' => '1',
        ], 'identitas');

        $this->get(route('rak.display.print', ['rack_id' => $gondola->id]))
            ->assertOk()
            ->assertSee('KERTAS KERJA STOCK OPNAME BARANG DISPLAY RAK')
            ->assertSee('uploads/logos/test-kiri.png')
            ->assertSee('uploads/logos/test-kanan.png')
            ->assertSee('Logo Kiri')
            ->assertSee('Logo Kanan')
            ->assertSee('Bapak Hendra Manajer')
            ->assertSee('SUSU UHT KOTAK 1L')
            ->assertDontSee('MINYAK TELON APOTEK')
            ->assertSee('Stok Fisik')
            ->assertSee('Selisih')
            ->assertSee('Cek Exp / Paraf')
            ->assertSee('window.print()', false);

        $excelResp = $this->get(route('rak.display.excel', ['rack_id' => $gondola->id]));
        $excelResp->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excelResp->headers->get('content-type'));

        // 4b. Uji barang multi-lokasi (1 barang diletakkan di 2 rak berbeda -> jumlah fisik digabung per produk sebelum hitung selisih)
        $this->post(route('rak.display.store'), [
            'rack_id' => $minumanRack->id,
            'product_id' => $productA->id,
            'side' => 'A',
            'level_number' => 1,
        ])->assertRedirect();

        $this->get(route('rak.display.index', ['rack_id' => $gondola->id]))
            ->assertOk()
            ->assertViewHas('productLocationsMap', fn ($map) => count($map[$productA->id] ?? []) === 2)
            ->assertSee('2 lokasi rak')
            ->assertSee('Selisih Total:')
            ->assertSee('otherLocationsTotal(');

        $this->get(route('rak.display.print'))
            ->assertOk()
            ->assertSee('Rekap Gabungan Barang Multi-Lokasi')
            ->assertSee('Multi-lokasi (2 rak)');

        $multiExcelResp = $this->get(route('rak.display.excel'));
        $multiExcelResp->assertOk();
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'rak_so_').'.xlsx';
        ob_start();
        $multiExcelResp->sendContent();
        file_put_contents($tmpXlsx, ob_get_clean());
        $loadedSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpXlsx)->getActiveSheet();
        $foundSumFormula = false;
        for ($rr = 5; $rr <= $loadedSheet->getHighestRow(); $rr++) {
            $mFormula = (string) $loadedSheet->getCell("M{$rr}")->getValue();
            if (str_contains($mFormula, 'SUM(')) {
                $foundSumFormula = true;
                $this->assertStringContainsString("M{$rr}-K{$rr}", (string) $loadedSheet->getCell("N{$rr}")->getValue());
                break;
            }
        }
        @unlink($tmpXlsx);
        $this->assertTrue($foundSumFormula, 'Formula SUM lintas lokasi untuk Total Fisik Display tidak ditemukan di Excel.');

        // 5. Hak Akses Kasir (hanya View & Export, dilarang Create/Edit/Delete rak)
        $this->actingAs($kasir);
        $this->get(route('rak.display.index'))->assertOk();
        $this->post(route('rak.store'), [
            'name' => 'Rak Liar Kasir',
            'has_side_a' => '1',
            'levels' => 3,
        ])->assertForbidden();

        // Cleanup foto rak lokal & hapus rak sebagai Manajer
        $this->actingAs($manager);
        $photoAbs = public_path($gondola->photo_path);
        $this->delete(route('rak.destroy', $gondola))->assertRedirect();
        $this->assertFileDoesNotExist($photoAbs);
    }

    public function test_arsip_surat_masuk_keluar_telegram_cloud_and_proxy_viewer(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_surat']);
        $kasir = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_surat']);
        $this->actingAs($manager);

        app(\App\Services\DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '123456:SECRET_TEST_TOKEN',
            'telegram_chat_id' => '-10099887766',
        ], 'telegram');

        \App\Models\Employee::create([
            'user_id' => $manager->id,
            'no_pegawai' => 'KDKMP-MGR-SRT',
            'jabatan' => 'Manajer',
            'is_active' => true,
            'nama_lengkap' => 'Ibu Manajer Surat',
        ]);

        $uploadCounter = 0;
        \Illuminate\Support\Facades\Http::fake([
            'https://api.telegram.org/bot*/sendDocument' => function () use (&$uploadCounter) {
                $uploadCounter++;

                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => [
                        'document' => [
                            'file_id' => 'tg-surat-pdf-00'.$uploadCounter,
                        ],
                    ],
                ], 200);
            },
            'https://api.telegram.org/bot*/getFile*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => [
                    'file_path' => 'documents/scan_surat.pdf',
                ],
            ], 200),
            'https://api.telegram.org/file/bot*/documents/scan_surat.pdf' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 MOCK LETTER PDF STREAM', 200),
        ]);

        // 1. Validasi: tolak > 2 file PDF atau > 5 MB
        $tooManyPdfs = [
            \Illuminate\Http\UploadedFile::fake()->create('a.pdf', 100, 'application/pdf'),
            \Illuminate\Http\UploadedFile::fake()->create('b.pdf', 100, 'application/pdf'),
            \Illuminate\Http\UploadedFile::fake()->create('c.pdf', 100, 'application/pdf'),
        ];
        $this->post(route('surat.store'), [
            'type' => 'masuk',
            'letter_number' => '001/TEST/2026',
            'letter_date' => '2026-12-06',
            'sender_or_recipient' => 'Pemdes Lawatan',
            'subject' => 'Uji Batas Lampiran',
            'category' => 'Biasa',
            'pdf_files' => $tooManyPdfs,
        ])->assertSessionHasErrors('pdf_files');

        $oversizePdf = \Illuminate\Http\UploadedFile::fake()->create('besar.pdf', 5200, 'application/pdf');
        $this->post(route('surat.store'), [
            'type' => 'masuk',
            'letter_number' => '002/TEST/2026',
            'letter_date' => '2026-12-06',
            'sender_or_recipient' => 'Pemdes Lawatan',
            'subject' => 'Uji Batas Ukuran 5MB',
            'category' => 'Biasa',
            'pdf_files' => [$oversizePdf],
        ])->assertSessionHasErrors('pdf_files.0');

        // 2. Simpan Surat Masuk dengan 2 PDF langsung ke Telegram Cloud (tanpa menulis ke public/uploads)
        $uploadsBefore = is_dir(public_path('uploads'))
            ? count(glob(public_path('uploads/*/*/*')) ?: [])
            : 0;

        $this->post(route('surat.store'), [
            'type' => 'masuk',
            'letter_number' => '015/PEMDES-LWT/XII/2026',
            'letter_date' => '2026-12-06',
            'received_or_sent_date' => '2026-12-06',
            'sender_or_recipient' => 'Pemerintah Desa Lawatan',
            'subject' => 'Undangan Musyawarah Koperasi Desa',
            'category' => 'Undangan',
            'follow_up_status' => 'Perlu Tindak Lanjut',
            'disposition_notes' => 'Mohon Manajer hadir pukul 09.00 WIB',
            'pdf_files' => [
                \Illuminate\Http\UploadedFile::fake()->create('undangan_hal1.pdf', 250, 'application/pdf'),
                \Illuminate\Http\UploadedFile::fake()->create('lampiran_peserta.pdf', 180, 'application/pdf'),
            ],
        ])->assertRedirect(route('surat.index', ['tab' => 'masuk']));

        $uploadsAfter = is_dir(public_path('uploads'))
            ? count(glob(public_path('uploads/*/*/*')) ?: [])
            : 0;
        $this->assertEquals($uploadsBefore, $uploadsAfter, 'File PDF arsip surat tidak boleh disimpan di disk lokal hosting.');

        $suratMasuk = \App\Models\Letter::where('type', 'masuk')->firstOrFail();
        $this->assertEquals('SM-202612-001', $suratMasuk->agenda_number);
        $this->assertCount(2, $suratMasuk->attachments);
        $this->assertEquals('tg-surat-pdf-001', $suratMasuk->attachments[0]['telegram_file_id']);
        $this->assertEquals('undangan_hal1.pdf', $suratMasuk->attachments[0]['file_name']);

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            return str_contains($request->url(), '/sendDocument')
                && str_contains((string) $request->body(), 'SURAT MASUK')
                && str_contains((string) $request->body(), 'SM-202612-001')
                && str_contains((string) $request->body(), '015/PEMDES-LWT/XII/2026');
        });

        // 3. Simpan Surat Keluar (nomor agenda SK-...)
        $this->post(route('surat.store'), [
            'type' => 'keluar',
            'letter_number' => '008/KDKMP-LWT/XII/2026',
            'letter_date' => '2026-12-06',
            'received_or_sent_date' => '2026-12-06',
            'sender_or_recipient' => 'Dinas Koperasi Kab. Tegal',
            'subject' => 'Laporan Bulanan Penyaluran Sembako',
            'category' => 'Laporan / Permohonan',
            'disposition_notes' => 'Dikirim melalui kurir koperasi',
        ])->assertRedirect(route('surat.index', ['tab' => 'keluar']));

        $suratKeluar = \App\Models\Letter::where('type', 'keluar')->firstOrFail();
        $this->assertEquals('SK-202612-001', $suratKeluar->agenda_number);

        // 4. Filter pencarian, kategori, status, dan tab Surat Masuk / Surat Keluar + Sidebar + Matriks Hak Akses
        $this->get(route('surat.index', ['tab' => 'masuk', 'category' => 'Undangan', 'follow_up_status' => 'Perlu Tindak Lanjut']))
            ->assertOk()
            ->assertSee('Surat Masuk &amp; Keluar', false)
            ->assertSee('SM-202612-001')
            ->assertSee('Undangan Musyawarah Koperasi Desa')
            ->assertSee('Lihat Scan PDF');

        $this->get(route('surat.index', ['tab' => 'keluar', 'q' => 'Dinas Koperasi']))
            ->assertOk()
            ->assertSee('SK-202612-001')
            ->assertSee('Laporan Bulanan Penyaluran Sembako');

        $this->get(route('pengaturan.index', ['tab' => 'akses']))
            ->assertOk()
            ->assertSee('Arsip Surat Masuk &amp; Keluar', false);

        // 5. Proxy PDF Viewer & Download (inline & attachment, tanpa token terekspos, 404 jika fileId tak terdaftar)
        $viewResp = $this->get(route('surat.media.view', 'tg-surat-pdf-001'));
        $viewResp->assertOk();
        $this->assertEquals('application/pdf', $viewResp->headers->get('content-type'));
        $this->assertStringContainsString('inline', (string) $viewResp->headers->get('content-disposition'));
        $this->assertStringContainsString('%PDF-1.4 MOCK LETTER PDF STREAM', $viewResp->getContent());
        $this->assertStringNotContainsString('SECRET_TEST_TOKEN', $viewResp->getContent());

        $dlResp = $this->get(route('surat.media.download', 'tg-surat-pdf-001'));
        $dlResp->assertOk();
        $this->assertStringContainsString('attachment', (string) $dlResp->headers->get('content-disposition'));

        $this->get(route('surat.media.view', 'id-palsu-tidak-ada'))->assertNotFound();

        // 6. Edit Surat Masuk: pertahankan 1 lampiran & ubah status tindak lanjut
        $this->put(route('surat.update', $suratMasuk), [
            'type' => 'masuk',
            'letter_number' => '015/PEMDES-LWT/XII/2026',
            'letter_date' => '2026-12-06',
            'received_or_sent_date' => '2026-12-06',
            'sender_or_recipient' => 'Pemerintah Desa Lawatan',
            'subject' => 'Undangan Musyawarah Koperasi Desa (Revisi)',
            'category' => 'Penting / Segera',
            'follow_up_status' => 'Sudah Ditindaklanjuti',
            'existing_attachments' => ['tg-surat-pdf-001'],
        ])->assertRedirect(route('surat.index', ['tab' => 'masuk']));

        $suratMasuk->refresh();
        $this->assertEquals('Sudah Ditindaklanjuti', $suratMasuk->follow_up_status);
        $this->assertCount(1, $suratMasuk->attachments);

        // 7. Cetak Buku Agenda A4 Frontend & Export Excel
        $this->get(route('surat.print', ['tab' => 'masuk']))
            ->assertOk()
            ->assertSee('BUKU AGENDA SURAT MASUK')
            ->assertSee('SM-202612-001')
            ->assertSee('Ibu Manajer Surat')
            ->assertSee('window.print()', false);

        $excelResp = $this->get(route('surat.excel', ['tab' => 'masuk']));
        $excelResp->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excelResp->headers->get('content-type'));

        // 8. Hak akses Kasir (boleh view/proxy/export, dilarang create/delete surat)
        $this->actingAs($kasir);
        $this->get(route('surat.index'))->assertOk();
        $this->get(route('surat.media.view', 'tg-surat-pdf-001'))->assertOk();
        $this->post(route('surat.store'), [
            'type' => 'masuk',
            'letter_number' => '999/KASIR',
            'letter_date' => '2026-12-06',
            'sender_or_recipient' => 'Tes Kasir',
            'subject' => 'Ditolak',
            'category' => 'Biasa',
        ])->assertForbidden();
        $this->delete(route('surat.destroy', $suratMasuk))->assertForbidden();

        // 9. Hapus Surat sebagai Manajer
        $this->actingAs($manager);
        $this->delete(route('surat.destroy', $suratMasuk))->assertRedirect();
        $this->assertDatabaseMissing('letters', ['id' => $suratMasuk->id]);
    }

    public function test_analisis_konten_tiktok_api_refresh_filter_export_and_permissions(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_tiktok']);
        $kasir = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_tiktok']);
        $this->actingAs($manager);

        \App\Models\Employee::create([
            'user_id' => $manager->id,
            'no_pegawai' => 'KDKMP-MGR-TT',
            'jabatan' => 'Manajer',
            'is_active' => true,
            'nama_lengkap' => 'Pak Budi Manajer TikTok',
        ]);

        $syncStep = 1;
        \Illuminate\Support\Facades\Http::fake([
            'https://www.tikwm.com/api/*' => function ($request) use (&$syncStep) {
                $url = (string) ($request->data()['url'] ?? '');
                if (str_contains($url, 'down.tiktok.com')) {
                    return \Illuminate\Support\Facades\Http::response(['code' => -1, 'msg' => 'Video private/unavailable'], 200);
                }

                $views = $syncStep === 1 ? 1000 : 1250;
                $likes = $syncStep === 1 ? 100 : 140;
                $syncStep++;

                return \Illuminate\Support\Facades\Http::response([
                    'code' => 0,
                    'msg' => 'success',
                    'data' => [
                        'id' => '7445566778899001122',
                        'title' => 'Promo Minyak Goreng & Beras KDKMP Lawatan #sembako',
                        'cover' => 'https://example.com/cover-tiktok.jpg',
                        'play' => 'https://cdn.example.com/kdkmp-promo.mp4',
                        'duration' => 45,
                        'create_time' => 1796544000,
                        'author' => [
                            'id' => '99887766',
                            'unique_id' => 'kdkmplawatan',
                            'nickname' => 'KDKMP Desa Lawatan Official',
                            'avatar' => 'https://example.com/avatar-tiktok.jpg',
                        ],
                        'music_info' => [
                            'title' => 'Suara Asli KDKMP',
                            'author' => 'KDKMP Audio',
                        ],
                        'play_count' => $views,
                        'digg_count' => $likes,
                        'comment_count' => 20,
                        'share_count' => 15,
                        'collect_count' => 45,
                    'download_count' => 10,
                    ],
                ], 200);
            },
            'https://cdn.example.com/*' => \Illuminate\Support\Facades\Http::response('FAKE-MP4-STREAM-DATA', 200, [
                'Content-Type' => 'video/mp4',
                'Content-Length' => '20',
                'Accept-Ranges' => 'bytes',
            ]),
        ]);

        // 1. Tarik data video via TikWM API beserta tag preset & kustom
        $this->post(route('analisis-tiktok.store'), [
            'tiktok_url' => 'https://www.tiktok.com/@kdkmplawatan/video/7445566778899001122',
            'tags' => ['Promo Sembako', 'Kegiatan Koperasi'],
            'custom_tags' => 'Diskon Akhir Tahun',
        ])->assertRedirect(route('analisis-tiktok.index'));

        $content = \App\Models\TiktokContent::where('video_id', '7445566778899001122')->firstOrFail();
        $this->assertEquals(1000, $content->play_count);
        $this->assertEquals('kdkmplawatan', $content->author_unique_id);
        $this->assertEquals('Suara Asli KDKMP', $content->music_title);
        $this->assertEquals(18.0, $content->engagement_rate); // (100+20+15+45)/1000 * 100
        $this->assertContains('Promo Sembako', $content->tags);
        $this->assertContains('Diskon Akhir Tahun', $content->tags);

        // 2. Uji fallback ketika API gagal & simpan via input manual
        $this->post(route('analisis-tiktok.store'), [
            'tiktok_url' => 'https://down.tiktok.com/video/111222',
        ])->assertSessionHasErrors('tiktok_url')
            ->assertSessionHas('open_manual_tiktok', true);

        $this->post(route('analisis-tiktok.store-manual'), [
            'tiktok_url' => 'https://vt.tiktok.com/ZSManual01/',
            'title' => 'Distribusi Gas LPG 3Kg Pangkalan Desa',
            'author_unique_id' => 'kdkmplawatan',
            'author_nickname' => 'KDKMP Desa Lawatan Official',
            'duration' => 62,
            'play_count' => 500,
            'digg_count' => 40,
            'comment_count' => 5,
            'share_count' => 5,
            'collect_count' => 25,
            'download_count' => 2,
            'tags' => ['Gas LPG'],
        ])->assertRedirect(route('analisis-tiktok.index'));

        $manualContent = \App\Models\TiktokContent::where('title', 'Distribusi Gas LPG 3Kg Pangkalan Desa')->firstOrFail();

        // 3. Batch Refresh AJAX JSON -> snapshot previous_metrics & naikkan angka views (+250)
        $refreshResp = $this->postJson(route('analisis-tiktok.refresh', $content));
        $refreshResp->assertOk()
            ->assertJson([
                'ok' => true,
                'play_count' => 1250,
                'digg_count' => 140,
            ]);

        $content->refresh();
        $this->assertEquals(1250, $content->play_count);
        $this->assertEquals(1000, $content->previous_metrics['play_count'] ?? 0);
        $this->assertEquals(250, $content->metricDelta('play_count'));
        // (140 + 20 + 15 + 45) / 1250 * 100 = 17.6% -> Sangat Viral
        $this->assertEquals(17.6, $content->engagement_rate);
        $this->assertEquals(3.6, $content->save_rate);
        $this->assertEquals(1.2, $content->share_rate);
        $this->assertEquals('Sangat Viral', $content->engagement_category['label']);

        // Uji accessor kategori performa (< 2% Rendah, 2-4.99% Cukup, 5-9.99% Tinggi, >= 10% Sangat Viral) & aman play_count=0
        $zeroView = new \App\Models\TiktokContent(['play_count' => 0, 'digg_count' => 10]);
        $this->assertEquals(0.0, $zeroView->engagement_rate);
        $this->assertEquals(0.0, $zeroView->save_rate);
        $this->assertEquals(0.0, $zeroView->share_rate);
        $this->assertEquals('Rendah', $zeroView->engagement_category['label']);

        $cukupItem = new \App\Models\TiktokContent(['play_count' => 1000, 'digg_count' => 30]);
        $this->assertEquals('Cukup', $cukupItem->engagement_category['label']);

        $tinggiItem = new \App\Models\TiktokContent(['play_count' => 1000, 'digg_count' => 65]);
        $this->assertEquals('Tinggi', $tinggiItem->engagement_category['label']);

        // Simpan 1 konten berkategori Rendah (< 2%) untuk menguji filter Kategori Performa ER
        \App\Models\TiktokContent::create([
            'video_id' => 'VID-LOW-01',
            'tiktok_url' => 'https://www.tiktok.com/@kdkmplawatan/video/111000',
            'title' => 'Pengumuman Jam Tutup Gerai Hari Libur',
            'play_count' => 1000,
            'digg_count' => 10,
            'comment_count' => 2,
            'share_count' => 1,
            'collect_count' => 2,
            'published_at' => now(),
        ]);

        // 4. Filter tag, kategori performa ER, pencarian, sorting engagement, panduan rumus & Modal Video Player
        $this->get(route('analisis-tiktok.index', ['er_category' => 'rendah']))
            ->assertOk()
            ->assertViewHas('contents', fn ($c) => $c->count() === 1 && $c->first()->video_id === 'VID-LOW-01')
            ->assertSee('1,50%')
            ->assertSee('Rendah');

        $this->get(route('analisis-tiktok.index', ['tag' => 'Promo Sembako', 'er_category' => 'sangat_viral', 'sort' => 'engagement']))
            ->assertOk()
            ->assertViewHas('contents', fn ($c) => $c->count() === 1 && $c->first()->video_id === '7445566778899001122')
            ->assertSee('KDKMP Desa Lawatan Official')
            ->assertSee('@kdkmplawatan')
            ->assertSee('Refresh Semua Statistik')
            ->assertSee('Promo Minyak Goreng')
            ->assertSee('Sangat Viral')
            ->assertSee('Cara Hitung &amp; Kategori ER', false)
            ->assertSee('Simulasi Perhitungan Engagement Rate Konten Ini')
            ->assertSee('+250')
            ->assertSee('<video', false)
            ->assertSee(':src="playerSrc"', false)
            ->assertSee('controls', false)
            ->assertSee('closePlayer()')
            ->assertSee('Buka di Tab Baru')
            ->assertDontSee('<tiktok-video', false)
            ->assertDontSee('https://cdn.jsdelivr.net/npm/@videojs/cdn@10.8.0/media/tiktok-video.js', false)
            ->assertDontSee('https://www.tiktok.com/embed/v2/', false);

        // 4b. Uji endpoint proxy/stream MP4 Laravel (/analisis-tiktok/{id}/stream)
        $streamResp = $this->get(route('tiktok.stream', $content));
        $streamResp->assertOk();
        $this->assertStringContainsString('video/mp4', (string) $streamResp->headers->get('Content-Type'));
        $this->assertEquals('FAKE-MP4-STREAM-DATA', $streamResp->streamedContent());

        $this->get(route('pengaturan.index', ['tab' => 'akses']))
            ->assertOk()
            ->assertSee('Analisis Konten TikTok');

        // 5. Cetak PDF A4 Frontend (Skor ER & Kategori Performa) & Export Excel
        $this->get(route('analisis-tiktok.print', ['tag' => 'Promo Sembako']))
            ->assertOk()
            ->assertSee('LAPORAN ANALISIS PERFORMA KONTEN TIKTOK')
            ->assertSee('Skor ER (%)')
            ->assertSee('Kategori Performa')
            ->assertSee('Sangat Viral')
            ->assertSee('Pak Budi Manajer TikTok')
            ->assertSee('Promo Minyak Goreng')
            ->assertDontSee('Distribusi Gas LPG 3Kg Pangkalan Desa')
            ->assertSee('window.print()', false);

        $excelResp = $this->get(route('analisis-tiktok.excel'));
        $excelResp->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excelResp->headers->get('content-type'));
        $tmpTtXlsx = tempnam(sys_get_temp_dir(), 'tt_er_').'.xlsx';
        ob_start();
        $excelResp->sendContent();
        file_put_contents($tmpTtXlsx, ob_get_clean());
        $ttSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpTtXlsx)->getActiveSheet();
        $this->assertEquals('Skor ER (%)', $ttSheet->getCell('N4')->getValue());
        $this->assertEquals('Kategori Performa', $ttSheet->getCell('O4')->getValue());
        @unlink($tmpTtXlsx);

        // 6. Hak akses Kasir (boleh view & export, dilarang create/edit/delete)
        $this->actingAs($kasir);
        $this->get(route('analisis-tiktok.index'))->assertOk();
        $this->get(route('analisis-tiktok.excel'))->assertOk();
        $this->post(route('analisis-tiktok.store'), [
            'tiktok_url' => 'https://www.tiktok.com/@x/video/1',
        ])->assertForbidden();
        $this->delete(route('analisis-tiktok.destroy', $manualContent))->assertForbidden();

        // 7. Hapus data oleh Manajer
        $this->actingAs($manager);
        $this->delete(route('analisis-tiktok.destroy', $manualContent))->assertRedirect();
        $this->assertDatabaseMissing('tiktok_contents', ['id' => $manualContent->id]);
    }

    public function test_foto_presensi_disimpan_langsung_ke_telegram_dan_proxy_viewer(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_absen_tg']);
        $kasirA = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_absen_a']);
        $pramB = User::factory()->create(['role_jabatan' => 'Pramuniaga', 'username' => 'pram_absen_b']);

        $empA = \App\Models\Employee::create([
            'user_id' => $kasirA->id,
            'no_pegawai' => 'EMP-ABS-TG-01',
            'jabatan' => 'Kasir',
            'is_active' => true,
            'nama_lengkap' => 'Kasir A Telegram',
        ]);

        app(\App\Services\DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '987654:SECRET_ABSEN_TOKEN',
            'telegram_chat_id' => '-10055566677',
        ], 'telegram');

        // Buka jadwal hari ini pada jam 08:00-17:00 dan travelTo 08:10 WIB agar dalam batas toleransi Cek In
        $tz = 'Asia/Jakarta';
        $testTime = now($tz)->startOfDay()->setTime(8, 10, 0);
        $this->travelTo($testTime);
        \App\Models\StoreSchedule::updateOrCreate(
            ['day_of_week' => $testTime->dayOfWeekIso],
            ['is_open' => true, 'open_time' => '08:00', 'close_time' => '17:00']
        );

        \Illuminate\Support\Facades\Http::fake([
            'https://api.telegram.org/bot*/sendPhoto' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => [
                    'photo' => [
                        ['file_id' => 'tg-selfie-small', 'file_size' => 1200],
                        ['file_id' => 'tg-selfie-hd-001', 'file_size' => 14520],
                    ],
                ],
            ], 200),
            'https://api.telegram.org/bot*/getFile*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => ['file_path' => 'photos/selfie_001.jpg'],
            ], 200),
            'https://api.telegram.org/file/bot*/photos/selfie_001.jpg' => \Illuminate\Support\Facades\Http::response('JPEG_MOCK_SELFIE_BYTES', 200),
        ]);

        $absensiDir = public_path('uploads/absensi');
        $filesBefore = is_dir($absensiDir) ? count(glob($absensiDir.'/*/*') ?: []) : 0;

        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $this->actingAs($kasirA)->post(route('absensi.store'), [
            'tipe' => 'masuk',
            'lokasi_absen' => 'kantor',
            'latitude' => -6.915230,
            'longitude' => 109.113410,
            'accuracy_meters' => 8,
            'selfie' => [['data_url' => $tinyPng, 'name' => 'live-selfie.png']],
        ])->assertRedirect(route('absensi.index'))->assertSessionHas('success');

        $filesAfter = is_dir($absensiDir) ? count(glob($absensiDir.'/*/*') ?: []) : 0;
        $this->assertEquals($filesBefore, $filesAfter, 'Foto presensi tidak boleh disimpan ke disk lokal saat Telegram aktif.');

        $att = \App\Models\Attendance::where('user_id', $kasirA->id)->latest('id')->firstOrFail();
        $this->assertNull($att->foto_selfie['local_path'] ?? null);
        $this->assertEquals('tg-selfie-hd-001', $att->foto_selfie['telegram_file_id'] ?? null);
        $this->assertEquals(14520, $att->foto_selfie['file_size'] ?? 0);
        $this->assertNotEmpty($att->verification_hash);
        $this->assertStringStartsWith('#VERIF-', $att->verification_hash);
        $this->assertEquals(17, strlen($att->verification_hash));

        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($kasirA, $att) {
            return str_contains($request->url(), '/sendPhoto')
                && str_contains((string) $request->body(), '[PRESENSI MASUK]')
                && str_contains((string) $request->body(), $att->verification_hash)
                && str_contains((string) $request->body(), $kasirA->name);
        });

        // URL proxy & informasi validasi watermark tampil di /absensi
        $mediaUrl = route('absensi.media', 'tg-selfie-hd-001');
        $this->get(route('absensi.index'))
            ->assertOk()
            ->assertSee($mediaUrl)
            ->assertSee($att->verification_hash)
            ->assertSee('Bukti Autentikasi Foto Presensi');

        $imgResp = $this->get($mediaUrl);
        $imgResp->assertOk();
        $this->assertStringStartsWith('image/', (string) $imgResp->headers->get('content-type'));
        $this->assertEquals('JPEG_MOCK_SELFIE_BYTES', $imgResp->getContent());
        $this->assertStringNotContainsString('SECRET_ABSEN_TOKEN', $imgResp->getContent());

        // Karyawan lain (tanpa akses SDM/Laporan) ditolak melihat foto presensi orang lain (403)
        $this->actingAs($pramB)->get($mediaUrl)->assertForbidden();

        // Manajer bisa melihat foto presensi & muncul juga pada cetak riwayat kehadiran karyawan
        $this->actingAs($manager);
        $this->get($mediaUrl)->assertOk();
        $this->get(route('laporan.sdm.employee.pdf', ['employee' => $empA->id]))
            ->assertOk()
            ->assertSee($mediaUrl);
    }

    public function test_update_app_zip_module_and_root_htaccess_security(): void
    {
        // 1. Verifikasi proteksi .htaccess di root project untuk deployment public_html
        $rootHtaccess = file_get_contents(base_path('.htaccess'));
        $this->assertNotFalse($rootHtaccess);
        $this->assertStringContainsString('public/$1', $rootHtaccess);
        $this->assertStringContainsString('composer\\.(json|lock)', $rootHtaccess);
        $this->assertStringContainsString('(app|bootstrap|config|database|resources|routes|storage|tests|vendor|node_modules)', $rootHtaccess);

        $manager = User::factory()->create([
            'role_jabatan' => 'Manajer',
            'username' => 'mgr_updater',
            'password' => \Illuminate\Support\Facades\Hash::make('rahasiaManajer123'),
        ]);
        $asisten = User::factory()->create(['role_jabatan' => 'Asisten Manajer', 'username' => 'asisten_updater']);
        $kasir = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_updater']);

        // Beri izin pengaturan pada Asisten Manajer — tetap wajib ditolak 403 di fitur Update App
        \App\Models\ModulePermission::updateOrCreate(
            ['scope_type' => 'user', 'scope_value' => (string) $asisten->id, 'module_key' => 'pengaturan'],
            ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_export' => false]
        );

        // 2. Non-Manajer wajib diblokir (403 Forbidden)
        $this->actingAs($kasir)->get(route('pengaturan.update-app.index'))->assertForbidden();
        $this->actingAs($asisten)->get(route('pengaturan.update-app.index'))->assertForbidden();

        // 3. Manajer dapat mengakses halaman /pengaturan/update-app
        $this->actingAs($manager);
        $this->get(route('pengaturan.update-app.index'))
            ->assertOk()
            ->assertSee('Pembaruan Aplikasi via Paket ZIP')
            ->assertSee('v1.2.0')
            ->assertSee('Protected Paths');

        // Aktifkan Telegram settings untuk uji backup PDO .sql pre-update
        $cfg = app(\App\Services\DynamicConfigService::class);
        $cfg->setMany([
            'telegram_bot_token' => 'BOT_UPD_TOKEN',
            'telegram_chat_id' => '-100999888',
        ], 'telegram');

        \Illuminate\Support\Facades\Http::fake([
            'https://api.telegram.org/bot*/sendDocument' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => [
                    'document' => ['file_id' => 'tg-sql-preupdate-001'],
                ],
            ], 200),
        ]);

        // Siapkan target root terisolasi agar file proyek asli tidak tersentuh test
        $sandboxTarget = storage_path('app/test_update_target_'.uniqid());
        @mkdir($sandboxTarget.'/storage/logs', 0775, true);
        @mkdir($sandboxTarget.'/public/uploads', 0775, true);
        @mkdir($sandboxTarget.'/app/Services', 0775, true);
        file_put_contents($sandboxTarget.'/.env', 'APP_KEY=KEEP_ORIGINAL_ENV');
        file_put_contents($sandboxTarget.'/.htaccess', '# KEEP ORIGINAL HTACCESS');
        file_put_contents($sandboxTarget.'/public/installed.lock', 'LOCKED');
        file_put_contents($sandboxTarget.'/public/uploads/logo.png', 'KEEP_UPLOAD');
        file_put_contents($sandboxTarget.'/storage/logs/app.log', 'KEEP_STORAGE');
        file_put_contents($sandboxTarget.'/app/Services/ObsoleteHelper.php', '<?php // delete me');

        config()->set('app.updater_target_path', $sandboxTarget);

        // Buat paket ZIP menyerupai hasil "Download ZIP" GitHub (1 folder induk pembungkus)
        $zipPath = storage_path('app/test_release_1_2_0.zip');
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('kdkmp-monitoring-main/update.json', json_encode([
            'version' => '1.2.0',
            'changelog' => 'Rilis modul Update App otomatis',
            'delete_files' => [
                'app/Services/ObsoleteHelper.php',
                '.env', // Harus diabaikan oleh Protected Paths
                'public/installed.lock', // Harus diabaikan oleh Protected Paths
            ],
        ]));
        $zip->addFromString('kdkmp-monitoring-main/app/Services/NewFeatureService.php', '<?php // new feature v1.2.0');
        $zip->addFromString('kdkmp-monitoring-main/resources/views/release-note.blade.php', '<div>v1.2.0</div>');
        // Sisipkan file sensitif ke dalam ZIP untuk menguji proteksi anti-timpa
        $zip->addFromString('kdkmp-monitoring-main/.env', 'APP_KEY=HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/.htaccess', '# HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/public/installed.lock', 'HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/public/uploads/logo.png', 'HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/storage/logs/app.log', 'HIJACKED');
        $zip->close();

        try {
            $badUpload = new \Illuminate\Http\UploadedFile($zipPath, 'kdkmp-monitoring-v1.2.0.zip', 'application/zip', null, true);

            // 4. Konfirmasi password Manajer wajib benar
            $this->post(route('pengaturan.update-app.store'), [
                'update_zip' => $badUpload,
                'password' => 'password-salah',
            ])->assertSessionHasErrors('password');

            // 5. Jalankan pembaruan dengan password Manajer yang benar
            $validUpload = new \Illuminate\Http\UploadedFile($zipPath, 'kdkmp-monitoring-v1.2.0.zip', 'application/zip', null, true);
            $this->post(route('pengaturan.update-app.store'), [
                'update_zip' => $validUpload,
                'changelog' => 'Peningkatan performa & fitur update ZIP',
                'password' => 'rahasiaManajer123',
            ])->assertRedirect(route('pengaturan.update-app.index'))
                ->assertSessionHas('success');

            // Pastikan backup .sql PDO dikirim ke Telegram Bot API
            \Illuminate\Support\Facades\Http::assertSent(function ($request) {
                return str_contains($request->url(), '/sendDocument')
                    && str_contains((string) $request->body(), 'PRE-UPDATE DB BACKUP KDKMP')
                    && str_contains((string) $request->body(), 'DROP TABLE IF EXISTS');
            });

            // Pastikan file baru terpasang & folder wrapper GitHub terkupas bersih
            $this->assertFileExists($sandboxTarget.'/app/Services/NewFeatureService.php');
            $this->assertFileExists($sandboxTarget.'/resources/views/release-note.blade.php');
            $this->assertFileDoesNotExist($sandboxTarget.'/app/Services/ObsoleteHelper.php');

            // Pastikan seluruh Protected Paths tetap utuh 100%
            $this->assertEquals('APP_KEY=KEEP_ORIGINAL_ENV', file_get_contents($sandboxTarget.'/.env'));
            $this->assertEquals('# KEEP ORIGINAL HTACCESS', file_get_contents($sandboxTarget.'/.htaccess'));
            $this->assertEquals('LOCKED', file_get_contents($sandboxTarget.'/public/installed.lock'));
            $this->assertEquals('KEEP_UPLOAD', file_get_contents($sandboxTarget.'/public/uploads/logo.png'));
            $this->assertEquals('KEEP_STORAGE', file_get_contents($sandboxTarget.'/storage/logs/app.log'));

            // Pastikan maintenance mode sudah mati kembali
            $this->assertFalse(app()->isDownForMaintenance());

            // Pastikan riwayat app_updates & AuditLog tercatat serta versi berubah ke 1.2.0
            $updRecord = \App\Models\AppUpdate::latest('id')->firstOrFail();
            $this->assertEquals('1.2.0', $updRecord->version);
            $this->assertEquals('success', $updRecord->status);
            $this->assertEquals(2, $updRecord->files_updated_count);
            $this->assertEquals($manager->id, $updRecord->updated_by);

            $this->assertDatabaseHas('audit_logs', [
                'user_id' => $manager->id,
                'action' => 'app_update',
                'target_type' => 'AppUpdate',
                'target_id' => (string) $updRecord->id,
            ]);

            $this->get(route('pengaturan.update-app.index'))
                ->assertOk()
                ->assertSee('v1.2.0')
                ->assertSee('Lihat Detail Perubahan')
                ->assertSee('Detail Riwayat Pembaruan Aplikasi')
                ->assertSee('Peningkatan performa')
                ->assertSee('2 file');
        } finally {
            config()->set('app.updater_target_path', null);
            @unlink($zipPath);
            app(\App\Services\AppUpdaterService::class)->deleteDirectoryRecursively($sandboxTarget);
        }
    }

    public function test_storage_telegram_diagnostic_and_cleanup(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_diag']);
        $asisten = User::factory()->create(['role_jabatan' => 'Asisten Manajer', 'username' => 'asisten_diag']);
        $kasir = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_diag']);

        \App\Models\ModulePermission::updateOrCreate(
            ['scope_type' => 'user', 'scope_value' => (string) $asisten->id, 'module_key' => 'pengaturan'],
            ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_export' => false]
        );

        // 1. Eksklusif Manajer saja
        $this->actingAs($kasir)->get(route('pengaturan.storage-telegram.index'))->assertForbidden();
        $this->actingAs($asisten)->get(route('pengaturan.storage-telegram.index'))->assertForbidden();

        // 2. Siapkan kredensial Telegram, arsip surat & foto operasional dengan telegram_file_id
        app(\App\Services\DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '8129123456:AAHxyzSecretToken999',
            'telegram_chat_id' => '-10077889900',
        ], 'telegram');

        \App\Models\Letter::create([
            'type' => 'masuk',
            'agenda_number' => 'SM-DIAG-001',
            'letter_number' => '005/DIAG/2026',
            'letter_date' => '2026-12-06',
            'received_or_sent_date' => '2026-12-06',
            'sender_or_recipient' => 'Dinas Koperasi',
            'subject' => 'Monitoring Storage Cloud',
            'category' => 'Biasa',
            'attachments' => [
                ['telegram_file_id' => 'tg-let-01', 'file_name' => 'surat.pdf', 'file_size' => 1048576],
            ],
            'created_by' => $manager->id,
        ]);

        $supDiag = \App\Models\Supplier::create([
            'kode' => 'SUP-DIAG-01',
            'nama' => 'Supplier Diagnostik',
        ]);

        \App\Models\Stb::create([
            'no_stb' => 'STB-DIAG-01',
            'tanggal_terima' => '2026-12-06 08:00:00',
            'supplier_id' => $supDiag->id,
            'photos' => [
                ['local_path' => null, 'telegram_file_id' => 'tg-stb-diag-1', 'file_size' => 524288],
            ],
            'received_by' => $manager->id,
        ]);

        $msgCounter = 700;
        \Illuminate\Support\Facades\Http::fake([
            'https://api.telegram.org/bot*/getMe' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => [
                    'id' => 8129123456,
                    'first_name' => 'Bot KDKMP Lawatan',
                    'username' => 'kdkmp_lawatan_bot',
                ],
            ], 200),
            'https://api.telegram.org/bot*/getChat*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => [
                    'id' => -10077889900,
                    'title' => 'Grup Cloud KDKMP Lawatan',
                    'type' => 'supergroup',
                ],
            ], 200),
            'https://api.telegram.org/bot*/sendMessage' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => ['message_id' => 901],
            ], 200),
            'https://api.telegram.org/bot*/sendDocument' => function () use (&$msgCounter) {
                $msgCounter++;

                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => [
                        'message_id' => $msgCounter,
                        'document' => [
                            'file_id' => 'tg-sql-diag-'.$msgCounter,
                            'file_size' => 16384,
                        ],
                    ],
                ], 200);
            },
            'https://api.telegram.org/bot*/deleteMessage' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => true,
            ], 200),
            'https://api.telegram.org/bot*/getFile*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => ['file_path' => 'documents/backup_kdkmp_test.sql'],
            ], 200),
            'https://api.telegram.org/file/bot*/documents/backup_kdkmp_test.sql' => \Illuminate\Support\Facades\Http::response("-- KDKMP SQL MOCK DUMP\nSELECT 1;\n", 200),
        ]);

        // 3. Simpan kuota paket hosting 5120 MB & buka halaman Cek Storage & Telegram
        $this->actingAs($manager);
        $this->post(route('pengaturan.storage-telegram.quota'), [
            'hosting_quota_mb' => 5120,
        ])->assertRedirect(route('pengaturan.storage-telegram.index'));

        $this->get(route('pengaturan.storage-telegram.index'))
            ->assertOk()
            ->assertSee('Cek Storage Hosting &amp; Telegram Cloud', false)
            ->assertSee('8129***:AAH***')
            ->assertSee('-100***00')
            ->assertSee('Bot KDKMP Lawatan')
            ->assertSee('@kdkmp_lawatan_bot')
            ->assertSee('Grup Cloud KDKMP Lawatan')
            ->assertSee('public/uploads/produk/')
            ->assertSee('public/uploads/rak/')
            ->assertSee('public/uploads/stb/')
            ->assertSee('storage/logs/')
            ->assertSee('1 file PDF')
            ->assertSee('1 media')
            ->assertSee('1,50 MB')
            ->assertSee('Riwayat 10 Backup Database SQL Terakhir (Telegram Cloud)');

        // 4. Uji kirim pesan tes & backup database SQL + rotasi otomatis > 10 file di Telegram
        $this->postJson(route('pengaturan.storage-telegram.test-message'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->postJson(route('pengaturan.storage-telegram.test-sql-backup'))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'telegram_file_id' => 'tg-sql-diag-701',
                'file_size' => 16384,
                'sql_backups_count' => 1,
                'pruned_count' => 0,
            ]);

        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/sendMessage')
                && str_contains((string) $req->body(), 'Tes Koneksi KDKMP Monitoring Desa Lawatan Berhasil');
        });
        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/sendDocument')
                && str_contains((string) $req->body(), 'MANUAL DB BACKUP KDKMP');
        });

        // Buat 11 backup tambahan (total 12) -> wajib ter-rotasi sehingga hanya tersisa 10 terbaru & 2 terlama (msg 701 & 702) dihapus via deleteMessage
        $backupService = app(\App\Services\DatabaseBackupService::class);
        for ($i = 1; $i <= 11; $i++) {
            $trigger = $i === 11 ? 'pre_update' : 'manual';
            $backupService->createAndSendBackup($trigger, $manager->id);
        }

        $this->assertEquals(10, \App\Models\DatabaseBackup::count());
        $this->assertDatabaseMissing('database_backups', ['telegram_message_id' => 701]);
        $this->assertDatabaseMissing('database_backups', ['telegram_message_id' => 702]);
        $this->assertDatabaseHas('database_backups', ['telegram_message_id' => 712, 'file_size' => 16384]);

        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/deleteMessage') && ($req->data()['message_id'] ?? null) == 701;
        });
        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/deleteMessage') && ($req->data()['message_id'] ?? null) == 702;
        });

        // Verifikasi tabel riwayat 10 backup terakhir, unduh .sql langsung via proxy Telegram, dan hapus manual
        $latestBackup = \App\Models\DatabaseBackup::latest('id')->firstOrFail();
        $this->get(route('pengaturan.storage-telegram.index'))
            ->assertOk()
            ->assertSee($latestBackup->file_name)
            ->assertSee('Pra-Update ZIP')
            ->assertSee('Unduh .sql');

        $sqlDownload = $this->get(route('pengaturan.storage-telegram.backup.download', $latestBackup));
        $sqlDownload->assertOk();
        $this->assertEquals("-- KDKMP SQL MOCK DUMP\nSELECT 1;\n", $sqlDownload->getContent());

        $this->delete(route('pengaturan.storage-telegram.backup.destroy', $latestBackup))
            ->assertRedirect(route('pengaturan.storage-telegram.index'))
            ->assertSessionHas('success');
        $this->assertEquals(9, \App\Models\DatabaseBackup::count());
        $this->assertDatabaseMissing('database_backups', ['id' => $latestBackup->id]);

        // 5. Uji One-Click Cleanup: file log lama >7 hari & sisa temp_update dihapus, log baru aman
        $oldLog = storage_path('logs/test-old-diag.log');
        $freshLog = storage_path('logs/test-fresh-diag.log');
        $tempUpdateBase = storage_path('app/temp_update');
        if (is_dir($tempUpdateBase) && ! is_writable($tempUpdateBase)) {
            @rmdir($tempUpdateBase);
        }
        $staleTempDir = $tempUpdateBase.'/stale_diag_folder';
        @mkdir($staleTempDir, 0777, true);
        file_put_contents($staleTempDir.'/junk.txt', str_repeat('x', 2048));
        file_put_contents($oldLog, 'old log line');
        file_put_contents($freshLog, 'fresh log line');
        touch($oldLog, now()->subDays(10)->getTimestamp());

        try {
            $this->post(route('pengaturan.storage-telegram.clean-logs'))
                ->assertRedirect(route('pengaturan.storage-telegram.index'))
                ->assertSessionHas('success');

            $this->assertFileDoesNotExist($oldLog);
            $this->assertDirectoryDoesNotExist($staleTempDir);
            $this->assertFileExists($freshLog);

            $this->post(route('pengaturan.storage-telegram.clear-cache'))
                ->assertRedirect(route('pengaturan.storage-telegram.index'))
                ->assertSessionHas('success');
        } finally {
            @unlink($oldLog);
            @unlink($freshLog);
            app(\App\Services\AppUpdaterService::class)->deleteDirectoryRecursively($staleTempDir);
        }
    }

    public function test_public_guest_book_on_home_with_telegram_compression_and_auth_management(): void
    {
        app(\App\Services\DynamicConfigService::class)->setMany([
            'telegram_bot_token' => 'BOT_GB_TOKEN',
            'telegram_chat_id' => '-100555444333',
        ], 'telegram');

        \Illuminate\Support\Facades\Http::fake([
            'https://api.telegram.org/bot*/sendPhoto' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 8811,
                    'photo' => [
                        ['file_id' => 'tg-gb-thumb', 'file_size' => 1100],
                        ['file_id' => 'tg-gb-full-001', 'file_size' => 45200],
                    ],
                ],
            ], 200),
            'https://api.telegram.org/bot*/getFile*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => ['file_path' => 'photos/guestbook_001.jpg'],
            ], 200),
            'https://api.telegram.org/file/bot*/photos/guestbook_001.jpg' => \Illuminate\Support\Facades\Http::response('MOCK_GUESTBOOK_JPEG', 200),
            'https://api.telegram.org/bot*/deleteMessage' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => true,
            ], 200),
        ]);

        // 1. Pengunjung publik tanpa login mengakses Home (/)
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Buku Tamu &amp; Kunjungan Operasional', false)
            ->assertSee('+ Isi Buku Tamu')
            ->assertDontSee('Cetak / Export Rekap A4')
            ->assertDontSee('Edit Kunjungan');

        // 2. Honeypot anti-spam bot ditolak (422)
        $this->post(route('buku-tamu.store'), [
            'website_hp' => 'http://spam-bot.invalid',
            'guest_name' => 'Bot Spam',
            'purpose' => 'Spam link',
        ])->assertStatus(422);

        // 3. Pengunjung publik mengisi buku tamu + lampiran foto canvas (tanpa login)
        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $this->post(route('buku-tamu.store'), [
            'visit_date' => '2026-12-07',
            'visit_time' => '09:30',
            'guest_name' => 'Kapten Inf. Santoso',
            'institution' => 'Kodim 0712/Tegal',
            'position' => 'Danramil',
            'phone' => '08123456789',
            'purpose' => 'Monitoring pasokan beras SPHP & gudang KDKMP',
            'host_received_by' => 'Pak Budi',
            'canvas_photos' => [$tinyPng],
        ])->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $guest = \App\Models\GuestBook::where('guest_name', 'Kapten Inf. Santoso')->firstOrFail();
        $this->assertNull($guest->created_by);
        $this->assertEquals(45200, $guest->total_photo_size);
        $this->assertEquals('tg-gb-full-001', $guest->photos[0]['file_id'] ?? null);
        $this->assertEquals(8811, $guest->photos[0]['message_id'] ?? null);

        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/sendPhoto')
                && str_contains((string) $req->body(), 'BUKU TAMU')
                && str_contains((string) $req->body(), 'Kapten Inf. Santoso');
        });

        // 4. Proxy foto buku tamu dapat diakses publik (tanpa login) & tampil di tabel Home dengan filter pencarian
        $this->get(route('home', ['q' => 'Kodim']))
            ->assertOk()
            ->assertSee('Kapten Inf. Santoso')
            ->assertSee('Kodim 0712/Tegal');

        $photoResp = $this->get(route('buku-tamu.foto', 'tg-gb-full-001'));
        $photoResp->assertOk();
        $this->assertEquals('MOCK_GUESTBOOK_JPEG', $photoResp->getContent());

        // 5. Aksi Edit, Hapus & Cetak A4 ditolak untuk tamu anonim (redirect ke login)
        $this->put(route('buku-tamu.update', $guest), ['guest_name' => 'Hacker'])->assertRedirect(route('login'));
        $this->delete(route('buku-tamu.destroy', $guest))->assertRedirect(route('login'));
        $this->get(route('buku-tamu.print'))->assertRedirect(route('login'));

        // 6. Pengguna login (Manajer) bisa melihat tombol Edit/Hapus/Cetak A4, edit, cetak, dan hapus (termasuk deleteMessage Telegram)
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_guestbook']);
        $this->actingAs($manager);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Cetak / Export Rekap A4')
            ->assertSee('Edit Kunjungan');

        $this->put(route('buku-tamu.update', $guest), [
            'visit_date' => '2026-12-07',
            'visit_time' => '09:30',
            'guest_name' => 'Kapten Inf. Santoso S.',
            'institution' => 'Kodim 0712/Tegal',
            'purpose' => 'Monitoring pasokan beras SPHP & gudang KDKMP (Terverifikasi)',
            'host_received_by' => 'Pak Budi Manajer',
        ])->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $this->get(route('buku-tamu.print'))
            ->assertOk()
            ->assertSee('REKAP BUKU TAMU &amp; KUNJUNGAN OPERASIONAL', false)
            ->assertSee('Kapten Inf. Santoso S.');

        $this->delete(route('buku-tamu.destroy', $guest))
            ->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('guest_books', ['id' => $guest->id]);
        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/deleteMessage')
                && ($req->data()['message_id'] ?? null) == 8811;
        });
    }
}

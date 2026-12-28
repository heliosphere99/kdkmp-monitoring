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

        // 3. Penjualan langsung tanpa Wajib Open Shift + Harga Satuan Editable (Snapshot) + Backdate + Edit/Koreksi + Anti-Blokir Stok Minus
        $gas = Product::where('sku', 'AGR-LPG-3KG')->first();
        $pupuk = Product::where('sku', 'AGR-UREA-50KG')->first();
        $tunai = PaymentMethod::where('tipe', 'tunai')->first();
        $nonTunai = PaymentMethod::where('tipe', 'non_tunai')->first();

        $this->get(route('penjualan.index'))
            ->assertOk()
            ->assertDontSee('Wajib Open Shift Terlebih Dahulu')
            ->assertSee('+ Catat Transaksi Penjualan');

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
                ['product_id' => $gas->id, 'qty' => 2, 'harga_satuan' => $gas->harga_jual],
                ['product_id' => $pupuk->id, 'qty' => 1, 'harga_satuan' => $pupuk->harga_jual],
            ],
        ])->assertRedirect();

        // Non-tunai sale to test automatic non-tunai breakdown in setoran-agrinas & laporan keuangan
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-TEST-NT-02',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $nonTunai->id,
            'items' => [
                ['product_id' => $beras->id, 'qty' => 1, 'harga_satuan' => $beras->harga_jual],
            ],
        ])->assertRedirect();

        $sale = Sale::where('no_nota', 'INV-TEST-001')->firstOrFail();
        $this->assertEquals(149500.0, (float) $sale->total_agrinas);
        $this->assertNull($sale->shift_reconciliation_id);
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

        // Edit / Koreksi Penjualan + Hapus Penjualan + Uji Anti-Blokir Stok Minus & Historical Price Snapshot
        $stokBerasAwal = (float) $beras->fresh()->stok_jual;
        $hargaBerasMaster = (float) $beras->fresh()->harga_jual;
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-KOREKSI-01',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $tunai->id,
            'uang_diterima' => 150000,
            'items' => [['product_id' => $beras->id, 'qty' => 2, 'harga_satuan' => 58000]],
        ])->assertRedirect();

        // Harga master tidak berubah walau input transaksi memakai harga 58.000
        $this->assertEquals($hargaBerasMaster, (float) $beras->fresh()->harga_jual);
        $tempSale = Sale::where('no_nota', 'INV-KOREKSI-01')->firstOrFail();
        $this->assertEquals(116000.0, (float) $tempSale->total_grand);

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

        // Reminder on setoran-agrinas shows unpaid daily sales before transfer
        $this->get(route('penjualan.index', ['tab' => 'setoran-agrinas']))
            ->assertOk()
            ->assertSee('Pengingat Kewajiban Setoran Harian Agrinas (Per Tanggal Penjualan)')
            ->assertSee('Setor Sekarang');

        // 4. Agrinas Transfer Per Tanggal Penjualan (tanpa wajib Close Shift) + Laporan Keuangan + JSON Backup/Restore
        $this->post(route('penjualan.agrinas.store'), [
            'tanggal_shift' => now()->toDateString(),
            'tanggal_transfer' => now()->format('Y-m-d H:i:s'),
            'nominal' => 100000,
            'bank_tujuan' => 'Bank BRI',
            'nomor_referensi' => 'REF-9988',
        ])->assertRedirect();

        $this->assertEquals(100000.0, (float) AgrinasTransfer::sum('nominal'));
        $tf = AgrinasTransfer::latest('id')->firstOrFail();
        $this->assertNull($tf->shift_reconciliation_id);
        $this->assertEquals(now()->toDateString(), $tf->tanggal_shift?->toDateString());

        // Laporan Keuangan otomatis memuat Tabel Khusus Non-Tunai
        $this->get(route('laporan.index', ['tab' => 'keuangan']))
            ->assertOk()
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
            ->assertSee('Cari nama / kode penyalur');
        $this->get(route('stb.create'))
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
            ->assertSee('data:image/svg+xml;base64,', false)
            ->assertSee('<form method="POST"', false);

        $this->post(route('master.produk.label-rak'), [
            'qty' => [$prod->id => 2],
            'attrs' => ['nama', 'harga', 'barcode'],
            'pdf' => 1,
        ])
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

        // Tambah data tgl 14 & 15 bulan uji + tgl 10, 11 & 15 bulan sebelumnya (tahun lalu agar bebas bentrok tanggal hari ini) untuk uji % hari-ke-hari per kolom
        $statYear = now()->subYear()->year;
        $currM = \Carbon\Carbon::create($statYear, 6, 1)->startOfMonth();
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
            'tahun' => $statYear,
            'bulan' => 6,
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
            'tahun' => $statYear,
        ]))
            ->assertOk()
            ->assertSee('Bulan (Jan s/d Des)');

        // Export PDF Front-End A4 & Excel Statistik Penjualan (Bulanan & Tahunan)
        $this->get(route('penjualan.statistik.print', [
            'periode' => 'bulanan',
            'tahun' => $statYear,
            'bulan' => 6,
        ]))
            ->assertOk()
            ->assertSee('LAPORAN STATISTIK & PERBANDINGAN PENJUALAN (BULANAN)')
            ->assertSee('window.print()');

        $this->get(route('penjualan.statistik.print', [
            'periode' => 'tahunan',
            'tahun' => $statYear,
        ]))
            ->assertOk()
            ->assertSee('LAPORAN STATISTIK & PERBANDINGAN PENJUALAN (TAHUNAN)')
            ->assertSee('Bulan (Jan s/d Des)');

        $this->get(route('penjualan.statistik.excel', [
            'periode' => 'bulanan',
            'tahun' => $statYear,
            'bulan' => 6,
        ]))->assertStatus(200);

        $this->get(route('penjualan.statistik.excel', [
            'periode' => 'tahunan',
            'tahun' => $statYear,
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
            ->assertViewHas('rackItems', fn ($items) => $items->count() === 0)
            ->assertSee('Pilih rak terlebih dahulu untuk melihat dan menata susunan barang di rak display.')
            ->assertSee('Tambah Rak')
            ->assertDontSee('Progres SO')
            ->assertDontSee('Cek Fisik SO')
            ->assertSee('productPaginationPages()')
            ->assertSee('toggleCurrentPageProducts()');

        // Uji filter Select2 + Kartu Info Rak + FEFO + Stok + Kemasan (tanpa kolom Cek Fisik SO)
        $this->get(route('rak.display.index', ['rack_id' => $gondola->id, 'side' => 'B', 'level_number' => 2]))
            ->assertOk()
            ->assertViewHas('rackItems', fn ($items) => $items->count() === 1 && $items->first()->product_id === $productA->id)
            ->assertSee('Posisi')
            ->assertSee('SUSU UHT KOTAK 1L')
            ->assertSee('899123450001')
            ->assertSee('1 Dus = 12 Kotak')
            ->assertSee('19.500')
            ->assertSee('BCH-RAK-EXP')
            ->assertSee('Lorong tengah deretan kedua dari pintu masuk')
            ->assertDontSee('Cek Fisik SO')
            ->assertDontSee('Progres SO');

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
            ->assertDontSee('Selisih Total:')
            ->assertDontSee('otherLocationsTotal(');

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

        // 4c. Uji Tab Stock Opname (?tab=stock-opname): tampilkan semua produk aktif termasuk "Belum disusun di rak"
        $unarrangedProd = \App\Models\Product::create([
            'sku' => 'SKU-SO-UNARR-01',
            'barcode' => '089912345009999',
            'nama' => 'Kecap Manis Botol Belum Rak',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'harga_jual' => 12500,
            'stok_gudang' => 15,
            'stok_jual' => 8,
            'is_active' => true,
        ]);

        $soHtmlResp = $this->get(route('rak.display.index', ['tab' => 'stock-opname']))
            ->assertOk()
            ->assertSee('Stock Opname Semua Produk Aktif')
            ->assertSee('x-data="rackStockOpname()"', false)
            ->assertSee('SUSU UHT KOTAK 1L')
            ->assertSee('KECAP MANIS BOTOL BELUM RAK')
            ->assertSee('Belum disusun di rak')
            ->assertSee('Gudang: 15');

        // Pastikan TIDAK ada kode JS bocor ke luar tag <script>
        $soDomOnly = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $soHtmlResp->getContent());
        $this->assertStringNotContainsString('window.showToast', (string) $soDomOnly);
        $this->assertStringNotContainsString('class="space-y-4" >', (string) $soDomOnly);

        $this->get(route('rak.display.index', ['tab' => 'stock-opname', 'rack_status' => 'unarranged']))
            ->assertOk()
            ->assertSee('KECAP MANIS BOTOL BELUM RAK')
            ->assertDontSee('SUSU UHT KOTAK 1L');

        // Simpan penyesuaian SO pada produk yang belum disusun di rak (JSON AJAX) -> update stok_jual + log stock_movements
        $this->postJson(route('rak.display.opname.store', $unarrangedProd), [
            'stok_fisik' => 11,
            'catatan' => 'Hasil hitung fisik pagi',
        ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'product_id' => $unarrangedProd->id,
                'stok_jual' => 11,
            ]);

        $unarrangedProd->refresh();
        $this->assertEquals(11.0, (float) $unarrangedProd->stok_jual);
        $this->assertEquals(15.0, (float) $unarrangedProd->stok_gudang);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $unarrangedProd->id,
            'movement_type' => 'stock_opname_rak',
            'direction' => 'in',
            'qty_before_jual' => 8,
            'qty_after_jual' => 11,
            'description' => 'Hasil hitung fisik pagi',
        ]);

        // Export PDF A4 Tab Stock Opname (mengikuti filter + Belum disusun di rak + app_version)
        $this->get(route('rak.display.opname.print', ['rack_status' => 'unarranged']))
            ->assertOk()
            ->assertSee('KERTAS KERJA STOCK OPNAME', false)
            ->assertSee('KECAP MANIS BOTOL BELUM RAK')
            ->assertSee('Belum disusun di rak')
            ->assertSee('v'.kdkmp_app_version())
            ->assertDontSee('SUSU UHT KOTAK 1L');

        // Export XLSX Tab Stock Opname (TYPE_STRING kode barang + formula selisih otomatis)
        $soExcelResp = $this->get(route('rak.display.opname.excel', ['rack_status' => 'unarranged']));
        $soExcelResp->assertOk();
        $tmpSoXlsx = tempnam(sys_get_temp_dir(), 'so_all_').'.xlsx';
        ob_start();
        $soExcelResp->sendContent();
        file_put_contents($tmpSoXlsx, ob_get_clean());
        $soSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpSoXlsx)->getActiveSheet();
        $foundUnarrRow = null;
        for ($rr = 5; $rr <= $soSheet->getHighestRow(); $rr++) {
            if ((string) $soSheet->getCell("C{$rr}")->getValue() === '089912345009999') {
                $foundUnarrRow = $rr;
                break;
            }
        }
        $this->assertNotNull($foundUnarrRow, 'Baris produk belum disusun di rak tidak ditemukan di Excel SO.');
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $soSheet->getCell("C{$foundUnarrRow}")->getDataType());
        $this->assertStringContainsString("H{$foundUnarrRow}-G{$foundUnarrRow}", (string) $soSheet->getCell("I{$foundUnarrRow}")->getValue());
        $this->assertSame('Belum disusun di rak', (string) $soSheet->getCell("B{$foundUnarrRow}")->getValue());
        @unlink($tmpSoXlsx);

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
            ->assertSee('v'.\App\Services\DynamicConfigService::defaults()['app_version'])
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
        $zipPath = storage_path('app/test_release_1_12_0.zip');
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('kdkmp-monitoring-main/update.json', json_encode([
            'version' => '1.14.0',
            'changelog' => 'Rilis modul Update App otomatis',
            'delete_files' => [
                'app/Services/ObsoleteHelper.php',
                '.env', // Harus diabaikan oleh Protected Paths
                'public/installed.lock', // Harus diabaikan oleh Protected Paths
            ],
        ]));
        $zip->addFromString('kdkmp-monitoring-main/app/Services/NewFeatureService.php', '<?php // new feature v1.14.0');
        $zip->addFromString('kdkmp-monitoring-main/resources/views/release-note.blade.php', '<div>v1.14.0</div>');
        // Sisipkan file sensitif ke dalam ZIP untuk menguji proteksi anti-timpa
        $zip->addFromString('kdkmp-monitoring-main/.env', 'APP_KEY=HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/.htaccess', '# HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/public/installed.lock', 'HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/public/uploads/logo.png', 'HIJACKED');
        $zip->addFromString('kdkmp-monitoring-main/storage/logs/app.log', 'HIJACKED');
        $zip->close();

        $hotfixZipPath = storage_path('app/test_hotfix_no_manifest.zip');
        $downgradeZipPath = storage_path('app/test_downgrade_1_0_0.zip');

        try {
            $badUpload = new \Illuminate\Http\UploadedFile($zipPath, 'kdkmp-monitoring-v1.14.0.zip', 'application/zip', null, true);

            // 4. Konfirmasi password Manajer wajib benar
            $this->post(route('pengaturan.update-app.store'), [
                'update_zip' => $badUpload,
                'password' => 'password-salah',
            ])->assertSessionHasErrors('password');

            // 5. Jalankan pembaruan dengan password Manajer yang benar
            $validUpload = new \Illuminate\Http\UploadedFile($zipPath, 'kdkmp-monitoring-v1.14.0.zip', 'application/zip', null, true);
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

            // Pastikan riwayat app_updates & AuditLog tercatat serta versi berubah ke 1.14.0
            $updRecord = \App\Models\AppUpdate::latest('id')->firstOrFail();
            $this->assertEquals('1.14.0', $updRecord->version);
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
                ->assertSee('v1.14.0')
                ->assertSee('readonly', false)
                ->assertSee('Lihat Detail Perubahan')
                ->assertSee('Detail Riwayat Pembaruan Aplikasi')
                ->assertSee('Peningkatan performa')
                ->assertSee('2 file');

            // 6. Hotfix ZIP TANPA update.json yang hanya berisi 1 folder app/Services/* (versi sama 1.14.0)
            //    Wajib tetap tersalin ke app/Services/* (BUKAN ke Services/*) dan diizinkan (>=)
            $hz = new \ZipArchive;
            $this->assertTrue($hz->open($hotfixZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
            $hz->addFromString('app/Services/HotfixOnlyService.php', '<?php // hotfix v1.14.0');
            $hz->addFromString('app/Services/AnotherHotfixService.php', '<?php // hotfix 2');
            $hz->close();

            $hotfixUpload = new \Illuminate\Http\UploadedFile($hotfixZipPath, 'kdkmp-hotfix-v1.14.0.zip', 'application/zip', null, true);
            $this->post(route('pengaturan.update-app.store'), [
                'update_zip' => $hotfixUpload,
                'password' => 'rahasiaManajer123',
            ])->assertRedirect(route('pengaturan.update-app.index'))
                ->assertSessionHas('success');

            $this->assertFileExists($sandboxTarget.'/app/Services/HotfixOnlyService.php');
            $this->assertFileExists($sandboxTarget.'/app/Services/AnotherHotfixService.php');
            $this->assertDirectoryDoesNotExist($sandboxTarget.'/Services');

            // 7. Downgrade (< versi saat ini 1.12.0) wajib ditolak tanpa menimpa file
            $dz = new \ZipArchive;
            $this->assertTrue($dz->open($downgradeZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
            $dz->addFromString('update.json', json_encode(['version' => '1.0.0']));
            $dz->addFromString('app/Services/ShouldNotCopy.php', '<?php // downgrade');
            $dz->close();

            $downgradeUpload = new \Illuminate\Http\UploadedFile($downgradeZipPath, 'kdkmp-v1.0.0.zip', 'application/zip', null, true);
            $this->post(route('pengaturan.update-app.store'), [
                'update_zip' => $downgradeUpload,
                'password' => 'rahasiaManajer123',
            ])->assertRedirect(route('pengaturan.update-app.index'))
                ->assertSessionHas('error');

            $this->assertFileDoesNotExist($sandboxTarget.'/app/Services/ShouldNotCopy.php');
            $this->assertSame('1.14.0', app(\App\Services\DynamicConfigService::class)->get('app_version'));
        } finally {
            config()->set('app.updater_target_path', null);
            @unlink($zipPath);
            @unlink($hotfixZipPath);
            @unlink($downgradeZipPath);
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

        // 1. Pengunjung publik tanpa login mengakses Home (/) — riwayat terlihat, namun wajib login untuk mengisi
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Buku Tamu &amp; Kunjungan Operasional', false)
            ->assertSee('Buku Tamu Digital &bull; Wajib Login', false)
            ->assertSee('Login untuk Isi Buku Tamu')
            ->assertSee('Silakan login terlebih dahulu untuk mengisi Buku Tamu.')
            ->assertDontSee('+ Isi Buku Tamu')
            ->assertDontSee(route('buku-tamu.store'), false)
            ->assertDontSee('Cetak / Export Rekap A4')
            ->assertDontSee('Edit Kunjungan');

        // 2. Tamu anonim ditolak saat mencoba POST langsung ke /buku-tamu (wajib login)
        $this->post(route('buku-tamu.store'), [
            'guest_name' => 'Tamu Tanpa Login',
            'purpose' => 'Coba bypass login',
        ])->assertRedirect(route('login'));
        $this->assertDatabaseMissing('guest_books', ['guest_name' => 'Tamu Tanpa Login']);

        // 3. Login sebagai Manajer sebelum mengisi Buku Tamu
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_guestbook']);
        $this->actingAs($manager);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('+ Isi Buku Tamu')
            ->assertSee('Cetak / Export Rekap A4');

        // Honeypot anti-spam bot tetap ditolak (422)
        $this->post(route('buku-tamu.store'), [
            'website_hp' => 'http://spam-bot.invalid',
            'guest_name' => 'Bot Spam',
            'purpose' => 'Spam link',
        ])->assertStatus(422);

        // Pengisian buku tamu + lampiran foto canvas oleh pengguna login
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
        $this->assertEquals($manager->id, $guest->created_by);
        $this->assertEquals(45200, $guest->total_photo_size);
        $this->assertEquals('tg-gb-full-001', $guest->photos[0]['file_id'] ?? null);
        $this->assertEquals(8811, $guest->photos[0]['message_id'] ?? null);

        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/sendPhoto')
                && str_contains((string) $req->body(), 'BUKU TAMU')
                && str_contains((string) $req->body(), 'Kapten Inf. Santoso');
        });

        // 4. Logout — riwayat & proxy foto tetap dapat dilihat, namun aksi Edit/Hapus/Cetak/Tambah ditolak (redirect ke login)
        auth()->logout();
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

    public function test_master_barang_and_warga_excel_export_template_preview_import_and_log(): void
    {
        $this->withoutVite();

        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_excel_test']);
        $unitPcs = \App\Models\Unit::firstOrCreate(['kode' => 'PCS'], ['nama' => 'Pcs', 'is_active' => true]);
        $crypto = app(\App\Services\SecurityCryptoService::class);

        $existingProduct = \App\Models\Product::create([
            'sku' => 'SKU-EXIST-01',
            'barcode' => '8990001112223',
            'qr_payload' => 'KDKMP|SKU-EXIST-01',
            'nama' => 'Minyak Goreng Lama 1L',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako & Pangan',
            'unit_id' => $unitPcs->id,
            'harga_beli' => 14000,
            'harga_jual' => 16000,
            'stok_jual' => 10,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        $existingNik = '3328101122334455';
        $existingCustomer = \App\Models\Customer::create([
            'nama_lengkap' => 'Slamet Lama',
            'asal_wilayah' => 'Warga Desa',
            'no_whatsapp' => '081200001111',
            'nik_encrypted' => $crypto->encrypt($existingNik),
            'nik_hash' => $crypto->hash($existingNik),
            'nik_masked' => $crypto->mask($existingNik),
            'alamat_singkat' => 'Dusun Krajan, RT 01 / RW 02',
            'is_active' => true,
        ]);

        $this->actingAs($manager);

        // 1. Halaman Master Data menampilkan tombol Export, Template & Import untuk Produk & Warga
        $this->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertSee('Export .xlsx')
            ->assertSee('Template')
            ->assertSee('Import Excel');

        $this->get(route('master.index', ['tab' => 'konsumen']))
            ->assertOk()
            ->assertSee('Export .xlsx')
            ->assertSee('Template')
            ->assertSee('Import Excel');

        // 2. Unduh Template Master Barang & Warga (.xlsx) -> memiliki 2 sheet & format Text (@)
        $tplBarangResp = $this->get(route('master.template', ['type' => 'barang']));
        $tplBarangResp->assertOk();
        $tplBarangFile = $tplBarangResp->baseResponse->getFile()->getPathname();
        $tplBarangXlsx = \PhpOffice\PhpSpreadsheet\IOFactory::load($tplBarangFile);
        $this->assertEquals(2, $tplBarangXlsx->getSheetCount());
        $this->assertStringContainsString('Panduan', $tplBarangXlsx->getSheet(1)->getTitle());
        $this->assertEquals(
            \PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT,
            $tplBarangXlsx->getSheet(0)->getStyle('A2')->getNumberFormat()->getFormatCode()
        );

        $tplWargaResp = $this->get(route('master.template', ['type' => 'warga']));
        $tplWargaResp->assertOk();
        $tplWargaFile = $tplWargaResp->baseResponse->getFile()->getPathname();
        $tplWargaXlsx = \PhpOffice\PhpSpreadsheet\IOFactory::load($tplWargaFile);
        $this->assertEquals(2, $tplWargaXlsx->getSheetCount());
        $this->assertEquals('Warga Desa', $tplWargaXlsx->getSheet(0)->getCell('B2')->getValue());
        $this->assertEquals('Warga Luar', $tplWargaXlsx->getSheet(0)->getCell('B3')->getValue());
        $this->assertEquals(
            \PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT,
            $tplWargaXlsx->getSheet(0)->getStyle('C2')->getNumberFormat()->getFormatCode()
        );

        // 3. Export Excel Barang & Warga menjaga format Text (@) pada Kode, NIK, No KK, No HP & patuh filter
        $expWargaResp = $this->get(route('master.export', ['type' => 'warga', 'q' => 'Slamet']));
        $expWargaResp->assertOk();
        $expWargaXlsx = \PhpOffice\PhpSpreadsheet\IOFactory::load($expWargaResp->baseResponse->getFile()->getPathname());
        $expSheet = $expWargaXlsx->getActiveSheet();
        $this->assertEquals($existingNik, $expSheet->getCell('C2')->getValue());
        $this->assertEquals(
            \PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT,
            $expSheet->getStyle('C2')->getNumberFormat()->getFormatCode()
        );

        // 4. Import Barang (2-stage: Preview tanpa ubah DB -> Commit upsert dengan abaikan error + generate log.txt)
        $barangSpread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $bs = $barangSpread->getActiveSheet();
        $bs->fromArray([
            ['kode_barcode', 'nama_barang *', 'kategori *', 'sumber_barang', 'satuan *', 'harga_beli', 'harga_jual *', 'stok_awal', 'stok_minimum', 'tanggal_kedaluwarsa', 'keterangan'],
            ['', 'Gula Pasir Auto Kode 1Kg', 'Sembako & Pangan', 'UMKM', 'Pack', '15000', 'Rp 18.000', '25', '4', '2027-08-15', 'Auto SKU + Batch'],
            ['SKU-EXIST-01', 'Minyak Goreng Baru 1L', 'Sembako & Pangan', 'AGRINAS', 'Pcs', '14500', '17500', '30', '6', '', 'Diupdate via upsert'],
            ['BAD-01', '', 'Kategori Ngawur', 'AGRINAS', 'Pcs', '1000', '-50', '5', '2', '31-99-2026', 'Harus Error'],
        ]);
        $barangUploadPath = tempnam(sys_get_temp_dir(), 'imp_brg') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($barangSpread))->save($barangUploadPath);
        $uploadedBarang = new \Illuminate\Http\UploadedFile($barangUploadPath, 'import_barang_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $previewBarang = $this->post(route('master.import.preview', ['type' => 'barang']), [
            'file' => $uploadedBarang,
            'mode' => 'upsert',
        ], ['Accept' => 'application/json']);

        $previewBarang->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.new', 1)
            ->assertJsonPath('summary.update', 1)
            ->assertJsonPath('summary.error', 1);

        // Pastikan sebelum commit data DB belum berubah
        $this->assertDatabaseMissing('products', ['nama' => 'Gula Pasir Auto Kode 1Kg']);

        // Commit tanpa ignore_errors ditolak
        $this->postJson(route('master.import.commit', ['type' => 'barang']), [
            'token' => $previewBarang->json('token'),
            'ignore_errors' => false,
        ])->assertStatus(422);

        // Commit dengan ignore_errors = true berhasil + membuat ProductBatch & PriceHistory + log.txt
        $commitBarang = $this->postJson(route('master.import.commit', ['type' => 'barang']), [
            'token' => $previewBarang->json('token'),
            'ignore_errors' => true,
        ]);
        $commitBarang->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.inserted', 1)
            ->assertJsonPath('result.updated', 1)
            ->assertJsonPath('result.skipped', 1);

        $createdGula = \App\Models\Product::where('nama', 'Gula Pasir Auto Kode 1Kg')->first();
        $this->assertNotNull($createdGula);
        $this->assertStringStartsWith('BRG-', $createdGula->sku);
        $this->assertDatabaseHas('product_batches', ['product_id' => $createdGula->id]);
        $this->assertDatabaseHas('products', ['id' => $existingProduct->id, 'nama' => 'Minyak Goreng Baru 1L', 'harga_jual' => 17500]);
        $this->assertDatabaseHas('product_price_histories', ['product_id' => $existingProduct->id, 'harga_jual_baru' => 17500]);

        $barangLogName = $commitBarang->json('result.log_filename');
        $logResp = $this->get(route('master.import.log', ['filename' => $barangLogName]));
        $logResp->assertOk();
        $logContent = file_get_contents($logResp->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('Gula Pasir Auto Kode 1Kg', $logContent);
        $this->assertStringContainsString('GAGAL / DILEWATI', $logContent);
        @unlink(\App\Services\MasterExcelService::logDirectory() . '/' . $barangLogName);
        @unlink($barangUploadPath);

        // 5. Import Warga (Insert Only menolak duplikat NIK; Upsert memperbarui via nik_hash + normalisasi No HP & Warga Luar)
        $wargaSpread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $wargaSpread->getActiveSheet();
        $ws->fromArray([
            ['nama_lengkap *', 'jenis_warga *', 'nik *', 'no_kk', 'no_hp', 'rt', 'rw', 'alamat', 'kategori_penerima', 'status_aktif'],
            ['Kartini Baru', 'Warga Desa', '3328109988776655', '3328101122334466', '+6281399887766', '03', '02', 'Dusun Tengah', 'Anggota Koperasi', 'Aktif'],
            ['Slamet Diupdate', 'Warga Desa', $existingNik, '', '085211223344', '01', '02', 'Dusun Krajan', 'Petani e-RDKK', 'Aktif'],
            ['Warga Luar Tanpa Alamat', 'Warga Luar', '3328104455667788', '', '081111222333', '', '', '', 'Umum', 'Aktif'],
            ['NIK Salah Digit', 'Warga Desa', '3328101234', '', '', '', '', '', '', 'Aktif'],
        ]);
        // Set kolom NIK & No KK sebagai string agar tidak hilang presisi
        $ws->setCellValueExplicit('C2', '3328109988776655', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $ws->setCellValueExplicit('D2', '3328101122334466', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $ws->setCellValueExplicit('C3', $existingNik, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $ws->setCellValueExplicit('C4', '3328104455667788', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);

        $wargaUploadPath = tempnam(sys_get_temp_dir(), 'imp_wrg') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($wargaSpread))->save($wargaUploadPath);
        $uploadedWarga = new \Illuminate\Http\UploadedFile($wargaUploadPath, 'import_warga_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        // Mode upsert -> Kartini = new, Slamet = update, 2 baris error (Warga Luar tanpa alamat, NIK 10 digit)
        $previewWarga = $this->post(route('master.import.preview', ['type' => 'warga']), [
            'file' => $uploadedWarga,
            'mode' => 'upsert',
        ], ['Accept' => 'application/json']);

        $previewWarga->assertOk()
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.new', 1)
            ->assertJsonPath('summary.update', 1)
            ->assertJsonPath('summary.error', 2);

        $commitWarga = $this->postJson(route('master.import.commit', ['type' => 'warga']), [
            'token' => $previewWarga->json('token'),
            'ignore_errors' => true,
        ]);
        $commitWarga->assertOk()
            ->assertJsonPath('result.inserted', 1)
            ->assertJsonPath('result.updated', 1)
            ->assertJsonPath('result.skipped', 2);

        $this->assertDatabaseHas('customers', [
            'nik_hash' => $crypto->hash('3328109988776655'),
            'no_whatsapp' => '081399887766',
            'is_anggota_koperasi' => true,
        ]);
        $this->assertDatabaseHas('customers', [
            'id' => $existingCustomer->id,
            'nama_lengkap' => 'Slamet Diupdate',
            'is_petani_erdkk' => true,
        ]);

        // Path traversal guard pada download log
        $this->get('/master/import/log/../../.env')->assertNotFound();

        $wargaLogName = $commitWarga->json('result.log_filename');
        @unlink(\App\Services\MasterExcelService::logDirectory() . '/' . $wargaLogName);
        @unlink($wargaUploadPath);
    }

    public function test_stb_conversion_banner_calculator_last_ratio_and_confirm_dialog(): void
    {
        $this->withoutVite();

        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_stb_conv']);
        $unitPcs = \App\Models\Unit::firstOrCreate(['kode' => 'PCS'], ['nama' => 'Pcs', 'is_active' => true]);
        $supplier = \App\Models\Supplier::firstOrCreate(
            ['kode' => 'SUP-CONV-01'],
            ['nama' => 'PT. Sumber Pangan Nusantara', 'kategori' => 'Umum', 'is_active' => true]
        );
        $product = \App\Models\Product::create([
            'sku' => 'KOPI-GDJ-01',
            'qr_payload' => 'KDKMP|KOPI-GDJ-01',
            'nama' => 'Kopi Gadjah Sachet',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Minuman & Konsumsi',
            'unit_id' => $unitPcs->id,
            'harga_beli' => 1200,
            'harga_jual' => 1500,
            'stok_jual' => 15,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($manager);

        // 1. Halaman /stb memuat link ke halaman penuh /stb/create, dan /stb/create memuat papan peringatan acuan satuan POS, kalkulator 2 & 3 tingkat, serta dialog konfirmasi
        $this->get(route('stb.index'))
            ->assertOk()
            ->assertSee(route('stb.create'), false);

        $this->get(route('stb.create'))
            ->assertOk()
            ->assertSee('Panduan Wajib Penerimaan Barang & Acuan Satuan POS', false)
            ->assertSee('Acuan Satuan Terkecil POS')
            ->assertSee('Konversi Satuan')
            ->assertSee('2 Tingkat (Dus → POS)', false)
            ->assertSee('3 Tingkat (Dus → Menengah → POS)', false)
            ->assertSee('Gunakan rasio terakhir:')
            ->assertSee('Konfirmasi Akhir Penerimaan Barang (STB)')
            ->assertSee('Ya, Sudah Sesuai & Simpan', false)
            ->assertSee('Periksa Ulang');

        // 2. Simpan STB dengan rincian konversi 3 tingkat -> catatan konversi tersimpan di stb.catatan & rasio tersimpan per product_id
        $this->post(route('stb.store'), [
            'no_stb' => 'STB-CONV-2026-001',
            'no_do' => 'DO-CONV-01',
            'tanggal_terima' => '2026-12-08T10:00',
            'supplier_id' => $supplier->id,
            'catatan' => 'Pengiriman pagi dicek bersama sopir',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty_diterima' => 240,
                    'harga_beli_satuan' => 1200,
                    'kondisi_item' => 'Segel Utuh',
                    'catatan_konversi' => 'Konversi: 2 Karton × 12 Renceng × 10 Pcs = 240 Pcs',
                    'conv_preset' => [
                        'level' => 3,
                        'unit_besar' => 'Karton',
                        'qty_besar' => 2,
                        'isi_menengah' => 12,
                        'unit_menengah' => 'Renceng',
                        'isi_kecil' => 10,
                    ],
                ],
            ],
        ])->assertRedirect(route('stb.index'))->assertSessionHas('success');

        $stb = \App\Models\Stb::where('no_stb', 'STB-CONV-2026-001')->first();
        $this->assertNotNull($stb);
        $this->assertStringContainsString('Kopi Gadjah Sachet', (string) $stb->catatan);
        $this->assertStringContainsString('Konversi: 2 Karton × 12 Renceng × 10 Pcs = 240 Pcs', (string) $stb->catatan);
        $this->assertDatabaseHas('stb_items', [
            'stb_id' => $stb->id,
            'product_id' => $product->id,
            'qty_diterima' => 240,
        ]);

        // 2b. Format Cetak SURAT TERIMA BARANG menampilkan Jumlah/Satuan bertingkat level atas (2 Karton), Spesifikasi, Kondisi, Keterangan, & Dibuat/Diterima Oleh
        $this->get(route('stb.pdf', $stb))
            ->assertOk()
            ->assertSee('SURAT TERIMA BARANG')
            ->assertSee('No DO')
            ->assertSee('No PO')
            ->assertSee('Pengirim Barang')
            ->assertSee('Alamat Pengirim')
            ->assertSee('Penerima Barang')
            ->assertSee('Spesifikasi')
            ->assertSee('Kondisi')
            ->assertSee('Keterangan')
            ->assertSee('Karton')
            ->assertSee('Segel Utuh')
            ->assertSee('(Stok POS: 240 Pcs)')
            ->assertSee('Dibuat Oleh,')
            ->assertSee('Diterima Oleh,');

        // 3. Kunjungan berikutnya ke /stb/create menerima riwayat konversi terakhir untuk product tersebut di view / Alpine
        $nextPage = $this->get(route('stb.create'));
        $nextPage->assertOk()
            ->assertViewHas('lastConversions', function (array $conversions) use ($product) {
                $c = $conversions[(string) $product->id] ?? null;
                return is_array($c)
                    && ($c['level'] ?? null) === 3
                    && ($c['unit_besar'] ?? null) === 'Karton'
                    && (float) ($c['isi_menengah'] ?? 0) === 12.0
                    && ($c['unit_menengah'] ?? null) === 'Renceng'
                    && (float) ($c['isi_kecil'] ?? 0) === 10.0;
            })
            ->assertSee('Renceng');
    }

    public function test_penjualan_open_and_close_shift_sweetalert2_confirmation_and_modal_awal(): void
    {
        $this->withoutVite();

        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_shift_swal']);
        $pmTunai = \App\Models\PaymentMethod::firstOrCreate(
            ['nama' => 'Tunai Cash Test'],
            ['tipe' => 'tunai', 'is_active' => true]
        );
        $unitPcs = \App\Models\Unit::firstOrCreate(['kode' => 'PCS'], ['nama' => 'Pcs', 'is_active' => true]);
        $prod = \App\Models\Product::create([
            'sku' => 'SHIFT-SWAL-01',
            'qr_payload' => 'KDKMP|SHIFT-SWAL-01',
            'nama' => 'Beras Uji Shift',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako & Pangan',
            'unit_id' => $unitPcs->id,
            'harga_beli' => 10000,
            'harga_jual' => 12000,
            'stok_jual' => 20,
            'stok_kritis' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($manager);

        // 1. Halaman /penjualan bebas dari wajib Buka/Tutup Shift & Dashboard bebas badge shift
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Kasir Belum Open Shift')
            ->assertDontSee('Shift Aktif:');

        $this->get(route('penjualan.index'))
            ->assertOk()
            ->assertDontSee('Wajib Open Shift Terlebih Dahulu')
            ->assertDontSee('Rekonsiliasi Tutup Shift')
            ->assertSee('+ Catat Transaksi Penjualan');

        // 2. Uji transaksi backdate dengan harga custom (snapshot) + anti-blokir stok minus (0 -> -3)
        $prod->update(['stok_jual' => 0]);
        $backdateStr = now()->subDays(2)->format('Y-m-d 11:30:00');
        $backdateOnly = now()->subDays(2)->toDateString();

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-MINUS-001',
            'tanggal_transaksi' => $backdateStr,
            'payment_method_id' => $pmTunai->id,
            'uang_diterima' => 20000,
            'items' => [['product_id' => $prod->id, 'qty' => 3, 'harga_satuan' => 6500]],
        ])->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHas('warning'); // Info stok kosong/minus

        $prod->refresh();
        $this->assertSame(-3.0, (float) $prod->stok_jual);
        $this->assertSame(12000.0, (float) $prod->harga_jual); // Harga Master Produk tidak tertimpa

        $savedBackdate = \App\Models\Sale::where('no_nota', 'INV-MINUS-001')->firstOrFail();
        $this->assertSame(19500.0, (float) $savedBackdate->total_grand);

        // 3. Rekap Setoran Agrinas per hari menampilkan kewajiban tanggal backdate, lalu lunasi per tanggal
        $this->get(route('penjualan.index', ['tab' => 'setoran-agrinas']))
            ->assertOk()
            ->assertSee('Pengingat Kewajiban Setoran Harian Agrinas (Per Tanggal Penjualan)')
            ->assertSee(rupiah(19500));

        $this->post(route('penjualan.agrinas.store'), [
            'tanggal_shift' => $backdateOnly,
            'tanggal_transfer' => now()->format('Y-m-d H:i:s'),
            'nominal' => 19500,
            'bank_tujuan' => 'BRI Agrinas',
        ])->assertRedirect()->assertSessionHas('success');

        $this->get(route('penjualan.index', ['tab' => 'setoran-agrinas']))
            ->assertOk()
            ->assertSee('Semua kewajiban setoran harian dari penjualan Agrinas yang tercatat sudah disetorkan.');

        // 4. Koreksi Stok & Catatan di Master Produk merapikan stok minus menjadi stok fisik real & tercatat di StockMovement
        $this->post(route('master.produk.koreksi-stok', $prod), [
            'stok_jual' => 10,
            'stok_gudang' => 5,
            'catatan_koreksi' => 'Penyesuaian stok real sesuai POS Agrinas dan input STB susulan',
        ])->assertRedirect(route('master.index', ['tab' => 'produk']))
            ->assertSessionHas('success');

        $prod->refresh();
        $this->assertSame(10.0, (float) $prod->stok_jual);
        $this->assertSame(5.0, (float) $prod->stok_gudang);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $prod->id,
            'movement_type' => 'koreksi_master',
            'description' => 'Penyesuaian stok real sesuai POS Agrinas dan input STB susulan',
        ]);
    }

    public function test_penjualan_external_app_proof_upload_compression_telegram_proxy_filter_and_storage_stats(): void
    {
        $this->withoutVite();

        $cfg = app(\App\Services\DynamicConfigService::class);
        $cfg->set('telegram_bot_token', '999999:TEST_BOT_TOKEN', 'text', 'telegram');
        $cfg->set('telegram_chat_id', '-100999888777', 'text', 'telegram');

        $photoSeq = 0;
        \Illuminate\Support\Facades\Http::fake([
            'https://api.telegram.org/bot*/sendPhoto' => function () use (&$photoSeq) {
                $photoSeq++;
                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => [
                        'message_id' => 500 + $photoSeq,
                        'photo' => [
                            ['file_id' => 'tg-proof-img-' . $photoSeq, 'file_size' => 142000],
                        ],
                    ],
                ]);
            },
            'https://api.telegram.org/bot*/sendDocument' => function () use (&$photoSeq) {
                $photoSeq++;
                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => [
                        'message_id' => 600 + $photoSeq,
                        'document' => [
                            'file_id' => 'tg-proof-pdf-' . $photoSeq,
                            'file_size' => 84500,
                        ],
                    ],
                ]);
            },
            'https://api.telegram.org/bot*/getFile*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => ['file_path' => 'documents/proof.pdf'],
            ]),
            'https://api.telegram.org/file/bot*/documents/proof.pdf' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 MOCK_PROOF_PDF', 200),
            'https://api.telegram.org/bot*/deleteMessage' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => true]),
        ]);

        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_proof_test']);
        $unitSak = \App\Models\Unit::firstOrCreate(['kode' => 'SAK'], ['nama' => 'Sak', 'is_active' => true]);
        $pm = \App\Models\PaymentMethod::firstOrCreate(['nama' => 'Tunai Proof Test'], ['tipe' => 'tunai', 'is_active' => true]);

        $pupuk = \App\Models\Product::create([
            'sku' => 'UREA-PROOF-01',
            'qr_payload' => 'KDKMP|UREA-PROOF-01',
            'nama' => 'Pupuk Urea Subsidi 50Kg',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Pupuk Subsidi',
            'is_subsidi' => true,
            'is_pupuk_subsidi' => true,
            'unit_id' => $unitSak->id,
            'harga_beli' => 105000,
            'harga_jual' => 112500,
            'stok_jual' => 50,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        $petaniWithProof = \App\Models\Customer::create([
            'nama_lengkap' => 'Pak Tani Berbukti',
            'asal_wilayah' => 'Warga Desa',
            'is_petani_erdkk' => true,
            'nama_poktan' => 'Tani Makmur',
            'is_active' => true,
        ]);

        $petaniMissingProof = \App\Models\Customer::create([
            'nama_lengkap' => 'Pak Tani Belum Upload',
            'asal_wilayah' => 'Warga Desa',
            'is_petani_erdkk' => true,
            'nama_poktan' => 'Subur Jaya',
            'is_active' => true,
        ]);

        $this->actingAs($manager);
        $this->post(route('penjualan.shift.open'), ['tanggal' => now()->toDateString()])->assertRedirect();

        // Buat gambar GD ukuran > 1600px untuk menguji resize proporsional & kompresi <= 2MB
        $img = imagecreatetruecolor(2000, 1000);
        ob_start();
        imagejpeg($img, null, 95);
        $imgBin = (string) ob_get_clean();
        imagedestroy($img);
        $imgPath = tempnam(sys_get_temp_dir(), 'proof_img') . '.jpg';
        file_put_contents($imgPath, $imgBin);

        $pdfPath = tempnam(sys_get_temp_dir(), 'proof_pdf') . '.pdf';
        file_put_contents($pdfPath, '%PDF-1.4 Test Proof Document Content');

        $uploadedImg = new \Illuminate\Http\UploadedFile($imgPath, 'struk_ipubers.jpg', 'image/jpeg', null, true);
        $uploadedPdf = new \Illuminate\Http\UploadedFile($pdfPath, 'berita_acara.pdf', 'application/pdf', null, true);

        // 1. Transaksi POS pertama langsung melampirkan 1 foto + 1 PDF (iPubers)
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-PRF-001',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $petaniWithProof->id,
            'payment_method_id' => $pm->id,
            'uang_diterima' => 112500,
            'external_app_source' => 'iPubers',
            'external_ref_number' => 'IPB-2026-888',
            'proof_files' => [$uploadedImg, $uploadedPdf],
            'items' => [['product_id' => $pupuk->id, 'qty' => 1]],
        ])->assertRedirect()->assertSessionHas('success');

        // Transaksi ke-2 tanpa bukti untuk menguji filter "Belum Ada Bukti"
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-PRF-002',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $petaniMissingProof->id,
            'payment_method_id' => $pm->id,
            'uang_diterima' => 112500,
            'items' => [['product_id' => $pupuk->id, 'qty' => 1]],
        ])->assertRedirect();

        $sale1 = \App\Models\Sale::where('no_nota', 'INV-PRF-001')->firstOrFail();
        $this->assertEquals('iPubers', $sale1->external_app_source);
        $this->assertEquals('IPB-2026-888', $sale1->external_ref_number);
        $this->assertCount(2, $sale1->proof_files);
        $this->assertEquals(142000 + 84500, (int) $sale1->total_proof_size);

        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            return str_contains($req->url(), '/sendPhoto')
                && str_contains((string) $req->body(), 'BUKTI TRANSAKSI')
                && str_contains((string) $req->body(), 'INV-PRF-001')
                && str_contains((string) $req->body(), 'Pak Tani Berbukti')
                && str_contains((string) $req->body(), 'iPubers');
        });

        // 2. Upload susulan 3 file berhasil (total jadi 5/5), tetapi file ke-6 ditolak
        $extras = [];
        for ($n = 1; $n <= 3; $n++) {
            $p = tempnam(sys_get_temp_dir(), 'ext') . '.pdf';
            file_put_contents($p, "%PDF-1.4 Extra {$n}");
            $extras[] = new \Illuminate\Http\UploadedFile($p, "extra_{$n}.pdf", 'application/pdf', null, true);
        }

        $this->postJson(route('penjualan.proof.upload', $sale1), [
            'external_app_source' => 'Subsidi Tepat Pertamina',
            'external_ref_number' => 'PERTA-999',
            'proof_files' => $extras,
        ])->assertOk()->assertJsonPath('sale.proof_count', 5);

        $p6 = tempnam(sys_get_temp_dir(), 'ext6') . '.pdf';
        file_put_contents($p6, '%PDF-1.4 Sixth');
        $file6 = new \Illuminate\Http\UploadedFile($p6, 'ke_enam.pdf', 'application/pdf', null, true);

        $this->postJson(route('penjualan.proof.upload', $sale1), [
            'external_app_source' => 'Subsidi Tepat Pertamina',
            'proof_files' => [$file6],
        ])->assertStatus(422);

        // 3. Validasi PDF > 5 MB ditolak
        $sale2 = \App\Models\Sale::where('no_nota', 'INV-PRF-002')->firstOrFail();
        $bigPdfPath = tempnam(sys_get_temp_dir(), 'bigpdf') . '.pdf';
        file_put_contents($bigPdfPath, str_repeat('A', (5 * 1024 * 1024) + 2048));
        $bigPdf = new \Illuminate\Http\UploadedFile($bigPdfPath, 'oversized.pdf', 'application/pdf', null, true);
        $this->postJson(route('penjualan.proof.upload', $sale2), [
            'external_app_source' => 'iPubers',
            'proof_files' => [$bigPdf],
        ])->assertStatus(422);

        // 4. Filter cepat di tab riwayat-konsumen (Sudah Ada Bukti vs Belum Ada Bukti) + filter tanggal & paginasi modal
        $this->get(route('penjualan.index', ['tab' => 'riwayat-konsumen', 'proof_status' => 'has_proof']))
            ->assertOk()
            ->assertSee('Pak Tani Berbukti')
            ->assertDontSee('Pak Tani Belum Upload')
            ->assertSee('5/5 File')
            ->assertSee('modalDateFrom', false)
            ->assertSee('modalDateTo', false)
            ->assertSee('modalPerPage', false)
            ->assertSee('tanggal_iso', false);

        $this->get(route('penjualan.index', ['tab' => 'riwayat-konsumen', 'proof_status' => 'missing_proof']))
            ->assertOk()
            ->assertSee('Pak Tani Belum Upload')
            ->assertDontSee('Pak Tani Berbukti')
            ->assertSee('Belum Ada Bukti');

        // 5. Proxy viewer & download stream dari Telegram Cloud
        $pdfProofId = $sale1->fresh()->proof_files[1]['id'];
        $streamResp = $this->get(route('penjualan.proof.stream', ['sale' => $sale1, 'proofId' => $pdfProofId]));
        $streamResp->assertOk();
        $this->assertEquals('%PDF-1.4 MOCK_PROOF_PDF', $streamResp->getContent());

        // 6. Sinkronisasi StorageDiagnosticService menghitung proof_files penjualan
        $tgStats = app(\App\Services\StorageDiagnosticService::class)->getTelegramArchiveStats();
        $this->assertGreaterThanOrEqual(5, $tgStats['operational_count']);
        $this->assertGreaterThanOrEqual(142000 + (84500 * 4), $tgStats['operational_bytes']);

        // 7. Hapus 1 file bukti memanggil deleteMessage Telegram & mengurangi total_proof_size
        $this->deleteJson(route('penjualan.proof.delete', ['sale' => $sale1, 'proofId' => $pdfProofId]))
            ->assertOk()
            ->assertJsonPath('sale.proof_count', 4);

        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => str_contains($req->url(), '/deleteMessage'));

        foreach ([$imgPath, $pdfPath, $p6, $bigPdfPath] as $tmp) {
            @unlink($tmp);
        }
        foreach ($extras as $ex) {
            @unlink($ex->getRealPath());
        }
    }

    public function test_master_konsumen_scan_ktp_kk_match_preview_and_save_one_by_one(): void
    {
        $this->withoutVite();

        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'mgr_scan_ktp_kk']);
        $crypto = app(\App\Services\SecurityCryptoService::class);
        app(\App\Services\DynamicConfigService::class)->set('gerai_kelurahan_nama', 'Lawatan', 'text', 'identitas');

        $existingNik = '3328101204800002';
        $existingCustomer = \App\Models\Customer::create([
            'nama_lengkap' => 'Ahmad Darmawan',
            'asal_wilayah' => 'Warga Desa',
            'no_whatsapp' => '081299990001',
            'nik_encrypted' => $crypto->encrypt($existingNik),
            'nik_hash' => $crypto->hash($existingNik),
            'nik_masked' => $crypto->mask($existingNik),
            'alamat_singkat' => 'Dusun Krajan, RT 01 / RW 02',
            'is_anggota_koperasi' => true,
            'nomor_anggota' => 'ANG-099',
            'is_active' => true,
        ]);

        $this->actingAs($manager);

        // 1. Halaman /master?tab=konsumen memuat tombol Scan KTP / KK & modal antrean 1 per 1
        $this->get(route('master.index', ['tab' => 'konsumen']))
            ->assertOk()
            ->assertSee('Scan KTP / KK')
            ->assertSee('open-ktp-kk-scan')
            ->assertSee('ktpKkScanModal')
            ->assertSee('CamScanner')
            ->assertSee('CPU dan RAM dalam jumlah banyak')
            ->assertSee('Verifikasi 1 per 1');

        // 2. Scan KTP warga baru (termasuk toleransi OCR noise huruf O->0 di NIK) & deteksi Kel/Desa Lawatan -> Warga Desa
        $ktpText = <<<'TXT'
PROVINSI JAWA TENGAH
KABUPATEN TEGAL
NIK : 33281054O8850007
Nama : SITI MARFUATUN
Tempat/Tgl Lahir : TEGAL, 14-08-1985
Alamat : JL. MELATI NO. 10
RT/RW : 003/002
Kel/Desa : LAWATAN
Kecamatan : DUKUHTURI
TXT;

        $parseKtpResp = $this->postJson(route('master.konsumen.scan.parse'), [
            'raw_text' => $ktpText,
            'doc_type' => 'ktp',
        ]);
        $parseKtpResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.doc_type', 'ktp')
            ->assertJsonPath('data.candidates.0.nik', '3328105408850007')
            ->assertJsonPath('data.candidates.0.nama_lengkap', 'Siti Marfuatun')
            ->assertJsonPath('data.candidates.0.asal_wilayah', 'Warga Desa')
            ->assertJsonPath('data.candidates.0.db_match.status', 'new');

        // 3. Scan Kartu Keluarga (KK) berisi 2 anggota: 1 sudah terdaftar (exact_nik) & 1 anggota baru (new)
        $kkText = <<<'TXT'
KARTU KELUARGA
No. 3328101001100088
Alamat : DUSUN TIMUR
RT/RW : 001/002
Desa/Kelurahan : LAWATAN
Kecamatan : DUKUHTURI
1 AHMAD DARMAWAN 3328101204800002 LAKI-LAKI
2 RATNA DEWI 3328105506850009 PEREMPUAN
TXT;

        $parseKkResp = $this->postJson(route('master.konsumen.scan.parse'), [
            'raw_text' => $kkText,
            'doc_type' => 'kk',
        ]);
        $parseKkResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.doc_type', 'kk')
            ->assertJsonPath('data.no_kk', '3328101001100088')
            ->assertJsonCount(2, 'data.candidates')
            ->assertJsonPath('data.candidates.0.nik', $existingNik)
            ->assertJsonPath('data.candidates.0.kk', '3328101001100088')
            ->assertJsonPath('data.candidates.0.db_match.status', 'exact_nik')
            ->assertJsonPath('data.candidates.0.db_match.matched.id', $existingCustomer->id)
            ->assertJsonPath('data.candidates.1.nama_lengkap', 'Ratna Dewi')
            ->assertJsonPath('data.candidates.1.nik', '3328105506850009')
            ->assertJsonPath('data.candidates.1.db_match.status', 'new');

        // 4. Cek ulang pencocokan DB (matchSingle) ketika nama mirip dimasukkan tanpa NIK
        $this->postJson(route('master.konsumen.scan.match'), [
            'nik' => '',
            'nama_lengkap' => 'Ahmad Darma',
        ])->assertOk()
            ->assertJsonPath('db_match.status', 'name_similar')
            ->assertJsonPath('db_match.matched.id', $existingCustomer->id);

        // 5. Simpan 1 per 1:
        // Orang ke-1: mode 'create' dengan NIK duplikat ditolak (422)
        $this->postJson(route('master.konsumen.scan.save'), [
            'save_mode' => 'create',
            'nama_lengkap' => 'Ahmad Darmawan',
            'asal_wilayah' => 'Warga Desa',
            'nik' => $existingNik,
            'kk' => '3328101001100088',
        ])->assertStatus(422);

        // Orang ke-1: mode 'update' memperbarui No KK & menambahkan status Petani e-RDKK pada record yang sudah ada
        $this->postJson(route('master.konsumen.scan.save'), [
            'save_mode' => 'update',
            'target_customer_id' => $existingCustomer->id,
            'nama_lengkap' => 'Ahmad Darmawan',
            'asal_wilayah' => 'Warga Desa',
            'nik' => $existingNik,
            'kk' => '3328101001100088',
            'no_whatsapp' => '081299990001',
            'alamat_singkat' => 'DUSUN TIMUR, RT 01 / RW 02, Desa Lawatan, Kec. Dukuhturi',
            'is_anggota_koperasi' => true,
            'nomor_anggota' => 'ANG-099',
            'is_petani_erdkk' => true,
            'nama_poktan' => 'Poktan Sejahtera',
        ])->assertOk()->assertJsonPath('action', 'updated');

        $updated = $existingCustomer->fresh();
        $this->assertEquals('3328101001100088', $crypto->decrypt($updated->kk_encrypted));
        $this->assertTrue((bool) $updated->is_petani_erdkk);
        $this->assertEquals('Poktan Sejahtera', $updated->nama_poktan);

        // Orang ke-2: simpan sebagai konsumen baru terenkripsi AES-256
        $this->postJson(route('master.konsumen.scan.save'), [
            'save_mode' => 'create',
            'nama_lengkap' => 'Ratna Dewi',
            'asal_wilayah' => 'Warga Desa',
            'nik' => '3328105506850009',
            'kk' => '3328101001100088',
            'alamat_singkat' => 'DUSUN TIMUR, RT 01 / RW 02, Desa Lawatan, Kec. Dukuhturi',
            'is_anggota_koperasi' => true,
        ])->assertOk()->assertJsonPath('action', 'created');

        $this->assertDatabaseHas('customers', [
            'nik_hash' => $crypto->hash('3328105506850009'),
            'nama_lengkap' => 'Ratna Dewi',
            'is_anggota_koperasi' => true,
        ]);
    }

    public function test_stb_excel_export_template_2stage_import_grouped_and_flow(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_stb_xlsx']);
        $this->actingAs($manager);

        // 1. Halaman /stb menampilkan menu Export, Template, Import & tautan ke halaman penuh /stb/create (papan alur QC Droping)
        $this->get(route('stb.index'))
            ->assertOk()
            ->assertSee('Export .xlsx')
            ->assertSee('Template')
            ->assertSee('Import Excel')
            ->assertSee(route('stb.create'), false);

        $this->get(route('stb.create'))
            ->assertOk()
            ->assertSee('Panduan Wajib Penerimaan Barang & Acuan Satuan POS', false)
            ->assertSee('QC Droping &amp; Gudang', false);

        // 2. Unduh Template .xlsx -> 2 sheet ('Template Import STB' & 'Panduan Pengisian STB')
        $tplRes = $this->get(route('stb.template'))->assertOk();
        $tplFile = tempnam(sys_get_temp_dir(), 'tpl_stb_') . '.xlsx';
        file_put_contents($tplFile, $tplRes->baseResponse->getFile()->getContent());
        $tplBook = \PhpOffice\PhpSpreadsheet\IOFactory::load($tplFile);
        $this->assertSame(2, $tplBook->getSheetCount());
        $this->assertSame('Template Import STB', $tplBook->getSheet(0)->getTitle());
        $this->assertSame('Panduan Pengisian STB', $tplBook->getSheet(1)->getTitle());
        @unlink($tplFile);

        // 3. Siapkan Supplier & 2 Produk dengan stok awal tercatat
        $supplier = Supplier::where('is_active', true)->firstOrFail();
        $prod1 = Product::where('sku', 'AGR-SPHP-5KG')->firstOrFail();
        $unitPcs = Unit::firstOrFail();
        $prod2 = Product::create([
            'sku' => 'TST-KOPI-01',
            'barcode' => '8991002003004',
            'nama' => 'Kopi Test Sachet',
            'kategori' => 'Minuman',
            'sumber_barang' => 'Mandiri',
            'unit_id' => $unitPcs->id,
            'harga_beli' => 1100,
            'harga_jual' => 1500,
            'stok_gudang' => 10,
            'stok_jual' => 5,
            'min_stok' => 5,
            'is_active' => true,
        ]);
        $awalGudang1 = (float) $prod1->stok_gudang;
        $awalPos1 = (float) $prod1->stok_jual;

        // Bangun file Excel STB uji (4 baris data: 2 grouped under STB-XLS-100, 1 auto-no, 1 error SKU)
        $uploadBook = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $uploadBook->getActiveSheet();
        $headers = [
            'no_stb', 'no_do', 'no_po', 'tanggal_terima *', 'penyalur *', 'sku_barcode *',
            'jumlah_atas', 'satuan_atas', 'isi_menengah', 'satuan_menengah', 'isi_satuan_pos',
            'qty_pos *', 'harga_beli_satuan', 'kondisi', 'kode_batch', 'expired_date', 'keterangan',
        ];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1) . '1', $h);
        }
        $rows = [
            // Row 2: 3-tier conversion 2 Karton x 12 Renceng x 10 = 240, qty_pos blank -> auto computed!
            ['STB-XLS-100', 'DO-XLS-01', 'PO-XLS-01', '2026-12-08 09:15', $supplier->nama, $prod2->sku, 2, 'Karton', 12, 'Renceng', 10, '', 1150, 'Segel Utuh', 'BCH-XLS-1', '2027-09-30', 'Kopi konversi 3 tingkat'],
            // Row 3: same no_stb STB-XLS-100 -> grouped into same STB! Direct qty_pos = 15
            ['STB-XLS-100', 'DO-XLS-01', 'PO-XLS-01', '2026-12-08 09:15', $supplier->nama, $prod1->sku, '', '', '', '', '', 15, 58000, 'Baik', 'BCH-XLS-2', '2027-10-15', 'Beras langsung POS'],
            // Row 4: blank no_stb -> auto-generated unique no_stb
            ['', 'DO-XLS-02', '', '2026-12-08 10:00', $supplier->nama, $prod1->sku, 1, 'Bal', '', '', 5, 5, 57500, 'Baik', '', '', 'Konversi 2 tingkat'],
            // Row 5: invalid SKU -> error row
            ['STB-XLS-ERR', 'DO-ERR', '', '2026-12-08 11:00', $supplier->nama, 'SKU-TIDAK-ADA', '', '', '', '', '', 10, 1000, 'Baik', '', '', 'Harus gagal'],
        ];
        foreach ($rows as $rIdx => $vals) {
            $excelRow = $rIdx + 2;
            foreach ($vals as $cIdx => $v) {
                $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx + 1) . $excelRow, $v);
            }
        }
        $uploadPath = tempnam(sys_get_temp_dir(), 'upload_stb_') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($uploadBook))->save($uploadPath);
        $uploadedFile = new \Illuminate\Http\UploadedFile(
            $uploadPath,
            'import_stb_test.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        // 4. Tahap 1 Preview
        $prevRes = $this->post(route('stb.import.preview'), [
            'file' => $uploadedFile,
            'mode' => 'skip_existing',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.valid', 3)
            ->assertJsonPath('summary.stb_count', 2)
            ->assertJsonPath('summary.error', 1)
            ->assertJsonPath('rows.0.status', 'valid')
            ->assertJsonPath('rows.0.display.kemasan_atas', '2 Karton')
            ->assertJsonPath('rows.0.payload.qty_pos', 240)
            ->assertJsonPath('rows.3.status', 'error');

        $token = $prevRes->json('token');
        @unlink($uploadPath);

        // 5a. Tahap 2 Commit tanpa ignore_errors wajib ditolak (422)
        $this->postJson(route('stb.import.commit'), [
            'token' => $token,
            'ignore_errors' => false,
        ])->assertStatus(422);

        // 5b. Tahap 2 Commit dengan ignore_errors = true berhasil dalam transaksi
        $commitRes = $this->postJson(route('stb.import.commit'), [
            'token' => $token,
            'ignore_errors' => true,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.created_stbs', 2)
            ->assertJsonPath('result.created_items', 3)
            ->assertJsonPath('result.skipped', 1);

        $logFilename = $commitRes->json('result.log_filename');
        $logRes = $this->get(route('stb.import.log', ['filename' => $logFilename]))->assertOk();
        $logContent = $logRes->baseResponse->getFile()->getContent();
        $this->assertStringContainsString('STB-XLS-100', $logContent);
        $this->assertStringContainsString('SKU-TIDAK-ADA', $logContent);
        @unlink(\App\Services\MasterExcelService::logDirectory() . '/' . $logFilename);

        // 6. Verifikasi flow: STB berstatus 'pending', qty_diterima = 240 di DB, stok gudang/POS belum berubah sebelum QC
        $stb = Stb::with('items')->where('no_stb', 'STB-XLS-100')->firstOrFail();
        $this->assertSame('pending', $stb->qc_status);
        $this->assertCount(2, $stb->items);
        $itemKopi = $stb->items->firstWhere('product_id', $prod2->id);
        $itemBeras = $stb->items->firstWhere('product_id', $prod1->id);
        $this->assertEquals(240.0, (float) $itemKopi->qty_diterima);
        $this->assertEquals(15.0, (float) $itemBeras->qty_diterima);
        $this->assertEquals(10.0, (float) $prod2->fresh()->stok_gudang);
        $this->assertEquals(5.0, (float) $prod2->fresh()->stok_jual);

        // Cetak PDF STB menampilkan kemasan tingkat atas (2 Karton) sementara DB menyimpan qty kecil (240)
        $this->get(route('stb.pdf', $stb))
            ->assertOk()
            ->assertSee('SURAT TERIMA BARANG')
            ->assertSee('Karton')
            ->assertSee('2');

        // 7. Export .xlsx memuat hasil import STB-XLS-100
        $expRes = $this->get(route('stb.export', ['q' => 'STB-XLS-100']))->assertOk();
        $expFile = tempnam(sys_get_temp_dir(), 'exp_stb_') . '.xlsx';
        file_put_contents($expFile, $expRes->baseResponse->getFile()->getContent());
        $expBook = \PhpOffice\PhpSpreadsheet\IOFactory::load($expFile);
        $expSheet = $expBook->getActiveSheet();
        $this->assertSame('STB-XLS-100', (string) $expSheet->getCell('A2')->getValue());
        $this->assertSame('240', (string) $expSheet->getCell('J2')->getValue());
        @unlink($expFile);

        // 8. Selesaikan QC Droping -> Stok Gudang bertambah sesuai qty kecil POS, lalu transfer ke Etalase POS
        $this->post(route('qc.submit', $stb), [
            'catatan' => 'QC Import Excel Lengkap',
            'items' => [
                $itemKopi->id => ['qty_baik' => 240, 'qty_rusak' => 0],
                $itemBeras->id => ['qty_baik' => 15, 'qty_rusak' => 0],
            ],
        ])->assertRedirect();

        $this->assertSame('completed', $stb->fresh()->qc_status);
        $this->assertEquals(250.0, (float) $prod2->fresh()->stok_gudang);
        $this->assertEquals(5.0, (float) $prod2->fresh()->stok_jual);
        $this->assertEquals($awalGudang1 + 15.0, (float) $prod1->fresh()->stok_gudang);
        $this->assertEquals($awalPos1, (float) $prod1->fresh()->stok_jual);

        // Transfer sebagian stok gudang Kopi ke Etalase POS
        $this->post(route('qc.transfer-display', $prod2), ['qty' => 40])->assertRedirect();
        $this->assertEquals(210.0, (float) $prod2->fresh()->stok_gudang);
        $this->assertEquals(45.0, (float) $prod2->fresh()->stok_jual);
    }

    public function test_riwayat_keluar_masuk_barang_filters_modal_pagination_and_export(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_riwayat']);
        $this->actingAs($manager);

        $supplier = Supplier::where('is_active', true)->firstOrFail();
        $unitPcs = Unit::firstOrFail();
        $payMethod = PaymentMethod::where('is_active', true)->firstOrFail();
        $crypto = app(SecurityCryptoService::class);
        $buyerNik = '3328012345670099';
        $buyer = Customer::create([
            'nama_lengkap' => 'Siti Petani Subsidi',
            'asal_wilayah' => 'Warga Desa',
            'no_whatsapp' => '081234567890',
            'nik_encrypted' => $crypto->encrypt($buyerNik),
            'nik_hash' => $crypto->hash($buyerNik),
            'nik_masked' => $crypto->mask($buyerNik),
            'alamat_singkat' => 'RT 02 / RW 01 Desa Lawatan',
            'is_anggota_koperasi' => true,
            'nomor_anggota' => 'ANG-777',
            'is_petani_erdkk' => true,
            'nama_poktan' => 'Poktan Makmur',
            'is_active' => true,
        ]);

        // Buat 2 produk: 1 Pupuk Subsidi (untuk tes filter subsidi + masuk + keluar + transfer), 1 Non-Subsidi
        $pupuk = Product::create([
            'sku' => 'PPK-RIWAYAT-01',
            'barcode' => '8990001112223',
            'nama' => 'Pupuk Urea Subsidi Uji',
            'kategori' => 'Pupuk',
            'sumber_barang' => 'AGRINAS',
            'is_subsidi' => true,
            'is_pupuk_subsidi' => true,
            'unit_id' => $unitPcs->id,
            'harga_beli' => 90000,
            'harga_jual' => 112500,
            'stok_gudang' => 0,
            'stok_jual' => 0,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);
        $nonSubsidi = Product::create([
            'sku' => 'NON-RIWAYAT-02',
            'nama' => 'Minyak Goreng Biasa Uji',
            'kategori' => 'Sembako',
            'sumber_barang' => 'UMKM',
            'is_subsidi' => false,
            'is_pupuk_subsidi' => false,
            'unit_id' => $unitPcs->id,
            'harga_beli' => 14000,
            'harga_jual' => 17000,
            'stok_gudang' => 10,
            'stok_jual' => 5,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        // 1. Masuk via STB -> lolos QC Droping -> Transfer ke Etalase POS
        $this->post(route('stb.store'), [
            'no_stb' => 'STB-RWY-001',
            'no_do' => 'DO-RWY-1',
            'no_po' => 'PO-RWY-1',
            'tanggal_terima' => now()->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'items' => [
                [
                    'product_id' => $pupuk->id,
                    'qty_diterima' => 50,
                    'harga_beli_satuan' => 90000,
                    'kode_batch' => 'BCH-RWY-01',
                    'catatan_konversi' => 'Konversi: 5 Bal × 10 Sak = 50 Sak',
                    'conv_preset' => [
                        'level' => 2,
                        'unit_besar' => 'Bal',
                        'qty_besar' => 5,
                        'isi_kecil' => 10,
                    ],
                ],
            ],
        ])->assertRedirect();

        $stb = Stb::with('items')->where('no_stb', 'STB-RWY-001')->firstOrFail();
        $stbItem = $stb->items->first();
        $this->post(route('qc.submit', $stb), [
            'catatan' => 'Lolos QC 50 Sak',
            'items' => [
                $stbItem->id => ['qty_baik' => 50, 'qty_rusak' => 0],
            ],
        ])->assertRedirect();

        $this->post(route('qc.transfer-display', $pupuk), ['qty' => 20])->assertRedirect();

        // 2. Keluar via 2 Penjualan POS (menguji riwayat keluar dengan pembeli + paginasi)
        $this->post(route('penjualan.shift.open'), [
            'tanggal' => now()->toDateString(),
            'modal_awal' => 100000,
        ])->assertRedirect()->assertSessionHas('success');
        for ($i = 1; $i <= 2; $i++) {
            $this->post(route('penjualan.store'), [
                'no_nota' => "INV-RWY-00{$i}",
                'tanggal_transaksi' => now()->addMinutes($i)->format('Y-m-d H:i:s'),
                'customer_id' => $buyer->id,
                'payment_method_id' => $payMethod->id,
                'uang_diterima' => 225000,
                'musim_tanam' => 'MT 1',
                'status_pengambilan_pupuk' => 'Diambil Langsung',
                'external_app_source' => 'iPubers',
                'external_ref_number' => "IPB-00{$i}",
                'items' => [
                    ['product_id' => $pupuk->id, 'qty' => 2, 'harga_satuan' => 112500],
                ],
            ])->assertRedirect()->assertSessionHas('success');
        }

        // 3. Halaman /riwayat-barang dengan filter subsidi & Select2 product_id
        $this->get(route('riwayat-barang.index', [
            'subsidi' => 'pupuk_subsidi',
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('Riwayat Keluar Masuk Barang')
            ->assertSee('Filter Barang (Select2)')
            ->assertSee('Pupuk Urea Subsidi Uji')
            ->assertViewHas('rows', function ($rows) {
                $skus = collect($rows->items())->map(fn ($r) => $r['product']->sku)->all();
                return in_array('PPK-RIWAYAT-01', $skus, true)
                    && ! in_array('NON-RIWAYAT-02', $skus, true);
            });

        // Filter Non-Subsidi tidak menampilkan pupuk subsidi di tabel
        $this->get(route('riwayat-barang.index', ['subsidi' => 'non_subsidi']))
            ->assertOk()
            ->assertSee('Minyak Goreng Biasa Uji')
            ->assertViewHas('rows', function ($rows) {
                $skus = collect($rows->items())->map(fn ($r) => $r['product']->sku)->all();
                return in_array('NON-RIWAYAT-02', $skus, true)
                    && ! in_array('PPK-RIWAYAT-01', $skus, true);
            });

        // 4. Endpoint JSON Riwayat Detail Modal dengan Paginasi & Arah (Masuk vs Keluar Pembeli)
        $this->getJson(route('riwayat-barang.history', [
            'product' => $pupuk,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->toDateString(),
            'modal_per_page' => 10,
        ]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('summary.count_in', 1)
            ->assertJsonPath('summary.count_out', 2)
            ->assertJsonPath('summary.count_internal', 1)
            ->assertJsonPath('summary.total_events', 4)
            ->assertJsonPath('pagination.total', 4);

        // Filter khusus Keluar -> menampilkan detail Pembeli (Siti Petani Subsidi, Poktan Makmur, iPubers, INV-RWY-002)
        $this->getJson(route('riwayat-barang.history', [
            'product' => $pupuk,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->toDateString(),
            'modal_direction' => 'out',
            'modal_q' => 'Siti Petani',
        ]))
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('items.0.via_label', 'Keluar via Penjualan POS')
            ->assertJsonPath('items.0.party_name', 'Siti Petani Subsidi')
            ->assertJsonPath('items.0.reference_no', 'INV-RWY-002');

        // Filter khusus Masuk -> menampilkan STB-RWY-001 + Penyalur + Kemasan Atas 5 Bal
        $this->getJson(route('riwayat-barang.history', [
            'product' => $pupuk,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->toDateString(),
            'modal_direction' => 'in',
        ]))
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('items.0.via_label', 'Masuk via STB & QC Droping')
            ->assertJsonPath('items.0.reference_no', 'STB-RWY-001')
            ->assertJsonPath('items.0.party_name', $supplier->nama);

        // 5. Export Excel Riwayat Barang
        $expRes = $this->get(route('riwayat-barang.export', ['product_id' => $pupuk->id]))->assertOk();
        $expFile = tempnam(sys_get_temp_dir(), 'exp_rwy_') . '.xlsx';
        file_put_contents($expFile, $expRes->baseResponse->getFile()->getContent());
        $expBook = \PhpOffice\PhpSpreadsheet\IOFactory::load($expFile);
        $this->assertSame(2, $expBook->getSheetCount());
        $this->assertSame('Ringkasan per Barang', $expBook->getSheet(0)->getTitle());
        $this->assertSame('Rincian Riwayat', $expBook->getSheet(1)->getTitle());
        $this->assertSame('Pupuk Urea Subsidi Uji', (string) $expBook->getSheet(0)->getCell('C2')->getValue());
        @unlink($expFile);
    }

    public function test_wa_templates_complete_variables_and_sales_report_wa_payload(): void
    {
        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_wa_tpl']);
        $this->actingAs($manager);

        // 1. Halaman /pengaturan?tab=wa menampilkan panduan lengkap, kategori penjualan, & semua variabel laporan WA
        $this->get(route('pengaturan.index', ['tab' => 'wa']))
            ->assertOk()
            ->assertSee('Panduan Template &amp; Variabel Laporan WhatsApp Lengkap', false)
            ->assertSee('Referensi Lengkap Variabel Template WhatsApp')
            ->assertSee('{TOTAL_TRANSAKSI}')
            ->assertSee('{TOTAL_NOMINAL}')
            ->assertSee('{DAFTAR_BARANG}')
            ->assertSee('{RINCIAN_PEMBAYARAN}')
            ->assertSee('Laporan Penjualan &amp; Tutup Shift Lengkap', false);

        // 2. Simpan template custom kategori 'penjualan'
        $this->post(route('pengaturan.wa.store'), [
            'kode' => 'rekap-penjualan-uji',
            'nama' => 'Rekap Penjualan Grup WA Uji',
            'kategori' => 'penjualan',
            'isi_template' => "*REKAP {NAMA_KDKMP}*\nTransaksi: {TOTAL_TRANSAKSI}\nNominal: {TOTAL_NOMINAL}\nBarang:\n{DAFTAR_BARANG}",
        ])->assertRedirect(route('pengaturan.index', ['tab' => 'wa']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('wa_templates', [
            'kode' => 'rekap-penjualan-uji',
            'kategori' => 'penjualan',
        ]);

        // 3. Simulasi transaksi penjualan & tutup shift -> /penjualan & tutup-shift memuat total_transaksi, total_nominal, dan daftar_barang lengkap
        $unitPcs = Unit::firstOrFail();
        $payMethod = PaymentMethod::where('is_active', true)->firstOrFail();
        $beras = Product::create([
            'sku' => 'WA-RPT-01',
            'nama' => 'Beras Premium WA Uji',
            'kategori' => 'Sembako',
            'sumber_barang' => 'UMKM',
            'unit_id' => $unitPcs->id,
            'harga_beli' => 60000,
            'harga_jual' => 75000,
            'stok_gudang' => 10,
            'stok_jual' => 30,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-WA-001',
            'tanggal_transaksi' => now()->format('Y-m-d H:i:s'),
            'payment_method_id' => $payMethod->id,
            'uang_diterima' => 150000,
            'items' => [['product_id' => $beras->id, 'qty' => 2, 'harga_satuan' => 75000]],
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-WA-002',
            'tanggal_transaksi' => now()->addMinute()->format('Y-m-d H:i:s'),
            'payment_method_id' => $payMethod->id,
            'uang_diterima' => 225000,
            'items' => [['product_id' => $beras->id, 'qty' => 3, 'harga_satuan' => 75000]],
        ])->assertRedirect()->assertSessionHas('success');

        $this->get(route('penjualan.index', ['tab' => 'penjualan']))
            ->assertOk()
            ->assertSee('Kirim Laporan WA')
            ->assertViewHas('periodSalesWaPayload', function ($payload) {
                return ($payload['total_transaksi'] ?? '') === '2'
                    && ($payload['total_nominal'] ?? '') === rupiah(375000)
                    && str_contains($payload['daftar_barang'] ?? '', 'Beras Premium WA Uji')
                    && str_contains($payload['daftar_barang'] ?? '', '375.000');
            });
    }

    public function test_operational_calendar_6_sources_crud_and_home_7day_widget(): void
    {
        $tz = 'Asia/Jakarta';
        $todayCarbon = now($tz);
        $todayStr = $todayCarbon->toDateString();
        $monthStr = $todayCarbon->format('Y-m');

        $manager = User::factory()->create(['role_jabatan' => 'Manajer', 'username' => 'manajer_kal']);
        $kasir = User::factory()->create(['role_jabatan' => 'Kasir', 'username' => 'kasir_kal']);

        // 1. Kasir bisa melihat /kalender, namun dilarang membuat agenda (403)
        $this->actingAs($kasir)
            ->get(route('kalender.index'))
            ->assertOk()
            ->assertSee('Kalender Operasional &amp; Agenda Terpadu', false);

        $this->actingAs($kasir)
            ->postJson(route('kalender.store'), [
                'title' => 'Ilegal Kasir Agenda',
                'category' => 'dropping',
                'start_date' => $todayStr,
            ])->assertForbidden();

        // 2. Siapkan seluruh 6 sumber aktivitas pada tanggal hari ini
        $this->actingAs($manager);
        $supplier = Supplier::where('is_active', true)->firstOrFail();
        $unitPcs = Unit::firstOrFail();
        $payMethod = PaymentMethod::where('is_active', true)->firstOrFail();
        $prod = Product::where('sku', 'AGR-SPHP-5KG')->firstOrFail();

        // 2a. Agenda Manual (Dropping + Libur Tutup Operasional dalam 7 hari ke depan)
        $droppingRes = $this->postJson(route('kalender.store'), [
            'title' => 'Dropping LPG 3 Kg & Beras SPHP',
            'category' => 'dropping',
            'start_date' => $todayStr,
            'start_time' => '09:00',
            'end_time' => '11:30',
            'location' => 'Gerai KDKMP Desa Lawatan',
            'description' => 'Siapkan gudang dan tim QC.',
        ])->assertCreated()->assertJsonPath('ok', true);
        $agendaId = $droppingRes->json('agenda.id');

        $this->postJson(route('kalender.store'), [
            'title' => 'Libur Operasional Rapat Tahunan',
            'category' => 'libur',
            'start_date' => $todayCarbon->copy()->addDays(2)->toDateString(),
            'is_closed_operational' => true,
            'location' => 'Gerai KDKMP',
        ])->assertCreated();

        // 2b. STB hari ini
        $this->post(route('stb.store'), [
            'no_stb' => 'STB-KAL-001',
            'no_do' => 'DO-KAL-1',
            'tanggal_terima' => $todayStr . ' 08:30:00',
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $prod->id, 'qty_diterima' => 10, 'harga_beli_satuan' => 58000]],
        ])->assertRedirect();

        // 2c. Penjualan POS hari ini
        $this->post(route('penjualan.shift.open'), [
            'tanggal' => $todayStr,
            'modal_awal' => 100000,
        ])->assertRedirect();
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-KAL-001',
            'tanggal_transaksi' => $todayStr . ' 10:15:00',
            'payment_method_id' => $payMethod->id,
            'uang_diterima' => 130000,
            'items' => [['product_id' => $prod->id, 'qty' => 2, 'harga_satuan' => 65000]],
        ])->assertRedirect();

        // 2d. Batch Kedaluwarsa hari ini (qty_sisa > 0)
        ProductBatch::create([
            'product_id' => $prod->id,
            'supplier_id' => $supplier->id,
            'kode_batch' => 'BCH-KAL-EXP',
            'expired_date' => $todayStr,
            'qty_awal' => 5,
            'qty_sisa' => 5,
            'created_by' => $manager->id,
        ]);

        // 2e. Buku Tamu hari ini
        \App\Models\GuestBook::create([
            'visit_date' => $todayStr,
            'visit_time' => '10:30:00',
            'guest_name' => 'Kapten Budi Santoso',
            'institution' => 'Kodim 0712/Tegal',
            'purpose' => 'Monitoring stok pangan koperasi',
            'host_received_by' => $manager->name,
        ]);

        // 2f. Presensi Pegawai hari ini
        \App\Models\Attendance::create([
            'user_id' => $manager->id,
            'tanggal' => $todayStr,
            'tipe' => 'masuk',
            'lokasi_absen' => 'gerai',
            'waktu_absen' => $todayStr . ' 07:45:00',
            'latitude' => -6.8891,
            'longitude' => 109.1234,
            'status_area' => 'Dalam Area Gerai',
            'status_ketepatan' => 'Tepat Waktu',
        ]);

        // 3. Verifikasi Endpoint JSON /kalender/events?month=YYYY-MM menggabungkan semua 6 sumber
        $evRes = $this->getJson(route('kalender.events', ['month' => $monthStr]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.month', $monthStr);

        $days = collect($evRes->json('data.days'));
        $todayCell = $days->firstWhere('date', $todayStr);
        $this->assertNotNull($todayCell);
        $this->assertSame('Dropping LPG 3 Kg & Beras SPHP', $todayCell['agendas'][0]['title']);
        $this->assertSame(1, $todayCell['stb']['count']);
        $this->assertSame('STB-KAL-001', $todayCell['stb']['items'][0]['no_stb']);
        $this->assertSame(1, $todayCell['sales']['count']);
        $this->assertSame(rupiah(130000), $todayCell['sales']['total_omzet_fmt']);
        $this->assertSame(1, $todayCell['expired']['count']);
        $this->assertSame('BCH-KAL-EXP', $todayCell['expired']['items'][0]['kode_batch']);
        $this->assertSame(1, $todayCell['guest_book']['count']);
        $this->assertSame('Kodim 0712/Tegal', $todayCell['guest_book']['institutions'][0]);
        $this->assertSame(1, $todayCell['attendance']['masuk_count']);

        // Verifikasi hari libur +2 hari memiliki flag is_closed_operational = true
        $liburCell = $days->firstWhere('date', $todayCarbon->copy()->addDays(2)->toDateString());
        $this->assertTrue((bool) ($liburCell['has_libur'] ?? false));
        $this->assertTrue((bool) ($liburCell['is_closed_operational'] ?? false));

        // 4. Verifikasi Edit & Hapus Agenda Manual
        $this->putJson(route('kalender.update', $agendaId), [
            'title' => 'Dropping Beras SPHP Diperbarui',
            'category' => 'dropping',
            'start_date' => $todayStr,
            'start_time' => '10:00',
            'location' => 'Gudang KDKMP',
        ])->assertOk()->assertJsonPath('agenda.title', 'Dropping Beras SPHP Diperbarui');

        // 5. Widget di Halaman Home (/) untuk publik (tanpa login) menampilkan Agenda 7 Hari ke Depan & link /kalender
        auth()->logout();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Agenda &amp; Jadwal 7 Hari ke Depan', false)
            ->assertSee('Dropping Beras SPHP Diperbarui')
            ->assertSee('Libur Operasional Rapat Tahunan')
            ->assertSee('Tutup Operasional')
            ->assertSee('Lihat Kalender Lengkap');

        // Hapus agenda oleh Manajer
        $this->actingAs($manager)
            ->deleteJson(route('kalender.destroy', $agendaId))
            ->assertOk()
            ->assertJsonPath('ok', true);
        $this->assertDatabaseMissing('operational_agendas', ['id' => $agendaId]);
    }

    public function test_activity_log_presence_isp_detection_pdf_and_manager_only(): void
    {
        $manager = User::create([
            'name' => 'Manajer Audit Test',
            'username' => 'manajeraudit1',
            'email' => 'manajeraudit1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Manajer123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $kasir = User::create([
            'name' => 'Kasir Audit Test',
            'username' => 'kasiraudit1',
            'email' => 'kasiraudit1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Kasir123!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        // 1. Verifikasi NetworkAuditService: proxy IP, lokal short-circuit, & pemetaan ISP Indonesia
        $audit = app(\App\Services\NetworkAuditService::class);
        $localInfo = $audit->lookupIpInfo('127.0.0.1');
        $this->assertSame('Localhost / Jaringan Lokal', $localInfo['isp_name']);
        $this->assertSame('Lokal', $localInfo['connection_type']);

        \Illuminate\Support\Facades\Cache::forget('ip_isp_114.122.10.5');
        \Illuminate\Support\Facades\Cache::forget('ip_isp_36.85.10.2');
        \Illuminate\Support\Facades\Http::fake([
            'http://ip-api.com/json/114.122.10.5*' => \Illuminate\Support\Facades\Http::response([
                'status' => 'success',
                'isp' => 'PT Telekomunikasi Selular',
                'org' => 'Telkomsel',
                'city' => 'Tegal',
                'mobile' => true,
            ], 200),
            'http://ip-api.com/json/36.85.10.2*' => \Illuminate\Support\Facades\Http::response([
                'status' => 'success',
                'isp' => 'PT Telkom Indonesia',
                'org' => 'Telkom',
                'city' => 'Slawi',
                'mobile' => false,
            ], 200),
        ]);

        $telkomsel = $audit->lookupIpInfo('114.122.10.5');
        $this->assertSame('Telkomsel (Seluler) — Tegal', $telkomsel['isp_name']);
        $this->assertSame('Seluler', $telkomsel['connection_type']);

        $indihome = $audit->lookupIpInfo('36.85.10.2');
        $this->assertSame('Telkom / IndiHome — Slawi', $indihome['isp_name']);
        $this->assertSame('Broadband Wi-Fi', $indihome['connection_type']);

        // 2. Simulasi Login & Logout nyata via route web untuk memicu event Login & Logout
        $this->withServerVariables([
            'HTTP_CF_CONNECTING_IP' => '114.122.10.5',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14; Mobile) AppleWebKit/537.36 Chrome/125.0.0.0 Mobile Safari/537.36',
        ])->post('/login', [
            'login' => $kasir->username,
            'password' => 'Kasir123!',
        ])->assertRedirect();

        $kasir->refresh();
        $this->assertNotNull($kasir->last_login_at);
        $this->assertNotNull($kasir->last_seen_at);
        $this->assertSame('114.122.10.5', $kasir->last_ip);
        $this->assertSame('Telkomsel (Seluler) — Tegal', $kasir->last_isp);
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $kasir->id,
            'action' => 'LOGIN',
            'module' => 'Autentikasi',
            'ip_address' => '114.122.10.5',
            'isp_name' => 'Telkomsel (Seluler) — Tegal',
            'connection_type' => 'Seluler',
        ]);

        // Heartbeat mengembalikan isp_name & connection_type
        $this->actingAs($kasir)
            ->withServerVariables(['HTTP_CF_CONNECTING_IP' => '114.122.10.5'])
            ->postJson(route('session.heartbeat'), ['page_title' => 'Kasir POS'])
            ->assertOk()
            ->assertJsonPath('sessions.0.isp_name', 'Telkomsel (Seluler) — Tegal')
            ->assertJsonPath('sessions.0.connection_type', 'Seluler');

        // 3. Pembatasan Ketat Role Manajer untuk /log-aktivitas & PDF
        $this->actingAs($kasir)
            ->get(route('log-aktivitas.index'))
            ->assertStatus(403);
        $this->actingAs($kasir)
            ->get(route('log-aktivitas.pdf'))
            ->assertStatus(403);
        $this->actingAs($kasir)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('log-aktivitas.index'), false);

        // Logout kasir mencatat last_logout_at + LOGOUT
        $this->actingAs($kasir)
            ->post(route('logout'))
            ->assertRedirect();
        $kasir->refresh();
        $this->assertNotNull($kasir->last_logout_at);
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $kasir->id,
            'action' => 'LOGOUT',
            'module' => 'Autentikasi',
        ]);

        // 4. Manajer dapat membuka /log-aktivitas dengan filter, tab scope (auth vs operasional), sinkronisasi log historis, & melihat sidebar menu
        $this->actingAs($manager)
            ->withServerVariables(['HTTP_CF_CONNECTING_IP' => '36.85.10.2'])
            ->get(route('log-aktivitas.index', ['user_id' => $kasir->id]))
            ->assertOk()
            ->assertSee('Log Aktivitas User')
            ->assertSee('Telkomsel (Seluler) — Tegal')
            ->assertSee('Online Sekarang')
            ->assertSee('Riwayat Login / Logout')
            ->assertSee('Riwayat Operasional &amp; Modul', false)
            ->assertSee($kasir->name);

        // Uji filter tab scope=auth & sinkronisasi historis
        $this->actingAs($manager)
            ->get(route('log-aktivitas.index', ['scope' => 'auth']))
            ->assertOk()
            ->assertSee('LOGIN');

        \App\Services\ActivityLogger::log('INPUT_STB', 'STB', 'STB Masuk STB-TEST-SYNC dari PT. Agrinas Pangan Nusantara', $manager);
        $this->actingAs($manager)
            ->get(route('log-aktivitas.index', ['scope' => 'operasional']))
            ->assertOk()
            ->assertSee('STB-TEST-SYNC');

        $this->actingAs($manager)
            ->post(route('log-aktivitas.sync'))
            ->assertRedirect();

        // 5. Manajer mencetak Print A4 Kop Surat Otomatis /log-aktivitas/cetak-pdf
        app(\App\Services\DynamicConfigService::class)->set('gerai_kabupaten_nama', 'Kabupaten Brebes', 'text', 'general');
        $pdfResp = $this->actingAs($manager)
            ->get(route('log-aktivitas.pdf', ['user_id' => $kasir->id, 'scope' => 'all']));
        $pdfResp->assertOk()
            ->assertSee('LAPORAN AUDIT SESI &amp; LOG AKTIVITAS USER', false)
            ->assertSee('Kabupaten Brebes')
            ->assertSee('window.print()', false);
    }

    public function test_reset_data_manager_only_safety_lock_three_modes_and_backup_download(): void
    {
        $manager = User::create([
            'name' => 'Manajer Reset Test',
            'username' => 'manajerreset1',
            'email' => 'manajerreset1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $kasir = User::create([
            'name' => 'Kasir Reset Test',
            'username' => 'kasirreset1',
            'email' => 'kasirreset1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Kasir123!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        \App\Models\Employee::create([
            'user_id' => $kasir->id,
            'no_pegawai' => 'KDKMP-RST-01',
            'nama_lengkap' => 'Kasir Reset Test',
            'nik_encrypted' => 'enc',
            'nik_hash' => hash('sha256', '3328000000000099'),
            'nik_masked' => '3328************',
            'jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        // 1. Kasir tidak boleh mengakses /pengaturan/reset-data maupun endpoint eksekusi
        $this->actingAs($kasir)->get(route('pengaturan.reset-data.index'))->assertStatus(403);
        $this->actingAs($kasir)->post(route('pengaturan.reset-data.fresh'))->assertStatus(403);
        $this->actingAs($kasir)->post(route('pengaturan.reset-data.transactions'))->assertStatus(403);
        $this->actingAs($kasir)->post(route('pengaturan.reset-data.settings'))->assertStatus(403);

        // Siapkan data master & 10 transaksi operasional agar isProductionActive = true
        $unit = Unit::where('kode', 'PCS')->firstOrFail();
        $payMethod = PaymentMethod::firstOrFail();
        $supplier = Supplier::firstOrFail();
        $customer = Customer::create([
            'nama_lengkap' => 'Warga Reset Test',
            'asal_wilayah' => 'Warga Desa',
        ]);
        $product = Product::create([
            'sku' => 'BRG-RST-01',
            'nama' => 'Beras Uji Reset',
            'sumber_barang' => 'agrinas_non_subsidi',
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'harga_beli' => 50000,
            'harga_jual' => 60000,
            'stok_gudang' => 40,
            'stok_jual' => 15,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);
        $productsCountBeforeReset = Product::count();
        $rack = \App\Models\Rack::create([
            'code' => 'RAK-RST',
            'name' => 'Rak Reset',
            'has_side_a' => true,
            'is_active' => true,
        ]);
        \App\Models\RackItem::create([
            'rack_id' => $rack->id,
            'product_id' => $product->id,
            'side' => 'A',
            'level_number' => 1,
        ]);
        GasCylinderBalance::updateOrCreate(
            ['ukuran_gas' => '3 kg'],
            [
                'product_id' => $product->id,
                'isi_layak_jual' => 12,
                'kosong_layak_tukar' => 3,
                'tabung_rusak' => 1,
            ]
        );
        \App\Models\GuestBook::create([
            'visit_date' => now()->toDateString(),
            'visit_time' => '09:00:00',
            'guest_name' => 'Tamu Uji Reset',
            'purpose' => 'Audit',
        ]);
        \App\Models\OperationalAgenda::create([
            'title' => 'Agenda Uji Reset',
            'category' => 'dropping',
            'start_date' => now()->toDateString(),
        ]);

        // Buat 8 Sales + 2 STB = 10 operational records (ambang batas peringatan keras)
        for ($i = 1; $i <= 8; $i++) {
            Sale::create([
                'no_nota' => "INV-RST-0{$i}",
                'tanggal_transaksi' => now(),
                'customer_id' => $customer->id,
                'user_id' => $kasir->id,
                'payment_method_id' => $payMethod->id,
                'tipe_pembayaran' => 'tunai',
                'total_agrinas' => 60000,
                'total_umkm' => 0,
                'total_grand' => 60000,
                'uang_diterima' => 60000,
                'kembalian' => 0,
            ]);
        }
        for ($j = 1; $j <= 2; $j++) {
            Stb::create([
                'no_stb' => "STB-RST-0{$j}",
                'tanggal_terima' => now(),
                'supplier_id' => $supplier->id,
                'received_by' => $manager->id,
                'qc_status' => 'approved',
            ]);
        }

        // 2. Halaman /pengaturan/reset-data menampilkan banner PERINGATAN KERAS karena >= 10 records
        $this->actingAs($manager)
            ->get(route('pengaturan.reset-data.index'))
            ->assertOk()
            ->assertSee('PERINGATAN KERAS: DATABASE SUDAH BERISI DATA OPERASIONAL AKTIF!')
            ->assertSee('Download Backup SQL (.sql)')
            ->assertSee('phpMyAdmin');

        // 3. Wajib gagal apabila safety_acknowledged tidak dicentang, kata kunci salah, atau password salah
        $this->actingAs($manager)
            ->post(route('pengaturan.reset-data.transactions'), [
                'confirm_text' => 'NOLKAN TRANSAKSI',
                'password' => 'Rahasia123!',
                'safety_acknowledged' => '0',
            ])->assertSessionHasErrors('safety_acknowledged');

        $this->actingAs($manager)
            ->post(route('pengaturan.reset-data.transactions'), [
                'confirm_text' => 'SALAH',
                'password' => 'Rahasia123!',
                'safety_acknowledged' => '1',
            ])->assertSessionHasErrors('confirm_text');

        $this->actingAs($manager)
            ->post(route('pengaturan.reset-data.transactions'), [
                'confirm_text' => 'NOLKAN TRANSAKSI',
                'password' => 'PasswordSalah',
                'safety_acknowledged' => '1',
            ])->assertSessionHasErrors('password');

        // 4. Download Backup SQL sebelum reset berjalan mulus
        $dlResp = $this->actingAs($manager)->get(route('pengaturan.reset-data.backup-download'));
        $dlResp->assertOk();

        // 5. Kartu 2: Reset Transaksi Uji Coba & Nol-kan Semua Stok
        $this->actingAs($manager)
            ->post(route('pengaturan.reset-data.transactions'), [
                'confirm_text' => 'NOLKAN TRANSAKSI',
                'password' => 'Rahasia123!',
                'safety_acknowledged' => '1',
            ])->assertRedirect(route('pengaturan.reset-data.index'))
            ->assertSessionHas('success');

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, Stb::count());
        $this->assertSame(0, \App\Models\GuestBook::count());
        $this->assertSame(0, \App\Models\OperationalAgenda::count());
        $this->assertSame($productsCountBeforeReset, Product::count()); // Katalog produk tetap dipertahankan
        $product->refresh();
        $this->assertSame(0.0, (float) $product->stok_gudang);
        $this->assertSame(0.0, (float) $product->stok_jual);
        $this->assertSame(1, \App\Models\Rack::count());
        $this->assertSame(0, (int) GasCylinderBalance::first()->isi_layak_jual);

        // Sekarang < 10 data, banner Peringatan Keras tidak lagi muncul
        $this->actingAs($manager)
            ->get(route('pengaturan.reset-data.index'))
            ->assertOk()
            ->assertDontSee('PERINGATAN KERAS: DATABASE SUDAH BERISI DATA OPERASIONAL AKTIF!');

        // 6. Kartu 1: Bersihkan Total untuk Koperasi Baru (mempertahankan users, employees, units, logs)
        \App\Models\DatabaseBackup::create([
            'file_name' => 'backup_test_preserve.sql',
            'file_size' => 1024,
            'telegram_chat_id' => '-100123456',
            'trigger_type' => 'manual',
            'created_by' => $manager->id,
        ]);

        $this->actingAs($manager)
            ->post(route('pengaturan.reset-data.fresh'), [
                'confirm_text' => 'KOPERASI BARU',
                'password' => 'Rahasia123!',
            ])->assertRedirect(route('pengaturan.reset-data.index'))
            ->assertSessionHas('success');

        $this->assertSame(0, Product::count());
        $this->assertSame(0, Supplier::count());
        $this->assertSame(0, Customer::count());
        $this->assertSame(0, \App\Models\Rack::count());
        $this->assertSame(0, \App\Models\RackItem::count());
        // SDM (users + employees), Units, PaymentMethods, DatabaseBackups & ActivityLog dipertahankan
        $this->assertTrue(User::where('id', $manager->id)->exists());
        $this->assertTrue(User::where('id', $kasir->id)->exists());
        $this->assertTrue(\App\Models\Employee::where('no_pegawai', 'KDKMP-RST-01')->exists());
        $this->assertGreaterThan(0, Unit::count());
        $this->assertSame(1, \App\Models\DatabaseBackup::count());
        $this->assertDatabaseHas('user_activity_logs', ['action' => 'RESET_DATA']);

        // 7. Kartu 3: Reset Pengaturan Identitas Koperasi & Telegram
        $config = app(\App\Services\DynamicConfigService::class);
        $config->setMany([
            'gerai_name' => 'KDKMP Sebelum Reset',
            'telegram_bot_token' => '12345:TEST_TOKEN',
            'telegram_chat_id' => '-100999',
        ]);

        $this->actingAs($manager)
            ->post(route('pengaturan.reset-data.settings'), [
                'confirm_text' => 'HAPUS SETTING',
                'password' => 'Rahasia123!',
            ])->assertRedirect(route('pengaturan.reset-data.index'))
            ->assertSessionHas('settings_reset_notice', true);

        $freshSettings = $config->all();
        $this->assertSame('', $freshSettings['gerai_name']);
        $this->assertSame('', $freshSettings['telegram_bot_token']);
        $this->assertSame('', $freshSettings['telegram_chat_id']);

        $this->actingAs($manager)
            ->get(route('pengaturan.reset-data.index'))
            ->assertOk();
    }

    public function test_customer_rt_rw_dukcapil_validation_filters_export_import_scan_and_reports(): void
    {
        $manager = User::create([
            'name' => 'Manajer RTRW Test',
            'username' => 'manajerrtrw1',
            'email' => 'manajerrtrw1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $this->actingAs($manager);

        // 1. Validasi ketat RT & RW 3 digit standar KTP/Dukcapil pada form Master Konsumen
        $this->post(route('master.konsumen.store'), [
            'nama_lengkap' => 'Warga Tanpa RTRW',
            'asal_wilayah' => 'Warga Desa',
        ])->assertSessionHasErrors(['rt', 'rw']);

        $this->post(route('master.konsumen.store'), [
            'nama_lengkap' => 'Warga Format Salah',
            'asal_wilayah' => 'Warga Desa',
            'rt' => '01',
            'rw' => '000',
        ])->assertSessionHasErrors(['rt', 'rw']);

        $this->post(route('master.konsumen.store'), [
            'nama_lengkap' => 'Warga RT 001 RW 005',
            'asal_wilayah' => 'Warga Desa',
            'rt' => '001',
            'rw' => '005',
            'alamat_singkat' => 'Dusun Krajan',
        ])->assertRedirect();

        $this->post(route('master.konsumen.store'), [
            'nama_lengkap' => 'Warga RT 004 RW 012',
            'asal_wilayah' => 'Warga Desa',
            'rt' => '004',
            'rw' => '012',
            'alamat_singkat' => 'Dusun Kidul',
        ])->assertRedirect();

        $w1 = Customer::where('nama_lengkap', 'Warga RT 001 RW 005')->firstOrFail();
        $w2 = Customer::where('nama_lengkap', 'Warga RT 004 RW 012')->firstOrFail();
        $this->assertSame('001', $w1->rt);
        $this->assertSame('005', $w1->rw);
        $this->assertSame('RT 001/RW 005', $w1->rt_rw_label);

        // 2. Filter RT/RW & Cetak Rekap A4 per RT/RW pada Master Konsumen (consume flash toast dulu)
        $this->get(route('master.index', ['tab' => 'konsumen']))->assertOk();
        $this->get(route('master.index', ['tab' => 'konsumen', 'rt' => '001', 'rw' => '005']))
            ->assertOk()
            ->assertSee('Warga RT 001 RW 005')
            ->assertSee('RT 001/RW 005')
            ->assertDontSee('Warga RT 004 RW 012');

        $this->get(route('master.konsumen.print', ['rw' => '005']))
            ->assertOk()
            ->assertSee('REKAP DATA WARGA, ANGGOTA &amp; PETANI PER RT / RW', false)
            ->assertSee('RT 001/RW 005')
            ->assertSee('Warga RT 001 RW 005')
            ->assertDontSee('Warga RT 004 RW 012');

        // 3. Export Excel Warga mempertahankan format Text 3 digit (001, 005) & filter RT/RW
        $expResp = $this->get(route('master.export', ['type' => 'warga', 'rt' => '001', 'rw' => '005']));
        $expResp->assertOk();
        $expSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($expResp->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Warga RT 001 RW 005', (string) $expSheet->getCell('A2')->getValue());
        $this->assertSame('001', (string) $expSheet->getCell('F2')->getValue());
        $this->assertSame('005', (string) $expSheet->getCell('G2')->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT, $expSheet->getStyle('F2')->getNumberFormat()->getFormatCode());

        // 4. Template & Import Excel Warga: normalisasi ke 3 digit dan menolak 000 / kosong untuk Warga Desa
        $tplResp = $this->get(route('master.template', ['type' => 'warga']));
        $tplSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tplResp->baseResponse->getFile()->getPathname())->getSheet(0);
        $this->assertSame('001', (string) $tplSheet->getCell('F2')->getValue());
        $this->assertSame('005', (string) $tplSheet->getCell('G2')->getValue());

        $impSpread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $is = $impSpread->getActiveSheet();
        $is->fromArray([
            ['nama_lengkap *', 'jenis_warga *', 'nik *', 'no_kk', 'no_hp', 'rt *', 'rw *', 'alamat', 'kategori_penerima', 'status_aktif'],
            ['Warga Valid Import', 'Warga Desa', '3328105501990001', '', '081234560001', '007', '003', 'Dusun Kulon', 'Umum', 'Aktif'],
            ['Warga Invalid Nol', 'Warga Desa', '3328105501990002', '', '081234560002', '000', '003', 'Dusun Kulon', 'Umum', 'Aktif'],
        ]);
        $is->setCellValueExplicit('C2', '3328105501990001', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $is->setCellValueExplicit('C3', '3328105501990002', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $impPath = tempnam(sys_get_temp_dir(), 'imp_rtrw') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($impSpread))->save($impPath);
        $uploadedImp = new \Illuminate\Http\UploadedFile($impPath, 'rtrw.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $prev = $this->post(route('master.import.preview', ['type' => 'warga']), [
            'file' => $uploadedImp,
            'mode' => 'upsert',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('summary.new', 1)
            ->assertJsonPath('summary.error', 1)
            ->assertJsonPath('rows.0.display.rt_rw', 'RT 007/RW 003');

        $commit = $this->postJson(route('master.import.commit', ['type' => 'warga']), [
            'token' => $prev->json('token'),
            'ignore_errors' => true,
        ])->assertOk();
        $this->assertDatabaseHas('customers', [
            'nama_lengkap' => 'Warga Valid Import',
            'rt' => '007',
            'rw' => '003',
        ]);
        @unlink(\App\Services\MasterExcelService::logDirectory() . '/' . $commit->json('result.log_filename'));
        @unlink($impPath);

        // 5. Scan KTP/KK mengekstrak RT & RW terpisah dalam format 3 digit + menolak RT tidak valid di saveSingle
        $scanResp = $this->postJson(route('master.konsumen.scan.parse'), [
            'doc_type' => 'ktp',
            'raw_text' => "NIK : 3328105501990077\nNama : HARTONO\nAlamat : DUSUN WETAN\nRT/RW : 04/012\nKel/Desa : LAWATAN\nKecamatan : DUKUHTURI",
        ])->assertOk()
            ->assertJsonPath('data.rt', '004')
            ->assertJsonPath('data.rw', '012')
            ->assertJsonPath('data.candidates.0.rt', '004')
            ->assertJsonPath('data.candidates.0.rw', '012');

        $this->postJson(route('master.konsumen.scan.save'), [
            'save_mode' => 'create',
            'nama_lengkap' => 'Hartono',
            'asal_wilayah' => 'Warga Desa',
            'nik' => '3328105501990077',
            'rt' => '04',
            'rw' => '012',
        ])->assertStatus(422);

        $this->postJson(route('master.konsumen.scan.save'), [
            'save_mode' => 'create',
            'nama_lengkap' => 'Hartono',
            'asal_wilayah' => 'Warga Desa',
            'nik' => '3328105501990077',
            'rt' => '004',
            'rw' => '012',
            'alamat_singkat' => 'Dusun Wetan',
        ])->assertOk();

        // 6. Laporan Sebaran Barang Subsidi, Riwayat Konsumen & Peringkat dikelompokkan & difilter per RT/RW
        $unit = Unit::firstOrFail();
        $pm = PaymentMethod::firstOrFail();
        $subProd = Product::create([
            'sku' => 'PUPUK-RTRW-01',
            'nama' => 'Pupuk Urea Subsidi',
            'sumber_barang' => 'agrinas_subsidi',
            'kategori' => 'Pupuk',
            'is_subsidi' => true,
            'is_pupuk_subsidi' => true,
            'unit_id' => $unit->id,
            'harga_beli' => 110000,
            'harga_jual' => 120000,
            'stok_jual' => 50,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        $sale1 = Sale::create([
            'no_nota' => 'INV-RTRW-01',
            'tanggal_transaksi' => now(),
            'customer_id' => $w1->id,
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 240000,
            'total_umkm' => 0,
            'total_grand' => 240000,
            'uang_diterima' => 240000,
            'kembalian' => 0,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sale1->id,
            'product_id' => $subProd->id,
            'sumber_barang' => 'agrinas_subsidi',
            'qty' => 2,
            'harga_satuan' => 120000,
            'subtotal' => 240000,
        ]);

        $this->get(route('penjualan.index', ['tab' => 'riwayat-konsumen', 'rt' => '001', 'rw' => '005']))
            ->assertOk()
            ->assertSee('RT 001/RW 005')
            ->assertSee('Warga RT 001 RW 005');

        $this->get(route('laporan.index', ['tab' => 'subsidi', 'rt' => '001', 'rw' => '005']))
            ->assertOk()
            ->assertSee('Rekap Penyaluran Barang Subsidi per RT / RW')
            ->assertSee('RT 001/RW 005');

        $this->get(route('laporan.index', ['tab' => 'peringkat', 'rt' => '001', 'rw' => '005']))
            ->assertOk()
            ->assertSee('Rekap Belanja &amp; Kunjungan per RT / RW', false)
            ->assertSee('RT 001/RW 005');
    }

    public function test_subsidi_trend_chart_daily_monthly_year_preset_and_toggle_series(): void
    {
        $manager = User::create([
            'name' => 'Manajer Trend Subsidi',
            'username' => 'mgrtrend1',
            'email' => 'mgrtrend1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $this->actingAs($manager);

        $unit = Unit::firstOrFail();
        $pm = PaymentMethod::firstOrFail();
        $warga = Customer::create([
            'nama_lengkap' => 'Warga Trend Test',
            'asal_wilayah' => 'Warga Desa',
            'rt' => '002',
            'rw' => '004',
        ]);

        $prodA = Product::create([
            'sku' => 'SUB-TRD-A',
            'nama' => 'Beras SPHP 5kg',
            'sumber_barang' => 'agrinas_subsidi',
            'kategori' => 'Sembako',
            'is_subsidi' => true,
            'unit_id' => $unit->id,
            'harga_beli' => 55000,
            'harga_jual' => 62500,
            'stok_jual' => 100,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);
        $prodB = Product::create([
            'sku' => 'SUB-TRD-B',
            'nama' => 'LPG 3kg Trend',
            'sumber_barang' => 'agrinas_subsidi',
            'kategori' => 'Gas LPG',
            'is_subsidi' => true,
            'is_gas_lpg' => true,
            'unit_id' => $unit->id,
            'harga_beli' => 16000,
            'harga_jual' => 18000,
            'stok_jual' => 100,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        // Transaksi bulan Februari 2026 & Desember 2026
        $sFeb = Sale::create([
            'no_nota' => 'INV-TRD-FEB',
            'tanggal_transaksi' => '2026-02-15 10:00:00',
            'customer_id' => $warga->id,
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 312500,
            'total_umkm' => 0,
            'total_grand' => 312500,
            'uang_diterima' => 312500,
            'kembalian' => 0,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sFeb->id,
            'product_id' => $prodA->id,
            'sumber_barang' => 'agrinas_subsidi',
            'qty' => 5,
            'harga_satuan' => 62500,
            'subtotal' => 312500,
        ]);

        $sDec = Sale::create([
            'no_nota' => 'INV-TRD-DEC',
            'tanggal_transaksi' => '2026-12-10 09:30:00',
            'customer_id' => $warga->id,
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 197000,
            'total_umkm' => 0,
            'total_grand' => 197000,
            'uang_diterima' => 197000,
            'kembalian' => 0,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sDec->id,
            'product_id' => $prodA->id,
            'sumber_barang' => 'agrinas_subsidi',
            'qty' => 2,
            'harga_satuan' => 62500,
            'subtotal' => 125000,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sDec->id,
            'product_id' => $prodB->id,
            'sumber_barang' => 'agrinas_subsidi',
            'qty' => 4,
            'harga_satuan' => 18000,
            'subtotal' => 72000,
        ]);

        $analytics = app(\App\Services\SalesAnalyticsService::class);

        // 1. Rentang 1 bulan (Desember) + pilih product_id=$prodA -> granularity daily (31 hari), prodA ON, prodB OFF
        $decRes = $analytics->buildSubsidiDistribution('2026-12-01', '2026-12-31', $prodA->id, '', 'Warga Desa');
        $this->assertSame('daily', $decRes['trendChart']['granularity']);
        $this->assertCount(31, $decRes['trendChart']['buckets']);
        $serA = collect($decRes['trendChart']['series'])->firstWhere('product_id', $prodA->id);
        $serB = collect($decRes['trendChart']['series'])->firstWhere('product_id', $prodB->id);
        $this->assertTrue($serA['active_default']);
        $this->assertFalse($serB['active_default']);
        $this->assertSame(2.0, (float) $serA['points'][9]); // tgl 10 = index 9
        $this->assertSame(4.0, (float) $serB['points'][9]);
        // Pastikan tabel/summary tetap terkunci hanya pada prodA
        $this->assertSame(2.0, (float) $decRes['summary']['total_qty']);

        // 2. Rentang Tahun Ini (1 Jan - 31 Des) -> granularity monthly (12 bulan Jan-Des)
        $yrRes = $analytics->buildSubsidiDistribution('2026-01-01', '2026-12-31', null, '', 'Warga Desa');
        $this->assertSame('monthly', $yrRes['trendChart']['granularity']);
        $this->assertCount(12, $yrRes['trendChart']['buckets']);
        $yrSerA = collect($yrRes['trendChart']['series'])->firstWhere('product_id', $prodA->id);
        $this->assertTrue($yrSerA['active_default']);
        $this->assertSame(5.0, (float) $yrSerA['points'][1]);  // Februari = index 1
        $this->assertSame(2.0, (float) $yrSerA['points'][11]); // Desember = index 11

        // 3. Halaman /laporan?tab=subsidi merender DateRangePicker Tahun Ini, switcher Garis/Batang/Tabel & Cetak Grafik
        $this->get(route('laporan.index', [
            'tab' => 'subsidi',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'product_id' => $prodA->id,
            'asal_wilayah' => 'Warga Desa',
        ]))
            ->assertOk()
            ->assertSee('Tahun Ini')
            ->assertSee('Grafik Garis')
            ->assertSee('Grafik Batang')
            ->assertSee('Tabel Rincian')
            ->assertSee('Cetak Grafik')
            ->assertSee('Tren Penjualan Barang Subsidi (Per Hari / Tanggal)');
    }

    public function test_customer_history_revenue_trend_chart_daily_monthly_filters_and_svg(): void
    {
        $manager = User::create([
            'name' => 'Manajer Trend Konsumen',
            'username' => 'mgrcusttrend1',
            'email' => 'mgrcusttrend1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $this->actingAs($manager);

        $unit = Unit::firstOrFail();
        $pm = PaymentMethod::firstOrFail();

        $prodAgrinas = Product::create([
            'sku' => 'AGR-TREND-01',
            'nama' => 'Beras Agrinas Trend',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'is_subsidi' => true,
            'is_pupuk_subsidi' => false,
            'unit_id' => $unit->id,
            'harga_beli' => 60000,
            'harga_jual' => 65000,
            'stok_gudang' => 100,
            'stok_jual' => 100,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        $prodUmkm = Product::create([
            'sku' => 'UMK-TREND-01',
            'nama' => 'Kerupuk UMKM Trend',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Makanan',
            'is_subsidi' => false,
            'is_pupuk_subsidi' => false,
            'unit_id' => $unit->id,
            'harga_beli' => 12000,
            'harga_jual' => 15000,
            'stok_gudang' => 100,
            'stok_jual' => 100,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        $custDesaAnggota = \App\Models\Customer::create([
            'nama_lengkap' => 'Siti Anggota Petani',
            'asal_wilayah' => 'Warga Desa',
            'rt' => '001',
            'rw' => '002',
            'is_anggota_koperasi' => true,
            'is_petani_erdkk' => true,
            'is_active' => true,
        ]);

        $custLuar = \App\Models\Customer::create([
            'nama_lengkap' => 'Budi Luar Desa',
            'asal_wilayah' => 'Luar Desa',
            'rt' => '003',
            'rw' => '004',
            'is_anggota_koperasi' => false,
            'is_petani_erdkk' => false,
            'is_active' => true,
        ]);

        // Transaksi Februari (untuk verifikasi Sumbu X Bulanan dalam 1 tahun)
        $sFeb = \App\Models\Sale::create([
            'no_nota' => 'INV-CUST-TREND-FEB',
            'tanggal_transaksi' => '2026-02-14 10:00:00',
            'customer_id' => $custDesaAnggota->id,
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 130000,
            'total_umkm' => 0,
            'total_grand' => 130000,
            'uang_diterima' => 130000,
            'kembalian' => 0,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sFeb->id,
            'product_id' => $prodAgrinas->id,
            'sumber_barang' => 'AGRINAS',
            'qty' => 2,
            'harga_satuan' => 65000,
            'subtotal' => 130000,
        ]);

        // Transaksi Desember (untuk verifikasi Sumbu X Tanggal harian & campuran Agrinas + UMKM)
        $sDec1 = \App\Models\Sale::create([
            'no_nota' => 'INV-CUST-TREND-DEC1',
            'tanggal_transaksi' => '2026-12-10 09:30:00',
            'customer_id' => $custDesaAnggota->id,
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 65000,
            'total_umkm' => 30000,
            'total_grand' => 95000,
            'uang_diterima' => 95000,
            'kembalian' => 0,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sDec1->id,
            'product_id' => $prodAgrinas->id,
            'sumber_barang' => 'AGRINAS',
            'qty' => 1,
            'harga_satuan' => 65000,
            'subtotal' => 65000,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sDec1->id,
            'product_id' => $prodUmkm->id,
            'sumber_barang' => 'UMKM',
            'qty' => 2,
            'harga_satuan' => 15000,
            'subtotal' => 30000,
        ]);

        $sDec2 = \App\Models\Sale::create([
            'no_nota' => 'INV-CUST-TREND-DEC2',
            'tanggal_transaksi' => '2026-12-12 11:00:00',
            'customer_id' => $custLuar->id,
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 0,
            'total_umkm' => 45000,
            'total_grand' => 45000,
            'uang_diterima' => 45000,
            'kembalian' => 0,
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sDec2->id,
            'product_id' => $prodUmkm->id,
            'sumber_barang' => 'UMKM',
            'qty' => 3,
            'harga_satuan' => 15000,
            'subtotal' => 45000,
        ]);

        $analytics = app(\App\Services\SalesAnalyticsService::class);

        // 1. Rentang 1 bulan (Desember) -> Sumbu X Tanggal (31 hari), hanya 3 seri (total, agrinas, umkm) & langsung aktif (active_default=true)
        $decRes = $analytics->buildCustomerPurchaseHistory('2026-12-01', '2026-12-31');
        $this->assertSame('daily', $decRes['trendChart']['granularity']);
        $this->assertCount(31, $decRes['trendChart']['buckets']);
        $serCollection = collect($decRes['trendChart']['series']);
        $this->assertSame(['total', 'agrinas', 'umkm'], $serCollection->pluck('key')->all());
        foreach (['total', 'agrinas', 'umkm'] as $sKey) {
            $item = $serCollection->firstWhere('key', $sKey);
            $this->assertNotNull($item, "Series {$sKey} missing");
            $this->assertTrue($item['active_default'], "Series {$sKey} should default ON");
        }
        $this->assertSame(95000.0, (float) $serCollection->firstWhere('key', 'total')['points'][9]);   // 10 Des
        $this->assertSame(45000.0, (float) $serCollection->firstWhere('key', 'total')['points'][11]);  // 12 Des
        $this->assertSame(65000.0, (float) $serCollection->firstWhere('key', 'agrinas')['points'][9]);
        $this->assertSame(75000.0, (float) $serCollection->firstWhere('key', 'umkm')['total_omzet']); // 30k + 45k

        // Verifikasi 3 mode analisis (sumber, wilayah, subsidi) & insight bauran retail
        $modes = $decRes['trendChart']['modes'];
        $this->assertArrayHasKey('sumber', $modes);
        $this->assertArrayHasKey('wilayah', $modes);
        $this->assertArrayHasKey('subsidi', $modes);

        $wilayahSeries = collect($modes['wilayah']['series']);
        $this->assertSame(['total', 'warga_desa', 'luar_desa'], $wilayahSeries->pluck('key')->all());
        $this->assertSame(95000.0, (float) $wilayahSeries->firstWhere('key', 'warga_desa')['total_omzet']);
        $this->assertSame(95000.0, (float) $wilayahSeries->firstWhere('key', 'warga_desa')['points'][9]);
        $this->assertSame(45000.0, (float) $wilayahSeries->firstWhere('key', 'luar_desa')['total_omzet']);
        $this->assertSame(45000.0, (float) $wilayahSeries->firstWhere('key', 'luar_desa')['points'][11]);

        $subsidiSeries = collect($modes['subsidi']['series']);
        $this->assertSame(['total', 'subsidi', 'non_subsidi'], $subsidiSeries->pluck('key')->all());
        $this->assertSame(65000.0, (float) $subsidiSeries->firstWhere('key', 'subsidi')['total_omzet']);
        $this->assertSame(65000.0, (float) $subsidiSeries->firstWhere('key', 'subsidi')['points'][9]);
        // Non-subsidi mencakup seluruh barang UMKM (30k di tgl 10 + 45k di tgl 12 = 75k)
        $this->assertSame(75000.0, (float) $subsidiSeries->firstWhere('key', 'non_subsidi')['total_omzet']);
        $this->assertSame(30000.0, (float) $subsidiSeries->firstWhere('key', 'non_subsidi')['points'][9]);
        $this->assertSame(45000.0, (float) $subsidiSeries->firstWhere('key', 'non_subsidi')['points'][11]);

        $insights = $decRes['trendChart']['insights'];
        $this->assertSame(140000.0, (float) $insights['total_omzet']);
        $this->assertSame(1, $insights['warga_desa_nota']);
        $this->assertSame(1, $insights['luar_desa_nota']);
        $this->assertSame(46.4, (float) $insights['subsidi_pct']);
        $this->assertSame(53.6, (float) $insights['non_subsidi_pct']);

        // 2. Rentang 1 tahun -> Sumbu X Bulan (12 bulan Jan-Des), Sumbu Y Omzet
        $yrRes = $analytics->buildCustomerPurchaseHistory('2026-01-01', '2026-12-31');
        $this->assertSame('monthly', $yrRes['trendChart']['granularity']);
        $this->assertCount(12, $yrRes['trendChart']['buckets']);
        $yrTotal = collect($yrRes['trendChart']['series'])->firstWhere('key', 'total');
        $this->assertSame(130000.0, (float) $yrTotal['points'][1]);  // Feb
        $this->assertSame(140000.0, (float) $yrTotal['points'][11]); // Des (95k + 45k)

        // 3. Filter kombinasi Warga Desa + Petani + Sumber AGRINAS
        $filteredRes = $analytics->buildCustomerPurchaseHistory(
            startDate: '2026-12-01',
            endDate: '2026-12-31',
            segmen: 'petani',
            wilayah: 'Warga Desa',
            sumberBarang: 'AGRINAS'
        );
        $filtSer = collect($filteredRes['trendChart']['series']);
        $this->assertSame(65000.0, (float) $filtSer->firstWhere('key', 'total')['total_omzet']);
        $this->assertSame(65000.0, (float) $filtSer->firstWhere('key', 'agrinas')['total_omzet']);
        $this->assertSame(0.0, (float) $filtSer->firstWhere('key', 'umkm')['total_omzet']);

        // 4. Verifikasi render HTTP halaman /penjualan?tab=riwayat-konsumen bebas dari <template> di dalam <svg>
        $resp = $this->get(route('penjualan.index', [
            'tab' => 'riwayat-konsumen',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'sumber_barang' => 'AGRINAS',
        ]))
            ->assertOk()
            ->assertSee('customer-revenue-trend-card', false)
            ->assertSee('KDKMP_CUST_REVENUE_TREND', false)
            ->assertSee('svgChartMarkup()', false)
            ->assertSee('setAnalysisMode(', false)
            ->assertSee('Bauran Retail vs Subsidi')
            ->assertSee('Tren Omzet Customer (Per Tanggal)')
            ->assertSee('Semua Sumber')
            ->assertSee('Grafik Garis')
            ->assertSee('Grafik Batang')
            ->assertSee('Tabel Rincian')
            ->assertSee('Cetak Grafik');

        $html = $resp->getContent();
        $this->assertDoesNotMatchRegularExpression('/<svg\b[^>]*>(?:(?!<\/svg>).)*<template\b/is', $html);
    }

    public function test_umkm_module_crud_references_telegram_photos_excel_pdf_and_reset_sync(): void
    {
        $manager = User::create([
            'name' => 'Manajer UMKM Test',
            'username' => 'mgrumkm1',
            'email' => 'mgrumkm1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);

        $supir = User::create([
            'name' => 'Supir Non-UMKM',
            'username' => 'supirumkm1',
            'email' => 'supirumkm1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Supir',
            'is_active' => true,
        ]);

        // 1. Default referensi tersedia hasil migrasi & Supir terkunci 403
        $this->assertCount(6, \App\Models\UmkmClassification::all());
        $this->assertCount(4, \App\Models\UmkmPartnershipType::all());
        $this->assertCount(5, \App\Models\UmkmChallenge::all());

        $this->actingAs($supir)->get(route('umkm.index'))->assertStatus(403);
        $this->actingAs($manager)->get(route('umkm.index'))
            ->assertOk()
            ->assertSee('Pendataan &amp; Kemitraan UMKM Desa', false)
            ->assertSee('select2Search', false);
        $this->actingAs($manager)->get(route('umkm.index', ['tab' => 'referensi']))
            ->assertOk()
            ->assertSee('Kelola Master Klasifikasi &amp; Referensi UMKM', false)
            ->assertSee('kdkmpUmkmRefPage', false)
            ->assertDontSee("if (r.isConfirmed) formEl.submit(); }); } else if (confirm('Hapus referensi");

        // 2. Tab 2 CRUD Referensi UMKM (Tambah, Edit, Hapus)
        $this->post(route('umkm.referensi.store', ['type' => 'classifications']), [
            'name' => 'Perikanan & Olahan Laut',
            'description' => 'Produk ikan asap dan bandeng presto',
        ])->assertRedirect(route('umkm.index', ['tab' => 'referensi']));
        $customCls = \App\Models\UmkmClassification::where('name', 'Perikanan & Olahan Laut')->firstOrFail();

        $this->put(route('umkm.referensi.update', ['type' => 'classifications', 'id' => $customCls->id]), [
            'name' => 'Perikanan & Olahan Laut Desa',
            'description' => 'Update deskripsi',
            'is_active' => '1',
        ])->assertRedirect(route('umkm.index', ['tab' => 'referensi']));
        $this->assertDatabaseHas('umkm_classifications', ['id' => $customCls->id, 'name' => 'Perikanan & Olahan Laut Desa']);

        // 3. Configure Telegram & upload UMKM dengan kompresi foto <= 1 MB ke Telegram Cloud
        app(\App\Services\DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '123456:TEST_TOKEN_UMKM',
            'telegram_chat_id' => '-100999888777',
        ]);

        $tinyImgPath = tempnam(sys_get_temp_dir(), 'umkm_img').'.jpg';
        $im = imagecreatetruecolor(1800, 1200);
        imagefill($im, 0, 0, imagecolorallocate($im, 20, 90, 100));
        imagejpeg($im, $tinyImgPath, 92);
        imagedestroy($im);
        $fakePhoto = new \Illuminate\Http\UploadedFile($tinyImgPath, 'produk_umkm.jpg', 'image/jpeg', null, true);

        \Illuminate\Support\Facades\Http::fake([
            'api.telegram.org/*/sendPhoto' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 7711,
                    'photo' => [
                        ['file_id' => 'tg_umkm_small', 'file_size' => 12000],
                        ['file_id' => 'tg_umkm_full_1', 'file_size' => 84500],
                    ],
                ],
            ], 200),
            'api.telegram.org/*/getFile*' => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'result' => ['file_path' => 'photos/umkm_1.jpg'],
            ], 200),
            'api.telegram.org/file/*' => \Illuminate\Support\Facades\Http::response('FAKEJPEGDATA', 200),
            'api.telegram.org/*/deleteMessage' => \Illuminate\Support\Facades\Http::response(['ok' => true], 200),
        ]);

        $customer = Customer::create([
            'nama_lengkap' => 'Siti Owner UMKM',
            'asal_wilayah' => 'Warga Desa',
            'rt' => '002',
            'rw' => '005',
            'is_active' => true,
        ]);

        $partnership = \App\Models\UmkmPartnershipType::firstOrFail();
        $challenge = \App\Models\UmkmChallenge::firstOrFail();

        $this->post(route('umkm.store'), [
            'customer_id' => $customer->id,
            'business_name' => 'Keripik Lawatan Jaya',
            'owner_name' => 'Siti Owner UMKM',
            'nik' => '3328014502880001',
            'whatsapp' => '085612345678',
            'classification_id' => $customCls->id,
            'partnership_type_id' => $partnership->id,
            'challenge_id' => $challenge->id,
            'main_products' => 'Keripik Tempe 100gr (Rp 10.000)',
            'production_capacity' => '200 bks / minggu',
            'established_year' => 2021,
            'employees_count' => 4,
            'province_code' => '33',
            'province_name' => 'Jawa Tengah',
            'regency_code' => '3328',
            'regency_name' => 'Kabupaten Tegal',
            'district_code' => '332811',
            'district_name' => 'Dukuhturi',
            'village_code' => '3328112005',
            'village_name' => 'Lawatan',
            'address_detail' => 'Jl. Raya Lawatan RT 002/RW 005',
            'maps_url' => 'https://maps.google.com/?q=-6.89,109.12',
            'nib_status' => 'punya',
            'nib_number' => 'NIB-00112233',
            'halal_status' => 'punya',
            'halal_number' => 'ID331100001',
            'pirt_bpom_status' => 'proses',
            'has_npwp' => '1',
            'is_active' => '1',
            'photos' => [$fakePhoto],
        ])->assertRedirect(route('umkm.index'));

        @unlink($tinyImgPath);

        $umkm = \App\Models\Umkm::where('business_name', 'Keripik Lawatan Jaya')->firstOrFail();
        $this->assertCount(1, $umkm->photos);
        $this->assertSame('tg_umkm_full_1', $umkm->photos[0]['file_id']);
        $this->assertSame(84500, (int) $umkm->total_photo_size);

        // Referensi yang masih dipakai UMKM tidak bisa dihapus
        $this->delete(route('umkm.referensi.destroy', ['type' => 'classifications', 'id' => $customCls->id]))
            ->assertRedirect(route('umkm.index', ['tab' => 'referensi']))
            ->assertSessionHas('error');

        // Sinkron dengan StorageDiagnosticService & proxy stream foto
        $tgStats = app(\App\Services\StorageDiagnosticService::class)->getTelegramArchiveStats();
        $this->assertGreaterThanOrEqual(84500, $tgStats['operational_bytes']);
        $this->get(route('umkm.foto', ['fileId' => 'tg_umkm_full_1']))->assertOk();

        // 4. Export Excel (.xlsx), Template (.xlsx), Cetak PDF A4, dan 2-Stage Import (.xlsx)
        $expResp = $this->get(route('umkm.export'));
        $expResp->assertOk();
        $expSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($expResp->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Keripik Lawatan Jaya', (string) $expSheet->getCell('B2')->getValue());
        $this->assertSame('3328014502880001', (string) $expSheet->getCell('D2')->getValue());

        $tplResp = $this->get(route('umkm.template'));
        $tplResp->assertOk();
        $tplSpread = \PhpOffice\PhpSpreadsheet\IOFactory::load($tplResp->baseResponse->getFile()->getPathname());
        $this->assertGreaterThanOrEqual(2, $tplSpread->getSheetCount());

        app(\App\Services\DynamicConfigService::class)->set('gerai_kabupaten_nama', 'Kota Tegal', 'text', 'general');
        $pdfResp = $this->get(route('umkm.pdf'));
        $pdfResp->assertOk()
            ->assertSee('REKAPITULASI PROFIL &amp; KEMITRAAN UMKM DESA', false)
            ->assertSee('Kota Tegal')
            ->assertDontSee('Slawi')
            ->assertSee('window.print()', false);

        // Test Import 2-Stage
        $impSpread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $is = $impSpread->getActiveSheet();
        $is->fromArray([
            ['nama_usaha*', 'nama_pemilik*', 'nik', 'no_whatsapp', 'klasifikasi_usaha*', 'jenis_kemitraan', 'kendala_pembinaan', 'produk_utama*', 'detail_alamat*', 'status_nib', 'npwp'],
            ['Jamu Tradisional Mbak Yuni', 'Yuniarti', '3328014402900009', '081398765432', 'Minuman & Herbal', 'Titip Jual / Konsinyasi di Gerai', 'Permodalan Usaha', 'Beras Kencur & Kunyit Asam (Rp 8.000/botol)', 'Dusun Tengah RT 001/RW 002', 'punya', 'Ya'],
            ['Usaha Error Klasifikasi', 'Anonim', '123', '', 'Sektor Tidak Ada', '', '', 'Produk X', 'Alamat X', 'belum', 'Tidak'],
        ]);
        $is->setCellValueExplicit('C2', '3328014402900009', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $impPath = tempnam(sys_get_temp_dir(), 'umkm_imp').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($impSpread))->save($impPath);
        $uploadedImp = new \Illuminate\Http\UploadedFile($impPath, 'umkm_import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $prev = $this->post(route('umkm.import.preview'), [
            'file' => $uploadedImp,
            'mode' => 'insert_only',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('summary.new', 1)
            ->assertJsonPath('summary.error', 1);

        $commit = $this->postJson(route('umkm.import.commit'), [
            'token' => $prev->json('token'),
            'skip_errors' => true,
        ])->assertOk()->assertJsonPath('result.inserted', 1);

        $this->assertDatabaseHas('umkms', ['business_name' => 'Jamu Tradisional Mbak Yuni', 'nib_status' => 'punya']);
        $this->get($commit->json('log_url'))->assertOk();
        @unlink(storage_path('app/import_logs/'.$commit->json('result.log_filename')));
        @unlink($impPath);

        // Hapus 1 foto UMKM dari Edit / AJAX
        $photoId = $umkm->photos[0]['id'];
        $this->deleteJson(route('umkm.foto.destroy', ['umkm' => $umkm->id, 'photoId' => $photoId]))
            ->assertOk()
            ->assertJsonPath('total_photo_size', 0);

        // 4b. Relasi UMKM -> Master Penyalur (/master?tab=penyalur) -> Master Barang (/master?tab=produk)
        $this->post(route('umkm.sync-supplier', $umkm))->assertRedirect(route('umkm.index'));
        $linkedSupplier = \App\Models\Supplier::where('umkm_id', $umkm->id)->firstOrFail();
        $this->assertSame('UMKM', $linkedSupplier->kategori);
        $this->assertSame('Keripik Lawatan Jaya', $linkedSupplier->nama);

        $this->get(route('master.index', ['tab' => 'penyalur']))
            ->assertOk()
            ->assertSee('Tautkan dari Data UMKM Desa', false)
            ->assertSee('select2Search', false)
            ->assertSee('Keripik Lawatan Jaya');

        $this->post(route('master.produk.store'), [
            'sku' => 'UMKM-PROD-01',
            'nama' => 'Keripik Lawatan 100gr',
            'sumber_barang' => 'UMKM',
            'supplier_id' => $linkedSupplier->id,
            'kategori' => 'Makanan & Minuman',
            'unit_id' => \App\Models\Unit::firstOrFail()->id,
            'harga_jual' => 10000,
        ])->assertRedirect(route('master.index', ['tab' => 'produk']));

        $this->assertDatabaseHas('products', [
            'sku' => 'UMKM-PROD-01',
            'supplier_id' => $linkedSupplier->id,
        ]);

        $this->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertSee('Penyalur: Keripik Lawatan Jaya', false);

        // 5. Sinkronisasi Reset Data (/pengaturan/reset-data)
        $resetService = app(\App\Services\DataResetService::class);
        $metrics = $resetService->getOverviewMetrics();
        $this->assertSame(2, $metrics['counts']['umkms']);
        $this->assertGreaterThanOrEqual(16, $metrics['counts']['umkm_references']);

        // Kartu 2 (Reset Transaksi): Data UMKM & 3 tabel referensi TETAP AMAN
        $resetService->resetTransactionsAndZeroStocks($manager);
        $this->assertSame(2, \App\Models\Umkm::count());
        $this->assertSame(7, \App\Models\UmkmClassification::count()); // 6 default + 1 custom

        // Kartu 1 (Reset Koperasi Baru): Data UMKM (umkms) DIBERSIHKAN, tetapi 3 tabel referensi UMKM TETAP DIPERTAHANKAN!
        $resetService->resetForFreshCooperative($manager);
        $this->assertSame(0, \App\Models\Umkm::count());
        $this->assertSame(7, \App\Models\UmkmClassification::count());
        $this->assertSame(4, \App\Models\UmkmPartnershipType::count());
        $this->assertSame(5, \App\Models\UmkmChallenge::count());
    }

    public function test_penjualan_barang_top7_omzet_qty_freq_and_unit_filter(): void
    {
        $manager = User::create([
            'name' => 'Manajer Top7 Test',
            'username' => 'mgrtop7',
            'email' => 'mgrtop7@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $this->actingAs($manager);

        $pm = PaymentMethod::firstOrFail();
        $unitKg = \App\Models\Unit::firstOrCreate(['kode' => 'KG-TEST'], ['nama' => 'Kg', 'is_active' => true]);
        $unitSak = \App\Models\Unit::firstOrCreate(['kode' => 'SAK-TEST'], ['nama' => 'Sak 5kg', 'is_active' => true]);
        $unitBtl = \App\Models\Unit::firstOrCreate(['kode' => 'BTL-TEST'], ['nama' => 'Botol', 'is_active' => true]);

        // Pupuk (Kg): Qty paling besar (50 Kg) tapi hanya 1x nota & omzet Rp 120.000
        $pupuk = Product::create([
            'sku' => 'TOP7-PUPUK',
            'nama' => 'Pupuk NPK Top7',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Pupuk',
            'is_subsidi' => true,
            'is_pupuk_subsidi' => true,
            'unit_id' => $unitKg->id,
            'harga_beli' => 2000,
            'harga_jual' => 2400,
            'stok_jual' => 500,
            'stok_kritis' => 10,
            'is_active' => true,
        ]);

        // Beras (Sak): Omzet paling tinggi (Rp 450.000 dari 6 Sak di 2x nota)
        $beras = Product::create([
            'sku' => 'TOP7-BERAS',
            'nama' => 'Beras SPHP Top7',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'is_subsidi' => true,
            'unit_id' => $unitSak->id,
            'harga_beli' => 65000,
            'harga_jual' => 75000,
            'stok_jual' => 100,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        // Minyak (Botol): Frekuensi nota paling sering (4x nota, 4 Botol, Rp 72.000)
        $minyak = Product::create([
            'sku' => 'TOP7-MINYAK',
            'nama' => 'Minyak Kita Top7',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Sembako',
            'unit_id' => $unitBtl->id,
            'harga_beli' => 15000,
            'harga_jual' => 18000,
            'stok_jual' => 100,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);

        // 1 nota Pupuk 50 Kg
        $s1 = \App\Models\Sale::create([
            'no_nota' => 'INV-TOP7-01',
            'tanggal_transaksi' => '2026-12-10 09:00:00',
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 120000,
            'total_umkm' => 0,
            'total_grand' => 120000,
            'uang_diterima' => 120000,
            'kembalian' => 0,
        ]);
        \App\Models\SaleItem::create(['sale_id' => $s1->id, 'product_id' => $pupuk->id, 'sumber_barang' => 'AGRINAS', 'qty' => 50, 'harga_satuan' => 2400, 'subtotal' => 120000]);

        // 2 nota Beras (total 6 Sak = Rp 450.000)
        foreach ([1, 2] as $i) {
            $sb = \App\Models\Sale::create([
                'no_nota' => 'INV-TOP7-B'.$i,
                'tanggal_transaksi' => '2026-12-11 10:0'.$i.':00',
                'user_id' => $manager->id,
                'payment_method_id' => $pm->id,
                'tipe_pembayaran' => 'tunai',
                'total_agrinas' => 225000,
                'total_umkm' => 0,
                'total_grand' => 225000,
                'uang_diterima' => 225000,
                'kembalian' => 0,
            ]);
            \App\Models\SaleItem::create(['sale_id' => $sb->id, 'product_id' => $beras->id, 'sumber_barang' => 'AGRINAS', 'qty' => 3, 'harga_satuan' => 75000, 'subtotal' => 225000]);
        }

        // 4 nota Minyak (masing-masing 1 Botol = Rp 72.000)
        foreach ([1, 2, 3, 4] as $i) {
            $sm = \App\Models\Sale::create([
                'no_nota' => 'INV-TOP7-M'.$i,
                'tanggal_transaksi' => '2026-12-12 11:0'.$i.':00',
                'user_id' => $manager->id,
                'payment_method_id' => $pm->id,
                'tipe_pembayaran' => 'tunai',
                'total_agrinas' => 0,
                'total_umkm' => 18000,
                'total_grand' => 18000,
                'uang_diterima' => 18000,
                'kembalian' => 0,
            ]);
            \App\Models\SaleItem::create(['sale_id' => $sm->id, 'product_id' => $minyak->id, 'sumber_barang' => 'UMKM', 'qty' => 1, 'harga_satuan' => 18000, 'subtotal' => 18000]);
        }

        $analytics = app(\App\Services\SalesAnalyticsService::class);
        $res = $analytics->buildProductSalesAnalytics('2026-12-01', '2026-12-31');

        $this->assertTrue($res['summary']['has_mixed_units']);
        $this->assertSame('Beras SPHP Top7', $res['topCharts']['omzet'][0]['nama']);
        $this->assertSame('Pupuk NPK Top7', $res['topCharts']['qty'][0]['nama']);
        $this->assertSame('Minyak Kita Top7', $res['topCharts']['freq'][0]['nama']);
        $this->assertSame('Beras SPHP Top7', $res['summary']['top_product_nama']);
        $this->assertSame('Minyak Kita Top7', $res['summary']['top_freq_nama']);

        // Filter khusus satuan Kg -> hanya Pupuk, has_mixed_units = false
        $kgOnly = $analytics->buildProductSalesAnalytics('2026-12-01', '2026-12-31', '', '', '', 'qty_terjual', 'desc', '', null, $unitKg->id);
        $this->assertFalse($kgOnly['summary']['has_mixed_units']);
        $this->assertCount(1, $kgOnly['rows']);
        $this->assertSame('Pupuk NPK Top7', $kgOnly['rows'][0]['nama']);

        // Verifikasi render HTTP tab penjualan-barang
        $resp = $this->get(route('penjualan.index', [
            'tab' => 'penjualan-barang',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]))
            ->assertOk()
            ->assertSee('Grafik Top 7 Barang Paling Laku')
            ->assertSee('KDKMP_TOP7_PRODUCTS', false)
            ->assertSee('svgColumnMarkup()', false)
            ->assertSee('Frekuensi Nota')
            ->assertSee('Satuan (Banding Sejenis)');

        $this->assertDoesNotMatchRegularExpression('/<svg\b[^>]*>(?:(?!<\/svg>).)*<template\b/is', $resp->getContent());
    }

    public function test_workflow_integrity_guards_and_settings_permissions(): void
    {
        $manager = User::create([
            'name' => 'Manajer Audit Flow',
            'username' => 'mgraudit1',
            'email' => 'mgraudit1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $kasir = User::create([
            'name' => 'Kasir Audit Flow',
            'username' => 'kasiraudit1',
            'email' => 'kasiraudit1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Kasir123!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        // Beri izin view-only pengaturan untuk kasir, tetap tidak boleh edit
        \App\Models\ModulePermission::updateOrCreate(
            ['scope_type' => 'user', 'scope_value' => (string) $kasir->id, 'module_key' => 'pengaturan'],
            ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_export' => false]
        );
        $this->actingAs($kasir)->post(route('pengaturan.general'), ['settings' => ['gerai_name' => 'Bypass']])->assertStatus(403);

        $this->actingAs($manager);
        $unit = Unit::firstOrFail();
        $pmTunai = PaymentMethod::where('tipe', 'tunai')->firstOrFail();
        $supplier = Supplier::create([
            'kode' => 'SUP-AUD-01',
            'nama' => 'PT. Penyalur Audit',
            'kategori' => 'UMKM',
            'is_active' => true,
        ]);
        $product = Product::create([
            'sku' => 'SKU-AUD-01',
            'nama' => 'Produk Audit Flow',
            'sumber_barang' => 'UMKM',
            'supplier_id' => $supplier->id,
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'harga_beli' => 10000,
            'harga_jual' => 15000,
            'stok_gudang' => 10,
            'stok_jual' => 20,
            'stok_kritis' => 2,
            'is_active' => true,
        ]);

        // 1. Buka shift & uji penolakan tunai kurang bayar + anti-bentrok nomor nota setelah void
        $this->post(route('penjualan.shift.open'), ['tanggal' => now('Asia/Jakarta')->toDateString()])->assertRedirect();

        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-UNDERPAY-01',
            'tanggal_transaksi' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            'payment_method_id' => $pmTunai->id,
            'uang_diterima' => 5000,
            'items' => [['product_id' => $product->id, 'qty' => 2]],
        ])->assertSessionHasErrors('uang_diterima');
        $this->assertDatabaseMissing('sales', ['no_nota' => 'INV-UNDERPAY-01']);

        $todayPart = now('Asia/Jakarta')->format('Ymd');
        $this->post(route('penjualan.store'), [
            'no_nota' => "INV-{$todayPart}-001",
            'tanggal_transaksi' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            'payment_method_id' => $pmTunai->id,
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertRedirect()->assertSessionHas('success');
        $this->post(route('penjualan.store'), [
            'no_nota' => "INV-{$todayPart}-002",
            'tanggal_transaksi' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            'payment_method_id' => $pmTunai->id,
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertRedirect()->assertSessionHas('success');

        $sale1 = \App\Models\Sale::where('no_nota', "INV-{$todayPart}-001")->firstOrFail();
        $this->delete(route('penjualan.destroy', $sale1))->assertRedirect();

        // Nomor nota berikutnya tidak boleh bentrok dengan INV-...-002 yang masih ada
        $this->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee("INV-{$todayPart}-003");

        // 2. STB ActivityLogger mencatat nama supplier & hapus STB pending membersihkan meta
        $this->post(route('stb.store'), [
            'no_stb' => "STB-{$todayPart}-001",
            'tanggal_terima' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'items' => [[
                'product_id' => $product->id,
                'qty_diterima' => 12,
                'catatan_konversi' => 'Konversi: 1 Dus × 12 Pcs = 12 Pcs',
            ]],
        ])->assertRedirect()->assertSessionHas('success');

        $stb = Stb::where('no_stb', "STB-{$todayPart}-001")->firstOrFail();
        $this->assertDatabaseHas('app_settings', ['key' => "stb_item_meta_{$stb->id}"]);
        $this->assertDatabaseHas('user_activity_logs', [
            'action' => 'INPUT_STB',
            'description' => "Menyimpan STB {$stb->no_stb} (PT. Penyalur Audit)",
        ]);

        $this->delete(route('stb.destroy', $stb))->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('app_settings', ['key' => "stb_item_meta_{$stb->id}"]);

        // 3. Tab produk mempertahankan filter supplier_id
        $this->get(route('master.index', ['tab' => 'produk', 'supplier_id' => $supplier->id]))
            ->assertOk()
            ->assertSee('name="supplier_id"', false)
            ->assertSee('PT. Penyalur Audit')
            ->assertSee('Produk Audit Flow');
    }

    public function test_panduan_penggunaan_menu_and_print_pdf(): void
    {
        $kasir = User::create([
            'name' => 'Kasir Panduan Test',
            'username' => 'kasirpanduan1',
            'email' => 'kasirpanduan1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Kasir123!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        app(\App\Services\DynamicConfigService::class)->set('gerai_kabupaten_nama', 'Kabupaten Pemalang', 'text', 'general');

        // Sidebar dashboard menampilkan menu Panduan Penggunaan untuk seluruh pengguna login
        $this->actingAs($kasir)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Panduan Penggunaan')
            ->assertSee(route('panduan.index'), false);

        $expectedVersion = 'v' . kdkmp_app_version();

        // Halaman Panduan lengkap memuat Aturan Emas POS & Harga Hari Itu serta tombol cetak PDF
        $this->actingAs($kasir)
            ->get(route('panduan.index'))
            ->assertOk()
            ->assertSee('Cara Penggunaan Aplikasi')
            ->assertSee($expectedVersion)
            ->assertSee('HARUS SESUAI APLIKASI POS UTAMA', false)
            ->assertSee('Rp 45.000')
            ->assertSee('Rp 47.000')
            ->assertSee('Edit / Koreksi Penjualan')
            ->assertSee('Orphan-Safe Bulk Delete')
            ->assertSee('Integrasi Google Gemini AI')
            ->assertSee('Cara Daftar Akun, Dapatkan API Key &amp; Setting Cloudflare Turnstile', false)
            ->assertSee('https://dash.cloudflare.com/sign-up', false)
            ->assertSee('turnstile_enabled')
            ->assertSee('app_settings')
            ->assertSee('SARPRAS, Utilitas, BBM Kendaraan &amp; Verval Kemenkop', false)
            ->assertSee('Peta Alur &amp; Relasi Antar-Modul', false)
            ->assertSee('agrinas_bank_accounts')
            ->assertSee('/bukti-setoran-agrinas/{token}')
            ->assertSee('Buku Tamu Wajib Login')
            ->assertSee('stok_jual &gt; 0 OR stok_gudang &gt; 0', false)
            ->assertSee('Checklist Harian Anti-Selisih')
            ->assertSee('1440 × 480 px')
            ->assertSee('1280 × 720 px')
            ->assertSee('400 × 400 px')
            ->assertSee(route('panduan.pdf'), false);

        // Halaman Cetak Buku Panduan A4 memakai Kop Otomatis & Kabupaten/Kota dari pengaturan
        $this->actingAs($kasir)
            ->get(route('panduan.pdf'))
            ->assertOk()
            ->assertSee('BUKU PANDUAN &amp; SOP PENGGUNAAN APLIKASI', false)
            ->assertSee($expectedVersion)
            ->assertSee('Integrasi Google Gemini AI')
            ->assertSee('Cara Daftar Akun, Dapatkan API Key &amp; Setting Cloudflare Turnstile', false)
            ->assertSee('https://dash.cloudflare.com/sign-up', false)
            ->assertSee('turnstile_enabled')
            ->assertSee('app_settings')
            ->assertSee('SARPRAS, Utilitas, BBM Kendaraan &amp; Verval Kemenkop', false)
            ->assertSee('Peta Alur &amp; Relasi Antar-Modul', false)
            ->assertSee('agrinas_bank_accounts')
            ->assertSee('Buku Tamu Wajib Login')
            ->assertSee('Lampiran Standar Ukuran, Format &amp; Resolusi Foto Semua Modul', false)
            ->assertSee('1440 × 480 px')
            ->assertSee('512 × 512 px')
            ->assertSee('/daftar-umkm/{token}')
            ->assertSee('Rp 45.000')
            ->assertSee('Rp 47.000')
            ->assertSee('Kabupaten Pemalang')
            ->assertSee('size: A4 portrait', false)
            ->assertSee('window.print()', false);

        // Matriks Hak Akses (/pengaturan?tab=akses) memuat kontrol centang/hapus semua per kolom & per aksi
        $manager = User::create([
            'name' => 'Manajer Akses Matrix',
            'username' => 'mgrakses1',
            'email' => 'mgrakses1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);

        $this->actingAs($manager)
            ->get(route('pengaturan.index', ['tab' => 'akses']))
            ->assertOk()
            ->assertSee('data-role-master=', false)
            ->assertSee('data-role-ability-master=', false)
            ->assertSee('data-user-mod-master=', false)
            ->assertSee('toggleRoleColumn(', false);
    }

    public function test_catatan_akun_module_encrypted_vault_ckeditor_katex_permissions_and_reset(): void
    {
        $manager = User::create([
            'name' => 'Manajer Catatan Test',
            'username' => 'mgrcat1',
            'email' => 'mgrcat1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
        $kasir = User::create([
            'name' => 'Kasir Non Catatan',
            'username' => 'kasircat1',
            'email' => 'kasircat1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('Kasir123!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        // Kasir terkunci default (403) demi keamanan kredensial akun portal koperasi
        $this->actingAs($kasir)->get(route('catatan-akun.index'))->assertStatus(403);
        $this->actingAs($kasir)->get(route('catatan-akun.create'))->assertStatus(403);

        // Manajer dapat membuka halaman daftar (KaTeX) dan halaman tambah terpisah (CKEditor 5 Superbuild full toolbar + KaTeX)
        $this->actingAs($manager)
            ->get(route('catatan-akun.index'))
            ->assertOk()
            ->assertSee('Catatan &amp; Akun', false)
            ->assertSee(route('catatan-akun.create', ['type' => 'catatan']), false)
            ->assertSee(route('catatan-akun.create', ['type' => 'akun']), false)
            ->assertSee('auto-render.min.js', false);

        $this->actingAs($manager)
            ->get(route('catatan-akun.create', ['type' => 'catatan']))
            ->assertOk()
            ->assertSee('super-build/ckeditor.js', false)
            ->assertSee('shouldNotGroupWhenFull', false)
            ->assertSee('sourceEditing', false)
            ->assertSee('uploadImage', false)
            ->assertSee('insertTable', false)
            ->assertSee('fontColor', false)
            ->assertSee('auto-render.min.js', false);

        // 1. Tambah tipe Catatan dengan rumus LaTeX ($...$ & $$...$$) + sanitasi XSS
        $this->post(route('catatan-akun.store'), [
            'type' => 'catatan',
            'title' => 'Rumus Hitung SHU & Margin',
            'short_description' => 'Panduan rumus SHU anggota & margin gerai',
            'content' => '<p>Rumus inline $E=mc^2$ dan blok:</p><p>$$\\text{Margin} = \\frac{Jual - HPP}{Jual} \\times 100\\%$$</p><script>alert(1)</script>',
        ])->assertRedirect(route('catatan-akun.index'))->assertSessionHas('success');

        $noteItem = \App\Models\NoteAccount::where('title', 'Rumus Hitung SHU & Margin')->firstOrFail();
        $this->assertSame('catatan', $noteItem->type);
        $this->assertStringContainsString('$E=mc^2$', (string) $noteItem->content);
        $this->assertStringNotContainsString('<script>', (string) $noteItem->content);

        // 2. Tambah tipe Akun dengan password terenkripsi
        $secretPwd = 'RahasiaSimkopdes!99';
        $this->post(route('catatan-akun.store'), [
            'type' => 'akun',
            'title' => 'Akun Portal SIMKOPDES',
            'short_description' => 'https://simkopdes.kemenkop.go.id',
            'username' => 'kdkmp_lawatan_01',
            'password' => $secretPwd,
        ])->assertRedirect(route('catatan-akun.index'))->assertSessionHas('success');

        $accItem = \App\Models\NoteAccount::where('title', 'Akun Portal SIMKOPDES')->firstOrFail();
        $rawDbPassword = (string) \Illuminate\Support\Facades\DB::table('notes_accounts')->where('id', $accItem->id)->value('password');
        $this->assertNotSame($secretPwd, $rawDbPassword);
        $this->assertSame($secretPwd, $accItem->password);

        // Halaman daftar tidak membocorkan password plaintext secara langsung
        $this->get(route('catatan-akun.index', ['type' => 'akun']))
            ->assertOk()
            ->assertSee('Akun Portal SIMKOPDES')
            ->assertSee('kdkmp_lawatan_01')
            ->assertDontSee($secretPwd);

        // Halaman edit terpisah dapat dibuka untuk Akun maupun Catatan
        $this->get(route('catatan-akun.edit', $accItem))
            ->assertOk()
            ->assertSee('Akun Portal SIMKOPDES')
            ->assertSee('kdkmp_lawatan_01')
            ->assertDontSee($secretPwd);

        $this->get(route('catatan-akun.edit', $noteItem))
            ->assertOk()
            ->assertSee('Rumus Hitung SHU &amp; Margin', false)
            ->assertSee('super-build/ckeditor.js', false);

        // Reveal endpoint & Detail endpoint mengembalikan password terdekripsi untuk pengguna berwenang
        $this->postJson(route('catatan-akun.reveal', $accItem))
            ->assertOk()
            ->assertJsonPath('password', $secretPwd);

        $this->getJson(route('catatan-akun.detail', $noteItem))
            ->assertOk()
            ->assertJsonPath('item.type', 'catatan');

        // Edit tanpa mengubah password tetap mempertahankan password lama
        $this->put(route('catatan-akun.update', $accItem), [
            'type' => 'akun',
            'title' => 'Akun Portal SIMKOPDES Updated',
            'short_description' => 'https://simkopdes.kemenkop.go.id',
            'username' => 'kdkmp_lawatan_02',
            'password' => '',
        ])->assertRedirect(route('catatan-akun.index'));
        $this->assertSame($secretPwd, $accItem->fresh()->password);

        // Log aktivitas mencatat aksi tanpa membocorkan plaintext password
        $this->assertDatabaseHas('user_activity_logs', [
            'action' => 'TAMBAH_CATATAN_AKUN',
            'module' => 'Catatan & Akun',
        ]);
        $logText = (string) \App\Models\UserActivityLog::where('module', 'Catatan & Akun')->pluck('description')->implode(' ');
        $this->assertStringNotContainsString($secretPwd, $logText);

        // Reset Total Koperasi Baru membersihkan notes_accounts agar akun koperasi lama tidak terbawa
        app(\App\Services\DataResetService::class)->resetForFreshCooperative($manager);
        $this->assertSame(0, \App\Models\NoteAccount::count());
    }

    public function test_catatan_akun_telegram_inline_images_realtime_delete_sync_and_a4_print(): void
    {
        $manager = User::create([
            'name' => 'Manajer Media Catatan',
            'username' => 'mgrmedia1',
            'email' => 'mgrmedia1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('RahasiaMedia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);

        app(\App\Services\DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '123456:TEST_TOKEN_CATATAN',
            'telegram_chat_id' => '-10099887766',
            'kop_surat_header' => 'KOPERASI DESA MERAH PUTIH LAWATAN',
            'gerai_kabupaten_nama' => 'Kabupaten Tegal',
        ], 'telegram');

        $seq = 0;
        $deletedMessageIds = [];

        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $req) use (&$seq, &$deletedMessageIds) {
            $url = $req->url();
            if (str_contains($url, '/sendPhoto')) {
                $seq++;

                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => [
                        'message_id' => 500 + $seq,
                        'photo' => [
                            ['file_id' => 'TG_NOTE_IMG_'.$seq, 'file_size' => 12000 + $seq],
                        ],
                    ],
                ], 200);
            }
            if (str_contains($url, '/getFile')) {
                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => ['file_path' => 'photos/note_chart.jpg'],
                ], 200);
            }
            if (str_contains($url, '/file/bot')) {
                return \Illuminate\Support\Facades\Http::response('FAKE_JPEG_STREAM_BYTES', 200);
            }
            if (str_contains($url, '/deleteMessage')) {
                $msgId = (int) ($req['message_id'] ?? 0);
                $deletedMessageIds[] = $msgId;
                // Simulasikan pesan >48 jam gagal hapus di Telegram untuk msgId 502 (tetap tidak gagalkan app)
                if ($msgId === 502) {
                    return \Illuminate\Support\Facades\Http::response([
                        'ok' => false,
                        'description' => "Bad Request: message can't be deleted",
                    ], 400);
                }

                return \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => true], 200);
            }

            return \Illuminate\Support\Facades\Http::response(['ok' => true], 200);
        });

        $this->actingAs($manager);

        // 1. Upload 2 gambar inline via endpoint Custom Upload Adapter CKEditor
        $img1 = \Illuminate\Http\UploadedFile::fake()->image('diagram1.jpg', 1800, 1200);
        $img2 = \Illuminate\Http\UploadedFile::fake()->image('diagram2.png', 1600, 900);

        $up1 = $this->post(route('catatan-akun.upload-image'), ['upload' => $img1])
            ->assertOk()
            ->assertJsonPath('file_id', 'TG_NOTE_IMG_1')
            ->assertJsonPath('message_id', 501);
        $this->assertLessThanOrEqual(1048576, (int) $up1->json('file_size'));

        $up2 = $this->post(route('catatan-akun.upload-image'), ['upload' => $img2])
            ->assertOk()
            ->assertJsonPath('file_id', 'TG_NOTE_IMG_2')
            ->assertJsonPath('message_id', 502);

        // Proxy /media/telegram/{file_id} langsung bisa memuat gambar pre-save dari Telegram
        $this->get(route('media.telegram', 'TG_NOTE_IMG_1'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // 2. Simpan catatan dengan kedua gambar dan rumus KaTeX
        $this->post(route('catatan-akun.store'), [
            'type' => 'catatan',
            'title' => 'SOP Foto Rak & Margin',
            'short_description' => 'Panduan visual penataan stok subsidi',
            'content' => '<p>Rumus $M = J - B$</p><figure class="image"><img src="/media/telegram/TG_NOTE_IMG_1"></figure><figure class="image"><img src="/media/telegram/TG_NOTE_IMG_2"></figure>',
            'attachments_json' => json_encode([
                $up1->json(),
                $up2->json(),
            ]),
        ])->assertRedirect(route('catatan-akun.index'));

        $note = \App\Models\NoteAccount::where('title', 'SOP Foto Rak & Margin')->firstOrFail();
        $this->assertCount(2, $note->attachments);
        $this->assertSame(12001 + 12002, $note->total_attachment_size);

        // 3. Diagnostik Storage & Telegram mencatat lampiran gambar notes_accounts
        $diagStats = app(\App\Services\StorageDiagnosticService::class)->getTelegramArchiveStats();
        $this->assertGreaterThanOrEqual(2, $diagStats['operational_count']);
        $this->assertGreaterThanOrEqual(24003, $diagStats['operational_bytes']);

        // 4. Real-time delete gambar pertama via endpoint /catatan-akun/delete-image
        $this->postJson(route('catatan-akun.delete-image'), [
            'file_id' => 'TG_NOTE_IMG_1',
            'message_id' => 501,
            'note_id' => $note->id,
        ])->assertOk()->assertJsonPath('deleted_count', 1);

        $this->assertContains(501, $deletedMessageIds);
        $this->assertCount(1, $note->fresh()->attachments);
        $this->assertSame(12002, $note->fresh()->total_attachment_size);

        // 5. Upload gambar ke-3, edit catatan sehingga TG_NOTE_IMG_2 dibuang dari konten -> pengaman ganda server auto-delete
        $img3 = \Illuminate\Http\UploadedFile::fake()->image('diagram3.jpg', 900, 600);
        $up3 = $this->post(route('catatan-akun.upload-image'), ['upload' => $img3])
            ->assertOk()
            ->assertJsonPath('file_id', 'TG_NOTE_IMG_3');

        $this->put(route('catatan-akun.update', $note), [
            'type' => 'catatan',
            'title' => 'SOP Foto Rak & Margin Final',
            'short_description' => 'Revisi gambar terbaru',
            'content' => '<p>Rumus $$M = J - B$$</p><img src="/media/telegram/TG_NOTE_IMG_3">',
            'attachments_json' => json_encode([$note->fresh()->attachments[0], $up3->json()]),
        ])->assertRedirect(route('catatan-akun.index'));

        $this->assertContains(502, $deletedMessageIds);
        $note->refresh();
        $this->assertCount(1, $note->attachments);
        $this->assertSame('TG_NOTE_IMG_3', $note->attachments[0]['file_id']);
        $this->assertSame(12003, $note->total_attachment_size);

        // 6. Cetak A4 Ber-Kop Resmi untuk Catatan (HTML + KaTeX + gambar Telegram) & Akun (password tersensor default)
        $this->get(route('catatan-akun.print', $note))
            ->assertOk()
            ->assertSee('KOPERASI DESA MERAH PUTIH LAWATAN')
            ->assertSee('SOP Foto Rak &amp; Margin Final', false)
            ->assertSee('/media/telegram/TG_NOTE_IMG_3')
            ->assertSee('auto-render.min.js', false);

        $secretPrintPwd = 'SandiPortalPrint!2026';
        $this->post(route('catatan-akun.store'), [
            'type' => 'akun',
            'title' => 'Portal Pertamina Merchant',
            'short_description' => 'https://merchant.pertamina.co.id',
            'username' => 'agen_lawatan',
            'password' => $secretPrintPwd,
        ])->assertRedirect(route('catatan-akun.index'));
        $akun = \App\Models\NoteAccount::where('title', 'Portal Pertamina Merchant')->firstOrFail();

        $this->get(route('catatan-akun.print', $akun))
            ->assertOk()
            ->assertSee('KOPERASI DESA MERAH PUTIH LAWATAN')
            ->assertSee('agen_lawatan')
            ->assertSee('••••••••')
            ->assertDontSee($secretPrintPwd);

        $this->get(route('catatan-akun.print', ['noteAccount' => $akun, 'show_password' => 1]))
            ->assertOk()
            ->assertSee($secretPrintPwd);

        // 7. Hapus Catatan menghapus sisa foto di Telegram Cloud (503) dan menurunkan statistik Diagnostic
        $this->delete(route('catatan-akun.destroy', $note))
            ->assertRedirect(route('catatan-akun.index'));
        $this->assertContains(503, $deletedMessageIds);
        $this->assertDatabaseMissing('notes_accounts', ['id' => $note->id]);

        $afterStats = app(\App\Services\StorageDiagnosticService::class)->getTelegramArchiveStats();
        $this->assertLessThan($diagStats['operational_bytes'], $afterStats['operational_bytes']);
    }

    public function test_public_portal_toggle_8_submodules_telegram_antiddos_stock_about_storage_and_reset(): void
    {
        $manager = User::create([
            'name' => 'Manajer Portal Publik',
            'username' => 'mgrportal1',
            'email' => 'mgrportal1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('PortalPass!123'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);

        $unitPcs = \App\Models\Unit::create(['nama' => 'Pieces', 'kode' => 'Pcs', 'is_active' => true]);

        app(\App\Services\DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '123456:TEST_TOKEN_PORTAL',
            'telegram_chat_id' => '-10088776655',
            'gerai_name' => 'KDKMP Lawatan Sejahtera',
            'badan_hukum' => 'AHU-00998877.AH.01.26.TAHUN 2026',
            'telepon_wa' => '081234567890',
            'gerai_lat' => '-6.915230',
            'gerai_lng' => '109.113410',
            'gerai_polygon_geojson' => '{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Polygon","coordinates":[[[109.113, -6.915],[109.114,-6.915],[109.114,-6.916],[109.113,-6.916],[109.113,-6.915]]]}}]}',
        ], 'portal');

        // 1. Bawaan OFF: '/' tampil Jam WIB + Buku Tamu internal; rute publik redirect ke /login (guest) & /dashboard (auth)
        $this->assertSame('0', kdkmp_setting('enable_public_portal', '0'));
        $this->get('/')->assertOk()->assertSee('KDKMP MONITORING');
        $this->get('/tentang')->assertRedirect(route('login'));
        $this->get('/stok')->assertRedirect(route('login'));
        $this->get('/artikel')->assertRedirect(route('login'));
        $this->get('/buku-tamu')->assertRedirect(route('login'));

        $this->actingAs($manager);
        $this->get('/tentang')->assertRedirect(route('dashboard'));
        $this->get(route('portal.banners.index'))->assertOk()->assertSee('NONAKTIF');

        // Mock Telegram Bot API
        $tgSeq = 0;
        $deletedMsgs = [];
        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $req) use (&$tgSeq, &$deletedMsgs) {
            $url = $req->url();
            if (str_contains($url, '/sendPhoto') || str_contains($url, '/sendDocument')) {
                $tgSeq++;
                $isDoc = str_contains($url, '/sendDocument');

                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => array_merge([
                        'message_id' => 900 + $tgSeq,
                    ], $isDoc
                        ? ['document' => ['file_id' => 'TG_PORTAL_DOC_'.$tgSeq, 'file_size' => 15000 + $tgSeq]]
                        : ['photo' => [['file_id' => 'TG_PORTAL_IMG_'.$tgSeq, 'file_size' => 11000 + $tgSeq]]]),
                ], 200);
            }
            if (str_contains($url, '/getFile')) {
                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => ['file_path' => 'documents/portal_file.jpg'],
                ], 200);
            }
            if (str_contains($url, '/file/bot')) {
                return \Illuminate\Support\Facades\Http::response('PORTAL_STREAM_BYTES', 200);
            }
            if (str_contains($url, '/deleteMessage')) {
                $deletedMsgs[] = (int) ($req['message_id'] ?? 0);

                return \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => true], 200);
            }

            return \Illuminate\Support\Facades\Http::response(['ok' => true], 200);
        });

        // 2. Banner Beranda (disk hosting public/uploads/banners/) + Draft -> Published
        $bannerImg = \Illuminate\Http\UploadedFile::fake()->image('hero.jpg', 1440, 480);
        $this->post(route('portal.banners.store'), [
            'title' => 'Banner Promo Sembako',
            'subtitle' => 'Harga koperasi untuk warga desa',
            'sort_order' => 1,
            'status' => 'draft',
            'image' => $bannerImg,
        ])->assertRedirect(route('portal.banners.index'));

        $banner = \App\Models\PortalBanner::firstOrFail();
        $this->assertFileExists(public_path($banner->image_path));
        $this->post(route('portal.banners.toggle', $banner))->assertRedirect();
        $this->assertTrue($banner->fresh()->isPublished());

        // 3. Artikel Publik (CKEditor inline image Telegram + KaTeX + Draft vs Published + hits)
        $inlineImg = \Illuminate\Http\UploadedFile::fake()->image('grafik.jpg', 1200, 800);
        $upRes = $this->post(route('portal.articles.upload-image'), ['upload' => $inlineImg])->assertOk();
        $inlineFid = $upRes->json('file_id');

        $this->post(route('portal.articles.store'), [
            'title' => 'Panduan SHU Anggota 2026',
            'excerpt' => 'Cara menghitung pembagian SHU tahunan',
            'content' => '<p>Rumus $$SHU = \\frac{B}{T} \\times A$$</p><img src="/portal/media/'.$inlineFid.'">',
            'status' => 'draft',
            'thumbnail' => \Illuminate\Http\UploadedFile::fake()->image('thumb.jpg', 800, 500),
            'attachments_json' => json_encode([$upRes->json()]),
        ])->assertRedirect(route('portal.articles.index'));

        $article = \App\Models\PortalArticle::where('slug', 'panduan-shu-anggota-2026')->firstOrFail();
        $this->assertSame('draft', $article->status);

        // 4. Infografis, Pusat Unduhan (Telegram doc), Testimoni, Struktur & Employee flag, FAQ
        $this->post(route('portal.infographics.store'), [
            'title' => 'Cara Pesan Pupuk Subsidi',
            'category' => 'panduan_layanan',
            'status' => 'published',
            'image' => \Illuminate\Http\UploadedFile::fake()->image('info.jpg', 900, 1200),
        ])->assertRedirect(route('portal.infographics.index'));

        $this->post(route('portal.downloads.store'), [
            'title' => 'Formulir Pendaftaran Anggota',
            'category' => 'formulir',
            'source_type' => 'telegram',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('formulir_anggota.pdf', "%PDF-1.4\n% KDKMP Formulir Test\n".str_repeat('A', 2600000)),
            'status' => 'published',
        ])->assertRedirect(route('portal.downloads.index'));
        $download = \App\Models\PortalDownload::firstOrFail();

        $this->post(route('portal.testimonials.store'), [
            'name' => 'Pak Slamet',
            'role_label' => 'Petani Desa',
            'quote' => 'Pelayanan pupuk dan sembako sangat transparan!',
            'rating' => 5,
            'status' => 'published',
        ])->assertRedirect(route('portal.testimonials.index'));

        $this->post(route('portal.about.structure.store'), [
            'name' => 'H. Ahmad',
            'position' => 'Ketua Pengurus',
            'group_type' => 'pengurus',
            'sort_order' => 1,
        ])->assertRedirect(route('portal.about.index'));

        $empHidden = \App\Models\Employee::create([
            'no_pegawai' => 'EMP-901',
            'jabatan' => 'Kasir',
            'is_active' => true,
            'show_on_public_portal' => false,
            'nik_encrypted' => 'enc',
            'nik_hash' => 'h1',
            'nik_masked' => '3328***',
            'nama_lengkap' => 'Siti Rahasia',
            'jenis_kelamin' => 'Perempuan',
            'agama' => 'Islam',
        ]);
        $empVisible = \App\Models\Employee::create([
            'no_pegawai' => 'EMP-902',
            'jabatan' => 'Pramuniaga',
            'is_active' => true,
            'show_on_public_portal' => true,
            'nik_encrypted' => 'enc2',
            'nik_hash' => 'h2',
            'nik_masked' => '3328***',
            'nama_lengkap' => 'Budi Publik',
            'jenis_kelamin' => 'Laki-laki',
            'agama' => 'Islam',
        ]);
        $empVisibleFirst = \App\Models\Employee::create([
            'no_pegawai' => 'EMP-903',
            'jabatan' => 'Manajer Operasional',
            'is_active' => true,
            'show_on_public_portal' => true,
            'nik_encrypted' => 'enc3',
            'nik_hash' => 'h3',
            'nik_masked' => '3328***',
            'nama_lengkap' => 'Zaki Pertama',
            'jenis_kelamin' => 'Laki-laki',
            'agama' => 'Islam',
        ]);

        $this->post(route('portal.about.employee-order'), [
            'orders' => [
                $empVisibleFirst->id => 1,
                $empVisible->id => 2,
            ],
        ])->assertRedirect(route('portal.about.index'));

        $this->post(route('portal.about.profile.save'), [
            'portal_vision' => 'Menjadi koperasi desa modern terpercaya.',
            'portal_mission' => "1. Menyediakan kebutuhan pokok sehari-hari bagi warga desa.\n2. Berperan aktif sebagai mitra offtaker hasil panen petani.",
            'portal_show_pengawas' => '1',
            'portal_show_pengurus' => '1',
            'portal_show_karyawan' => '1',
        ])->assertRedirect(route('portal.about.index'));

        $this->post(route('portal.faqs.store'), [
            'question' => 'Bagaimana jam buka gerai?',
            'answer' => 'Buka setiap hari kerja pukul 08.00 - 17.00 WIB.',
            'status' => 'published',
        ])->assertRedirect(route('portal.faqs.index'));

        // Produk stok publik (acuan stok_jual + stok_gudang tanpa angka stok eksak, dengan & tanpa foto)
        $prodPhotoRel = 'uploads/produk/test_beras_portal.jpg';
        if (! is_dir(public_path('uploads/produk'))) {
            @mkdir(public_path('uploads/produk'), 0755, true);
        }
        file_put_contents(public_path($prodPhotoRel), 'FAKE_PROD_IMG');

        \App\Models\Product::create([
            'sku' => 'PRD-PUB-01',
            'nama' => 'Beras SPHP 5 Kg',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'is_subsidi' => true,
            'unit_id' => $unitPcs->id,
            'harga_jual' => 62500,
            'stok_gudang' => 47,
            'stok_jual' => 11,
            'stok_kritis' => 5,
            'photos' => [['local_path' => $prodPhotoRel]],
            'is_active' => true,
        ]);

        \App\Models\Product::create([
            'sku' => 'PRD-PUB-02',
            'nama' => 'Gula Pasir 1 Kg',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Kategori Kosong',
            'is_subsidi' => false,
            'unit_id' => $unitPcs->id,
            'harga_jual' => 17500,
            'stok_gudang' => 0,
            'stok_jual' => 0,
            'stok_kritis' => 5,
            'photos' => [],
            'is_active' => true,
        ]);

        // Produk Non-Subsidi dengan stok_jual minus (-5) tetapi stok_gudang masih > 0 (3)
        // Wajib tetap tampil dan tidak keliru berlabel "Habis" (badge pakai max(0, stok_jual) + max(0, stok_gudang))
        \App\Models\Product::create([
            'sku' => 'PRD-PUB-03',
            'nama' => 'Minyak Goreng 1 Liter',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'is_subsidi' => false,
            'unit_id' => $unitPcs->id,
            'harga_jual' => 16000,
            'stok_gudang' => 3,
            'stok_jual' => -5,
            'stok_kritis' => 5,
            'photos' => [],
            'is_active' => true,
        ]);

        // 5. Aktifkan Saklar Master Portal Publik -> ON
        $this->post(route('pengaturan.general'), [
            'group' => 'portal',
            'public_portal_toggle_present' => '1',
            'settings' => ['enable_public_portal' => '1'],
        ])->assertRedirect();
        $this->assertSame('1', kdkmp_setting('enable_public_portal'));

        // Uji akses sebagai Pengunjung Umum (Guest)
        auth()->logout();

        // Draft article 404 untuk guest, published 200
        $this->get('/artikel/'.$article->slug)->assertStatus(404);
        $this->get('/portal/media/'.$inlineFid)->assertStatus(404);

        $article->update(['status' => 'published', 'published_at' => now()]);

        $homeResp = $this->get('/');
        $homeResp->assertOk()
            ->assertSee('Banner Promo Sembako')
            ->assertSee('Beras SPHP 5 Kg')
            ->assertSee('Minyak Goreng 1 Liter')
            ->assertDontSee('Gula Pasir 1 Kg')
            ->assertSee('test_beras_portal.jpg')
            ->assertSee('>Subsidi<', false)
            ->assertSee('>Non-Subsidi<', false)
            ->assertDontSee('>Habis<', false)
            ->assertSee('Panduan SHU Anggota 2026')
            ->assertSee('Pak Slamet')
            ->assertDontSee('Buku Tamu')
            ->assertSee('Masuk Sistem');

        // Halaman Tentang (GeoJSON + Pengurus + Karyawan show_on_public_portal, TANPA NIB/NPWP & TANPA Siti Rahasia)
        $aboutResp = $this->get('/tentang');
        $aboutResp->assertOk()
            ->assertSee('KDKMP Lawatan Sejahtera')
            ->assertSee('H. Ahmad')
            ->assertSee('Zaki Pertama')
            ->assertSee('Budi Publik')
            ->assertSeeInOrder(['Zaki Pertama', 'Budi Publik'])
            ->assertSee('<ol class="list-decimal', false)
            ->assertSee('<li class="pl-1">Menyediakan kebutuhan pokok sehari-hari bagi warga desa.</li>', false)
            ->assertSee('<li class="pl-1">Berperan aktif sebagai mitra offtaker hasil panen petani.</li>', false)
            ->assertDontSee('1. Menyediakan')
            ->assertDontSee('Siti Rahasia')
            ->assertDontSee('NPWP')
            ->assertSee('portal-about-map', false)
            ->assertSee('109.113', false);

        $this->get('/portal/media/karyawan/'.$empHidden->id)->assertStatus(404);

        // Halaman Stok Publik hanya menampilkan barang tersedia (stok_jual > 0 OR stok_gudang > 0) + tag Subsidi/Non-Subsidi + foto (tanpa angka stok eksak)
        $this->get('/stok')
            ->assertOk()
            ->assertSee('Beras SPHP 5 Kg')
            ->assertSee('Minyak Goreng 1 Liter')
            ->assertSee('test_beras_portal.jpg')
            ->assertDontSee('Gula Pasir 1 Kg')
            ->assertDontSee('Kategori Kosong')
            ->assertSee('>Subsidi<', false)
            ->assertSee('>Non-Subsidi<', false)
            ->assertSee('Tersedia')
            ->assertSee('Stok Menipis')
            ->assertDontSee('>Habis<', false)
            ->assertDontSee('>58<', false)
            ->assertDontSee('47 + 11');

        $this->get('/stok?subsidi=subsidi')
            ->assertOk()
            ->assertSee('Beras SPHP 5 Kg')
            ->assertDontSee('Minyak Goreng 1 Liter')
            ->assertDontSee('Gula Pasir 1 Kg');

        $this->get('/stok?subsidi=non_subsidi')
            ->assertOk()
            ->assertSee('Minyak Goreng 1 Liter')
            ->assertDontSee('Beras SPHP 5 Kg')
            ->assertDontSee('Gula Pasir 1 Kg');

        // Halaman Infografis & Lightbox Zoom
        $this->get('/infografis')
            ->assertOk()
            ->assertSee('Cara Pesan Pupuk Subsidi')
            ->assertSee('x-data="{}"', false)
            ->assertSee('kdkmp-lightbox', false)
            ->assertSee('openLightbox', false)
            ->assertSee('@click.stop', false)
            ->assertSee('Perbesar', false);

        // Buku Tamu: guest redirect ke /login (GET maupun POST) dan menu tidak muncul; setelah login baru muncul
        $this->get('/buku-tamu')->assertRedirect(route('login'));
        $this->post(route('buku-tamu.store'), ['guest_name' => 'Anon', 'purpose' => 'Test'])->assertRedirect(route('login'));
        $this->actingAs($manager)->get('/')->assertOk()->assertSee('Buku Tamu');
        $this->actingAs($manager)->get('/buku-tamu')->assertOk()->assertSee('Buku Tamu');

        // Saklar On/Off Tampilan Stok Publik di /master & Portal Admin
        $this->actingAs($manager)->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertSee(route('portal.toggle-stock'), false);
        $this->actingAs($manager)->post(route('portal.toggle-stock'))->assertRedirect();
        $this->assertSame('0', kdkmp_setting('portal_show_public_stock'));

        auth()->logout();
        $this->get('/stok')->assertRedirect(route('home'));
        $this->get('/')->assertOk()
            ->assertDontSee('Ketersediaan Barang Gerai')
            ->assertDontSee('Cek Ketersediaan Stok');

        // Nyalakan kembali stok publik sebelum test akhir
        $this->actingAs($manager)->post(route('portal.toggle-stock'))->assertRedirect();
        $this->assertSame('1', kdkmp_setting('portal_show_public_stock'));
        @unlink(public_path($prodPhotoRel));
        auth()->logout();

        // Artikel publik + KaTeX + views_count unik per sesi + proxy media
        $this->get('/artikel/'.$article->slug)
            ->assertOk()
            ->assertSee('Panduan SHU Anggota 2026')
            ->assertSee('auto-render.min.js', false);
        $this->get('/artikel/'.$article->slug)->assertOk();
        $this->assertSame(1, (int) $article->fresh()->views_count);
        $this->get('/portal/media/'.$inlineFid)->assertOk();

        // Download Telegram Proxy menaikkan download_count & Content-Disposition attachment
        $this->get('/download/telegram/'.$download->file_id)
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="formulir_anggota.pdf"');
        $this->assertSame(1, (int) $download->fresh()->download_count);

        // 6. Uji 5 Lapis Anti-DDoS Form Kritik & Saran
        $trapHtml = $homeResp->getContent();
        preg_match('/name="_pt_trap"\s+value="([^"]+)"/', $trapHtml, $mTrap);
        $trapToken = $mTrap[1] ?? '';
        $captchaAns = (int) session('portal_feedback_captcha.answer');

        // Lapis 3: Time-Trap < 3 detik ditolak
        $this->post('/kritik-saran', [
            '_pt_trap' => $trapToken,
            'name' => 'Bot Cepat',
            'email' => 'bot@example.com',
            'category' => 'Saran',
            'message' => 'Pesan uji terlalu cepat dikirim.',
            'captcha_answer' => $captchaAns,
        ])->assertSessionHasErrors('captcha_answer');

        // Travel +4 detik agar Time-Trap lolos
        $this->travel(4)->seconds();

        // Lapis 2: Honeypot terisi ditolak diam-diam tanpa simpan ke DB
        $this->post('/kritik-saran', [
            '_pt_trap' => $trapToken,
            'hp_website_url' => 'https://spam.bot',
            'name' => 'Spam Bot',
            'email' => 'spam@example.com',
            'category' => 'Kritik',
            'message' => 'Pesan spam honeypot harus ditolak diam.',
            'captcha_answer' => (int) session('portal_feedback_captcha.answer'),
        ])->assertRedirect();
        $this->assertSame(0, \App\Models\PortalFeedback::count());

        // Kiriman valid ke-1 & ke-2 masuk DB; kiriman ke-3 dalam 10 menit kena 429
        for ($n = 1; $n <= 2; $n++) {
            $freshHome = $this->get('/')->getContent();
            preg_match('/name="_pt_trap"\s+value="([^"]+)"/', $freshHome, $mm);
            $this->travel(4)->seconds();
            $this->post('/kritik-saran', [
                '_pt_trap' => $mm[1],
                'name' => "Warga Valid {$n}",
                'email' => "warga{$n}@example.com",
                'category' => 'Saran',
                'message' => "Saran membangun gerai koperasi ke-{$n} sangat membantu.",
                'captcha_answer' => (int) session('portal_feedback_captcha.answer'),
            ])->assertRedirect();
        }
        $this->assertSame(2, \App\Models\PortalFeedback::count());

        $this->post('/kritik-saran', [
            '_pt_trap' => $trapToken,
            'name' => 'Flooder',
            'email' => 'flood@example.com',
            'category' => 'Kritik',
            'message' => 'Kiriman ketiga melebihi batas 2 per 10 menit.',
            'captcha_answer' => (int) session('portal_feedback_captcha.answer'),
        ])->assertStatus(429);

        // 7. Diagnostik Storage & Reset Data + Panduan Penggunaan
        $this->actingAs($manager);
        $diag = app(\App\Services\StorageDiagnosticService::class);
        $dirStats = collect($diag->getDirectoryBreakdown())->keyBy('key');
        $this->assertGreaterThanOrEqual(1, $dirStats['banners']['files']);
        $tgStats = $diag->getTelegramArchiveStats();
        $this->assertGreaterThanOrEqual(4, $tgStats['operational_count']);

        $this->get(route('panduan.index'))
            ->assertOk()
            ->assertSee('Portal Publik');

        // Reset Total Koperasi Baru membersihkan semua tabel portal, banner fisik, dan memulihkan saklar OFF
        // Pastikan public_path() terisolasi sehingga file banner asli di base_path('public/uploads') tidak ikut terhapus saat test
        $this->assertNotSame(base_path('public'), public_path());
        $this->assertStringContainsString('framework/testing/public', str_replace('\\', '/', public_path()));
        $bannerAbsPath = public_path($banner->image_path);
        app(\App\Services\DataResetService::class)->resetForFreshCooperative($manager);

        $this->assertFileDoesNotExist($bannerAbsPath);
        $this->assertSame(0, \App\Models\PortalBanner::count());
        $this->assertSame(0, \App\Models\PortalArticle::count());
        $this->assertSame(0, \App\Models\PortalFeedback::count());
        $this->assertSame('0', kdkmp_setting('enable_public_portal'));
        $this->assertFalse((bool) $empVisible->fresh()->show_on_public_portal);
    }

    public function test_product_category_crud_sync_and_public_portal_relation(): void
    {
        $manager = User::create([
            'name' => 'Manajer Kategori Test',
            'username' => 'mgrcat1',
            'email' => 'mgrcat1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('RahasiaCat123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);

        // 1. Kategori default tersedia dari migration + seeder
        foreach (Product::CATEGORIES as $defaultCat) {
            $this->assertDatabaseHas('product_categories', ['nama' => $defaultCat]);
        }

        $this->actingAs($manager);
        $this->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertSee('Kelola Kategori');

        // 2. Tambah kategori baru: Obat-obatan & Alat Tulis Kantor
        $this->post(route('master.kategori-produk.store'), [
            'nama' => 'Obat-obatan',
            'keterangan' => 'Obat bebas dan perlengkapan P3K desa',
            'sort_order' => 7,
            'is_active' => '1',
            'redirect_tab' => 'produk',
        ])->assertRedirect(route('master.index', ['tab' => 'produk']));

        $this->post(route('master.kategori-produk.store'), [
            'nama' => 'Alat Tulis Kantor',
            'sort_order' => 8,
            'is_active' => '1',
            'redirect_tab' => 'pembayaran',
        ])->assertRedirect(route('master.index', ['tab' => 'pembayaran']));

        $obatCat = \App\Models\ProductCategory::where('nama', 'Obat-obatan')->firstOrFail();
        $atkCat = \App\Models\ProductCategory::where('nama', 'Alat Tulis Kantor')->firstOrFail();

        // 3. Buat produk dengan kategori baru Obat-obatan
        $unitPcs = Unit::where('kode', 'PCS')->firstOrFail();
        $this->post(route('master.produk.store'), [
            'sku' => 'OBT-001',
            'nama' => 'Paracetamol Strip 10 Tablet',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Obat-obatan',
            'unit_id' => $unitPcs->id,
            'harga_jual' => 6500,
            'stok_jual' => 24,
            'stok_kritis' => 5,
        ])->assertRedirect(route('master.index', ['tab' => 'produk']));

        $obatProd = Product::where('sku', 'OBT-001')->firstOrFail();
        $this->assertSame($obatCat->id, $obatProd->product_category_id);
        $this->assertSame('Obat-obatan', $obatProd->kategori_display);

        // 4. Relasi ke halaman publik (/ & /stok), Label Rak, Penjualan Barang, QC Kadaluwarsa, & Riwayat Barang
        app(\App\Services\DynamicConfigService::class)->setMany([
            'enable_public_portal' => '1',
            'portal_show_public_stock' => '1',
        ], 'portal');

        $this->get('/stok?kategori='.urlencode('Obat-obatan'))
            ->assertOk()
            ->assertSee('Paracetamol Strip 10 Tablet')
            ->assertSee('Obat-obatan');

        $this->get(route('master.produk.label-rak'))->assertOk()->assertSee('Obat-obatan');
        $this->get(route('penjualan.index', ['tab' => 'penjualan-barang']))->assertOk()->assertSee('Obat-obatan');
        $this->get(route('qc.index', ['tab' => 'kadaluwarsa']))->assertOk()->assertSee('Obat-obatan');
        $this->get(route('riwayat-barang.index'))->assertOk()->assertSee('Obat-obatan');

        // 5. Rename kategori -> otomatis sinkron ke produk & halaman publik /stok
        $this->put(route('master.kategori-produk.update', $obatCat), [
            'nama' => 'Obat-obatan & Kesehatan',
            'keterangan' => 'Obat bebas dan P3K',
            'sort_order' => 7,
            'is_active' => '1',
            'redirect_tab' => 'produk',
        ])->assertRedirect(route('master.index', ['tab' => 'produk']));

        $this->assertSame('Obat-obatan & Kesehatan', $obatProd->fresh()->kategori);
        $this->get('/stok?kategori='.urlencode('Obat-obatan & Kesehatan'))
            ->assertOk()
            ->assertSee('Paracetamol Strip 10 Tablet')
            ->assertSee('Obat-obatan &amp; Kesehatan', false);

        // 6. Proteksi hapus kategori yg masih dipakai produk vs hapus kategori kosong
        $this->delete(route('master.kategori-produk.destroy', $obatCat), [
            'redirect_tab' => 'produk',
        ])->assertSessionHas('warning');
        $this->assertDatabaseHas('product_categories', ['id' => $obatCat->id]);

        $this->delete(route('master.kategori-produk.destroy', $atkCat), [
            'redirect_tab' => 'pembayaran',
        ])->assertRedirect(route('master.index', ['tab' => 'pembayaran']))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('product_categories', ['id' => $atkCat->id]);

        // 7. Reset Total Koperasi Baru tetap mempertahankan Master Kategori Produk
        app(\App\Services\DataResetService::class)->resetForFreshCooperative($manager);
        $this->assertDatabaseHas('product_categories', ['nama' => 'Obat-obatan & Kesehatan']);
        $this->assertDatabaseHas('product_categories', ['nama' => 'Sembako']);
    }

    public function test_global_modal_ajax_preserves_errors_and_success_flash(): void
    {
        $manager = User::create([
            'name' => 'Manajer Modal Ajax',
            'username' => 'mgrmodal1',
            'email' => 'mgrmodal1@kdkmp.local',
            'password' => \Illuminate\Support\Facades\Hash::make('RahasiaModal123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);

        $this->actingAs($manager);
        $unitPcs = Unit::where('kode', 'PCS')->firstOrFail();

        // 1. Validasi standar ($request->validate) via Modal AJAX mengembalikan 422 JSON agar modal tetap terbuka
        $failValidation = $this->post(route('master.produk.store'), [
            'sku' => '',
            'nama' => '',
            'sumber_barang' => 'AGRINAS',
            'unit_id' => $unitPcs->id,
            'harga_jual' => -10,
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Kdkmp-Modal-Ajax' => '1',
        ]);
        $failValidation->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['sku', 'nama', 'harga_jual']]);

        // 2. Manual redirect->with('error', ...) (mis. duplikat referensi UMKM) diubah middleware menjadi 422 JSON
        $dupRef = $this->post(route('umkm.referensi.store', ['type' => 'classifications']), [
            'name' => 'Kuliner & Makanan Olahan', // Sudah ada di seeder
            'redirect_tab' => 'referensi',
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Kdkmp-Modal-Ajax' => '1',
        ]);
        $dupRef->assertStatus(422)
            ->assertJsonPath('ok', false);
        $this->assertStringContainsString('sudah ada', (string) $dupRef->json('message'));
        // Pastikan flash error sudah dibersihkan agar tidak muncul ganda pada GET berikutnya
        $this->assertFalse(session()->has('error'));

        // 3. Sukses via Modal AJAX mengembalikan JSON redirect & mempertahankan flash session('success') untuk halaman tujuan
        $okResp = $this->post(route('master.kategori-produk.store'), [
            'nama' => 'Produk Dingin & Frozen',
            'sort_order' => 15,
            'is_active' => '1',
            'redirect_tab' => 'produk',
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Kdkmp-Modal-Ajax' => '1',
        ]);
        $okResp->assertOk()
            ->assertJsonPath('ok', true);

        $redirectUrl = (string) $okResp->json('redirect');
        $this->assertStringContainsString('/master', $redirectUrl);
        $this->get($redirectUrl)
            ->assertOk()
            ->assertSee('Produk Dingin &amp; Frozen', false)
            ->assertSee('id="kdkmp-admin-sidebar-scroll"', false)
            ->assertSee('kdkmp_admin_sidebar_scroll_top', false)
            ->assertSee('data-sidebar-active="1"', false);

        // Saat berada di child route Portal & Beranda, submenu terbuka sejak render awal (tanpa x-cloak)
        $this->get(route('portal.banners.index'))
            ->assertOk()
            ->assertSee('<div x-show="open"  class="mt-1 ml-3 pl-2.5 border-l border-white/20 space-y-0.5">', false)
            ->assertSee('data-sidebar-active="1"', false);
    }

    public function test_catatan_akun_form_alignment_and_standardized_print_date_format(): void
    {
        $manager = User::factory()->create([
            'role_jabatan' => 'Manajer',
            'email' => 'manager-print-format@kdkmp.test',
        ]);

        app(\App\Services\DynamicConfigService::class)->set('gerai_kabupaten_nama', 'Kabupaten Tegal');

        $this->assertSame('12 Desember 2026', format_tanggal_id_lengkap('2026-12-12'));
        $this->assertSame('Kabupaten Tegal', kdkmp_kabupaten_kota());
        $this->assertSame('Kabupaten Tegal, 12 Desember 2026', kdkmp_tempat_tanggal_cetak('2026-12-12'));

        $this->actingAs($manager);

        // UI/UX form tambah akun: tombol Generate Password Kuat di atas panel dan kolom Username & Password sejajar
        $formHtml = $this->get(route('catatan-akun.create', ['type' => 'akun']))
            ->assertOk()
            ->getContent();

        $posHeader = strpos($formHtml, 'Generate Password Kuat');
        $posGrid = strpos($formHtml, 'grid md:grid-cols-2 gap-4 items-start');
        $posUser = strpos($formHtml, 'Username / Email / ID Login *');
        $posPass = strpos($formHtml, 'Password *');
        $this->assertNotFalse($posHeader);
        $this->assertNotFalse($posGrid);
        $this->assertNotFalse($posUser);
        $this->assertNotFalse($posPass);
        $this->assertTrue($posHeader < $posGrid && $posGrid < $posUser && $posUser < $posPass);

        $expectedPrefix = 'Kabupaten Tegal, ' . format_tanggal_id_lengkap(now((string) config('app.timezone', 'Asia/Jakarta')));

        $noteAccount = \App\Models\NoteAccount::query()->create([
            'type' => 'catatan',
            'title' => 'Catatan Format Tanggal Cetak',
            'content' => '<p>Uji cetak tanggal resmi.</p>',
            'created_by' => $manager->id,
            'updated_by' => $manager->id,
        ]);

        foreach ([
            route('catatan-akun.print', $noteAccount),
            route('umkm.pdf'),
            route('log-aktivitas.pdf'),
            route('panduan.pdf'),
            route('kop-surat.pdf'),
            route('laporan.pdf'),
            route('surat.print'),
            route('rak.display.print'),
            route('master.konsumen.print'),
            route('buku-tamu.print'),
            route('analisis-tiktok.print'),
            route('penjualan.barang.print'),
            route('penjualan.statistik.print'),
            route('penjualan.agrinas.pdf'),
        ] as $printUrl) {
            $this->get($printUrl)
                ->assertOk()
                ->assertSee($expectedPrefix);
        }
    }

    public function test_gemini_ai_foundation_encryption_models_test_quota_shutoff_and_guide(): void
    {
        $manager = User::factory()->create([
            'name' => 'Manajer KDKMP AI',
            'username' => 'manajer_ai',
            'role_jabatan' => 'Manajer',
            'email' => 'manager-ai@kdkmp.test',
        ]);
        $kasir = User::factory()->create([
            'name' => 'Kasir Biasa',
            'role_jabatan' => 'Kasir',
            'email' => 'kasir-ai@kdkmp.test',
        ]);

        // 1. Non-manajer wajib diblokir (403) pada seluruh rute Gemini AI & Panduan API Key
        $this->actingAs($kasir);
        $this->get(route('pengaturan.gemini-ai.index'))->assertForbidden();
        $this->post(route('pengaturan.gemini-ai.save'), [])->assertForbidden();
        $this->post(route('pengaturan.gemini-ai.models'), [])->assertForbidden();
        $this->post(route('pengaturan.gemini-ai.test'), [])->assertForbidden();
        $this->post(route('pengaturan.gemini-ai.reveal'), [])->assertForbidden();
        $this->delete(route('pengaturan.gemini-ai.delete-key'))->assertForbidden();
        $this->post(route('pengaturan.gemini-ai.reactivate'), [])->assertForbidden();
        $this->get(route('panduan.gemini'))->assertForbidden();
        $this->get(route('panduan.index'))
            ->assertOk()
            ->assertDontSee('Panduan API Gemini AI (Gratis)');

        // 2. Manajer dapat mengakses halaman Panduan API Gemini AI & Pengaturan AI beserta dropdown sidebar
        $this->actingAs($manager);
        $this->get(route('panduan.gemini'))
            ->assertOk()
            ->assertSee('https://aistudio.google.com/')
            ->assertSee('Free tier')
            ->assertSee('Create API key in new project')
            ->assertSee('AIzaSy')
            ->assertSee('15.00 WIB')
            ->assertSee('HH:MM');

        $this->get(route('pengaturan.gemini-ai.index'))
            ->assertOk()
            ->assertSee('Integrasi AI (Gemini)')
            ->assertSee('Muat Daftar Model Resmi')
            ->assertSee('Uji Coba Koneksi AI &amp; Database', false);

        // 3. Simpan API Key terenkripsi menggunakan Crypt::encryptString + reveal + pertahankan key saat kosong
        $sampleKey = 'AIzaSyDemoTestKeyForKdkmpMonitoring12345';
        $this->postJson(route('pengaturan.gemini-ai.save'), [
            'gemini_api_key' => $sampleKey,
            'gemini_model' => 'gemini-2.5-flash',
            'ai_enabled' => true,
            'ai_daily_request_limit' => 1000,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status.has_api_key', true)
            ->assertJsonPath('status.ai_enabled', true);

        $storedRow = \App\Models\AppSetting::where('key', 'gemini_api_key')->firstOrFail();
        $this->assertNotSame($sampleKey, $storedRow->value);
        $this->assertSame($sampleKey, \Illuminate\Support\Facades\Crypt::decryptString($storedRow->value));

        $this->postJson(route('pengaturan.gemini-ai.reveal'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('api_key', $sampleKey);

        // Simpan ulang tanpa mengetik ulang key -> key terenkripsi tetap terjaga
        $this->postJson(route('pengaturan.gemini-ai.save'), [
            'gemini_api_key' => '',
            'gemini_model' => 'gemini-2.5-flash',
            'ai_enabled' => true,
        ])->assertOk();
        $this->assertSame($sampleKey, app(\App\Services\GeminiAiService::class)->getDecryptedApiKey());

        // 4-6. Mock HTTP untuk Sync Model, Uji Koneksi DB, dan Simulasi Kuota 429 + Telegram
        $httpScenario = 'models';
        $sentRequests = [];
        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$httpScenario, &$sentRequests) {
            $sentRequests[] = $request;
            $url = $request->url();

            if (str_contains($url, 'api.telegram.org/bot')) {
                return \Illuminate\Support\Facades\Http::response([
                    'ok' => true,
                    'result' => ['message_id' => 777],
                ], 200);
            }

            if ($httpScenario === 'quota_429') {
                return \Illuminate\Support\Facades\Http::response([
                    'error' => [
                        'code' => 429,
                        'status' => 'RESOURCE_EXHAUSTED',
                        'message' => 'Resource has been exhausted (e.g. check quota).',
                    ],
                ], 429);
            }

            if (str_contains($url, '/v1beta/models?')) {
                return \Illuminate\Support\Facades\Http::response([
                    'models' => [
                        [
                            'name' => 'models/gemini-2.5-flash',
                            'displayName' => 'Gemini 2.5 Flash',
                            'supportedGenerationMethods' => ['generateContent', 'countTokens'],
                        ],
                        [
                            'name' => 'models/gemini-2.5-flash-lite',
                            'displayName' => 'Gemini 2.5 Flash-Lite',
                            'supportedGenerationMethods' => ['generateContent'],
                        ],
                        [
                            'name' => 'models/text-embedding-004',
                            'displayName' => 'Text Embedding 004',
                            'supportedGenerationMethods' => ['embedContent'],
                        ],
                    ],
                ], 200);
            }

            return \Illuminate\Support\Facades\Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'status' => 'OK',
                                'kdkmp_name' => 'KDKMP Sejahtera Uji AI',
                                'kdkmp_region' => 'Kabupaten Tegal',
                                'user_name' => 'Manajer KDKMP AI',
                                'user_role' => 'Manajer',
                                'confirmation_note' => 'Data KDKMP dan user aktif terbaca valid.',
                            ]),
                        ]],
                    ],
                ]],
                'usageMetadata' => ['totalTokenCount' => 42],
            ], 200);
        });

        $syncResp = $this->postJson(route('pengaturan.gemini-ai.models'))
            ->assertOk()
            ->assertJsonPath('ok', true);
        $modelIds = collect($syncResp->json('models'))->pluck('id')->all();
        $this->assertSame(['gemini-2.5-flash', 'gemini-2.5-flash-lite'], $modelIds);
        $this->assertNotContains('text-embedding-004', $modelIds);

        // 5. Uji Coba Koneksi AI & Pembacaan Database (identitas KDKMP + User Aktif)
        app(\App\Services\DynamicConfigService::class)->setMany([
            'gerai_name' => 'KDKMP Sejahtera Uji AI',
            'gerai_kabupaten_nama' => 'Kabupaten Tegal',
            'telegram_bot_token' => '123456:fake-tg-token',
            'telegram_chat_id' => '-100999888777',
        ], 'test');

        $httpScenario = 'ok';
        $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('http_status', 200)
            ->assertJsonPath('kdkmp_context.nama_kdkmp', 'KDKMP Sejahtera Uji AI')
            ->assertJsonPath('user_context.name', 'Manajer KDKMP AI')
            ->assertJsonPath('user_context.role_jabatan', 'Manajer')
            ->assertJsonPath('ai_confirmation.kdkmp_name', 'KDKMP Sejahtera Uji AI')
            ->assertJsonPath('ai_confirmation.user_name', 'Manajer KDKMP AI');

        $this->assertTrue(collect($sentRequests)->contains(function (\Illuminate\Http\Client\Request $request) {
            $body = json_encode($request->data());

            return str_contains($request->url(), 'generateContent')
                && str_contains((string) $body, 'KDKMP Sejahtera Uji AI')
                && str_contains((string) $body, 'Manajer KDKMP AI');
        }));

        // 6. Auto-Shutoff saat HTTP 429 RESOURCE_EXHAUSTED + Notifikasi Telegram + Countdown HH:MM + Manual Reactivate
        $httpScenario = 'quota_429';
        $quotaResp = $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertStatus(429)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('quota_exhausted', true)
            ->assertJsonPath('ai_enabled', false);

        $this->assertMatchesRegularExpression('/^\d{2,}:\d{2}$/', (string) $quotaResp->json('remaining_hhmm'));
        $this->assertSame('0', app(\App\Services\DynamicConfigService::class)->get('ai_enabled'));
        $this->assertNotEmpty(app(\App\Services\DynamicConfigService::class)->get('ai_quota_exhausted_until'));

        $this->assertTrue(collect($sentRequests)->contains(function (\Illuminate\Http\Client\Request $request) {
            return str_contains($request->url(), 'api.telegram.org/bot')
                && str_contains((string) ($request['text'] ?? ''), 'AUTO SHUTOFF');
        }));

        // Selama cooldown aktif, generateContent langsung melempar GeminiQuotaExhaustedException tanpa call keluar
        $caughtQuota = false;
        try {
            app(\App\Services\GeminiAiService::class)->generateContent('Halo');
        } catch (\App\Exceptions\GeminiQuotaExhaustedException $e) {
            $caughtQuota = true;
            $this->assertSame(429, $e->getCode());
        }
        $this->assertTrue($caughtQuota);

        // Aktifkan kembali secara manual + hapus key + deleteTempFile
        $this->postJson(route('pengaturan.gemini-ai.reactivate'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status.ai_enabled', true)
            ->assertJsonPath('status.is_quota_exhausted', false);

        $tmpFile = tempnam(sys_get_temp_dir(), 'kdkmp_ai_test_');
        $this->assertFileExists($tmpFile);
        app(\App\Services\GeminiAiService::class)->deleteTempFile($tmpFile);
        $this->assertFileDoesNotExist($tmpFile);

        $this->deleteJson(route('pengaturan.gemini-ai.delete-key'))
            ->assertOk()
            ->assertJsonPath('status.has_api_key', false)
            ->assertJsonPath('status.ai_enabled', false);
    }

    public function test_step2_gemini_ai_product_pos_receipt_and_ktp_kk_parsers_with_auto_delete(): void
    {
        $manager = User::factory()->create([
            'name' => 'Manajer AI Parser',
            'role_jabatan' => 'Manajer',
            'email' => 'manager-step2@kdkmp.test',
        ]);
        $this->actingAs($manager);

        // 1. Saat AI nonaktif, tombol AI tidak tampil di form Master Produk, UMKM, SDM, Konsumen, & Penjualan
        app(\App\Services\DynamicConfigService::class)->set('ai_enabled', '0', 'boolean', 'ai');
        $this->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertDontSee('Scan Foto Daftar Barang POS (AI)');
        $this->get(route('umkm.index'))
            ->assertOk()
            ->assertDontSee('Scan KTP / KK (AI)');

        // Aktifkan Gemini AI (Step 1)
        app(\App\Services\GeminiAiService::class)->saveConfiguration([
            'gemini_api_key' => 'AIzaSyStep2TestKeyForVision1234567890',
            'gemini_model' => 'gemini-2.5-flash',
            'ai_enabled' => true,
        ], $manager);

        // Pastikan tombol AI muncul di seluruh modul yang ditentukan
        $this->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertSee('Scan Foto Daftar Barang POS (AI)');
        $this->get(route('umkm.index'))
            ->assertOk()
            ->assertSee('Scan KTP / KK (AI)');
        $this->get(route('sdm.index'))
            ->assertOk()
            ->assertSee('Scan KTP / KK (AI)');
        $this->get(route('master.index', ['tab' => 'konsumen']))
            ->assertOk()
            ->assertSee('Scan KTP / KK (AI)');

        // Siapkan unit awal, kategori pupuk, produk existing, & Open Shift
        $unitKg = \App\Models\Unit::firstOrCreate(['kode' => 'KG'], ['nama' => 'Kg', 'is_active' => true]);
        \App\Models\ProductCategory::firstOrCreate(['nama' => 'Pupuk'], ['sort_order' => 3, 'is_active' => true]);
        $existingProd = \App\Models\Product::create([
            'sku' => 'EXIST-01',
            'barcode' => 'BR-EXIST-01',
            'nama' => 'Beras SPHP Lama',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Sembako',
            'unit_id' => $unitKg->id,
            'harga_beli' => 11000,
            'harga_jual' => 12000,
            'stok_gudang' => 15,
            'stok_jual' => 10,
            'stok_kritis' => 5,
            'is_subsidi' => true,
            'is_active' => true,
        ]);

        // Bersihkan leftover temp kdkmp_ai_ jika ada sebelum test
        foreach (glob(sys_get_temp_dir() . '/kdkmp_ai_*') ?: [] as $oldTmp) {
            @unlink($oldTmp);
        }

        $aiMode = 'pos_products';
        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $req) use (&$aiMode) {
            if (str_contains($req->url(), 'api.telegram.org/bot')) {
                return \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => ['message_id' => 999]], 200);
            }

            if ($aiMode === 'quota_429') {
                return \Illuminate\Support\Facades\Http::response([
                    'error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED', 'message' => 'Quota exceeded'],
                ], 429);
            }

            if ($aiMode === 'pos_products') {
                return \Illuminate\Support\Facades\Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                'items' => [
                                    [
                                        'sku' => '19351',
                                        'barcode' => 'PUPUK0005',
                                        'nama' => 'UREA',
                                        'satuan' => 'btl',
                                        'harga_jual' => 1800,
                                        'stok' => 500, // Harus diabaikan
                                        'kategori' => 'Pupuk',
                                        'is_subsidi' => true,
                                        'is_pupuk_subsidi' => true,
                                        'is_ppn' => false,
                                        'tax_label' => 'NON PPN',
                                    ],
                                    [
                                        'sku' => 'EXIST-01',
                                        'barcode' => 'BR-EXIST-01',
                                        'nama' => 'Beras SPHP Baru',
                                        'satuan' => 'kg',
                                        'harga_jual' => 12500,
                                        'kategori' => 'Sembako',
                                        'is_subsidi' => true,
                                        'is_pupuk_subsidi' => false,
                                        'is_ppn' => false,
                                        'tax_label' => 'NON PPN',
                                    ],
                                    [
                                        'sku' => '99999',
                                        'barcode' => '',
                                        'nama' => 'Item Dilewati',
                                        'satuan' => 'pcs',
                                        'harga_jual' => 5000,
                                        'kategori' => 'Sembako',
                                        'is_subsidi' => false,
                                        'is_ppn' => true,
                                        'tax_label' => 'PPN',
                                    ],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200);
            }

            if ($aiMode === 'receipt') {
                $ureaId = \App\Models\Product::where('sku', '19351')->value('id');

                return \Illuminate\Support\Facades\Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                'agrina_invoice_number' => 'CO-131226-021965-083208',
                                'transaction_datetime' => '2026-12-13 08:32',
                                'payment_method_label' => 'Tunai',
                                'payment_type' => 'tunai',
                                'cash_received' => 50000,
                                'change_amount' => 46000,
                                'dpp' => 4000,
                                'ppn' => 0,
                                'total_amount' => 4000,
                                'items' => [
                                    [
                                        'matched_product_id' => $ureaId,
                                        'raw_name' => 'UREA SUBSIDI',
                                        'raw_code' => '19351',
                                        'qty' => 2,
                                        'unit_price' => 2000, // Berbeda dari Master 1800 -> harus didukung override
                                        'subtotal' => 4000,
                                    ],
                                    [
                                        'matched_product_id' => null,
                                        'raw_name' => 'Kantong Plastik Agrinas',
                                        'raw_code' => '',
                                        'qty' => 1,
                                        'unit_price' => 500,
                                        'subtotal' => 500,
                                    ],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200);
            }

            // KTP / KK AI mock
            return \Illuminate\Support\Facades\Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'doc_type' => 'kk',
                            'no_kk' => '3328100102030009',
                            'alamat_kk' => 'JL. MELATI NO. 10',
                            'rt_rw_kk' => '002/005',
                            'kel_desa_kk' => 'Lawatan',
                            'kecamatan_kk' => 'Dukuhturi',
                            'people' => [
                                [
                                    'nik' => '3328101208900007',
                                    'nama_lengkap' => 'BUDI SANTOSO',
                                    'tempat_lahir' => 'TEGAL',
                                    'tanggal_lahir' => '1990-08-12',
                                    'jenis_kelamin' => 'Laki-laki',
                                    'agama' => 'Islam',
                                    'alamat' => 'JL. MELATI NO. 10',
                                    'rt_rw' => '002/005',
                                    'status_hubungan' => 'Kepala Keluarga',
                                ],
                                [
                                    'nik' => '3328105408920008',
                                    'nama_lengkap' => 'SITI RAHAYU',
                                    'tempat_lahir' => 'TEGAL',
                                    'tanggal_lahir' => '1992-08-14',
                                    'jenis_kelamin' => 'Perempuan',
                                    'agama' => 'Islam',
                                    'alamat' => 'JL. MELATI NO. 10',
                                    'rt_rw' => '002/005',
                                    'status_hubungan' => 'Istri',
                                ],
                            ],
                        ]),
                    ]]],
                ]],
            ], 200);
        });

        // 2. Scan Multi-Foto Daftar Barang POS Agrinas & Pastikan Temp File Terhapus
        $scanProdResp = $this->postJson(route('master.produk.scan-ai'), [
            'photos' => [
                \Illuminate\Http\UploadedFile::fake()->image('pos1.jpg', 900, 600),
                \Illuminate\Http\UploadedFile::fake()->image('pos2.png', 900, 600),
            ],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.images_processed', 2)
            ->assertJsonPath('data.temp_files_cleaned', 2);

        $this->assertCount(0, glob(sys_get_temp_dir() . '/kdkmp_ai_*') ?: []);
        $this->assertCount(0, glob(storage_path('app/temp_ai/kdkmp_ai_*')) ?: []);

        $parsedItems = $scanProdResp->json('data.items');
        $this->assertSame('19351', $parsedItems[0]['sku']);
        $this->assertSame('PUPUK0005', $parsedItems[0]['barcode']);
        $this->assertSame('create', $parsedItems[0]['action']);
        $this->assertSame('existing', $parsedItems[1]['match_status']);
        $this->assertSame('update', $parsedItems[1]['action']);

        // Set item ke-3 ke skip lalu commit simpan
        $parsedItems[2]['action'] = 'skip';
        $this->postJson(route('master.produk.scan-ai.commit'), ['items' => $parsedItems])
            ->assertOk()
            ->assertJsonPath('created', 1)
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('skipped', 1);

        $urea = \App\Models\Product::where('sku', '19351')->firstOrFail();
        $this->assertSame('PUPUK0005', $urea->barcode);
        $this->assertSame('UREA', $urea->nama);
        $this->assertSame(1800.0, (float) $urea->harga_jual);
        $this->assertTrue((bool) $urea->is_subsidi);
        $this->assertTrue((bool) $urea->is_pupuk_subsidi);
        // Aturan keras stok: produk baru dari foto POS wajib stok awal 0
        $this->assertSame(0.0, (float) $urea->stok_gudang);
        $this->assertSame(0.0, (float) $urea->stok_jual);
        // Unit 'btl' otomatis di-resolve/buatkan ke Botol
        $this->assertSame('Botol', $urea->unit?->nama);

        // Produk existing ter-update harga (riwayat harga tercatat) & stok lama tetap terjaga
        $existingProd->refresh();
        $this->assertSame(12500.0, (float) $existingProd->harga_jual);
        $this->assertSame(15.0, (float) $existingProd->stok_gudang);
        $this->assertSame(10.0, (float) $existingProd->stok_jual);
        $this->assertDatabaseHas('product_price_histories', [
            'product_id' => $existingProd->id,
            'harga_jual_lama' => 12000,
            'harga_jual_baru' => 12500,
        ]);

        // 3. Form Penjualan Hibrida (Tanpa Wajib Shift): Scan Struk AI + No Invoice Agrinas + Deteksi Duplikat + Anti-Blokir Stok 0 -> Minus
        $pmTunai = \App\Models\PaymentMethod::firstOrCreate(['nama' => 'Tunai Kasir'], ['tipe' => 'tunai', 'is_active' => true]);

        // Biarkan stok_jual = 0 untuk memverifikasi aturan anti-blokir stok (menjadi -2 tanpa diblokir)
        $urea->update(['stok_jual' => 0]);

        $aiMode = 'receipt';
        $receiptResp = $this->postJson(route('penjualan.scan-struk-ai'), [
            'receipt_photo' => \Illuminate\Http\UploadedFile::fake()->image('struk.jpg', 800, 1200),
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('agrina_invoice_number', 'CO-131226-021965-083208')
            ->assertJsonPath('duplicate_warning.is_duplicate', false)
            ->assertJsonPath('has_subsidi_item', true)
            ->assertJsonPath('items.0.price_differs', true)
            ->assertJsonPath('items.0.harga_satuan', 2000)
            ->assertJsonCount(1, 'unmatched_items');

        $this->assertCount(0, glob(sys_get_temp_dir() . '/kdkmp_ai_*') ?: []);
        $this->assertCount(0, glob(storage_path('app/temp_ai/kdkmp_ai_*')) ?: []);

        // Simpan transaksi dengan no_nota internal + agrina_invoice_number + harga struk override
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-20261213-099',
            'agrina_invoice_number' => $receiptResp->json('agrina_invoice_number'),
            'tanggal_transaksi' => $receiptResp->json('tanggal_transaksi'),
            'payment_method_id' => $pmTunai->id,
            'uang_diterima' => 50000,
            'items' => [
                [
                    'product_id' => $urea->id,
                    'qty' => 2,
                    'harga_satuan' => 2000,
                    'ai_price_override' => 1,
                ],
            ],
        ])->assertRedirect();

        $savedSale = \App\Models\Sale::where('no_nota', 'INV-20261213-099')->firstOrFail();
        $this->assertSame('CO-131226-021965-083208', $savedSale->agrina_invoice_number);
        $this->assertSame(4000.0, (float) $savedSale->total_grand);
        $this->assertSame(2000.0, (float) $savedSale->items()->first()->harga_satuan);

        // Scan ulang struk yang sama -> wajib memicu duplicate_warning
        $this->postJson(route('penjualan.scan-struk-ai'), [
            'receipt_photo' => \Illuminate\Http\UploadedFile::fake()->image('struk2.jpg', 800, 1200),
        ])->assertOk()
            ->assertJsonPath('duplicate_warning.is_duplicate', true)
            ->assertJsonPath('duplicate_warning.existing_no_nota', 'INV-20261213-099');

        // 4. Scan KTP / KK AI + Cek Duplikat NIK lintas Customer/UMKM/SDM + Auto-Delete Foto
        $crypto = app(\App\Services\SecurityCryptoService::class);
        \App\Models\Customer::create([
            'nama_lengkap' => 'BUDI SANTOSO',
            'asal_wilayah' => 'Warga Desa',
            'rt' => '002',
            'rw' => '005',
            'nik_encrypted' => $crypto->encrypt('3328101208900007'),
            'nik_hash' => $crypto->hash('3328101208900007'),
            'nik_masked' => $crypto->mask('3328101208900007'),
            'is_active' => true,
        ]);

        $aiMode = 'ktp_kk';
        $kkScanResp = $this->postJson(route('ai.scan-ktp-kk'), [
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('kk.jpg', 1200, 800),
            'doc_type' => 'auto',
            'context' => 'customer',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('people.0.nik', '3328101208900007')
            ->assertJsonPath('people.0.rt', '002')
            ->assertJsonPath('people.0.rw', '005')
            ->assertJsonPath('people.0.duplicate.has_duplicate', true)
            ->assertJsonPath('people.1.nik', '3328105408920008')
            ->assertJsonPath('people.1.duplicate.has_duplicate', false);

        // Simpan anggota KK ke-2 langsung via antrean modal KK (saveSingle) tanpa menutup antrean
        $this->postJson(route('master.konsumen.scan.save'), [
            'save_mode' => 'create',
            'nama_lengkap' => $kkScanResp->json('people.1.nama_lengkap'),
            'asal_wilayah' => 'Warga Desa',
            'rt' => $kkScanResp->json('people.1.rt'),
            'rw' => $kkScanResp->json('people.1.rw'),
            'nik' => $kkScanResp->json('people.1.nik'),
            'kk' => $kkScanResp->json('people.1.no_kk'),
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('customer.nama_lengkap', 'SITI RAHAYU')
            ->assertJsonPath('customer.rt', '002')
            ->assertJsonPath('customer.rw', '005');

        $this->get(route('master.index', ['tab' => 'konsumen']))
            ->assertOk()
            ->assertSee('Antrean Anggota KK')
            ->assertSee('Simpan & Lanjut Orang Berikutnya', false);

        $this->assertCount(0, glob(sys_get_temp_dir() . '/kdkmp_ai_*') ?: []);
        $this->assertCount(0, glob(storage_path('app/temp_ai/kdkmp_ai_*')) ?: []);

        // 5. Auto-Shutoff Kuota 429 RESOURCE_EXHAUSTED pada modul parser
        $aiMode = 'quota_429';
        $this->postJson(route('penjualan.scan-struk-ai'), [
            'receipt_photo' => \Illuminate\Http\UploadedFile::fake()->image('struk3.jpg', 800, 1000),
        ])->assertStatus(429)
            ->assertJsonPath('quota_exhausted', true)
            ->assertJsonPath('ai_enabled', false);

        $this->assertSame('0', app(\App\Services\DynamicConfigService::class)->get('ai_enabled'));
    }

    public function test_gemini_ai_security_error_classification_retry_and_token_usage_statistics(): void
    {
        $manager = User::create([
            'name' => 'Manajer Audit AI',
            'username' => 'manajer_ai_audit',
            'email' => 'manajer.aiaudit@kdkmp.test',
            'password' => \Illuminate\Support\Facades\Hash::make('password123'),
            'role_jabatan' => 'Manajer',
            'status_pegawai' => 'aktif',
        ]);

        $this->actingAs($manager);

        $sampleKey = 'AIzaSySecretAuditKey9876543210abcdef';
        $this->postJson(route('pengaturan.gemini-ai.save'), [
            'gemini_api_key' => $sampleKey,
            'gemini_model' => 'gemini-2.5-flash',
            'ai_enabled' => true,
        ])->assertOk();

        /** @var \App\Services\GeminiAiService $gemini */
        $gemini = app(\App\Services\GeminiAiService::class);
        /** @var \App\Services\DynamicConfigService $cfg */
        $cfg = app(\App\Services\DynamicConfigService::class);

        // 1. Verifikasi sanitasi pola key=..., x-goog-api-key, AIza..., & raw secret
        $sanitized = $gemini->sanitizeErrorMessage(
            "URL https://generativelanguage.googleapis.com/v1beta/models?key={$sampleKey} x-goog-api-key: {$sampleKey} invalid AIzaAnotherLeak99999"
        );
        $this->assertStringNotContainsString($sampleKey, $sanitized);
        $this->assertStringNotContainsString('AIzaAnotherLeak', $sanitized);
        $this->assertStringContainsString('***HIDDEN***', $sanitized);

        // Siapkan log lama > 28 hari (harus ter-prune) dan log kemarin (dalam 28 hari -> tetap di kumulatif)
        $oldDate = \Carbon\Carbon::now('America/Los_Angeles')->subDays(35)->toDateString();
        $yesterdayDate = \Carbon\Carbon::now('America/Los_Angeles')->subDay()->toDateString();
        $cfg->setMany([
            'ai_usage_logs' => json_encode([
                $oldDate => [
                    'gemini-2.5-flash' => ['requests' => 9, 'input_tokens' => 9000, 'output_tokens' => 900],
                ],
                $yesterdayDate => [
                    'gemini-2.5-flash-lite' => ['requests' => 3, 'input_tokens' => 1200, 'output_tokens' => 300],
                ],
            ]),
        ], 'ai');

        $mode = 'ok_tokens';
        $geminiAttempts = [];
        $retryCount = 0;

        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$mode, &$geminiAttempts, &$retryCount, $sampleKey) {
            if (str_contains($request->url(), 'api.telegram.org/bot')) {
                return \Illuminate\Support\Facades\Http::response(['ok' => true], 200);
            }

            $geminiAttempts[] = $request;

            // Pastikan key hanya di header x-goog-api-key dan TIDAK PERNAH di URL
            $this->assertStringNotContainsString('key=', $request->url());
            $this->assertStringNotContainsString($sampleKey, $request->url());
            $this->assertSame([$sampleKey], $request->header('x-goog-api-key'));

            if ($mode === 'timeout') {
                throw new \Illuminate\Http\Client\ConnectionException("cURL error 28: Operation timed out after 60000 milliseconds for key={$sampleKey}");
            }

            if ($mode === 'not_found_404') {
                return \Illuminate\Support\Facades\Http::response([
                    'error' => [
                        'code' => 404,
                        'status' => 'NOT_FOUND',
                        'message' => "models/gemini-model-hilang is not found with key={$sampleKey}",
                    ],
                ], 404);
            }

            if ($mode === 'invalid_key_403') {
                return \Illuminate\Support\Facades\Http::response([
                    'error' => [
                        'code' => 403,
                        'status' => 'PERMISSION_DENIED',
                        'message' => "API key {$sampleKey} or AIzaLeakSecond999 is not valid.",
                    ],
                ], 403);
            }

            if ($mode === 'retry_503_then_ok') {
                $retryCount++;
                if ($retryCount === 1) {
                    return \Illuminate\Support\Facades\Http::response([
                        'error' => ['code' => 503, 'message' => 'Service temporarily unavailable'],
                    ], 503);
                }

                return \Illuminate\Support\Facades\Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => '{"status":"OK"}']]],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 250,
                        'candidatesTokenCount' => 50,
                        'totalTokenCount' => 300,
                    ],
                ], 200);
            }

            if ($mode === 'always_500') {
                $retryCount++;

                return \Illuminate\Support\Facades\Http::response([
                    'error' => ['code' => 500, 'message' => 'Internal error encountered'],
                ], 500);
            }

            if (str_contains($request->url(), '/v1beta/models?')) {
                return \Illuminate\Support\Facades\Http::response([
                    'models' => [[
                        'name' => 'models/gemini-2.5-flash',
                        'displayName' => 'Gemini 2.5 Flash',
                        'supportedGenerationMethods' => ['generateContent'],
                    ]],
                ], 200);
            }

            return \Illuminate\Support\Facades\Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'status' => 'OK',
                                'kdkmp_name' => 'KDKMP Audit',
                                'kdkmp_region' => 'Kabupaten Tegal',
                                'user_name' => 'Manajer Audit AI',
                                'user_role' => 'Manajer',
                                'confirmation_note' => 'OK',
                            ]),
                        ]],
                    ],
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 500,
                    'candidatesTokenCount' => 120,
                    'totalTokenCount' => 620,
                ],
            ], 200);
        });

        // 2. Sync model & test sukses mencatat usageMetadata (500 in / 120 out) tanpa query string ?key=
        $this->postJson(route('pengaturan.gemini-ai.models'))->assertOk();
        $testResp = $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertOk()
            ->assertJsonPath('status_payload.today_stats.requests', 1)
            ->assertJsonPath('status_payload.today_stats.input_tokens', 500)
            ->assertJsonPath('status_payload.today_stats.output_tokens', 120)
            ->assertJsonPath('status_payload.cumulative_28d.requests', 4) // 1 hari ini + 3 kemarin; 9 dari 35 hari lalu ter-prune
            ->assertJsonPath('status_payload.cumulative_28d.input_tokens', 1700)
            ->assertJsonPath('status_payload.cumulative_28d.output_tokens', 420);

        // 3. Timeout cURL -> tidak mematikan ai_enabled, pesan ramah Bahasa Indonesia
        $mode = 'timeout';
        $timeoutResp = $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
        $this->assertStringContainsString('habis waktu (timeout)', (string) $timeoutResp->json('message'));
        $this->assertStringNotContainsString($sampleKey, (string) $timeoutResp->json('message'));
        $this->assertSame('1', $cfg->get('ai_enabled'));

        // 4. HTTP 404 -> tidak mematikan ai_enabled, pesan pilih model lain
        $mode = 'not_found_404';
        $notFoundResp = $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
        $this->assertStringContainsString('tidak ditemukan atau tidak didukung', (string) $notFoundResp->json('message'));
        $this->assertStringNotContainsString($sampleKey, (string) $notFoundResp->json('message'));
        $this->assertSame('1', $cfg->get('ai_enabled'));

        // 5. HTTP 403 -> tidak mematikan ai_enabled & 100% menyensor key/AIza dari error body
        $mode = 'invalid_key_403';
        $forbiddenResp = $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
        $this->assertStringContainsString('tidak valid atau ditolak', (string) $forbiddenResp->json('message'));
        $this->assertStringNotContainsString($sampleKey, (string) $forbiddenResp->json('message'));
        $this->assertStringNotContainsString('AIzaLeakSecond', (string) $forbiddenResp->json('message'));
        $this->assertStringContainsString('***HIDDEN***', (string) $forbiddenResp->json('message'));
        $this->assertSame('1', $cfg->get('ai_enabled'));

        // 6. HTTP 503 -> retry otomatis tepat 1x (total 2 attempt) lalu sukses & menambah statistik token
        $mode = 'retry_503_then_ok';
        $retryCount = 0;
        $retryOkResp = $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status_payload.today_stats.requests', 2)
            ->assertJsonPath('status_payload.today_stats.input_tokens', 750)
            ->assertJsonPath('status_payload.today_stats.output_tokens', 170);
        $this->assertSame(2, $retryCount);
        $this->assertNotEmpty($retryOkResp->json('status_payload.cumulative_28d.by_model'));

        // 7. HTTP 500 persisten -> retry maks 1x (2 attempt), gagal tanpa mematikan ai_enabled
        $mode = 'always_500';
        $retryCount = 0;
        $busyResp = $this->postJson(route('pengaturan.gemini-ai.test'))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
        $this->assertSame(2, $retryCount);
        $this->assertStringContainsString('sibuk sementara', (string) $busyResp->json('message'));
        $this->assertSame('1', $cfg->get('ai_enabled'));

        // 8. Halaman Pengaturan & modal AI menampilkan model aktif + statistik hari ini & 28 hari
        $this->get(route('pengaturan.gemini-ai.index'))
            ->assertOk()
            ->assertSee('Siklus Hari Ini')
            ->assertSee('Akumulasi 28 Hari Terakhir')
            ->assertSee('gemini-2.5-flash');

        $this->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertSee('gemini-2.5-flash');

        $this->assertNotEmpty($geminiAttempts);
    }

    public function test_ktp_kk_ai_auto_cross_check_village_vs_outside_village(): void
    {
        $manager = User::create([
            'name' => 'Manajer Wilayah',
            'username' => 'manajer_wilayah',
            'email' => 'manajer.wilayah@kdkmp.test',
            'password' => \Illuminate\Support\Facades\Hash::make('password123'),
            'role_jabatan' => 'Manajer',
            'status_pegawai' => 'aktif',
        ]);
        $this->actingAs($manager);

        /** @var \App\Services\DynamicConfigService $cfg */
        $cfg = app(\App\Services\DynamicConfigService::class);
        $cfg->setMany([
            'gerai_kelurahan_nama' => 'Lawatan',
            'gerai_kecamatan_nama' => 'Dukuhturi',
            'gemini_api_key' => \Illuminate\Support\Facades\Crypt::encryptString('AIzaSyCrossCheckRegion123456'),
            'ai_enabled' => '1',
            'gemini_model' => 'gemini-2.5-flash',
        ], 'test');

        // 1. Unit pengujian normalisasi & validasi kecamatan
        $same = $cfg->checkKtpWilayahDesa('DS. LAWATAN', 'KEC. DUKUHTURI');
        $this->assertSame('Warga Desa', $same['asal_wilayah']);
        $this->assertTrue($same['matched']);
        $this->assertSame('same_village', $same['status_code']);
        $this->assertStringContainsString('Warga Desa', $same['badge_message']);

        $diffVillage = $cfg->checkKtpWilayahDesa('DESA KETITANG', 'DUKUHTURI');
        $this->assertSame('Luar Desa', $diffVillage['asal_wilayah']);
        $this->assertFalse($diffVillage['matched']);
        $this->assertSame('outside_village', $diffVillage['status_code']);
        $this->assertStringContainsString('Ketitang', $diffVillage['badge_message']);
        $this->assertStringContainsString('Luar Desa', $diffVillage['badge_message']);

        // Nama desa sama ("Lawatan") tapi kecamatan berbeda -> tetap Luar Desa
        $diffDistrictSameVillage = $cfg->checkKtpWilayahDesa('KELURAHAN LAWATAN', 'KEC. TALANG');
        $this->assertSame('Luar Desa', $diffDistrictSameVillage['asal_wilayah']);
        $this->assertFalse($diffDistrictSameVillage['matched']);
        $this->assertStringContainsString('Kec. Talang', $diffDistrictSameVillage['badge_message']);

        // Desa KTP kosong -> kembalikan kosong agar tidak menimpa pilihan manual
        $unknownKtp = $cfg->checkKtpWilayahDesa('', 'DUKUHTURI');
        $this->assertSame('', $unknownKtp['asal_wilayah']);
        $this->assertNull($unknownKtp['matched']);
        $this->assertSame('unknown', $unknownKtp['status_code']);

        // 2. Uji endpoint /ai/scan-ktp-kk dengan 3 skenario penduduk pada respons AI
        \Illuminate\Support\Facades\Http::fake([
            'https://generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'doc_type' => 'kk',
                                'no_kk' => '3328130101010001',
                                'people' => [
                                    [
                                        'nik' => '3328131111110001',
                                        'nama_lengkap' => 'SITI LAWATAN',
                                        'alamat' => 'JL. RAYA',
                                        'rt_rw' => '001/002',
                                        'kel_desa' => 'DS. LAWATAN',
                                        'kecamatan' => 'KEC. DUKUHTURI',
                                    ],
                                    [
                                        'nik' => '3328132222220002',
                                        'nama_lengkap' => 'BUDI KETITANG',
                                        'alamat' => 'JL. MELATI',
                                        'rt_rw' => '003/004',
                                        'kel_desa' => 'DESA KETITANG',
                                        'kecamatan' => 'DUKUHTURI',
                                    ],
                                    [
                                        'nik' => '3328133333330003',
                                        'nama_lengkap' => 'TARI TANPA DESA',
                                        'alamat' => 'PERUMAHAN',
                                        'rt_rw' => '005/001',
                                        'kel_desa' => '',
                                        'kecamatan' => '',
                                    ],
                                ],
                            ]),
                        ]],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 80],
            ], 200),
        ]);

        $resp = $this->postJson(route('ai.scan-ktp-kk'), [
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('ktp_wilayah.jpg', 900, 600),
            'doc_type' => 'auto',
            'context' => 'customer',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('people.0.asal_wilayah', 'Warga Desa')
            ->assertJsonPath('people.0.wilayah_check.matched', true)
            ->assertJsonPath('people.1.asal_wilayah', 'Luar Desa')
            ->assertJsonPath('people.1.wilayah_check.matched', false)
            ->assertJsonPath('people.2.asal_wilayah', '')
            ->assertJsonPath('people.2.wilayah_check.status_code', 'unknown');

        // 3. Pastikan tampilan UMKM, SDM, Master Konsumen, dan Penjualan render tanpa error Blade/Alpine
        $this->get(route('master.index', ['tab' => 'konsumen']))->assertOk()->assertSee('wilayahAiNote');
        $this->get(route('umkm.index'))->assertOk()->assertSee('wilayahAiNote');
        $this->get(route('sdm.index'))->assertOk()->assertSee('wilayahAiNote');
        $this->get(route('penjualan.index'))->assertOk()->assertSee('quickCustWilayahNote');

        // 4. End-to-End Submit ke Database untuk SEMUA jalur AI (KTP/KK -> Customer, UMKM, SDM, POS Produk, Struk Sale)
        // 4a. Customer via Global Modal AJAX (storeCustomer dengan header X-Kdkmp-Modal-Ajax)
        $this->post(route('master.konsumen.store'), [
            'nama_lengkap' => $resp->json('people.0.nama_lengkap'),
            'asal_wilayah' => $resp->json('people.0.asal_wilayah'),
            'rt' => $resp->json('people.0.rt'),
            'rw' => $resp->json('people.0.rw'),
            'nik' => $resp->json('people.0.nik'),
            'kk' => $resp->json('no_kk'),
            'alamat_singkat' => 'JL. RAYA, Desa/Kel. DS. LAWATAN',
        ], ['Accept' => 'application/json', 'X-Kdkmp-Modal-Ajax' => '1'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'redirect', 'customer']);
        $this->assertDatabaseHas('customers', ['nama_lengkap' => 'SITI LAWATAN', 'asal_wilayah' => 'Warga Desa', 'rt' => '001', 'rw' => '002']);

        // 4b. Customer Luar Desa via simpan langsung scanner (scan.save)
        $this->postJson(route('master.konsumen.scan.save'), [
            'save_mode' => 'create',
            'nama_lengkap' => $resp->json('people.1.nama_lengkap'),
            'asal_wilayah' => $resp->json('people.1.asal_wilayah'),
            'rt' => $resp->json('people.1.rt'),
            'rw' => $resp->json('people.1.rw'),
            'nik' => $resp->json('people.1.nik'),
            'kk' => $resp->json('no_kk'),
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('customers', ['nama_lengkap' => 'BUDI KETITANG', 'asal_wilayah' => 'Luar Desa']);

        // 4c. UMKM via Modal AJAX setelah isi dari KTP
        $cls = \App\Models\UmkmClassification::firstOrFail();
        $this->post(route('umkm.store'), [
            'business_name' => 'Warung Siti Lawatan',
            'owner_name' => $resp->json('people.0.nama_lengkap'),
            'nik' => $resp->json('people.0.nik'),
            'classification_id' => $cls->id,
            'main_products' => 'Beras, Kue Basah',
            'province_name' => 'Jawa Tengah',
            'regency_name' => 'Kabupaten Tegal',
            'district_name' => 'Dukuhturi',
            'village_name' => 'Lawatan',
            'address_detail' => 'JL. RAYA RT 001/RW 002',
            'nib_status' => 'belum',
            'halal_status' => 'belum',
            'pirt_bpom_status' => 'belum',
        ], ['Accept' => 'application/json', 'X-Kdkmp-Modal-Ajax' => '1'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('redirect', route('umkm.index'));
        $this->assertDatabaseHas('umkms', ['business_name' => 'Warung Siti Lawatan', 'owner_name' => 'SITI LAWATAN']);

        // 4d. SDM / Pengurus via Modal AJAX setelah isi dari KTP
        $this->post(route('sdm.store'), [
            'no_pegawai' => 'KDKMP-AI-01',
            'jabatan' => 'Kasir',
            'nama_lengkap' => 'TARI PENGURUS',
            'nik' => '3328134444440004',
            'jenis_kelamin' => 'Perempuan',
            'agama' => 'Islam',
            'ktp_alamat_detail' => 'JL. MERDEKA RT 005/RW 001',
        ], ['Accept' => 'application/json', 'X-Kdkmp-Modal-Ajax' => '1'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('redirect', route('sdm.index'));
        $this->assertDatabaseHas('employees', ['no_pegawai' => 'KDKMP-AI-01', 'nama_lengkap' => 'TARI PENGURUS']);

        // 4e. Scan Daftar Barang POS (AI) commit ke Master Produk
        $this->postJson(route('master.produk.scan-ai.commit'), [
            'items' => [[
                'action' => 'create',
                'sku' => 'AI-COMMIT-99',
                'nama' => 'Pupuk AI Verifikasi',
                'kategori' => 'Pupuk & Sarana Tani',
                'satuan' => 'kg',
                'harga_jual' => 2500,
                'is_subsidi' => true,
            ]],
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('created', 1);
        $aiProd = Product::where('sku', 'AI-COMMIT-99')->firstOrFail();

        // 4f. Penjualan setelah Scan Struk AI via Modal AJAX (walau stok 0 -> warning minus tetap ok:true & masuk DB!)
        $pm = PaymentMethod::firstOrCreate(['nama' => 'Tunai Kasir'], ['tipe' => 'tunai', 'is_active' => true]);
        $this->post(route('penjualan.store'), [
            'no_nota' => 'INV-AI-E2E-001',
            'agrina_invoice_number' => 'CO-151226-0001',
            'tanggal_transaksi' => now('Asia/Jakarta')->format('Y-m-d\TH:i'),
            'payment_method_id' => $pm->id,
            'uang_diterima' => 5000,
            'items' => [[
                'product_id' => $aiProd->id,
                'qty' => 2,
                'harga_satuan' => 2500,
                'ai_price_override' => 1,
            ]],
        ], ['Accept' => 'application/json', 'X-Kdkmp-Modal-Ajax' => '1'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('redirect', route('penjualan.index', ['tab' => 'penjualan']));
        $this->assertDatabaseHas('sales', ['no_nota' => 'INV-AI-E2E-001', 'agrina_invoice_number' => 'CO-151226-0001']);
        $this->assertSame(-2.0, (float) $aiProd->fresh()->stok_jual);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\GeminiParserService;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UxAndAiUnitRefinementTest extends TestCase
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

    private function makeManager(): User
    {
        return User::factory()->create([
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
    }

    public function test_partial_ajax_save_and_produk_subsidi_sumber_badges(): void
    {
        $manager = $this->makeManager();
        $unit = Unit::where('kode', 'KG')->firstOrFail();

        $prodSub = Product::create([
            'sku' => 'SUB-UX-01',
            'nama' => 'Pupuk Urea Bersubsidi',
            'sumber_barang' => 'AGRINAS',
            'kategori' => 'Pupuk & Sarana Tani',
            'unit_id' => $unit->id,
            'is_subsidi' => true,
            'harga_jual' => 2250,
            'stok_jual' => 10,
            'stok_gudang' => 20,
            'stok_kritis' => 5,
            'is_active' => true,
        ]);
        $prodNonSub = Product::create([
            'sku' => 'NONSUB-UX-02',
            'nama' => 'Keripik Singkong Desa',
            'sumber_barang' => 'UMKM',
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'is_subsidi' => false,
            'harga_jual' => 12000,
            'stok_jual' => 5,
            'stok_gudang' => 5,
            'stok_kritis' => 2,
            'is_active' => true,
        ]);

        // 1. Cek kolom Sumber menampilkan Subsidi / Non Subsidi + label pengadaan AGRINAS / UMKM di bawah Nama Produk
        $html = $this->actingAs($manager)
            ->get(route('master.index', ['tab' => 'produk']))
            ->assertOk()
            ->assertSee('data-kdkmp-partial-zone="master-produk"', false)
            ->assertSee('Subsidi')
            ->assertSee('Non Subsidi')
            ->assertSee('AGRINAS')
            ->assertSee('UMKM')
            ->getContent();
        $this->assertStringContainsString('bg-amber-100 text-amber-900', $html);

        // 2. Cek partial zones ada pada semua tab Master, UMKM & SDM
        foreach (['satuan', 'penyalur', 'konsumen', 'pembayaran'] as $tab) {
            $this->actingAs($manager)
                ->get(route('master.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee("data-kdkmp-partial-zone=\"master-{$tab}\"", false);
        }
        $this->actingAs($manager)->get(route('umkm.index'))->assertOk()->assertSee('data-kdkmp-partial-zone="umkm-data"', false);
        $this->actingAs($manager)->get(route('sdm.index'))->assertOk()->assertSee('data-kdkmp-partial-zone="sdm-index"', false);

        // 3. Simpan Edit Produk via AJAX Partial mengembalikan partial_refresh JSON (tanpa redirect) & menjaga error 422
        $this->actingAs($manager)
            ->put(route('master.produk.update', $prodSub), [
                'sku' => '',
                'nama' => '',
                'sumber_barang' => 'AGRINAS',
                'unit_id' => $unit->id,
                'harga_jual' => -5,
            ], [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
                'X-Kdkmp-Modal-Ajax' => '1',
                'X-Kdkmp-Modal-Partial' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['sku', 'nama', 'harga_jual']]);

        $this->actingAs($manager)
            ->put(route('master.produk.update', $prodSub), [
                'sku' => 'SUB-UX-01',
                'nama' => 'Pupuk Urea Bersubsidi Update',
                'sumber_barang' => 'AGRINAS',
                'kategori' => 'Pupuk & Sarana Tani',
                'unit_id' => $unit->id,
                'is_subsidi' => '1',
                'harga_jual' => 2300,
            ], [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
                'X-Kdkmp-Modal-Ajax' => '1',
                'X-Kdkmp-Modal-Partial' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('partial_refresh', true);

        $this->assertFalse(session()->has('success'));
        $this->assertDatabaseHas('products', [
            'id' => $prodSub->id,
            'nama' => 'Pupuk Urea Bersubsidi Update',
            'harga_jual' => 2300,
        ]);

        // 4. Konsumen storeCustomer juga mendukung X-Kdkmp-Modal-Partial
        $this->actingAs($manager)
            ->post(route('master.konsumen.store'), [
                'nama_lengkap' => 'Warga Partial AJAX',
                'asal_wilayah' => 'Warga Desa',
                'rt' => '001',
                'rw' => '003',
            ], [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
                'X-Kdkmp-Modal-Ajax' => '1',
                'X-Kdkmp-Modal-Partial' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('partial_refresh', true);
    }

    public function test_ai_unit_normalization_prevents_duplicates_and_migration_cleans_old_units(): void
    {
        $manager = $this->makeManager();
        $cfg = app(DynamicConfigService::class);
        $cfg->setMany([
            'gemini_api_key' => 'AIzaSyDummyUnitAuditKey1234567890',
            'ai_enabled' => '1',
            'gemini_model' => 'gemini-2.5-flash',
        ], 'ai');

        $beforeCount = Unit::count();
        $parser = app(GeminiParserService::class);

        // 1. Uji normalisasi cerdas pada berbagai varian output AI tanpa pernah membuat Unit baru
        $this->assertSame('KG', $parser->resolveUnitMatch('Kg (KG)')['unit']->kode);
        $this->assertSame('KG', $parser->resolveUnitMatch('KGKG')['unit']->kode);
        $this->assertSame('PCS', $parser->resolveUnitMatch('Pcs (PCS)')['unit']->kode);
        $this->assertSame('PCS', $parser->resolveUnitMatch('PCSPCS')['unit']->kode);
        $this->assertSame('PCS', $parser->resolveUnitMatch('buah')['unit']->kode);
        $this->assertSame('SAK', $parser->resolveUnitMatch('karung')['unit']->kode);
        $this->assertSame('PCK', $parser->resolveUnitMatch('bungkus')['unit']->kode);
        $this->assertSame('DUS', $parser->resolveUnitMatch('karton')['unit']->kode);

        // Satuan benar-benar tidak dikenal tidak membuat baris Unit baru dan memberi peringatan fallback PCS
        $unknown = $parser->resolveUnitMatch('JerigenAjaib');
        $this->assertSame('PCS', $unknown['unit']->kode);
        $this->assertTrue($unknown['unmatched']);
        $this->assertNotEmpty($unknown['warning']);
        $this->assertSame($beforeCount, Unit::count());

        // 2. Uji Prompt + Scan API mengembalikan kode satuan bersih & flag unmatched
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'items' => [
                                    [
                                        'sku' => '19351',
                                        'barcode' => 'PUPUK0005',
                                        'nama' => 'SP-36',
                                        'satuan' => 'Kg (KG)',
                                        'harga_jual' => 1800,
                                        'kategori' => 'Pupuk & Sarana Tani',
                                        'is_subsidi' => true,
                                    ],
                                    [
                                        'sku' => '99881',
                                        'barcode' => '',
                                        'nama' => 'Barang Satuan Unik',
                                        'satuan' => 'KalengBaru',
                                        'harga_jual' => 5000,
                                        'kategori' => 'Sembako',
                                        'is_subsidi' => false,
                                    ],
                                ],
                            ]),
                        ]],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 50],
            ], 200),
        ]);

        $res = $this->actingAs($manager)
            ->postJson(route('master.produk.scan-ai'), [
                'photos' => [UploadedFile::fake()->image('pos.jpg', 300, 300)],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $items = $res->json('data.items');
        $this->assertSame('KG', $items[0]['satuan']);
        $this->assertFalse($items[0]['satuan_unmatched']);
        $this->assertSame('PCS', $items[1]['satuan']);
        $this->assertTrue($items[1]['satuan_unmatched']);
        $this->assertSame($beforeCount, Unit::count());

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($body, 'KGKG') && str_contains($body, 'DILARANG menggabungkan nama dan kode');
        });

        // 3. Uji migrasi pembersihan satuan duplikat lama (KGKG, PCSPCS, KRG -> KG, PCS, SAK)
        $dupKg = Unit::create(['kode' => 'KGKG', 'nama' => 'Kg (KG)', 'keterangan' => 'Dibuat otomatis dari hasil scan AI POS', 'is_active' => true]);
        $dupPcs = Unit::create(['kode' => 'PCSPCS', 'nama' => 'Pcs (PCS)', 'keterangan' => 'Dibuat otomatis dari hasil scan AI POS', 'is_active' => true]);

        $pKg = Product::create([
            'sku' => 'MIG-KG-1',
            'nama' => 'Produk Duplikat KG',
            'unit_id' => $dupKg->id,
            'harga_jual' => 1000,
        ]);
        $pPcs = Product::create([
            'sku' => 'MIG-PCS-1',
            'nama' => 'Produk Duplikat PCS',
            'unit_id' => $dupPcs->id,
            'harga_jual' => 2000,
        ]);

        $migration = require database_path('migrations/2026_12_17_000100_cleanup_duplicate_ai_units.php');
        $migration->up();

        $kgParent = Unit::where('kode', 'KG')->firstOrFail();
        $pcsParent = Unit::where('kode', 'PCS')->firstOrFail();

        $this->assertSame($kgParent->id, $pKg->fresh()->unit_id);
        $this->assertSame($pcsParent->id, $pPcs->fresh()->unit_id);
        $this->assertDatabaseMissing('units', ['id' => $dupKg->id]);
        $this->assertDatabaseMissing('units', ['id' => $dupPcs->id]);
    }

    public function test_stb_create_and_edit_are_full_pages_with_qc_aware_item_editing(): void
    {
        $manager = $this->makeManager();
        $supplier = Supplier::firstOrFail();
        $unit = Unit::where('kode', 'PCS')->firstOrFail();

        $p1 = Product::create(['sku' => 'STB-P1', 'nama' => 'Barang STB 1', 'unit_id' => $unit->id, 'harga_jual' => 5000]);
        $p2 = Product::create(['sku' => 'STB-P2', 'nama' => 'Barang STB 2', 'unit_id' => $unit->id, 'harga_jual' => 7000]);

        $this->actingAs($manager);

        // 1. Halaman index mengarahkan ke route stb.create (tanpa modal form create/edit)
        $this->get(route('stb.index'))
            ->assertOk()
            ->assertSee(route('stb.create'), false);

        // 2. Halaman penuh /stb/create
        $this->get(route('stb.create'))
            ->assertOk()
            ->assertSee('Kembali ke Rekap STB')
            ->assertSee('Catat Penerimaan Barang Baru (STB)')
            ->assertSee(route('stb.store'), false);

        // 3. Simpan STB baru (pending QC) -> Edit halaman penuh mengizinkan ubah header & items
        $stb = Stb::create([
            'no_stb' => 'STB-FULL-001',
            'no_do' => 'DO-LAMA',
            'tanggal_terima' => '2026-12-17 09:00:00',
            'supplier_id' => $supplier->id,
            'received_by' => $manager->id,
            'qc_status' => 'pending',
        ]);
        StbItem::create([
            'stb_id' => $stb->id,
            'product_id' => $p1->id,
            'qty_diterima' => 10,
        ]);

        $this->get(route('stb.edit', $stb))
            ->assertOk()
            ->assertSee('Kembali ke Rekap STB')
            ->assertSee('Menunggu QC (Semua Kolom Editable)')
            ->assertSee('Tambah Baris Barang');

        $this->put(route('stb.update', $stb), [
            'no_do' => 'DO-BARU-REVISI',
            'no_po' => 'PO-99',
            'tanggal_terima' => '2026-12-17T10:30',
            'supplier_id' => $supplier->id,
            'catatan' => 'Revisi barang sebelum QC',
            'items' => [
                ['product_id' => $p2->id, 'qty_diterima' => 25, 'harga_beli_satuan' => 6000, 'kondisi_item' => 'Baik'],
            ],
        ])->assertRedirect(route('stb.index'));

        $this->assertDatabaseHas('stbs', ['id' => $stb->id, 'no_do' => 'DO-BARU-REVISI', 'no_po' => 'PO-99']);
        $this->assertDatabaseMissing('stb_items', ['stb_id' => $stb->id, 'product_id' => $p1->id]);
        $this->assertDatabaseHas('stb_items', ['stb_id' => $stb->id, 'product_id' => $p2->id, 'qty_diterima' => 25]);

        // 4. Ketika QC sudah completed -> halaman edit menampilkan mode read-only item & menolak ubah items
        $stb->update(['qc_status' => 'completed']);
        $this->get(route('stb.edit', $stb))
            ->assertOk()
            ->assertSee('Mode Edit Terbatas (STB Sudah Selesai QC)')
            ->assertSee('Daftar Barang Diterima (Read-Only — Selesai QC)')
            ->assertDontSee('Tambah Baris Barang');

        $this->put(route('stb.update', $stb), [
            'no_do' => 'DO-FINAL-HEADER',
            'tanggal_terima' => '2026-12-17T11:00',
            'supplier_id' => $supplier->id,
            'catatan' => 'Catatan revisi setelah QC',
            'items' => [
                ['product_id' => $p1->id, 'qty_diterima' => 999],
            ],
        ])->assertRedirect(route('stb.index'));

        $this->assertDatabaseHas('stbs', ['id' => $stb->id, 'no_do' => 'DO-FINAL-HEADER']);
        // Item STB tetap terlindungi (tetap p2 qty 25, bukan p1 qty 999)
        $this->assertDatabaseHas('stb_items', ['stb_id' => $stb->id, 'product_id' => $p2->id, 'qty_diterima' => 25]);
        $this->assertDatabaseMissing('stb_items', ['stb_id' => $stb->id, 'product_id' => $p1->id]);
    }

    public function test_qc_gudang_pending_queue_table_pagination_and_modal_submission(): void
    {
        $manager = $this->makeManager();
        $supplier = Supplier::firstOrFail();
        $unit = Unit::where('kode', 'PCS')->firstOrFail();

        $prod = Product::create([
            'sku' => 'QC-QUEUE-1',
            'nama' => 'Produk Antrean QC',
            'unit_id' => $unit->id,
            'harga_jual' => 8000,
            'stok_gudang' => 0,
            'stok_jual' => 0,
        ]);

        // Buat 12 STB Menunggu QC agar pagination qc_page=2 aktif (default 10/halaman)
        $createdStbs = [];
        for ($i = 1; $i <= 12; $i++) {
            $stb = Stb::create([
                'no_stb' => sprintf('STB-QC-Q-%03d', $i),
                'no_do' => "DO-{$i}",
                'tanggal_terima' => now()->subMinutes(20 - $i),
                'supplier_id' => $supplier->id,
                'received_by' => $manager->id,
                'qc_status' => 'pending',
            ]);
            $item = StbItem::create([
                'stb_id' => $stb->id,
                'product_id' => $prod->id,
                'qty_diterima' => 5,
            ]);
            $createdStbs[] = [$stb, $item];
        }

        $this->actingAs($manager);

        // 1. Halaman 1 Antrean QC tampil dalam format tabel ringkas + badge jumlah + modal QC Sekarang
        $this->get(route('qc.index', ['tab' => 'qc']))
            ->assertOk()
            ->assertSee('data-kdkmp-partial-zone="qc-gudang-qc"', false)
            ->assertSee('12 STB Menunggu QC')
            ->assertSee('STB-QC-Q-012')
            ->assertDontSee('STB-QC-Q-001')
            ->assertSee('QC Sekarang')
            ->assertSee('openQcModal')
            ->assertSee('attemptCloseModal')
            ->assertSee('qc_page=2', false);

        // 2. Halaman 2 via qc_page=2 menampilkan STB tertua tanpa bentrok dengan ?page= riwayat QC selesai
        $this->get(route('qc.index', ['tab' => 'qc', 'qc_page' => 2]))
            ->assertOk()
            ->assertSee('STB-QC-Q-001')
            ->assertSee('STB-QC-Q-002');

        // 3. Filter pencarian qc_q menyaring spesifik STB
        $this->get(route('qc.index', ['tab' => 'qc', 'qc_q' => 'STB-QC-Q-005']))
            ->assertOk()
            ->assertSee('STB-QC-Q-005')
            ->assertDontSee('STB-QC-Q-012');

        // 4. Submit QC melalui modal AJAX Partial: validasi 422 tetap ditangani, lalu sukses memperbarui stok gudang & antrean retur
        [$targetStb, $targetItem] = $createdStbs[0];
        $this->post(route('qc.submit', $targetStb), [
            'items' => [
                $targetItem->id => ['qty_baik' => -1, 'qty_rusak' => 0],
            ],
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Kdkmp-Modal-Ajax' => '1',
            'X-Kdkmp-Modal-Partial' => '1',
        ])->assertStatus(422);

        $this->post(route('qc.submit', $targetStb), [
            'catatan' => 'QC via modal ringkas',
            'items' => [
                $targetItem->id => [
                    'qty_baik' => 4,
                    'qty_rusak' => 1,
                    'kode_batch' => 'BCH-MODAL-01',
                    'expired_date' => now()->addDays(30)->toDateString(),
                    'alasan_rusak' => 'Kemasan penyok',
                ],
            ],
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Kdkmp-Modal-Ajax' => '1',
            'X-Kdkmp-Modal-Partial' => '1',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('partial_refresh', true);

        $this->assertSame('completed', $targetStb->fresh()->qc_status);
        $this->assertSame(4.0, (float) $prod->fresh()->stok_gudang);
        $this->assertDatabaseHas('product_batches', [
            'product_id' => $prod->id,
            'kode_batch' => 'BCH-MODAL-01',
            'qty_awal' => 4,
        ]);
        $this->assertDatabaseHas('returns', [
            'stb_id' => $targetStb->id,
            'product_id' => $prod->id,
            'qty' => 1,
            'status' => 'menunggu',
        ]);

        // 5. Empty state ketika tidak ada lagi STB pending QC
        Stb::where('qc_status', 'pending')->update(['qc_status' => 'completed']);
        $this->get(route('qc.index', ['tab' => 'qc']))
            ->assertOk()
            ->assertSee('0 STB Menunggu QC')
            ->assertSee('Semua STB sudah melewati pemeriksaan QC.');
    }
}

<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\QcReturToSaleLog;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QcReturReallocationTest extends TestCase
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

    /**
     * @return array{0: Product, 1: Supplier, 2: Stb, 3: ReturnItem}
     */
    private function seedReturScenario(User $user, float $qtyRetur = 10, float $stokJualAwal = 5): array
    {
        $unit = Unit::firstOrCreate(['kode' => 'SAK'], ['nama' => 'Sak', 'is_active' => true]);
        $supplier = Supplier::firstOrCreate(
            ['kode' => 'SUP-RET-TEST'],
            ['nama' => 'PT. Agrinas Beras Sejahtera', 'no_whatsapp' => '081234567899', 'is_active' => true]
        );
        $product = Product::create([
            'sku' => 'BRS-RET-10',
            'qr_payload' => 'KDKMP|BRS-RET-10',
            'nama' => 'Beras Medium Test 5 Kg',
            'sumber_barang' => 'AGRINAS',
            'supplier_id' => $supplier->id,
            'kategori' => 'Sembako',
            'is_subsidi' => false,
            'unit_id' => $unit->id,
            'harga_beli' => 55000,
            'harga_jual' => 62500,
            'stok_gudang' => 20,
            'stok_jual' => $stokJualAwal,
            'stok_kritis' => 2,
            'is_active' => true,
        ]);

        $stb = Stb::create([
            'no_stb' => 'STB-TEST-RET-001',
            'no_do' => 'DO-RET-001',
            'supplier_id' => $supplier->id,
            'tanggal_terima' => now(),
            'qc_status' => 'completed',
            'received_by' => $user->id,
        ]);

        StbItem::create([
            'stb_id' => $stb->id,
            'product_id' => $product->id,
            'qty_diterima' => 20,
            'qty_baik' => 10,
            'qty_rusak' => $qtyRetur,
            'harga_beli_satuan' => 58000,
            'qc_checked' => true,
        ]);

        $retur = ReturnItem::create([
            'no_retur' => 'RTR-TEST-001',
            'stb_id' => $stb->id,
            'supplier_id' => $supplier->id,
            'product_id' => $product->id,
            'qty' => $qtyRetur,
            'qty_dialihkan_jual' => 0,
            'alasan' => 'Kemasan lembap / sebagian berkutu',
            'sumber_retur' => 'qc_droping',
            'status' => 'menunggu',
            'tanggal_retur' => now(),
            'created_by' => $user->id,
        ]);

        return [$product, $supplier, $stb, $retur];
    }

    public function test_reallocate_partial_and_full_then_cancel_while_unsold(): void
    {
        $user = $this->makeManager();
        [$product, , , $retur] = $this->seedReturScenario($user, 10, 5);

        // 1. Alihkan 3 sak ke stok jual via AJAX
        $res1 = $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate', $retur), [
                'qty' => 3,
                'alasan' => 'Dijual kondisi berkutu atas permintaan pembeli',
            ]);
        $res1->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('retur_status', 'dialihkan_sebagian')
            ->assertJsonPath('qty_dialihkan_jual', 3)
            ->assertJsonPath('sisa_retur', 7)
            ->assertJsonPath('hpp_satuan', 58000);

        $retur->refresh();
        $product->refresh();
        $this->assertEquals(10.0, (float) $retur->qty); // Qty retur awal UTUH
        $this->assertEquals(3.0, (float) $retur->qty_dialihkan_jual);
        $this->assertEquals(7.0, $retur->sisaRetur());
        $this->assertEquals(8.0, (float) $product->stok_jual); // 5 + 3
        $this->assertEquals(62500.0, (float) $product->harga_jual); // Harga POS tetap Master

        $log1 = QcReturToSaleLog::where('retur_id', $retur->id)->firstOrFail();
        $this->assertEquals(58000.0, (float) $log1->hpp_satuan); // Dari STB asal, bukan 0!
        $this->assertEquals(62500.0, (float) $log1->harga_jual_pos);
        $this->assertSame('aktif', $log1->status);
        $this->assertNotNull($log1->stock_batch_id);

        $batch1 = ProductBatch::findOrFail($log1->stock_batch_id);
        $this->assertStringStartsWith('EXR-', $batch1->kode_batch);
        $this->assertStringContainsString('Ex-Retur QC (#RTR-TEST-001)', (string) $batch1->notes);
        $this->assertEquals(3.0, (float) $batch1->qty_sisa);

        $this->assertTrue(
            StockMovement::where('product_id', $product->id)
                ->where('movement_type', 'retur_ke_stok_jual')
                ->where('reference_number', 'RTR-TEST-001')
                ->exists()
        );

        // Cek tampilan tabel transparan: Retur Awal 10, Dialihkan 3, Sisa Klaim 7
        $this->actingAs($user)->get(route('qc.index', ['tab' => 'retur']))
            ->assertOk()
            ->assertSee('Retur Awal:')
            ->assertSee('Dialihkan: 3')
            ->assertSee('Sisa Klaim: 7')
            ->assertSee('Dialihkan Sebagian');

        // 2. Tolak jika qty > sisa_retur (coba alihkan 8 padahal sisa 7)
        $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate', $retur), [
                'qty' => 8,
                'alasan' => 'Melebihi sisa',
            ])->assertStatus(422);

        // 3. Alihkan sisa 7 sak -> status otomatis dialihkan_penuh
        $res2 = $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate', $retur), [
                'qty' => 7,
                'alasan' => 'Seluruhnya diminta pembeli diskon',
            ]);
        $res2->assertOk()
            ->assertJsonPath('retur_status', 'dialihkan_penuh')
            ->assertJsonPath('sisa_retur', 0);

        $log2 = QcReturToSaleLog::where('retur_id', $retur->id)->latest('id')->firstOrFail();

        // 4. Batal Alih log2 (7 sak) saat stok belum terjual -> kembali dialihkan_sebagian (sisa 7)
        $cancel2 = $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate.cancel', $log2), [
                'cancel_reason' => 'Supplier jadi menjemput 7 sak',
            ]);
        $cancel2->assertOk()
            ->assertJsonPath('retur_status', 'dialihkan_sebagian')
            ->assertJsonPath('sisa_retur', 7);

        $this->assertSame('dibatalkan', $log2->fresh()->status);
        $this->assertEquals(0.0, (float) ProductBatch::findOrFail($log2->stock_batch_id)->qty_sisa);
        $this->assertEquals(8.0, (float) $product->fresh()->stok_jual);

        // 5. Batal Alih log1 (3 sak) -> kembali menunggu (sisa 10)
        $cancel1 = $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate.cancel', $log1), [
                'cancel_reason' => 'Batal penuh',
            ]);
        $cancel1->assertOk()
            ->assertJsonPath('retur_status', 'menunggu')
            ->assertJsonPath('sisa_retur', 10);

        $this->assertEquals(5.0, (float) $product->fresh()->stok_jual);
    }

    public function test_cancel_reallocate_is_blocked_after_pos_sale_and_resolve_uses_sisa(): void
    {
        $user = $this->makeManager();
        [$product, , , $retur] = $this->seedReturScenario($user, 10, 5);

        // Alihkan 3 sak
        $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate', $retur), [
                'qty' => 3,
                'alasan' => 'Stok jual darurat',
            ])->assertOk();

        $log = QcReturToSaleLog::where('retur_id', $retur->id)->firstOrFail();

        // Simulasikan penjualan 1 sak di POS setelah pengalihan
        $pm = PaymentMethod::first() ?? PaymentMethod::create([
            'nama' => 'Tunai',
            'tipe' => 'tunai',
            'is_active' => true,
        ]);

        $sale = Sale::create([
            'no_nota' => 'INV-TEST-POS-001',
            'tanggal_transaksi' => now(),
            'user_id' => $user->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 62500,
            'total_umkm' => 0,
            'total_grand' => 62500,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'qty' => 1,
            'harga_satuan' => 62500,
            'subtotal' => 62500,
            'sumber_barang' => 'AGRINAS',
        ]);
        $product->decrement('stok_jual', 1);

        // Coba Batal Alih -> WAJIB ditolak (422)
        $cancelRes = $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate.cancel', $log), [
                'cancel_reason' => 'Harusnya ditolak',
            ]);
        $cancelRes->assertStatus(422)
            ->assertJsonPath('ok', false);
        $this->assertStringContainsString('sudah terjual', (string) $cancelRes->json('message'));
        $this->assertSame('aktif', $log->fresh()->status);

        // Selesaikan retur (Ganti Barang Baru) -> stok_gudang HANYA bertambah sisa_retur (7), bukan 10!
        $gudangBefore = (float) $product->fresh()->stok_gudang;
        $this->actingAs($user)->post(route('qc.retur.resolve', $retur), [
            'jenis_penyelesaian' => 'Ganti Barang Baru',
        ])->assertRedirect();

        $this->assertSame('selesai', $retur->fresh()->status);
        $this->assertEquals($gudangBefore + 7.0, (float) $product->fresh()->stok_gudang);
    }

    public function test_pdf_and_wa_toggle_include_reallocated_option(): void
    {
        $user = $this->makeManager();
        [, , , $retur] = $this->seedReturScenario($user, 10, 5);

        $this->actingAs($user)
            ->postJson(route('qc.retur.reallocate', $retur), [
                'qty' => 3,
                'alasan' => 'Dijual diskon khusus',
            ])->assertOk();

        // PDF DENGAN centang include_reallocated=1
        $this->actingAs($user)->get(route('qc.retur.pdf', ['returnItem' => $retur->id, 'include_reallocated' => 1]))
            ->assertOk()
            ->assertSee('Qty Retur Awal:')
            ->assertSee('Dialihkan ke Stok Jual:')
            ->assertSee('Sisa Menunggu Dijemput:')
            ->assertSee('3 Sak telah dialihkan ke stok jual')
            ->assertSee('Dijual diskon khusus');

        // PDF TANPA centang include_reallocated=0
        $this->actingAs($user)->get(route('qc.retur.pdf', ['returnItem' => $retur->id, 'include_reallocated' => 0]))
            ->assertOk()
            ->assertSee('(7 Sak)')
            ->assertDontSee('Dialihkan ke Stok Jual:')
            ->assertDontSee('Dijual diskon khusus');

        // Checkbox pada halaman Retur tersedia untuk WA & PDF
        $this->actingAs($user)->get(route('qc.index', ['tab' => 'retur']))
            ->assertOk()
            ->assertSee('Tampilkan catatan barang yang telah dialihkan ke stok jual');
    }
}

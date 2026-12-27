<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\GasCylinderBalance;
use App\Models\ModulePermission;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductPriceHistory;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Umkm;
use App\Models\UmkmClassification;
use App\Models\Unit;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\SecuritySanitizer;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrphanSafeAndSecurityHardeningTest extends TestCase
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

    private function makeUser(string $role): User
    {
        return User::factory()->create([
            'role_jabatan' => $role,
            'is_active' => true,
        ]);
    }

    public function test_orphan_safe_single_and_bulk_delete_for_products_protects_all_seven_relations(): void
    {
        $manager = $this->makeUser('Manajer');
        $unit = Unit::firstOrFail();
        $supplier = Supplier::firstOrFail();
        $pm = PaymentMethod::firstOrCreate(['nama' => 'Tunai Uji'], ['tipe' => 'tunai', 'is_active' => true]);

        // 1. Produk bersih (beserta riwayat harga & file foto lokal) harus terhapus tuntas
        $uploadDir = public_path('uploads/test-orphan');
        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
        $localFile = $uploadDir.'/sample.jpg';
        file_put_contents($localFile, 'fake-image-bytes');

        $cleanProd = Product::create([
            'sku' => 'ORPHAN-CLEAN-1',
            'nama' => 'Produk Bersih Siap Hapus',
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'harga_jual' => 10000,
            'stok_jual' => 0,
            'stok_gudang' => 0,
            'stok_kritis' => 2,
            'is_active' => true,
            'photos' => [['local_path' => 'uploads/test-orphan/sample.jpg']],
        ]);
        ProductPriceHistory::create([
            'product_id' => $cleanProd->id,
            'harga_jual_lama' => 9000,
            'harga_jual_baru' => 10000,
            'user_id' => $manager->id,
            'catatan' => 'Riwayat awal',
        ]);

        // 2. Siapkan 7 produk masing-masing terhubung ke 1 dari 7 tabel pelindung
        $makeProd = fn (string $sku, string $nama) => Product::create([
            'sku' => $sku,
            'nama' => $nama,
            'kategori' => 'Sembako',
            'unit_id' => $unit->id,
            'harga_jual' => 15000,
            'stok_jual' => 5,
            'stok_gudang' => 0,
            'stok_kritis' => 2,
            'is_active' => true,
        ]);

        $pSale = $makeProd('GUARD-SALE', 'Produk Terkait Sale');
        $sale = Sale::create([
            'no_nota' => 'INV-TEST-ORPHAN-1',
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'total_agrinas' => 15000,
            'total_umkm' => 0,
            'total_grand' => 15000,
            'uang_diterima' => 15000,
            'kembalian' => 0,
            'tanggal_transaksi' => now(),
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $pSale->id,
            'qty' => 1,
            'harga_satuan' => 15000,
            'subtotal' => 15000,
            'sumber_barang' => 'AGRINAS',
        ]);

        $pStb = $makeProd('GUARD-STB', 'Produk Terkait STB');
        $stb = Stb::create([
            'no_stb' => 'STB-TEST-ORPHAN-1',
            'supplier_id' => $supplier->id,
            'tanggal_terima' => now(),
            'received_by' => $manager->id,
        ]);
        StbItem::create([
            'stb_id' => $stb->id,
            'product_id' => $pStb->id,
            'qty_diterima' => 10,
            'qty_baik' => 10,
            'qty_rusak' => 0,
        ]);

        $pReturn = $makeProd('GUARD-RET', 'Produk Terkait Retur');
        ReturnItem::create([
            'no_retur' => 'RET-TEST-ORPHAN-1',
            'supplier_id' => $supplier->id,
            'product_id' => $pReturn->id,
            'qty' => 1,
            'alasan' => 'Kemasan rusak',
            'sumber_retur' => 'mandiri',
            'status' => 'menunggu',
            'tanggal_retur' => now(),
            'created_by' => $manager->id,
        ]);

        $pBatch = $makeProd('GUARD-BATCH', 'Produk Terkait Batch');
        ProductBatch::create([
            'product_id' => $pBatch->id,
            'kode_batch' => 'BATCH-ORPHAN-1',
            'qty_awal' => 5,
            'qty_sisa' => 5,
        ]);

        $pMove = $makeProd('GUARD-MOVE', 'Produk Terkait Mutasi');
        StockMovement::create([
            'product_id' => $pMove->id,
            'movement_type' => 'koreksi_master',
            'direction' => 'in',
            'location' => 'etalase',
            'qty' => 5,
            'qty_before_gudang' => 0,
            'qty_after_gudang' => 0,
            'qty_before_jual' => 0,
            'qty_after_jual' => 5,
            'description' => 'Saldo uji',
            'occurred_at' => now(),
            'created_by' => $manager->id,
        ]);

        $pRack = $makeProd('GUARD-RACK', 'Produk Terkait Rak');
        $rack = Rack::create([
            'code' => 'RAK-UJI-1',
            'name' => 'Rak Uji Orphan',
            'has_side_a' => true,
            'levels' => 4,
        ]);
        RackItem::create([
            'rack_id' => $rack->id,
            'product_id' => $pRack->id,
            'side' => 'A',
            'level_number' => 1,
        ]);

        $pGas = $makeProd('GUARD-GAS', 'Produk Terkait Gas');
        GasCylinderBalance::create([
            'ukuran_gas' => '3 kg Uji',
            'product_id' => $pGas->id,
            'isi_layak_jual' => 5,
            'kosong_layak_tukar' => 2,
            'tabung_rusak' => 0,
        ]);

        // Uji single delete tertolak & TIDAK mengubah is_active = false
        $this->actingAs($manager)
            ->delete(route('master.produk.destroy', $pSale))
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('products', ['id' => $pSale->id, 'is_active' => true]);

        // Uji bulk delete campuran (1 bersih + 7 terlindungi)
        $bulkIds = [
            $cleanProd->id,
            $pSale->id,
            $pStb->id,
            $pReturn->id,
            $pBatch->id,
            $pMove->id,
            $pRack->id,
            $pGas->id,
        ];

        $resp = $this->actingAs($manager)
            ->post(route('master.produk.bulk-destroy'), ['ids' => $bulkIds]);

        $resp->assertRedirect()->assertSessionHas('warning');
        $report = session('bulk_delete_report');
        $this->assertSame('produk', $report['module']);
        $this->assertSame(1, $report['deleted_count']);
        $this->assertSame(7, $report['skipped_count']);

        $this->assertDatabaseMissing('products', ['id' => $cleanProd->id]);
        $this->assertFileDoesNotExist($localFile);

        foreach ([$pSale, $pStb, $pReturn, $pBatch, $pMove, $pRack, $pGas] as $protected) {
            $this->assertDatabaseHas('products', ['id' => $protected->id, 'is_active' => true]);
        }

        // Bersihkan folder uji
        @rmdir($uploadDir);
    }

    public function test_orphan_safe_single_and_bulk_delete_for_customers_and_quick_customer_permission(): void
    {
        $manager = $this->makeUser('Manajer');
        $kasir = $this->makeUser('Kasir');
        $pm = PaymentMethod::firstOrCreate(['nama' => 'Tunai Konsumen'], ['tipe' => 'tunai', 'is_active' => true]);

        $cClean = Customer::create(['nama_lengkap' => 'Warga Bersih', 'asal_wilayah' => 'Warga Desa']);
        $cSale = Customer::create(['nama_lengkap' => 'Warga Punya Nota', 'asal_wilayah' => 'Warga Desa']);
        $cUmkm = Customer::create(['nama_lengkap' => 'Warga Punya UMKM', 'asal_wilayah' => 'Warga Desa']);

        Sale::create([
            'no_nota' => 'INV-CUST-ORPHAN-1',
            'customer_id' => $cSale->id,
            'user_id' => $manager->id,
            'payment_method_id' => $pm->id,
            'total_agrinas' => 5000,
            'total_umkm' => 0,
            'total_grand' => 5000,
            'uang_diterima' => 5000,
            'kembalian' => 0,
            'tanggal_transaksi' => now(),
        ]);

        $classification = UmkmClassification::firstOrFail();
        Umkm::create([
            'customer_id' => $cUmkm->id,
            'business_name' => 'Kue Desa',
            'owner_name' => 'Warga Punya UMKM',
            'classification_id' => $classification->id,
            'main_products' => 'Kue basah',
            'address_detail' => 'RT 001/RW 001',
        ]);

        // Single delete konsumen terlindungi ditolak
        $this->actingAs($manager)
            ->delete(route('master.konsumen.destroy', $cSale))
            ->assertRedirect()
            ->assertSessionHas('warning');
        $this->assertDatabaseHas('customers', ['id' => $cSale->id]);

        // Bulk delete campuran konsumen
        $this->actingAs($manager)
            ->post(route('master.konsumen.bulk-destroy'), [
                'ids' => [$cClean->id, $cSale->id, $cUmkm->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $report = session('bulk_delete_report');
        $this->assertSame('konsumen', $report['module']);
        $this->assertSame(1, $report['deleted_count']);
        $this->assertSame(2, $report['skipped_count']);
        $this->assertDatabaseMissing('customers', ['id' => $cClean->id]);
        $this->assertDatabaseHas('customers', ['id' => $cSale->id]);
        $this->assertDatabaseHas('customers', ['id' => $cUmkm->id]);

        // Uji hak akses: Kasir tanpa master.can_delete diblokir 403 di bulk-destroy
        ModulePermission::where('scope_type', 'role')
            ->where('scope_value', 'Kasir')
            ->where('module_key', 'master')
            ->update(['can_view' => false, 'can_create' => false, 'can_delete' => false]);
        ModulePermission::where('scope_type', 'role')
            ->where('scope_value', 'Kasir')
            ->where('module_key', 'penjualan')
            ->update(['can_create' => true]);

        $this->actingAs($kasir)
            ->post(route('master.produk.bulk-destroy'), ['ids' => [999]])
            ->assertForbidden();

        // Kasir tetap boleh + Baru Quick Customer karena punya penjualan.can_create
        $this->actingAs($kasir)
            ->postJson(route('master.konsumen.store'), [
                'nama_lengkap' => 'Quick Customer Kasir',
                'asal_wilayah' => 'Warga Desa',
                'rt' => '001',
                'rw' => '002',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);
        $this->assertDatabaseHas('customers', ['nama_lengkap' => 'Quick Customer Kasir']);

        // User tanpa master.can_create maupun penjualan.can_create diblokir 403
        ModulePermission::where('scope_type', 'role')
            ->where('scope_value', 'Kasir')
            ->where('module_key', 'penjualan')
            ->update(['can_create' => false]);

        $this->actingAs($kasir)
            ->postJson(route('master.konsumen.store'), [
                'nama_lengkap' => 'Ditolak Tanpa Izin',
                'asal_wilayah' => 'Warga Desa',
                'rt' => '001',
                'rw' => '002',
            ])
            ->assertForbidden();
    }

    public function test_security_sanitizer_settings_masking_and_htaccess_hardening(): void
    {
        $manager = $this->makeUser('Manajer');

        // 1. Uji SecuritySanitizer::maskSensitive
        $raw = 'Error connecting with AIzaSyDummySecretKey1234567 and bot12345678:ABCDEFghijklmnopQRSTuvwxyz123456 '
            .'https://api.example.com?key=secret999 SQLSTATE[42S02]: Base table not found in /Applications/XAMPP/app/Test.php';
        $masked = SecuritySanitizer::maskSensitive($raw);

        $this->assertStringNotContainsString('AIzaSyDummySecretKey1234567', $masked);
        $this->assertStringNotContainsString('12345678:ABCDEFghijklmnopQRSTuvwxyz123456', $masked);
        $this->assertStringNotContainsString('secret999', $masked);
        $this->assertStringNotContainsString('SQLSTATE[42S02]', $masked);
        $this->assertStringNotContainsString('/Applications/XAMPP', $masked);

        // 2. Uji masker HTML /pengaturan?tab=integrasi & preservasi kredensial saat simpan kosong
        $cfg = app(DynamicConfigService::class);
        $cfg->setMany([
            'telegram_bot_token' => '987654321:SecretTelegramBotTokenVeryLong999',
            'smtp_password' => 'SuperSecretSmtpPass2026!',
        ], 'integrasi');

        $html = $this->actingAs($manager)
            ->get(route('pengaturan.index', ['tab' => 'integrasi']))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('987654321:SecretTelegramBotTokenVeryLong999', $html);
        $this->assertStringNotContainsString('SuperSecretSmtpPass2026!', $html);
        $this->assertStringContainsString('••••••••g999', $html);

        // Simpan ulang dengan input kosong tidak menimpa token/password yang ada
        $this->actingAs($manager)->post(route('pengaturan.general'), [
            'group' => 'telegram',
            'settings' => [
                'telegram_bot_token' => '',
                'telegram_chat_id' => '-10012345678',
            ],
        ])->assertRedirect();

        $this->assertSame('987654321:SecretTelegramBotTokenVeryLong999', $cfg->get('telegram_bot_token'));
        $this->assertSame('-10012345678', $cfg->get('telegram_chat_id'));

        // Uji error Telegram disanitasi
        Http::fake([
            'api.telegram.org/*' => Http::response([
                'ok' => false,
                'description' => 'Unauthorized token 987654321:SecretTelegramBotTokenVeryLong999',
            ], 401),
        ]);
        $tgRes = app(HybridMediaService::class)->testTelegramConnection(null, '-10012345678');
        $this->assertFalse($tgRes['ok']);
        $this->assertStringNotContainsString('987654321:SecretTelegramBotTokenVeryLong999', $tgRes['message']);

        // 3. Verifikasi rule hardening pada public/.htaccess
        $htaccess = file_get_contents(base_path('public/.htaccess'));
        $this->assertStringContainsString('Options -Indexes', $htaccess);
        $this->assertStringContainsString('storage|uploads', $htaccess);
        $this->assertStringContainsString('env|log|sql', $htaccess);
        $this->assertStringContainsString('RewriteRule (^|/)\\. - [F,L]', $htaccess);

        // 4. Verifikasi rate limiter berlapis dinamis (default 5x/menit per Username+IP) aktif di POST /login
        auth()->logout();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'nobody@example.com', 'password' => 'wrong'])
                ->assertStatus(302)
                ->assertSessionHas('error', 'Email/Username atau kata sandi salah.');
        }
        $this->post('/login', ['login' => 'nobody@example.com', 'password' => 'wrong'])
            ->assertStatus(302)
            ->assertSessionHas('error');
        $this->assertStringContainsString('Terlalu banyak percobaan', (string) session('error'));
    }
}

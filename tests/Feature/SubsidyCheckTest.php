<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SubsidyRule;
use App\Models\Unit;
use App\Models\User;
use App\Services\SecurityCryptoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SubsidyCheckTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $username): User
    {
        return User::create([
            'name' => "{$role} Uji",
            'username' => $username,
            'email' => "{$username}@kdkmp.local",
            'password' => Hash::make('Rahasia123!'),
            'role_jabatan' => $role,
            'is_active' => true,
        ]);
    }

    private function makeCustomer(string $nama, string $nik, string $kk): Customer
    {
        $crypto = app(SecurityCryptoService::class);

        return Customer::create([
            'nama_lengkap' => $nama,
            'asal_wilayah' => 'Warga Desa',
            'rt' => '001',
            'rw' => '002',
            'nik_encrypted' => $crypto->encrypt($nik),
            'nik_hash' => $crypto->hash($nik),
            'nik_masked' => $crypto->mask($nik),
            'kk_encrypted' => $crypto->encrypt($kk),
            'kk_hash' => $crypto->hash($kk),
            'kk_masked' => $crypto->mask($kk),
            'is_active' => true,
        ]);
    }

    public function test_check_quota_nik_kk_kombinasi_two_layers_masking_and_history_pagination(): void
    {
        $manager = $this->makeUser('Manajer', 'mgr_sub');
        $kasir = $this->makeUser('Kasir', 'kasir_sub');
        $asisten = $this->makeUser('Asisten Manajer', 'asisten_sub');

        \App\Models\ModulePermission::updateOrCreate(
            ['scope_type' => 'role', 'scope_value' => 'Kasir', 'module_key' => 'penjualan'],
            ['can_view' => true, 'can_create' => true, 'can_edit' => false, 'can_delete' => false, 'can_export' => false]
        );

        $unitTbg = Unit::firstOrCreate(['kode' => 'TBG'], ['nama' => 'Tabung', 'is_active' => true]);
        $unitSak = Unit::firstOrCreate(['kode' => 'SAK'], ['nama' => 'Sak', 'is_active' => true]);
        $unitLtr = Unit::firstOrCreate(['kode' => 'LTR'], ['nama' => 'Liter', 'is_active' => true]);
        $pm = PaymentMethod::firstOrCreate(['nama' => 'Tunai'], ['tipe' => 'tunai', 'is_active' => true]);

        $lpg = Product::create([
            'sku' => 'SUB-LPG-3',
            'nama' => 'Gas LPG 3 Kg',
            'unit_id' => $unitTbg->id,
            'is_subsidi' => true,
            'is_gas_lpg' => true,
            'is_pupuk_subsidi' => false,
            'harga_jual' => 18000,
            'is_active' => true,
        ]);
        $sphp = Product::create([
            'sku' => 'SUB-SPHP-5',
            'nama' => 'Beras SPHP 5 Kg',
            'unit_id' => $unitSak->id,
            'is_subsidi' => true,
            'is_pupuk_subsidi' => false,
            'harga_jual' => 62500,
            'is_active' => true,
        ]);
        $minyak = Product::create([
            'sku' => 'SUB-MK-1',
            'nama' => 'Minyakita 1 Liter',
            'unit_id' => $unitLtr->id,
            'is_subsidi' => true,
            'is_pupuk_subsidi' => false,
            'harga_jual' => 15700,
            'is_active' => true,
        ]);
        $pupuk = Product::create([
            'sku' => 'SUB-PUPUK-1',
            'nama' => 'Pupuk Urea Subsidi',
            'unit_id' => $unitSak->id,
            'is_subsidi' => true,
            'is_pupuk_subsidi' => true,
            'harga_jual' => 112500,
            'is_active' => true,
        ]);

        // RBAC aturan: Kasir ditolak 403, Asisten Manajer & Manajer diizinkan
        $this->actingAs($kasir)->get(route('cek-subsidi.rules'))->assertForbidden();
        $this->actingAs($asisten)->get(route('cek-subsidi.rules'))->assertOk();

        // Pupuk wajib ditolak saat mencoba membuat aturan
        $this->actingAs($manager)->post(route('cek-subsidi.rules.store'), [
            'product_id' => $pupuk->id,
            'scope_mode' => 'nik',
            'limit_primary_qty' => 2,
            'limit_primary_period' => 'bulanan',
        ])->assertSessionHasErrors('product_id');

        // Produk non-subsidi & subsidi nonaktif juga tidak boleh muncul di pilihan /cek-subsidi/aturan dan wajib ditolak backend
        $nonSubsidi = Product::create([
            'sku' => 'NON-SUB-01',
            'nama' => 'Beras Premium Reguler',
            'unit_id' => $unitSak->id,
            'is_subsidi' => false,
            'is_pupuk_subsidi' => false,
            'harga_jual' => 75000,
            'is_active' => true,
        ]);
        $subsidiNonaktif = Product::create([
            'sku' => 'SUB-OFF-01',
            'nama' => 'Komoditas Subsidi Nonaktif',
            'unit_id' => $unitSak->id,
            'is_subsidi' => true,
            'is_pupuk_subsidi' => false,
            'harga_jual' => 50000,
            'is_active' => false,
        ]);

        $this->actingAs($manager)
            ->get(route('cek-subsidi.rules'))
            ->assertOk()
            ->assertSee('SUB-LPG-3')
            ->assertSee('SUB-SPHP-5')
            ->assertSee('SUB-MK-1')
            ->assertDontSee('NON-SUB-01')
            ->assertDontSee('Beras Premium Reguler')
            ->assertDontSee('SUB-PUPUK-1')
            ->assertDontSee('Pupuk Urea Subsidi')
            ->assertDontSee('SUB-OFF-01')
            ->assertDontSee('Komoditas Subsidi Nonaktif');

        $this->actingAs($manager)->post(route('cek-subsidi.rules.store'), [
            'product_id' => $nonSubsidi->id,
            'scope_mode' => 'nik',
            'limit_primary_qty' => 2,
            'limit_primary_period' => 'bulanan',
        ])->assertSessionHasErrors('product_id');

        // Buat aturan: LPG (KK, 1/minggu & 4/bulan + pengingat MAP/MyPertamina), SPHP (NIK, 2/hari), Minyakita (Kombinasi, 1/hari)
        $lpgRule = SubsidyRule::create([
            'product_id' => $lpg->id,
            'nama_label' => 'Gas LPG 3 Kg Bersubsidi',
            'satuan_label' => 'tabung',
            'scope_mode' => 'kk',
            'limit_primary_qty' => 1,
            'limit_primary_period' => 'mingguan',
            'limit_secondary_qty' => 4,
            'limit_secondary_period' => 'bulanan',
            'external_notice' => 'Pastikan kuota juga masih tersedia di web MAP/MyPertamina.',
            'is_active' => true,
        ]);

        // updateRule() juga wajib menolak produk non-subsidi maupun pupuk bersubsidi
        $this->actingAs($manager)->put(route('cek-subsidi.rules.update', $lpgRule), [
            'product_id' => $nonSubsidi->id,
            'scope_mode' => 'kk',
            'limit_primary_qty' => 1,
            'limit_primary_period' => 'mingguan',
        ])->assertSessionHasErrors('product_id');

        $this->actingAs($manager)->put(route('cek-subsidi.rules.update', $lpgRule), [
            'product_id' => $pupuk->id,
            'scope_mode' => 'kk',
            'limit_primary_qty' => 1,
            'limit_primary_period' => 'mingguan',
        ])->assertSessionHasErrors('product_id');

        $this->assertSame($lpg->id, $lpgRule->fresh()->product_id);
        $this->assertNotNull($subsidiNonaktif->id);
        SubsidyRule::create([
            'product_id' => $sphp->id,
            'nama_label' => 'Beras SPHP Bulog 5 Kg',
            'satuan_label' => 'pcs',
            'scope_mode' => 'nik',
            'limit_primary_qty' => 2,
            'limit_primary_period' => 'harian',
            'is_active' => true,
        ]);
        SubsidyRule::create([
            'product_id' => $minyak->id,
            'nama_label' => 'Minyakita 1L',
            'satuan_label' => 'liter',
            'scope_mode' => 'kombinasi',
            'limit_primary_qty' => 1,
            'limit_primary_period' => 'harian',
            'is_active' => true,
        ]);

        // 2 anggota dalam 1 KK yang sama
        $kk = '3328130101900001';
        $nikA = '3328130101900011';
        $nikB = '3328130202920022';
        $ayah = $this->makeCustomer('Slamet Riyadi', $nikA, $kk);
        $ibu = $this->makeCustomer('Siti Nurjanah', $nikB, $kk);

        // Ayah membeli 1 LPG hari ini & 1 Minyakita hari ini
        $sale1 = Sale::create([
            'no_nota' => 'INV-SUB-001',
            'tanggal_transaksi' => now('Asia/Jakarta')->subHour(),
            'customer_id' => $ayah->id,
            'user_id' => $kasir->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_grand' => 33700,
        ]);
        SaleItem::create(['sale_id' => $sale1->id, 'product_id' => $lpg->id, 'qty' => 1, 'harga_satuan' => 18000, 'subtotal' => 18000]);
        SaleItem::create(['sale_id' => $sale1->id, 'product_id' => $minyak->id, 'qty' => 1, 'harga_satuan' => 15700, 'subtotal' => 15700]);

        // Pencarian dengan No. KK menampilkan kedua anggota & kartu menampilkan NIK/KK masked
        $this->actingAs($kasir)
            ->get(route('cek-subsidi.index', ['q' => $kk]))
            ->assertOk()
            ->assertSee('Slamet Riyadi')
            ->assertSee('Siti Nurjanah')
            ->assertSee($ayah->nik_masked)
            ->assertSee($ayah->kk_masked)
            ->assertDontSee($nikA)
            ->assertDontSee($nikB)
            ->assertDontSee('Catat Beli');

        // Cek kuota IBU melalui pencarian nama -> raw NIK maupun KK sama sekali tidak muncul di HTML
        $this->actingAs($kasir)
            ->get(route('cek-subsidi.index', ['q' => 'Siti Nurjanah', 'customer_id' => $ibu->id]))
            ->assertOk()
            ->assertSee('Tidak Bisa / Batas Tercapai')
            ->assertSee('Boleh Beli')
            ->assertSee('MAP/MyPertamina')
            ->assertSee('Slamet Riyadi')
            ->assertSee('Per KK')
            ->assertSee('Per NIK')
            ->assertSee('NIK + KK')
            ->assertDontSee($nikA)
            ->assertDontSee($nikB)
            ->assertDontSee($kk);

        // Endpoint riwayat JSON berpaginasi (read-only) mencakup transaksi se-KK untuk LPG
        $this->actingAs($kasir)
            ->getJson(route('cek-subsidi.history', ['rule' => $lpgRule->id, 'customer' => $ibu->id, 'per_page' => 5]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('items.0.no_nota', 'INV-SUB-001')
            ->assertJsonPath('items.0.is_other_member', true)
            ->assertJsonPath('items.0.buyer_name', 'Slamet Riyadi');

        // Live search JSON: kosong mengembalikan array kosong
        $this->actingAs($kasir)
            ->getJson(route('cek-subsidi.search', ['q' => '']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonCount(0, 'items');

        // Live search JSON: cari Nama -> hasil masked, tanpa plaintext NIK/KK/hash
        $resName = $this->actingAs($kasir)
            ->getJson(route('cek-subsidi.search', ['q' => 'Slamet']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('is_exact_kk', false)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('items.0.nama_lengkap', 'Slamet Riyadi')
            ->assertJsonPath('items.0.nik_masked', $ayah->nik_masked)
            ->assertJsonPath('items.0.kk_masked', $ayah->kk_masked)
            ->assertJsonMissingPath('items.0.nik_encrypted')
            ->assertJsonMissingPath('items.0.kk_encrypted')
            ->assertJsonMissingPath('items.0.nik_hash')
            ->assertJsonMissingPath('items.0.kk_hash');
        $this->assertStringNotContainsString($nikA, $resName->getContent());
        $this->assertStringNotContainsString($kk, $resName->getContent());

        // Live search JSON: cari 16 digit NIK -> hanya Siti Nurjanah, masked, tanpa bocor plaintext
        $resNik = $this->actingAs($kasir)
            ->getJson(route('cek-subsidi.search', ['q' => $nikB]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('is_exact_kk', false)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('items.0.nama_lengkap', 'Siti Nurjanah')
            ->assertJsonPath('items.0.nik_masked', $ibu->nik_masked)
            ->assertJsonPath('items.0.kk_masked', $ibu->kk_masked);
        $this->assertStringNotContainsString($nikB, $resNik->getContent());
        $this->assertStringNotContainsString($kk, $resNik->getContent());

        // Live search JSON: cari 16 digit No. KK -> is_exact_kk true, tampil 2 anggota keluarga masked
        $resKk = $this->actingAs($kasir)
            ->getJson(route('cek-subsidi.search', ['q' => $kk]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('is_exact_kk', true)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonCount(2, 'items');
        $this->assertStringNotContainsString($nikA, $resKk->getContent());
        $this->assertStringNotContainsString($nikB, $resKk->getContent());
        $this->assertStringNotContainsString($kk, $resKk->getContent());

        // Jika produk yang sudah punya aturan diubah menjadi non-subsidi (is_subsidi = false),
        // aturan otomatis tidak tampil di /cek-subsidi, tidak terhitung, history() 404, dan muncul badge peringatan di /cek-subsidi/aturan
        $lpg->update(['is_subsidi' => false]);

        $this->actingAs($kasir)
            ->get(route('cek-subsidi.index', ['q' => 'Siti Nurjanah', 'customer_id' => $ibu->id]))
            ->assertOk()
            ->assertDontSee('Gas LPG 3 Kg Bersubsidi')
            ->assertSee('2 komoditas aktif (non-pupuk)');

        $this->actingAs($kasir)
            ->getJson(route('cek-subsidi.history', ['rule' => $lpgRule->id, 'customer' => $ibu->id]))
            ->assertNotFound();

        $this->actingAs($manager)
            ->get(route('cek-subsidi.rules'))
            ->assertOk()
            ->assertSee('Produk Non-Subsidi — tidak tampil di Cek Kuota');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\QcInspection;
use App\Models\ReturnItem;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\DynamicConfigService;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicStbQcShareTest extends TestCase
{
    use RefreshDatabase;

    private string $lockFile;
    private bool $createdLockFile = false;

    /** @var array<int, string> */
    private array $tempPublicFiles = [];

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
        foreach ($this->tempPublicFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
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

    private function makeTempPublicPhoto(string $folder, string $filename): string
    {
        $rel = "uploads/{$folder}/test/{$filename}";
        $abs = public_path($rel);
        if (! is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0777, true);
        }
        // Minimal valid 1x1 PNG
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        file_put_contents($abs, $png);
        $this->tempPublicFiles[] = $abs;

        return $rel;
    }

    public function test_pengaturan_app_version_dan_branding_footer_dinamis(): void
    {
        $manager = $this->makeManager();
        $expectedVersion = kdkmp_app_version();

        $this->actingAs($manager)
            ->get(route('pengaturan.index', ['tab' => 'identitas']))
            ->assertOk()
            ->assertDontSee('name="settings[app_version]"', false)
            ->assertSee('v'.$expectedVersion)
            ->assertSee('Read-Only')
            ->assertSee('Diperbarui otomatis oleh sistem saat melakukan Update Aplikasi')
            ->assertSee('name="settings[app_name]"', false);

        // Percobaan ubah app_version manual lewat POST wajib diabaikan, sementara app_name tetap tersimpan
        $this->actingAs($manager)
            ->post(route('pengaturan.general'), [
                'group' => 'identitas',
                'settings' => [
                    'app_name' => 'KDKMP Merpati Portal',
                    'app_version' => '2.4.5',
                ],
            ])
            ->assertRedirect();

        $this->assertSame($expectedVersion, kdkmp_app_version());
        $this->assertSame('KDKMP Merpati Portal v'.$expectedVersion, kdkmp_app_branding());
    }

    public function test_stb_public_share_lifecycle_logos_notes_photos_wa_view_counter_and_410(): void
    {
        $manager = $this->makeManager();
        $unit = Unit::where('kode', 'PCS')->firstOrFail();
        $supplier = Supplier::create([
            'kode' => 'SUP-SHR',
            'nama' => 'PT. Sumber Makmur Nusantara',
            'kategori' => 'Agrinas',
            'no_whatsapp' => '081234567890',
            'is_active' => true,
        ]);
        $product = Product::create([
            'sku' => 'SHR-PROD-01',
            'nama' => 'Minyak Goreng Kemasan',
            'unit_id' => $unit->id,
            'harga_beli' => 14000,
            'harga_jual' => 16000,
            'sumber_barang' => 'AGRINAS',
            'is_active' => true,
        ]);

        // Set 2 logos + app branding
        $logo1 = $this->makeTempPublicPhoto('logos', 'logo-kiri-test.png');
        $logo2 = $this->makeTempPublicPhoto('logos', 'logo-kanan-test.png');
        $cfg = app(DynamicConfigService::class);
        $cfg->setMany([
            'app_name' => 'KDKMP Monitoring Pro',
            'app_version' => '1.8.2',
            'logo_kop_kiri' => json_encode(['local_path' => $logo1]),
            'logo_kop_kanan' => json_encode(['local_path' => $logo2]),
        ], 'general');

        $stbPhotoRel = $this->makeTempPublicPhoto('stb', 'bukti-stb-1.png');

        $stb = Stb::create([
            'no_stb' => 'STB-20261218-901',
            'no_do' => 'DO-901',
            'no_po' => 'PO-901',
            'tanggal_terima' => now(),
            'supplier_id' => $supplier->id,
            'received_by' => $manager->id,
            'catatan' => 'Catatan Internal Gudang Rahasia STB',
            'photos' => [
                ['local_path' => $stbPhotoRel, 'original_name' => 'surat-jalan-droping.png', 'file_size' => 120],
            ],
            'qc_status' => 'completed',
        ]);

        StbItem::create([
            'stb_id' => $stb->id,
            'product_id' => $product->id,
            'qty_diterima' => 50,
            'harga_beli_satuan' => 14000,
            'qty_baik' => 45,
            'qty_rusak' => 5,
            'qc_checked' => true,
        ]);

        // Rute internal /stb/{stb}/pdf tetap wajib auth
        $this->get(route('stb.pdf', $stb))->assertRedirect(route('login'));

        // Buat link STB: 3 hari, hide notes, logo_1 saja
        $res = $this->actingAs($manager)->postJson(route('stb.share.save', $stb), [
            'expiry_preset' => '3',
            'show_notes' => 0,
            'logo_mode' => 'logo_1',
            'action_mode' => 'save',
        ]);

        $res->assertOk()->assertJsonPath('ok', true);
        $token1 = $res->json('share.token');
        $this->assertNotEmpty($token1);
        $this->assertSame(0, $res->json('share.views_count'));

        // Cek pesan WA memuat link, masa berlaku 3 hari, dan footer nama + versi aplikasi
        $waText = $res->json('share.wa_text');
        $this->assertStringContainsString('Laporan Penerimaan Barang (STB)', $waText);
        $this->assertStringContainsString("/bukti-stb/{$token1}", $waText);
        $this->assertStringContainsString('berlaku selama 3 hari', $waText);
        $this->assertStringContainsString('Dikirim melalui KDKMP Monitoring Pro v1.8.2', $waText);

        // Buka halaman publik sebagai pengunjung tanpa login (Human UA) -> +1 counter
        $pubRes = $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X)'])
            ->get(route('public.stb.show', ['token' => $token1]));

        $pubRes->assertOk()
            ->assertSee('STB-20261218-901')
            ->assertSee('Minyak Goreng Kemasan')
            ->assertSee('berlaku selama 3 hari')
            ->assertSee('KDKMP Monitoring Pro v1.8.2')
            ->assertSee($logo1)
            ->assertDontSee($logo2)
            ->assertDontSee('Catatan Internal Gudang Rahasia STB')
            ->assertDontSee('Rusak: 5');

        $stb->refresh();
        $this->assertSame(1, $stb->share_views_count);
        $this->assertNotNull($stb->share_last_viewed_at);

        // Refresh di session yang sama tidak menggandakan counter
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X)'])
            ->get(route('public.stb.show', ['token' => $token1]))
            ->assertOk();
        $this->assertSame(1, $stb->fresh()->share_views_count);

        // Bot preview / PDF / foto tidak menaikkan counter
        $this->withHeaders(['User-Agent' => 'WhatsApp/2.23.20.0 A'])
            ->get(route('public.stb.show', ['token' => $token1]))
            ->assertOk();
        $this->assertSame(1, $stb->fresh()->share_views_count);

        $this->get(route('public.stb.pdf', ['token' => $token1]))
            ->assertOk()
            ->assertSee('SURAT TERIMA BARANG')
            ->assertSee('KDKMP Monitoring Pro v1.8.2')
            ->assertDontSee('Catatan Internal Gudang Rahasia STB');

        // Unduh foto satu per satu & inline preview
        $this->get(route('public.stb.photo', ['token' => $token1, 'photo' => '0']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $dlRes = $this->get(route('public.stb.photo', ['token' => $token1, 'photo' => '0', 'download' => 1]));
        $dlRes->assertOk();
        $this->assertStringContainsString('attachment', (string) $dlRes->headers->get('Content-Disposition'));
        $this->assertSame(1, $stb->fresh()->share_views_count);

        // Update pengaturan: aktifkan catatan & ganti kedua logo ('both'), mode save (pertahankan token & views)
        $resUpdate = $this->actingAs($manager)->postJson(route('stb.share.save', $stb), [
            'expiry_preset' => 'unlimited',
            'show_notes' => 1,
            'logo_mode' => 'both',
            'action_mode' => 'save',
        ]);
        $resUpdate->assertOk()
            ->assertJsonPath('share.token', $token1)
            ->assertJsonPath('share.views_count', 1)
            ->assertJsonPath('share.is_unlimited', true);

        $this->get(route('public.stb.show', ['token' => $token1]))
            ->assertOk()
            ->assertSee('Catatan Internal Gudang Rahasia STB')
            ->assertSee('tanpa batas waktu')
            ->assertSee($logo1)
            ->assertSee($logo2);

        // Buat Link Baru -> token lama harus 410 Gone, counter reset ke 0
        $resRegen = $this->actingAs($manager)->postJson(route('stb.share.save', $stb), [
            'expiry_preset' => '7',
            'show_notes' => 0,
            'logo_mode' => 'logo_2',
            'action_mode' => 'regenerate',
        ]);
        $token2 = $resRegen->json('share.token');
        $this->assertNotSame($token1, $token2);
        $this->assertSame(0, $resRegen->json('share.views_count'));

        $this->get(route('public.stb.show', ['token' => $token1]))->assertStatus(410);
        $this->get(route('public.stb.pdf', ['token' => $token1]))->assertStatus(410);
        $this->get(route('public.stb.photo', ['token' => $token1, 'photo' => '0']))->assertStatus(410);

        $this->get(route('public.stb.show', ['token' => $token2]))
            ->assertOk()
            ->assertSee($logo2)
            ->assertDontSee($logo1);

        // Cabut link -> langsung 410 Gone
        $this->actingAs($manager)
            ->deleteJson(route('stb.share.revoke', $stb))
            ->assertOk()
            ->assertJsonPath('share.has_token', false);

        $this->get(route('public.stb.show', ['token' => $token2]))->assertStatus(410);
        $this->get(route('public.stb.photo', ['token' => $token2, 'photo' => '0']))->assertStatus(410);

        // Simulasikan link kedaluwarsa -> 410 Gone beserta endpoint PDF & foto
        $stb->forceFill([
            'share_token' => 'expired-token-uuid-test',
            'share_expires_at' => now()->subMinute(),
        ])->save();

        $this->get(route('public.stb.show', ['token' => 'expired-token-uuid-test']))
            ->assertStatus(410)
            ->assertDontSee('STB-20261218-901');
        $this->get(route('public.stb.pdf', ['token' => 'expired-token-uuid-test']))->assertStatus(410);
        $this->get(route('public.stb.photo', ['token' => 'expired-token-uuid-test', 'photo' => '0']))->assertStatus(410);
    }

    public function test_qc_public_share_with_returns_reason_qc_only_photos_and_telegram_fallback(): void
    {
        $manager = $this->makeManager();
        $unit = Unit::where('kode', 'KG')->firstOrFail();
        $supplier = Supplier::create([
            'kode' => 'SUP-QC',
            'nama' => 'CV. Tani Jaya',
            'kategori' => 'Agrinas',
            'is_active' => true,
        ]);
        $product = Product::create([
            'sku' => 'QC-PROD-01',
            'nama' => 'Beras Medium 5Kg',
            'unit_id' => $unit->id,
            'harga_beli' => 60000,
            'harga_jual' => 68000,
            'sumber_barang' => 'AGRINAS',
            'is_active' => true,
        ]);

        // STB punya foto penerimaan lokal, tetapi QC hanya punya foto Telegram (fallback)
        $stbReceiptPhoto = $this->makeTempPublicPhoto('stb', 'stb-receipt-only.png');
        $stb = Stb::create([
            'no_stb' => 'STB-20261218-902',
            'no_do' => 'DO-902',
            'no_po' => 'PO-902',
            'tanggal_terima' => now(),
            'supplier_id' => $supplier->id,
            'received_by' => $manager->id,
            'photos' => [['local_path' => $stbReceiptPhoto, 'original_name' => 'penerimaan.png']],
            'qc_status' => 'pending',
        ]);

        $stbItem = StbItem::create([
            'stb_id' => $stb->id,
            'product_id' => $product->id,
            'qty_diterima' => 20,
            'harga_beli_satuan' => 60000,
        ]);

        // Tidak bisa buat link QC sebelum selesai QC
        $this->actingAs($manager)->postJson(route('qc.share.save', $stb), [
            'expiry_preset' => '3',
            'show_notes' => 0,
            'logo_mode' => 'both',
        ])->assertStatus(422);

        // Selesaikan QC dengan barang rusak + alasan rusak di returns + foto QC Telegram
        $stbItem->update([
            'qty_baik' => 18,
            'qty_rusak' => 2,
            'kode_batch' => 'BCH-902',
            'expired_date' => '2027-06-30',
            'qc_checked' => true,
        ]);
        $stb->update(['qc_status' => 'completed']);

        QcInspection::create([
            'stb_id' => $stb->id,
            'inspected_by' => $manager->id,
            'inspected_at' => now(),
            'catatan' => '2 karung sobek di sudut kemasan saat droping',
            'photos' => [
                ['local_path' => 'uploads/qc/missing-file.jpg', 'telegram_file_id' => 'tg_qc_file_902', 'original_name' => 'bukti-rusak-qc.jpg'],
            ],
        ]);

        ReturnItem::create([
            'no_retur' => 'RTR-902',
            'stb_id' => $stb->id,
            'supplier_id' => $supplier->id,
            'product_id' => $product->id,
            'qty' => 2,
            'alasan' => 'Kemasan karung sobek dan basah',
            'sumber_retur' => 'qc_droping',
            'status' => 'menunggu',
            'tanggal_retur' => now(),
            'created_by' => $manager->id,
        ]);

        // Halaman admin /qc-gudang menampilkan kolom Aksi + Bagikan Link & PDF QC
        $this->actingAs($manager)
            ->get(route('qc.index', ['tab' => 'qc']))
            ->assertOk()
            ->assertSee('Bagikan Link')
            ->assertSee(route('qc.report.pdf', $stb));

        // Buat link publik QC
        $qcShareRes = $this->actingAs($manager)->postJson(route('qc.share.save', $stb), [
            'expiry_preset' => 'custom_days',
            'custom_days' => 5,
            'show_notes' => 1,
            'logo_mode' => 'both',
        ]);
        $qcShareRes->assertOk();
        $qcToken = $qcShareRes->json('share.token');
        $this->assertNotEmpty($qcToken);
        $this->assertStringContainsString('Laporan Hasil QC Droping', $qcShareRes->json('share.wa_text'));

        // Pastikan link STB dan link QC independen (saat STB dibuat token terpisah, kedua token berbeda)
        $stbShareRes = $this->actingAs($manager)->postJson(route('stb.share.save', $stb), [
            'expiry_preset' => '3',
            'show_notes' => 0,
            'logo_mode' => 'both',
        ])->assertOk();
        $this->assertNotSame($qcToken, $stbShareRes->json('share.token'));

        // Kunjungi halaman publik Hasil QC sebagai tamu
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'])
            ->get(route('public.qc.show', ['token' => $qcToken]))
            ->assertOk()
            ->assertSee('STB-20261218-902')
            ->assertSee('Beras Medium 5Kg')
            ->assertSee('Kemasan karung sobek dan basah')
            ->assertSee('2 karung sobek di sudut kemasan saat droping')
            ->assertSee('BCH-902')
            ->assertSee('bukti-rusak-qc.jpg')
            ->assertDontSee('penerimaan.png');

        $this->assertSame(1, $stb->fresh()->qc_share_views_count);

        // Template PDF A4 Hasil QC publik
        $this->get(route('public.qc.pdf', ['token' => $qcToken]))
            ->assertOk()
            ->assertSee('LAPORAN HASIL QC DROPING')
            ->assertSee('Kemasan karung sobek dan basah');

        // Simulasikan fallback stream foto QC dari Telegram Cloud ketika local_path hilang
        app(DynamicConfigService::class)->setMany([
            'telegram_bot_token' => '123456:FAKE_TEST_BOT_TOKEN',
            'telegram_chat_id' => '-1001234567890',
        ], 'telegram');

        $fakeJpg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
        Http::fake([
            'https://api.telegram.org/bot*/getFile*' => Http::response([
                'ok' => true,
                'result' => ['file_path' => 'photos/bukti-qc.jpg'],
            ], 200),
            'https://api.telegram.org/file/bot*/photos/bukti-qc.jpg' => Http::response($fakeJpg, 200),
        ]);

        $tgPhotoRes = $this->get(route('public.qc.photo', ['token' => $qcToken, 'photo' => '0', 'download' => 1]));
        $tgPhotoRes->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('attachment', (string) $tgPhotoRes->headers->get('Content-Disposition'));
    }

    public function test_custom_expires_at_in_past_is_rejected_with_422(): void
    {
        $manager = $this->makeManager();
        $supplier = Supplier::create(['kode' => 'SUP-PST', 'nama' => 'PT. Past Test', 'kategori' => 'Agrinas', 'is_active' => true]);
        $stb = Stb::create([
            'no_stb' => 'STB-PAST-01',
            'tanggal_terima' => now(),
            'supplier_id' => $supplier->id,
            'received_by' => $manager->id,
            'qc_status' => 'pending',
        ]);

        $this->actingAs($manager)->postJson(route('stb.share.save', $stb), [
            'expiry_preset' => 'custom_date',
            'custom_expires_at' => now('Asia/Jakarta')->subHours(2)->format('Y-m-d\TH:i'),
            'show_notes' => 0,
            'logo_mode' => 'both',
        ])->assertStatus(422)->assertJsonValidationErrors(['custom_expires_at']);
    }

    public function test_pengaturan_wa_templates_mendukung_kategori_qc_variabel_link_dan_sinkron_ke_stb(): void
    {
        $manager = $this->makeManager();
        $supplier = Supplier::create(['kode' => 'SUP-WA', 'nama' => 'PT. WA Sync', 'kategori' => 'Agrinas', 'is_active' => true]);
        $stb = Stb::create([
            'no_stb' => 'STB-WA-99',
            'tanggal_terima' => now(),
            'supplier_id' => $supplier->id,
            'received_by' => $manager->id,
            'qc_status' => 'completed',
        ]);

        // Halaman /pengaturan?tab=wa memuat template baru, kategori QC, & variabel Link Publik
        $this->actingAs($manager)
            ->get(route('pengaturan.index', ['tab' => 'wa']))
            ->assertOk()
            ->assertSee('Bagikan Link Publik Penerimaan STB')
            ->assertSee('Bagikan Link Publik Hasil QC Droping')
            ->assertSee('{LINK_PUBLIK}')
            ->assertSee('{MASA_BERLAKU_LINK}')
            ->assertSee('{APLIKASI_BRANDING}')
            ->assertSee('Hasil QC Droping');

        // Admin bisa membuat template baru kategori qc dengan variabel link & branding
        $this->actingAs($manager)
            ->post(route('pengaturan.wa.store'), [
                'kode' => 'qc-kustom-mitra',
                'nama' => 'Laporan QC Kustom Mitra',
                'kategori' => 'qc',
                'isi_template' => 'QC {NO_STB}: {LINK_PUBLIK} | {MASA_BERLAKU_LINK} | {APLIKASI_BRANDING}',
            ])
            ->assertRedirect(route('pengaturan.index', ['tab' => 'wa']));

        $this->assertDatabaseHas('wa_templates', [
            'kode' => 'qc-kustom-mitra',
            'kategori' => 'qc',
        ]);

        // Custom edit pada stb-link-publik langsung mengubah pesan WA Bagikan Link STB
        $stbTpl = \App\Models\WaTemplate::where('kode', 'stb-link-publik')->firstOrFail();
        $this->actingAs($manager)
            ->put(route('pengaturan.wa.update', $stbTpl), [
                'nama' => $stbTpl->nama,
                'kategori' => 'stb',
                'isi_template' => 'KUSTOM STB {NO_STB} => {LINK_PUBLIK} ({MASA_BERLAKU_LINK}) via {APLIKASI_BRANDING}',
            ])
            ->assertRedirect(route('pengaturan.index', ['tab' => 'wa']));

        $shareRes = $this->actingAs($manager)
            ->postJson(route('stb.share.save', $stb), [
                'expiry_preset' => '3',
                'show_notes' => 0,
                'logo_mode' => 'both',
            ])
            ->assertOk();

        $waText = $shareRes->json('share.wa_text');
        $token = $shareRes->json('share.token');
        $this->assertStringContainsString("KUSTOM STB STB-WA-99 => ", $waText);
        $this->assertStringContainsString("/bukti-stb/{$token}", $waText);
        $this->assertStringContainsString('berlaku selama 3 hari', $waText);
        $this->assertStringContainsString('via '.kdkmp_app_branding(), $waText);
    }

    public function test_pengaturan_wa_ajax_crud_and_paginated_variable_controls(): void
    {
        $manager = $this->makeManager();

        $this->actingAs($manager)
            ->get(route('pengaturan.index', ['tab' => 'wa']))
            ->assertOk()
            ->assertSee('guideOpen: false', false)
            ->assertSee('varPerPage: 10', false)
            ->assertSee('Memuat data...')
            ->assertSee("key: 'kejadian'", false)
            ->assertSee('{NO_LAPORAN}')
            ->assertSee('{OBJEK_KEJADIAN}');

        // 422 validasi gagal via JSON AJAX
        $this->actingAs($manager)
            ->postJson(route('pengaturan.wa.store'), [
                'kode' => '',
                'nama' => '',
                'kategori' => 'invalid',
                'isi_template' => '',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['kode', 'nama', 'kategori', 'isi_template']);

        // Store via JSON AJAX
        $storeRes = $this->actingAs($manager)
            ->postJson(route('pengaturan.wa.store'), [
                'kode' => 'wa-ajax-test-01',
                'nama' => 'Template WA AJAX',
                'kategori' => 'kejadian',
                'isi_template' => 'Laporan {NO_LAPORAN}: {OBJEK_KEJADIAN}',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('template.kode', 'wa-ajax-test-01');

        $tplId = $storeRes->json('template.id');
        $this->assertIsArray($storeRes->json('templates'));

        // Update via JSON AJAX
        $this->actingAs($manager)
            ->putJson(route('pengaturan.wa.update', $tplId), [
                'nama' => 'Template WA AJAX Diperbarui',
                'kategori' => 'kejadian',
                'isi_template' => 'Update {NO_LAPORAN} - {STATUS_KEJADIAN}',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('template.nama', 'Template WA AJAX Diperbarui');

        // Destroy via JSON AJAX
        $this->actingAs($manager)
            ->deleteJson(route('pengaturan.wa.destroy', $tplId))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted_id', $tplId);

        $this->assertDatabaseMissing('wa_templates', ['id' => $tplId]);
    }
}

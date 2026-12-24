<?php

namespace Tests\Feature;

use App\Models\SarprasAsset;
use App\Models\SarprasCategory;
use App\Models\SarprasHandover;
use App\Models\User;
use App\Models\WaTemplate;
use App\Services\SarprasService;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SarprasHandoverTest extends TestCase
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

    private function seedAssets(): array
    {
        $vehCat = SarprasCategory::where('is_vehicle', true)->firstOrFail();
        $nonVehCat = SarprasCategory::where('is_vehicle', false)->firstOrFail();

        $motor = SarprasAsset::create([
            'kode_aset' => 'SRP-2026-101',
            'category_id' => $vehCat->id,
            'nama_aset' => 'Motor Bak Roda 3',
            'tipe_aset' => 'unit',
            'qty' => 2,
            'plat_nomor_list' => ['G 5678 BB', 'G 9012 CC'],
            'nomor_seri_atau_plat' => 'G 5678 BB, G 9012 CC',
            'kondisi_saat_ini' => 'Baik',
            'nilai_perolehan' => 45000000,
        ]);

        $freezer = SarprasAsset::create([
            'kode_aset' => 'SRP-2026-102',
            'category_id' => $nonVehCat->id,
            'nama_aset' => 'Freezer Box 300L',
            'tipe_aset' => 'unit',
            'qty' => 1,
            'nomor_seri_atau_plat' => 'SN-FRZ-001',
            'kondisi_saat_ini' => 'Baik',
            'nilai_perolehan' => 6500000,
        ]);

        return [$motor, $freezer];
    }

    public function test_tab5_renders_and_wa_template_is_seeded(): void
    {
        $user = $this->makeUser('Manajer');
        [$motor, $freezer] = $this->seedAssets();

        $this->assertTrue(
            WaTemplate::where('kode', 'penerimaan-sarpras-link-publik')
                ->where('kategori', 'penerimaan_sarpras')
                ->exists()
        );

        $res = $this->actingAs($user)->get(route('sarpras.index', ['tab' => 'penerimaan']));
        $res->assertOk()
            ->assertSee('5. Penerimaan / Pengambilan')
            ->assertSee('Berita Acara Penerimaan / Pengambilan SARPRAS')
            ->assertSee('Informasi Gerai')
            ->assertSee('SRP-2026-101')
            ->assertSee('SRP-2026-102');
    }

    public function test_store_multi_item_handover_with_two_vehicle_plates_and_does_not_mutate_assets(): void
    {
        Http::fake();
        $user = $this->makeUser('Manajer');
        [$motor, $freezer] = $this->seedAssets();

        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

        $res = $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'penerimaan',
            'tanggal_serah_terima' => '2026-12-24',
            'jam_wib' => '13:30',
            'nomor_referensi' => 'SJ-AGR-009',
            'perusahaan_pengirim' => 'PT. Agrinas Logistik',
            'plat_kendaraan_pengantar' => 'b9999zz',
            'nama_kurir' => 'Budi Kurir',
            'wa_kurir' => '081234567890',
            'nama_penerima' => 'Wahyu Manajer',
            'jabatan_penerima' => 'Manajer',
            'wa_penerima' => '085678901234',
            'keterangan' => 'Diterima dalam kondisi tersegel.',
            'items' => [
                [
                    'asset_id' => $motor->id,
                    'identitas_unit' => 'g5678bb',
                    'qty' => 1,
                    'kondisi' => 'baik',
                    'catatan_item' => 'Lengkap kunci & STNK',
                ],
                [
                    'asset_id' => $motor->id,
                    'identitas_unit' => 'g9012cc',
                    'qty' => 1,
                    'kondisi' => 'rusak_ringan',
                    'catatan_item' => 'Spion kanan kendor',
                ],
                [
                    'asset_id' => $freezer->id,
                    'identitas_unit' => 'SN-FRZ-001',
                    'qty' => 1,
                    'kondisi' => 'baik',
                    'catatan_item' => 'Normal',
                ],
            ],
            'photos' => [
                ['data_url' => $tinyPng, 'name' => 'bukti-1.png'],
            ],
        ]);

        $res->assertRedirect(route('sarpras.index', ['tab' => 'penerimaan']));

        $hv = SarprasHandover::with('items')->firstOrFail();
        $this->assertStringStartsWith('BAST-SRP-20261224-', $hv->nomor_dokumen);
        $this->assertSame('081234567890', $hv->wa_kurir);
        $this->assertSame('085678901234', $hv->wa_penerima);
        $this->assertSame('B 9999 ZZ', $hv->plat_kendaraan_pengantar);
        $this->assertCount(3, $hv->items);
        $this->assertSame('G 5678 BB', $hv->items[0]->identitas_unit);
        $this->assertSame('G 9012 CC', $hv->items[1]->identitas_unit);
        $this->assertNotNull($hv->public_token);
        $this->assertCount(1, $hv->photos ?? []);

        foreach (($hv->photos ?? []) as $ph) {
            if (! empty($ph['local_path'])) {
                $this->tempFiles[] = public_path($ph['local_path']);
            }
        }

        // Pastikan buku induk aset TIDAK berubah
        $motorFresh = $motor->fresh();
        $freezerFresh = $freezer->fresh();
        $this->assertSame(2, $motorFresh->qty);
        $this->assertSame('Baik', $motorFresh->kondisi_saat_ini);
        $this->assertSame(1, $freezerFresh->qty);
        $this->assertSame('Baik', $freezerFresh->kondisi_saat_ini);
    }

    public function test_anti_duplicate_blocks_same_non_vehicle_or_same_vehicle_plate(): void
    {
        $user = $this->makeUser('Manajer');
        [$motor, $freezer] = $this->seedAssets();

        // Duplikat non-kendaraan
        $res1 = $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'penerimaan',
            'tanggal_serah_terima' => '2026-12-24',
            'jam_wib' => '10:00',
            'perusahaan_pengirim' => 'Vendor A',
            'nama_kurir' => 'Kurir',
            'wa_kurir' => '081200001111',
            'nama_penerima' => 'Penerima',
            'wa_penerima' => '081200002222',
            'items' => [
                ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'baik'],
                ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'baik'],
            ],
        ]);
        $res1->assertSessionHasErrors('items.1.asset_id');

        // Duplikat kendaraan dengan plat sama
        $res2 = $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'pengambilan',
            'tanggal_serah_terima' => '2026-12-24',
            'jam_wib' => '11:00',
            'perusahaan_pengirim' => 'Vendor B',
            'asal_pengambilan' => 'Gudang Pusat',
            'nama_kurir' => 'Kurir 2',
            'wa_kurir' => '081200003333',
            'nama_penerima' => 'Penerima 2',
            'wa_penerima' => '081200004444',
            'items' => [
                ['asset_id' => $motor->id, 'identitas_unit' => 'G 5678 BB', 'qty' => 1, 'kondisi' => 'baik'],
                ['asset_id' => $motor->id, 'identitas_unit' => 'g5678bb', 'qty' => 1, 'kondisi' => 'baik'],
            ],
        ]);
        $res2->assertSessionHasErrors('items.1.identitas_unit');
    }

    public function test_public_link_pdf_wa_and_revoke_lifecycle(): void
    {
        $user = $this->makeUser('Manajer');
        [$motor, $freezer] = $this->seedAssets();

        $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'pengambilan',
            'tanggal_serah_terima' => '2026-12-24',
            'jam_wib' => '14:15',
            'perusahaan_pengirim' => 'PT. Vendor Mandiri',
            'asal_pengambilan' => 'Gudang Kab. Tegal',
            'nama_kurir' => 'Agus',
            'wa_kurir' => '081311112222',
            'nama_penerima' => 'Siti',
            'wa_penerima' => '081322223333',
            'keterangan' => 'Pengambilan unit display.',
            'items' => [
                ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'baik', 'catatan_item' => 'Lengkap rak'],
            ],
        ])->assertRedirect();

        $hv = SarprasHandover::firstOrFail();

        // Internal PDF
        $this->actingAs($user)->get(route('sarpras.penerimaan.pdf', $hv))
            ->assertOk()
            ->assertSee($hv->nomor_dokumen)
            ->assertSee('Freezer Box 300L');

        // WA message variables
        $waText = app(SarprasService::class)->buildHandoverWaMessage($hv);
        $this->assertStringContainsString($hv->nomor_dokumen, $waText);
        $this->assertStringContainsString('PT. Vendor Mandiri', $waText);
        $this->assertStringContainsString('Agus', $waText);
        $this->assertStringContainsString('Freezer Box 300L', $waText);
        $this->assertStringContainsString('/bukti-penerimaan-sarpras/'.$hv->public_token, $waText);

        // Public page (guest, no login required, zero price leaked)
        $pubRes = $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120.0')
            ->get(route('public.sarpras-handover.show', ['token' => $hv->public_token]));
        $pubRes->assertOk()
            ->assertSee($hv->nomor_dokumen)
            ->assertSee('Freezer Box 300L')
            ->assertSee('PT. Vendor Mandiri')
            ->assertDontSee('6.500.000')
            ->assertDontSee('45.000.000');
        $this->assertSame(1, $hv->fresh()->share_views_count);

        // Public PDF
        $this->get(route('public.sarpras-handover.pdf', ['token' => $hv->public_token]))
            ->assertOk()
            ->assertSee($hv->nomor_dokumen)
            ->assertDontSee('6.500.000');

        // Regenerate link invalidates old token
        $oldToken = $hv->public_token;
        $this->actingAs($user)->postJson(route('sarpras.penerimaan.share.save', $hv), [
            'expiry_preset' => '7',
            'show_notes' => 1,
            'logo_mode' => 'logo_1',
            'action_mode' => 'regenerate',
        ])->assertOk()->assertJsonPath('ok', true);

        $newToken = $hv->fresh()->public_token;
        $this->assertNotSame($oldToken, $newToken);
        $this->get(route('public.sarpras-handover.show', ['token' => $oldToken]))->assertStatus(410);
        $this->get(route('public.sarpras-handover.show', ['token' => $newToken]))->assertOk();

        // Revoke link returns 410 Gone
        $this->actingAs($user)->deleteJson(route('sarpras.penerimaan.share.revoke', $hv))
            ->assertOk()->assertJsonPath('ok', true);
        $this->get(route('public.sarpras-handover.show', ['token' => $newToken]))->assertStatus(410);
    }

    public function test_edit_filter_delete_and_asset_stays_intact(): void
    {
        $user = $this->makeUser('Manajer');
        [$motor, $freezer] = $this->seedAssets();

        $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'penerimaan',
            'tanggal_serah_terima' => '2026-12-20',
            'jam_wib' => '09:00',
            'perusahaan_pengirim' => 'Logistik Alpha',
            'nama_kurir' => 'Dedi',
            'wa_kurir' => '081299990001',
            'nama_penerima' => 'Admin',
            'wa_penerima' => '081299990002',
            'items' => [
                ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'baik'],
            ],
        ])->assertRedirect();

        $hv = SarprasHandover::firstOrFail();

        // Filter search & jenis
        $this->actingAs($user)->get(route('sarpras.index', ['tab' => 'penerimaan', 'q' => 'Alpha', 'jenis' => 'penerimaan']))
            ->assertOk()->assertSee('Logistik Alpha');
        $this->actingAs($user)->get(route('sarpras.index', ['tab' => 'penerimaan', 'q' => 'Alpha', 'jenis' => 'pengambilan']))
            ->assertOk()->assertDontSee('Logistik Alpha');

        // Edit
        $this->actingAs($user)->put(route('sarpras.penerimaan.update', $hv), [
            'jenis_aktivitas' => 'pengambilan',
            'tanggal_serah_terima' => '2026-12-21',
            'jam_wib' => '15:00',
            'perusahaan_pengirim' => 'Logistik Beta',
            'asal_pengambilan' => 'Vendor Slawi',
            'nama_kurir' => 'Dedi Edit',
            'wa_kurir' => '081299990009',
            'nama_penerima' => 'Admin',
            'wa_penerima' => '081299990002',
            'items' => [
                ['asset_id' => $motor->id, 'identitas_unit' => 'G 5678 BB', 'qty' => 1, 'kondisi' => 'kurang_tidak_lengkap'],
            ],
        ])->assertRedirect();

        $hv->refresh();
        $this->assertSame('pengambilan', $hv->jenis_aktivitas);
        $this->assertSame('Logistik Beta', $hv->perusahaan_pengirim);
        $this->assertSame('Baik', $motor->fresh()->kondisi_saat_ini);

        // Delete
        $this->actingAs($user)->delete(route('sarpras.penerimaan.destroy', $hv))->assertRedirect();
        $this->assertDatabaseMissing('sarpras_handovers', ['id' => $hv->id]);
        $this->assertDatabaseHas('sarpras_assets', ['id' => $motor->id, 'qty' => 2, 'kondisi_saat_ini' => 'Baik']);
    }

    public function test_rbac_blocks_delete_for_supir_and_penerimaan_xdata_has_no_stray_quotes(): void
    {
        $supir = $this->makeUser('Supir');
        $manajer = $this->makeUser('Manajer');
        [, $freezer] = $this->seedAssets();

        $this->actingAs($manajer)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'penerimaan',
            'tanggal_serah_terima' => '2026-12-24',
            'jam_wib' => '12:00',
            'perusahaan_pengirim' => 'Vendor X',
            'nama_kurir' => 'Kurir X',
            'wa_kurir' => '081111111111',
            'nama_penerima' => 'Admin X',
            'wa_penerima' => '082222222222',
            'items' => [
                ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'baik'],
            ],
        ])->assertRedirect();

        $hv = SarprasHandover::firstOrFail();

        $this->actingAs($supir)->delete(route('sarpras.penerimaan.destroy', $hv))->assertForbidden();
        $this->actingAs($supir)->put(route('sarpras.penerimaan.update', $hv), [])->assertForbidden();

        // Pastikan tidak ada kutip ganda nyasar di dalam atribut x-data utama
        $blade = file_get_contents(resource_path('views/sarpras/partials/penerimaan.blade.php'));
        $this->assertNotFalse($blade);
        $this->assertMatchesRegularExpression('/<div\s+x-data="\{/', $blade);
        $this->assertStringNotContainsString('->role,', $blade);
    }

    public function test_qc_status_belum_qc_to_sudah_qc_workflow_validation_ajax_pdf_public_and_wa(): void
    {
        $user = $this->makeUser('Manajer');
        [$motor, $freezer] = $this->seedAssets();

        // 1. Simpan baru dengan status default Belum di-QC dan kondisi barang belum_qc
        $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'penerimaan',
            'tanggal_serah_terima' => '2026-12-24',
            'jam_wib' => '13:00',
            'perusahaan_pengirim' => 'PT. QC Test',
            'nama_kurir' => 'Kurir QC',
            'wa_kurir' => '081277770001',
            'nama_penerima' => 'Penerima QC',
            'wa_penerima' => '081277770002',
            'items' => [
                ['asset_id' => $motor->id, 'identitas_unit' => 'G 5678 BB', 'qty' => 1, 'kondisi' => 'belum_qc'],
                ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'belum_qc'],
            ],
        ])->assertRedirect();

        $hv = SarprasHandover::with('items')->firstOrFail();
        $this->assertSame('belum_qc', $hv->status_qc);
        $this->assertNull($hv->tanggal_qc);
        $this->assertNull($hv->nama_pemeriksa_qc);
        $this->assertSame('belum_qc', $hv->items[0]->kondisi);

        // Cek tampilan tabel, filter status_qc, PDF A4, Link Publik, dan WA
        $this->actingAs($user)->get(route('sarpras.index', ['tab' => 'penerimaan', 'status_qc' => 'belum_qc']))
            ->assertOk()
            ->assertSee('⏳ Belum di-QC')
            ->assertSee('Update QC')
            ->assertSee('PT. QC Test');

        $this->actingAs($user)->get(route('sarpras.index', ['tab' => 'penerimaan', 'status_qc' => 'sudah_qc']))
            ->assertOk()
            ->assertDontSee('PT. QC Test');

        $this->actingAs($user)->get(route('sarpras.penerimaan.pdf', $hv))
            ->assertOk()
            ->assertSee('STATUS: BARANG DITERIMA')
            ->assertSee('BELUM DI-QC')
            ->assertSee('Belum di-QC');

        $this->get(route('public.sarpras-handover.show', ['token' => $hv->public_token]))
            ->assertOk()
            ->assertSee('STATUS: BARANG DITERIMA — BELUM DI-QC')
            ->assertSee('Belum di-QC');

        $waBelum = app(SarprasService::class)->buildHandoverWaMessage($hv);
        $this->assertStringContainsString('Belum di-QC (Barang baru diterima)', $waBelum);

        // 2. Validasi AJAX menolak ubah ke sudah_qc bila masih ada item kondisi belum_qc
        $failRes = $this->actingAs($user)
            ->withHeader('X-Kdkmp-Modal-Ajax', '1')
            ->withHeader('Accept', 'application/json')
            ->put(route('sarpras.penerimaan.update', $hv), [
                'jenis_aktivitas' => 'penerimaan',
                'tanggal_serah_terima' => '2026-12-24',
                'jam_wib' => '13:00',
                'perusahaan_pengirim' => 'PT. QC Test',
                'nama_kurir' => 'Kurir QC',
                'wa_kurir' => '081277770001',
                'nama_penerima' => 'Penerima QC',
                'wa_penerima' => '081277770002',
                'status_qc' => 'sudah_qc',
                'tanggal_qc' => '2026-12-24T14:10',
                'nama_pemeriksa_qc' => 'Wahyu Handika',
                'items' => [
                    ['asset_id' => $motor->id, 'identitas_unit' => 'G 5678 BB', 'qty' => 1, 'kondisi' => 'baik'],
                    ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'belum_qc'],
                ],
            ]);
        $failRes->assertStatus(422)->assertJsonValidationErrors(['items.1.kondisi']);

        // 3. Simpan perubahan ke sudah_qc via AJAX modal tanpa reload setelah seluruh kondisi terisi
        $okRes = $this->actingAs($user)
            ->withHeader('X-Kdkmp-Modal-Ajax', '1')
            ->withHeader('Accept', 'application/json')
            ->put(route('sarpras.penerimaan.update', $hv), [
                'jenis_aktivitas' => 'penerimaan',
                'tanggal_serah_terima' => '2026-12-24',
                'jam_wib' => '13:00',
                'perusahaan_pengirim' => 'PT. QC Test',
                'nama_kurir' => 'Kurir QC',
                'wa_kurir' => '081277770001',
                'nama_penerima' => 'Penerima QC',
                'wa_penerima' => '081277770002',
                'status_qc' => 'sudah_qc',
                'tanggal_qc' => '2026-12-24T14:10',
                'nama_pemeriksa_qc' => 'Wahyu Handika',
                'items' => [
                    ['asset_id' => $motor->id, 'identitas_unit' => 'G 5678 BB', 'qty' => 1, 'kondisi' => 'baik'],
                    ['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'rusak_ringan', 'catatan_item' => 'Penyok kecil samping'],
                ],
            ]);
        $okRes->assertOk()->assertJsonPath('ok', true);

        $hv->refresh();
        $this->assertSame('sudah_qc', $hv->status_qc);
        $this->assertSame('Wahyu Handika', $hv->nama_pemeriksa_qc);
        $this->assertNotNull($hv->tanggal_qc);

        // Pastikan aset buku induk tetap tidak berubah
        $this->assertSame('Baik', $freezer->fresh()->kondisi_saat_ini);

        // Cek PDF A4, Link Publik, dan WA setelah Sudah di-QC
        $this->actingAs($user)->get(route('sarpras.penerimaan.pdf', $hv))
            ->assertOk()
            ->assertSee('STATUS: SUDAH DI-QC')
            ->assertSee('Wahyu Handika');

        $this->get(route('public.sarpras-handover.show', ['token' => $hv->public_token]))
            ->assertOk()
            ->assertSee('STATUS: SUDAH DI-QC')
            ->assertSee('Wahyu Handika')
            ->assertSee('Rusak Ringan');

        $waSudah = app(SarprasService::class)->buildHandoverWaMessage($hv);
        $this->assertStringContainsString('Sudah di-QC —', $waSudah);
        $this->assertStringContainsString('Wahyu Handika', $waSudah);
    }

    public function test_tab5_defaults_to_current_month_and_supports_all_time(): void
    {
        $user = $this->makeUser('Manajer');
        [, $freezer] = $this->seedAssets();

        $thisMonthDate = now('Asia/Jakarta')->format('Y-m-d');
        $prevMonthDate = now('Asia/Jakarta')->subMonthNoOverflow()->format('Y-m-d');

        $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'penerimaan',
            'tanggal_serah_terima' => $thisMonthDate,
            'jam_wib' => '10:00',
            'perusahaan_pengirim' => 'Vendor Bulan Ini',
            'nama_kurir' => 'Kurir A',
            'wa_kurir' => '081200010001',
            'nama_penerima' => 'Admin A',
            'wa_penerima' => '081200010002',
            'items' => [['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'belum_qc']],
        ])->assertRedirect();

        $this->actingAs($user)->post(route('sarpras.penerimaan.store'), [
            'jenis_aktivitas' => 'penerimaan',
            'tanggal_serah_terima' => $prevMonthDate,
            'jam_wib' => '11:00',
            'perusahaan_pengirim' => 'Vendor Bulan Lalu',
            'nama_kurir' => 'Kurir B',
            'wa_kurir' => '081200020001',
            'nama_penerima' => 'Admin B',
            'wa_penerima' => '081200020002',
            'items' => [['asset_id' => $freezer->id, 'qty' => 1, 'kondisi' => 'belum_qc']],
        ])->assertRedirect();

        // Default tanpa query tanggal = bulan berjalan saja
        $this->actingAs($user)->get(route('sarpras.index', ['tab' => 'penerimaan']))
            ->assertOk()
            ->assertSee('Vendor Bulan Ini')
            ->assertDontSee('Vendor Bulan Lalu');

        // Dengan all_time=1 = tampilkan semua
        $this->actingAs($user)->get(route('sarpras.index', ['tab' => 'penerimaan', 'all_time' => 1]))
            ->assertOk()
            ->assertSee('Vendor Bulan Ini')
            ->assertSee('Vendor Bulan Lalu');
    }
}

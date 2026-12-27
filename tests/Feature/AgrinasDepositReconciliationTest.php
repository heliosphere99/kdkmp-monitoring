<?php

namespace Tests\Feature;

use App\Models\AgrinasBankAccount;
use App\Models\AgrinasTransfer;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\User;
use App\Models\WaTemplate;
use App\Services\AgrinasReconciliationService;
use App\Services\GeminiAiService;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class AgrinasDepositReconciliationTest extends TestCase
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

    private function makeManager(): User
    {
        return User::factory()->create([
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
    }

    private function trackTransferFiles(AgrinasTransfer $tf): void
    {
        foreach ([$tf->struk_close_shift_doc, $tf->bukti_transfer_doc] as $doc) {
            if (is_array($doc) && ! empty($doc['local_path'])) {
                $this->tempFiles[] = public_path($doc['local_path']);
            }
        }
        foreach ((array) ($tf->extra_attachments ?? []) as $ex) {
            if (is_array($ex) && ! empty($ex['local_path'])) {
                $this->tempFiles[] = public_path($ex['local_path']);
            }
        }
    }

    public function test_bank_account_crud_and_snapshot_preservation(): void
    {
        $user = $this->makeManager();

        // Create (menjaga angka 0 di depan)
        $res = $this->actingAs($user)->postJson(route('penjualan.rekening-agrinas.store'), [
            'nama_bank' => 'BRI',
            'nomor_rekening' => '001234567890123',
            'atas_nama' => 'PT. Agrinas Pangan Nusantara',
            'catatan' => 'Rekening utama setoran',
            'is_active' => true,
            'is_default' => true,
        ]);
        $res->assertCreated()->assertJsonPath('ok', true);
        $account = AgrinasBankAccount::firstOrFail();
        $this->assertSame('001234567890123', $account->nomor_rekening);
        $this->assertTrue($account->is_default);

        // Update
        $this->actingAs($user)->putJson(route('penjualan.rekening-agrinas.update', $account), [
            'nama_bank' => 'Bank BRI',
            'nomor_rekening' => '001234567890123',
            'atas_nama' => 'PT Agrinas Nusantara',
            'is_active' => true,
            'is_default' => true,
        ])->assertOk()->assertJsonPath('ok', true);

        // Second account + set default
        $this->actingAs($user)->postJson(route('penjualan.rekening-agrinas.store'), [
            'nama_bank' => 'Mandiri',
            'nomor_rekening' => '009876543210',
            'atas_nama' => 'PT Agrinas Cabang',
        ])->assertCreated();
        $acc2 = AgrinasBankAccount::where('nama_bank', 'Mandiri')->firstOrFail();
        $this->actingAs($user)->postJson(route('penjualan.rekening-agrinas.default', $acc2))->assertOk();
        $this->assertFalse($account->fresh()->is_default);
        $this->assertTrue($acc2->fresh()->is_default);

        // Store deposit using acc2 -> snapshot disimpan
        $this->actingAs($user)->post(route('penjualan.agrinas.store'), [
            'agrinas_bank_account_id' => $acc2->id,
            'tanggal_shift' => '2026-12-27',
            'tanggal_transfer' => '2026-12-27T15:00',
            'nominal' => 407800,
            'require_validation' => 1,
            'user_validated' => 1,
        ])->assertRedirect(route('penjualan.index', ['tab' => 'setoran-agrinas']));

        $tf = AgrinasTransfer::firstOrFail();
        $this->assertSame('Mandiri', $tf->nama_bank_snapshot);
        $this->assertSame('009876543210', $tf->nomor_rekening_snapshot);
        $this->assertSame('PT Agrinas Cabang', $tf->atas_nama_snapshot);
        $this->assertNotNull($tf->user_validated_at);
        $this->assertNotNull($tf->public_token);

        // Hapus acc2 -> snapshot pada histori setoran tetap aman!
        $this->actingAs($user)->deleteJson(route('penjualan.rekening-agrinas.destroy', $acc2))->assertOk();
        $tf->refresh();
        $this->assertNull($tf->agrinas_bank_account_id);
        $this->assertSame('Mandiri', $tf->nama_bank_snapshot);
        $this->assertSame('009876543210', $tf->nomor_rekening_snapshot);
    }

    public function test_multipart_upload_two_main_docs_and_more_than_five_extras(): void
    {
        Http::fake();
        $user = $this->makeManager();

        $struk = UploadedFile::fake()->create('close-shift.pdf', 512, 'application/pdf');
        $bukti = UploadedFile::fake()->image('ss-transfer.jpg', 600, 800);
        $extras = [];
        for ($i = 1; $i <= 6; $i++) {
            $extras[] = $i % 2 === 0
                ? UploadedFile::fake()->create("lampiran-{$i}.pdf", 120, 'application/pdf')
                : UploadedFile::fake()->image("lampiran-{$i}.png", 300, 300);
        }

        // Validasi wajib centang user_validated saat require_validation = 1
        $this->actingAs($user)->post(route('penjualan.agrinas.store'), [
            'tanggal_transfer' => '2026-12-27T15:00',
            'nominal' => 407800,
            'bank_tujuan' => 'BRI',
            'require_validation' => 1,
        ])->assertSessionHasErrors('user_validated');

        // Simpan valid dengan 2 dokumen utama + 6 lampiran pelengkap
        $this->actingAs($user)->post(route('penjualan.agrinas.store'), [
            'tanggal_shift' => '2026-12-27',
            'tanggal_transfer' => '2026-12-27T15:00',
            'nominal' => 407800,
            'bank_tujuan' => 'BRI',
            'nomor_rekening' => '0123456789',
            'require_validation' => 1,
            'user_validated' => 1,
            'struk_close_shift' => $struk,
            'bukti_transfer' => $bukti,
            'extra_attachments' => $extras,
        ])->assertRedirect(route('penjualan.index', ['tab' => 'setoran-agrinas']));

        $tf = AgrinasTransfer::firstOrFail();
        $this->trackTransferFiles($tf);

        $this->assertSame('struk_close_shift', $tf->struk_close_shift_doc['doc_type']);
        $this->assertSame('bukti_transfer', $tf->bukti_transfer_doc['doc_type']);
        $this->assertCount(6, $tf->extra_attachments);
        $this->assertSame(8, $tf->totalAttachmentCount());
        $this->assertFileExists(public_path($tf->struk_close_shift_doc['local_path']));
        $this->assertFileExists(public_path($tf->bukti_transfer_doc['local_path']));
    }

    public function test_real_uploaded_file_move_does_not_throw_missing_tmp_mime_exception(): void
    {
        Http::fake();
        $user = $this->makeManager();

        // Buat file fisik sementara seperti /tmp/phpXXXX di produksi yang benar-benar berpindah/hilang saat move()
        $tmpStruk = tempnam(sys_get_temp_dir(), 'php_struk_');
        file_put_contents($tmpStruk, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $struk = new UploadedFile($tmpStruk, 'real-close-shift.pdf', 'application/pdf', null, true);

        $tmpBukti = tempnam(sys_get_temp_dir(), 'php_bukti_');
        $img = imagecreatetruecolor(40, 40);
        imagejpeg($img, $tmpBukti, 85);
        imagedestroy($img);
        $bukti = new UploadedFile($tmpBukti, 'real-transfer.jpg', 'image/jpeg', null, true);

        $tmpExtra = tempnam(sys_get_temp_dir(), 'php_extra_');
        file_put_contents($tmpExtra, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $extra = new UploadedFile($tmpExtra, 'real-extra.pdf', 'application/pdf', null, true);

        $this->actingAs($user)->post(route('penjualan.agrinas.store'), [
            'tanggal_shift' => '2026-12-27',
            'tanggal_transfer' => '2026-12-27T20:40',
            'nominal' => 250000,
            'bank_tujuan' => 'BRI',
            'nomor_rekening' => '001234567890',
            'require_validation' => 1,
            'user_validated' => 1,
            'struk_close_shift' => $struk,
            'bukti_transfer' => $bukti,
            'extra_attachments' => [$extra],
        ])->assertRedirect(route('penjualan.index', ['tab' => 'setoran-agrinas']));

        $tf = AgrinasTransfer::latest('id')->firstOrFail();
        $this->trackTransferFiles($tf);

        $this->assertSame('application/pdf', $tf->struk_close_shift_doc['mime_type']);
        $this->assertSame('pdf', $tf->struk_close_shift_doc['extension']);
        $this->assertSame('real-close-shift.pdf', $tf->struk_close_shift_doc['original_name']);
        $this->assertGreaterThan(0, $tf->struk_close_shift_doc['file_size']);

        $this->assertSame('image/jpeg', $tf->bukti_transfer_doc['mime_type']);
        $this->assertSame('jpg', $tf->bukti_transfer_doc['extension']);
        $this->assertSame('real-transfer.jpg', $tf->bukti_transfer_doc['original_name']);
        $this->assertGreaterThan(0, $tf->bukti_transfer_doc['file_size']);

        $this->assertCount(1, $tf->extra_attachments);
        $this->assertSame('application/pdf', $tf->extra_attachments[0]['mime_type']);
        $this->assertSame('real-extra.pdf', $tf->extra_attachments[0]['original_name']);
        $this->assertGreaterThan(0, $tf->extra_attachments[0]['file_size']);
    }

    public function test_ai_three_way_reconciliation_ignores_total_kas_handles_mismatch_warning_and_error(): void
    {
        $user = $this->makeManager();
        $pm = PaymentMethod::first() ?? PaymentMethod::create(['nama' => 'Tunai', 'tipe' => 'tunai', 'is_active' => true]);

        Sale::create([
            'no_nota' => 'INV-AGR-REC-001',
            'tanggal_transaksi' => '2026-12-27 10:15:00',
            'user_id' => $user->id,
            'payment_method_id' => $pm->id,
            'tipe_pembayaran' => 'tunai',
            'total_agrinas' => 407800,
            'total_umkm' => 0,
            'total_grand' => 407800,
        ]);

        $struk = UploadedFile::fake()->create('close-shift.pdf', 100, 'application/pdf');
        $bukti = UploadedFile::fake()->image('ss-transfer.jpg', 400, 600);

        // 1. MATCHED: total_tunai = 407800 (bukan total_kas 507800!)
        $mock = Mockery::mock(GeminiAiService::class);
        $mock->shouldReceive('sanitizeErrorMessage')->andReturnUsing(fn ($m) => $m);
        $mock->shouldReceive('analyzeDocumentsWithJsonPrompt')->twice()->andReturn(
            [
                'ok' => true,
                'model' => 'gemini-2.5-flash',
                'data' => [
                    'shift_nama' => 'kdkmp_pagi',
                    'shift_mulai' => '2026-12-27 07:00',
                    'shift_akhir' => '2026-12-27 14:30',
                    'jumlah_transaksi' => 10,
                    'saldo_awal' => 100000,
                    'total_omset' => 407800,
                    'total_tunai' => 407800,
                    'total_debit' => 0,
                    'split_bill' => 0,
                    'total_qris' => 0,
                    'total_kas' => 507800,
                    'nominal_kas' => 507800,
                    'selisih' => 0,
                ],
            ],
            [
                'ok' => true,
                'model' => 'gemini-2.5-flash',
                'data' => [
                    'nominal_transfer' => 407800,
                    'bank_tujuan' => 'BRI',
                    'nomor_rekening_tujuan' => '123456789012',
                    'nama_penerima' => 'PT Agrinas Pangan Nusantara',
                    'tanggal_jam_transfer' => '2026-12-27 15:00',
                    'nomor_referensi' => 'REF-AI-001',
                ],
            ]
        );
        $this->app->instance(GeminiAiService::class, $mock);

        $resMatch = $this->actingAs($user)->post(route('penjualan.agrinas.verify-ai'), [
            'struk_close_shift' => $struk,
            'bukti_transfer' => $bukti,
            'tanggal_shift' => '2026-12-27',
        ]);
        $resMatch->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('amounts.db_amount', 407800)
            ->assertJsonPath('amounts.close_shift_amount', 407800)
            ->assertJsonPath('amounts.transfer_amount', 407800)
            ->assertJsonPath('warnings', []);

        // 2. Uji modular resolveDepositTarget
        $svc = app(AgrinasReconciliationService::class);
        $sampleShift = ['total_tunai' => 407800, 'total_qris' => 50000, 'total_debit' => 25000, 'split_bill' => 10000, 'total_kas' => 507800];
        $this->assertEquals(407800.0, $svc->resolveDepositTarget($sampleShift, ['tunai']));
        $this->assertEquals(482800.0, $svc->resolveDepositTarget($sampleShift, ['tunai', 'qris', 'debit']));

        // 3. MISMATCH + WARNING (selisih != 0)
        $mock2 = Mockery::mock(GeminiAiService::class);
        $mock2->shouldReceive('sanitizeErrorMessage')->andReturnUsing(fn ($m) => $m);
        $mock2->shouldReceive('analyzeDocumentsWithJsonPrompt')->twice()->andReturn(
            [
                'ok' => true,
                'model' => 'gemini-2.5-flash',
                'data' => [
                    'shift_nama' => 'kdkmp_pagi',
                    'shift_mulai' => '',
                    'shift_akhir' => '',
                    'saldo_awal' => 100000,
                    'total_omset' => 407800,
                    'total_tunai' => 407800,
                    'total_kas' => 507800,
                    'selisih' => -5000,
                ],
            ],
            [
                'ok' => true,
                'model' => 'gemini-2.5-flash',
                'data' => [
                    'nominal_transfer' => 400000,
                    'bank_tujuan' => 'BRI',
                ],
            ]
        );
        $this->app->instance(GeminiAiService::class, $mock2);

        $resMismatch = $this->actingAs($user)->post(route('penjualan.agrinas.verify-ai'), [
            'struk_close_shift' => $struk,
            'bukti_transfer' => $bukti,
            'tanggal_shift' => '2026-12-27',
        ]);
        $resMismatch->assertOk()
            ->assertJsonPath('status', 'mismatch')
            ->assertJsonPath('db_info.mode', 'daily_date')
            ->assertJsonPath('amounts.transfer_amount', 400000);
        $this->assertNotEmpty($resMismatch->json('warnings'));

        // 4. ERROR (AI throws exception -> NO HTTP 500!)
        $mock3 = Mockery::mock(GeminiAiService::class);
        $mock3->shouldReceive('sanitizeErrorMessage')->andReturnUsing(fn ($m) => $m);
        $mock3->shouldReceive('analyzeDocumentsWithJsonPrompt')->once()->andThrow(new \RuntimeException('Foto struk terlalu buram'));
        $this->app->instance(GeminiAiService::class, $mock3);

        $resErr = $this->actingAs($user)->post(route('penjualan.agrinas.verify-ai'), [
            'struk_close_shift' => $struk,
            'bukti_transfer' => $bukti,
            'tanggal_shift' => '2026-12-27',
        ]);
        $resErr->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('status', 'error');
        $this->assertStringContainsString('Foto struk terlalu buram', (string) $resErr->json('message'));
    }

    public function test_public_link_pdf_file_wa_template_and_revoke_lifecycle(): void
    {
        Http::fake();
        $user = $this->makeManager();

        $this->assertTrue(
            WaTemplate::where('kode', 'setoran-agrinas-link-publik')
                ->where('kategori', 'setoran_agrinas')
                ->exists()
        );

        $aiJson = json_encode([
            'status' => 'matched',
            'amounts' => ['db_amount' => 407800, 'close_shift_amount' => 407800, 'transfer_amount' => 407800],
            'parsed_shift' => ['shift_nama' => 'kdkmp_pagi', 'saldo_awal' => 100000, 'total_omset' => 407800, 'total_tunai' => 407800, 'total_kas' => 507800, 'selisih' => 0],
            'warnings' => [],
        ]);

        $this->actingAs($user)->post(route('penjualan.agrinas.store'), [
            'tanggal_shift' => '2026-12-27',
            'tanggal_transfer' => '2026-12-27T15:10',
            'nominal' => 407800,
            'bank_tujuan' => 'BRI',
            'nomor_rekening' => '001234567890',
            'nomor_referensi' => 'REF-PUB-001',
            'require_validation' => 1,
            'user_validated' => 1,
            'ai_payload_json' => $aiJson,
            'struk_close_shift' => UploadedFile::fake()->create('struk.pdf', 64, 'application/pdf'),
            'bukti_transfer' => UploadedFile::fake()->image('bukti.jpg', 300, 300),
        ])->assertRedirect();

        $tf = AgrinasTransfer::firstOrFail();
        $this->trackTransferFiles($tf);

        // Internal PDF A4
        $this->actingAs($user)->get(route('penjualan.agrinas.deposit.pdf', $tf))
            ->assertOk()
            ->assertSee($tf->displayNomorSetoran())
            ->assertSee('001234567890')
            ->assertSee('407.800');

        // WA message variables
        $waText = app(AgrinasReconciliationService::class)->buildWaMessage($tf);
        $this->assertStringContainsString($tf->displayNomorSetoran(), $waText);
        $this->assertStringContainsString('001234567890', $waText);
        $this->assertStringContainsString('407.800', $waText);
        $this->assertStringContainsString('COCOK (3-Arah)', $waText);
        $this->assertStringContainsString('/bukti-setoran-agrinas/'.$tf->public_token, $waText);

        // Guest public view + counter + file streaming
        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120.0')
            ->get(route('public.agrinas-deposit.show', ['token' => $tf->public_token]))
            ->assertOk()
            ->assertSee($tf->displayNomorSetoran())
            ->assertSee('001234567890')
            ->assertSee('COCOK (3-Arah)');
        $this->assertSame(1, $tf->fresh()->share_views_count);

        $this->get(route('public.agrinas-deposit.pdf', ['token' => $tf->public_token]))->assertOk();
        $this->get(route('public.agrinas-deposit.file', ['token' => $tf->public_token, 'docKey' => 'struk']))->assertOk();

        // Revoke -> 410 Gone
        $oldToken = $tf->public_token;
        $this->actingAs($user)->deleteJson(route('penjualan.agrinas.share.revoke', $tf))->assertOk();
        $this->get(route('public.agrinas-deposit.show', ['token' => $oldToken]))->assertStatus(410);
    }
}

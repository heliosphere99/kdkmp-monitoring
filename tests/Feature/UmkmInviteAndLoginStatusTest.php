<?php

namespace Tests\Feature;

use App\Models\ModulePermission;
use App\Models\Umkm;
use App\Models\UmkmChallenge;
use App\Models\UmkmClassification;
use App\Models\UmkmInviteLink;
use App\Models\UmkmPartnershipType;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class UmkmInviteAndLoginStatusTest extends TestCase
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

    public function test_umkm_blanko_pdf_invite_link_honeypot_pending_and_verify_flow(): void
    {
        $manager = $this->makeUser('Manajer', 'mgr_umkm_inv');
        $kasir = $this->makeUser('Kasir', 'kasir_umkm_inv');
        ModulePermission::updateOrCreate(
            ['scope_type' => 'role', 'scope_value' => 'Kasir', 'module_key' => 'umkm'],
            ['can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_export' => false]
        );

        $cls = UmkmClassification::firstOrCreate(
            ['name' => 'Kuliner & Makanan'],
            ['description' => 'Produk olahan makanan', 'is_active' => true]
        );

        // 1. Blangko PDF A4 dapat diakses pengelola UMKM dan menampilkan kolom wajib
        $this->actingAs($manager)
            ->get(route('umkm.blangko.pdf'))
            ->assertOk()
            ->assertSee('BLANGKO PENDAFTARAN UMKM DESA')
            ->assertSee('Kuliner &amp; Makanan', false)
            ->assertSee('Pemohon / Pemilik UMKM');

        // Kasir tanpa izin ditolak
        $this->actingAs($kasir)->get(route('umkm.blangko.pdf'))->assertForbidden();

        // 2. Buat link undangan publik 7 hari dengan batas 1 kiriman
        $this->actingAs($manager)->post(route('umkm.invite.store'), [
            'label' => 'Pendataan RT 001',
            'duration_days' => 7,
            'max_submissions' => 1,
        ])->assertRedirect(route('umkm.index', ['tab' => 'data']));

        $link = UmkmInviteLink::firstOrFail();
        $this->assertSame(32, strlen($link->token));
        $this->assertSame(7, $link->duration_days);
        $this->assertTrue($link->isUsable());

        // 3. Halaman publik dapat dibuka tanpa login
        $this->get(route('umkm.public.form', ['token' => $link->token]))
            ->assertOk()
            ->assertSee('Pendataan RT 001')
            ->assertSee('Menunggu Verifikasi');

        // 4. Honeypot terisi -> tidak boleh masuk DB maupun menambah submissions_count
        $this->post(route('umkm.public.store', ['token' => $link->token]), [
            'business_name' => 'Usaha Bot Spam',
            'owner_name' => 'Bot',
            'whatsapp' => '081234567890',
            'classification_id' => $cls->id,
            'main_products' => 'Spam',
            'address_detail' => 'Alamat bot',
            'nib_status' => 'belum',
            'halal_status' => 'belum',
            'pirt_bpom_status' => 'belum',
            'website_url_hp' => 'https://spam.example.com',
        ])->assertRedirect(route('umkm.public.form', ['token' => $link->token]));

        $this->assertSame(0, Umkm::where('business_name', 'Usaha Bot Spam')->count());
        $this->assertSame(0, $link->fresh()->submissions_count);

        // 5. Kiriman valid warga -> masuk status pending & is_active = false
        $this->post(route('umkm.public.store', ['token' => $link->token]), [
            'business_name' => 'Keripik Pisang Makmur',
            'owner_name' => 'Bu Aminah',
            'nik' => '3328130101900055',
            'whatsapp' => '081299990000',
            'classification_id' => $cls->id,
            'main_products' => 'Keripik pisang manis dan asin',
            'address_detail' => 'Jl. Melati No. 5',
            'rt' => '1',
            'rw' => '2',
            'nib_status' => 'proses',
            'halal_status' => 'belum',
            'pirt_bpom_status' => 'belum',
        ])->assertRedirect(route('umkm.public.form', ['token' => $link->token]));

        $submitted = Umkm::where('business_name', 'Keripik Pisang Makmur')->firstOrFail();
        $this->assertSame('pending', $submitted->verification_status);
        $this->assertFalse($submitted->is_active);
        $this->assertSame($link->token, $submitted->submitted_via_token);
        $this->assertStringContainsString('RT 001 / RW 002', $submitted->address_detail);

        // 6. Kuota 1 sudah penuh -> akses link selanjutnya wajib HTTP 410 Gone
        $this->assertSame(1, $link->fresh()->submissions_count);
        $this->get(route('umkm.public.form', ['token' => $link->token]))->assertStatus(410);

        // 7. Manajer melihat badge pending lalu menyetujui pendaftaran
        $this->actingAs($manager)
            ->get(route('umkm.index', ['tab' => 'data']))
            ->assertOk()
            ->assertSee('Keripik Pisang Makmur')
            ->assertSee('Menunggu Verifikasi');

        $this->actingAs($manager)
            ->post(route('umkm.verify', $submitted), ['decision' => 'approved'])
            ->assertRedirect(route('umkm.index', ['tab' => 'data']));

        $submitted->refresh();
        $this->assertSame('approved', $submitted->verification_status);
        $this->assertTrue($submitted->is_active);
        $this->assertSame($manager->id, $submitted->verified_by);
        $this->assertNotNull($submitted->verified_at);

        // 8. Link baru dicabut -> wajib 410 Gone dengan pesan spesifik
        $this->actingAs($manager)->post(route('umkm.invite.store'), [
            'label' => 'Link Dicabut',
            'duration_days' => 3,
        ]);
        $link2 = UmkmInviteLink::where('label', 'Link Dicabut')->firstOrFail();
        $this->actingAs($manager)->post(route('umkm.invite.revoke', $link2))
            ->assertRedirect(route('umkm.index', ['tab' => 'data']));
        $this->get(route('umkm.public.form', ['token' => $link2->token]))
            ->assertStatus(410)
            ->assertSee('Link Telah Dinonaktifkan');

        // 9. Link kedaluwarsa -> wajib 410 Gone dengan pesan spesifik
        $expiredLink = UmkmInviteLink::create([
            'token' => str_repeat('e', 32),
            'label' => 'Link Lama',
            'duration_days' => 3,
            'expires_at' => now()->subHour(),
            'is_active' => true,
        ]);
        $this->get(route('umkm.public.form', ['token' => $expiredLink->token]))
            ->assertStatus(410)
            ->assertSee('Masa Aktif Link Berakhir');
    }

    public function test_public_umkm_form_shows_expiry_quota_validates_photos_and_saves_pending(): void
    {
        \Illuminate\Support\Facades\Cache::flush();

        $cls = UmkmClassification::firstOrCreate(['name' => 'Kerajinan'], ['is_active' => true]);
        $pt = UmkmPartnershipType::firstOrCreate(['name' => 'Konsinyasi'], ['is_active' => true]);
        $ch = UmkmChallenge::firstOrCreate(['name' => 'Pemasaran'], ['is_active' => true]);

        $link = UmkmInviteLink::create([
            'token' => str_repeat('a', 32),
            'label' => 'Gelombang 1',
            'duration_days' => 7,
            'expires_at' => now()->addDays(6)->addHours(5),
            'max_submissions' => 20,
            'submissions_count' => 3,
            'is_active' => true,
        ]);

        // Banner masa aktif & kuota submit tampil akurat
        $this->get(route('umkm.public.form', ['token' => $link->token]))
            ->assertOk()
            ->assertSee('Berlaku sampai')
            ->assertSee('Kuota: 3 / 20 pendaftar')
            ->assertSee('sisa 17')
            ->assertSee('0/5 foto');

        $basePayload = [
            'business_name' => 'Anyaman Bambu Jaya',
            'owner_name' => 'Pak Budi',
            'whatsapp' => '081233334444',
            'classification_id' => $cls->id,
            'partnership_type_id' => $pt->id,
            'challenge_id' => $ch->id,
            'main_products' => 'Besek dan tampah bambu',
            'province_name' => 'Jawa Tengah',
            'regency_name' => 'Kabupaten Tegal',
            'district_name' => 'Dukuhturi',
            'village_name' => 'Lawatan',
            'address_detail' => 'Dusun Krajan No. 12',
            'maps_url' => 'https://maps.google.com/?q=-6.89,109.13',
            'nib_status' => 'punya',
            'nib_number' => '1234567890123',
            'halal_status' => 'belum',
            'pirt_bpom_status' => 'belum',
            'has_npwp' => '1',
            'notes' => 'Siap titip jual di gerai',
        ];

        // Tolak > 5 foto
        $tooMany = [];
        for ($i = 0; $i < 6; $i++) {
            $tooMany[] = UploadedFile::fake()->image("foto_{$i}.jpg", 200, 200)->size(200);
        }
        $this->post(route('umkm.public.store', ['token' => $link->token]), array_merge($basePayload, ['photos' => $tooMany]))
            ->assertSessionHasErrors('photos');

        // Tolak foto > 1 MB (1024 KB)
        $oversized = UploadedFile::fake()->image('besar.jpg', 800, 800)->size(1200);
        $this->post(route('umkm.public.store', ['token' => $link->token]), array_merge($basePayload, ['photos' => [$oversized]]))
            ->assertSessionHasErrors('photos.0');

        // Upload foto valid (<= 5 foto, <= 1 MB) tersimpan ke umkms.photos melalui HybridMediaService
        $fakePhotos = [
            [
                'id' => 'uuid-photo-1',
                'original_name' => 'usaha.jpg',
                'mime_type' => 'image/jpeg',
                'file_id' => 'tg_umkm_123',
                'message_id' => 99,
                'chat_id' => '-100123456',
                'file_size' => 150000,
                'uploaded_at' => now('Asia/Jakarta')->toIso8601String(),
            ],
        ];
        $mockMedia = Mockery::mock(HybridMediaService::class);
        $mockMedia->shouldReceive('processUmkmPhotoUploads')
            ->once()
            ->andReturn(['photos' => $fakePhotos, 'added_count' => 1, 'total_size' => 150000]);
        $this->app->instance(HybridMediaService::class, $mockMedia);

        $validPhoto = UploadedFile::fake()->image('usaha.jpg', 400, 400)->size(300);
        $this->post(route('umkm.public.store', ['token' => $link->token]), array_merge($basePayload, ['photos' => [$validPhoto]]))
            ->assertRedirect(route('umkm.public.form', ['token' => $link->token]))
            ->assertSessionHas('success');

        $saved = Umkm::where('business_name', 'Anyaman Bambu Jaya')->firstOrFail();
        $this->assertSame('pending', $saved->verification_status);
        $this->assertFalse($saved->is_active);
        $this->assertSame($pt->id, $saved->partnership_type_id);
        $this->assertSame($ch->id, $saved->challenge_id);
        $this->assertSame('Lawatan', $saved->village_name);
        $this->assertSame('1234567890123', $saved->nib_number);
        $this->assertTrue($saved->has_npwp);
        $this->assertCount(1, $saved->photos);
        $this->assertSame('tg_umkm_123', $saved->photos[0]['file_id']);
        $this->assertSame(150000, $saved->total_photo_size);
        $this->assertSame(4, $link->fresh()->submissions_count);
    }

    public function test_public_umkm_saves_data_even_when_telegram_sendphoto_throws_curl_35(): void
    {
        \Illuminate\Support\Facades\Cache::flush();

        $cls = UmkmClassification::firstOrCreate(['name' => 'Makanan Ringan'], ['is_active' => true]);
        $link = UmkmInviteLink::create([
            'token' => str_repeat('b', 32),
            'label' => 'Uji cURL 35',
            'duration_days' => 7,
            'expires_at' => now()->addDays(7),
            'is_active' => true,
        ]);

        $mockMedia = Mockery::mock(HybridMediaService::class);
        $mockMedia->shouldReceive('processUmkmPhotoUploads')
            ->once()
            ->andThrow(new ConnectionException('cURL error 35: Unknown SSL protocol error in connection to api.telegram.org:443 bot123456789:SECRET_BOT_TOKEN_XYZ'));
        $this->app->instance(HybridMediaService::class, $mockMedia);

        $photo = UploadedFile::fake()->image('produk.jpg', 300, 300)->size(250);
        $res = $this->post(route('umkm.public.store', ['token' => $link->token]), [
            'business_name' => 'Tahu Crispy Aman',
            'owner_name' => 'Mas Joko',
            'whatsapp' => '081200001111',
            'classification_id' => $cls->id,
            'main_products' => 'Tahu crispy balado',
            'address_detail' => 'Jl. Mawar No. 9',
            'nib_status' => 'belum',
            'halal_status' => 'belum',
            'pirt_bpom_status' => 'belum',
            'photos' => [$photo],
        ])->assertRedirect(route('umkm.public.form', ['token' => $link->token]))
            ->assertSessionHas('success')
            ->assertSessionHas('warning');

        $saved = Umkm::where('business_name', 'Tahu Crispy Aman')->firstOrFail();
        $this->assertSame('pending', $saved->verification_status);
        $this->assertFalse($saved->is_active);
        $this->assertSame([], $saved->photos);
        $this->assertStringContainsString('kendala koneksi Telegram', (string) $saved->notes);
        $this->assertStringNotContainsString('SECRET_BOT_TOKEN_XYZ', (string) $saved->notes);
        $this->assertStringNotContainsString('SECRET_BOT_TOKEN_XYZ', (string) session('warning'));
        $this->assertSame(1, $link->fresh()->submissions_count);
    }

    public function test_hybrid_media_service_does_not_retry_curl_35_but_retries_timeout_28(): void
    {
        $config = app(DynamicConfigService::class);
        $config->set('telegram_bot_token', '123456789:ABCdefGHIjklMNOpqrsTUVwxyz12345', 'text', 'integrasi');
        $config->set('telegram_chat_id', '-100123456789', 'text', 'integrasi');

        $media = app(HybridMediaService::class);

        // 1. cURL 35 -> TIDAK boleh retry (dipanggil tepat 1 kali)
        $calls35 = 0;
        Http::fake(function () use (&$calls35) {
            $calls35++;
            throw new ConnectionException('cURL error 35: Unknown SSL protocol error in connection to api.telegram.org:443');
        });
        try {
            $media->uploadBinaryPhotoToTelegram('fakebinary', 'a.jpg', 'cap');
            $this->fail('Expected ConnectionException for cURL 35');
        } catch (ConnectionException $e) {
            $this->assertStringNotContainsString('ABCdefGHIjklMNOpqrsTUVwxyz12345', $e->getMessage());
        }
        $this->assertSame(1, $calls35);

        // 2. cURL 28 (timeout) -> retry 1 kali lalu sukses pada percobaan ke-2
        Http::swap(new \Illuminate\Http\Client\Factory);
        $calls28 = 0;
        Http::fake(function () use (&$calls28) {
            $calls28++;
            if ($calls28 === 1) {
                throw new ConnectionException('cURL error 28: Operation timed out after 45001 milliseconds');
            }

            return Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 77,
                    'photo' => [['file_id' => 'tg_retry_ok', 'file_size' => 1234]],
                ],
            ], 200);
        });

        $result = $media->uploadBinaryPhotoToTelegram('fakebinary', 'b.jpg', 'cap');
        $this->assertSame(2, $calls28);
        $this->assertSame('tg_retry_ok', $result['file_id']);
    }

    public function test_ping_endpoint_returns_204_and_login_renders_dynamic_timezone_clock(): void
    {
        // /ping GET & HEAD mengembalikan 204 No Content tanpa query/session berat
        $ping = $this->get('/ping')->assertNoContent(204);
        $this->assertStringContainsString('no-store', (string) $ping->headers->get('Cache-Control'));
        $this->call('HEAD', '/ping')->assertNoContent(204);

        $config = app(DynamicConfigService::class);

        // Asia/Makassar -> WITA
        $config->set('timezone', 'Asia/Makassar', 'text', 'sistem');
        $this->get(route('login'))
            ->assertOk()
            ->assertViewHas('serverTimezone', 'Asia/Makassar')
            ->assertViewHas('serverTzLabel', 'WITA')
            ->assertSee('WITA')
            ->assertSee('Sangat Lambat')
            ->assertSee('ping');

        // Asia/Jayapura -> WIT
        $config->set('timezone', 'Asia/Jayapura', 'text', 'sistem');
        $this->get(route('login'))
            ->assertOk()
            ->assertViewHas('serverTimezone', 'Asia/Jayapura')
            ->assertViewHas('serverTzLabel', 'WIT')
            ->assertSee('WIT');

        // Non-Indonesia timezone -> fallback timezone ID
        $config->set('timezone', 'Asia/Singapore', 'text', 'sistem');
        $this->get(route('login'))
            ->assertOk()
            ->assertViewHas('serverTimezone', 'Asia/Singapore')
            ->assertViewHas('serverTzLabel', 'Asia/Singapore');
    }

    public function test_umkm_cetak_profil_pdf_with_and_without_photos_and_rbac(): void
    {
        $manager = $this->makeUser('Manajer', 'mgr_umkm_pdf');
        $kasir = $this->makeUser('Kasir', 'kasir_umkm_pdf');
        ModulePermission::updateOrCreate(
            ['scope_type' => 'role', 'scope_value' => 'Kasir', 'module_key' => 'umkm'],
            ['can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_export' => false]
        );

        $cls = UmkmClassification::firstOrCreate(['name' => 'Jasa'], ['is_active' => true]);

        $umkmNoPhoto = Umkm::create([
            'business_name' => 'Bengkel Rapi',
            'owner_name' => 'Pak Hendra',
            'whatsapp' => '081277778888',
            'classification_id' => $cls->id,
            'main_products' => 'Servis motor',
            'address_detail' => 'Jl. Kenanga No. 3',
            'nib_status' => 'punya',
            'nib_number' => '9988776655',
            'halal_status' => 'belum',
            'pirt_bpom_status' => 'belum',
            'photos' => [],
            'verification_status' => 'approved',
            'is_active' => true,
        ]);

        // Tanpa izin -> ditolak 403
        $this->actingAs($kasir)->get(route('umkm.cetak.pdf', $umkmNoPhoto))->assertForbidden();

        // Tanpa foto -> 200 OK, data tampil, halaman lampiran foto tidak dirender
        $this->actingAs($manager)
            ->get(route('umkm.cetak.pdf', $umkmNoPhoto))
            ->assertOk()
            ->assertSee('PROFIL &amp; FORMULIR PENDAFTARAN UMKM', false)
            ->assertSee('Bengkel Rapi')
            ->assertSee('Pak Hendra')
            ->assertSee('9988776655')
            ->assertDontSee('LAMPIRAN FOTO BUKTI USAHA');

        // Dengan foto -> halaman 2 lampiran foto dirender memakai route proxy internal
        $umkmWithPhoto = Umkm::create([
            'business_name' => 'Batik Indah',
            'owner_name' => 'Bu Ratna',
            'whatsapp' => '081299991111',
            'classification_id' => $cls->id,
            'main_products' => 'Batik tulis',
            'address_detail' => 'Jl. Anggrek No. 8',
            'nib_status' => 'belum',
            'halal_status' => 'belum',
            'pirt_bpom_status' => 'belum',
            'photos' => [
                [
                    'id' => 'p1',
                    'file_id' => 'tg_batik_001',
                    'original_name' => 'toko_batik.jpg',
                    'file_size' => 120000,
                ],
            ],
            'verification_status' => 'pending',
            'is_active' => false,
        ]);

        $this->actingAs($manager)
            ->get(route('umkm.cetak.pdf', $umkmWithPhoto))
            ->assertOk()
            ->assertSee('Batik Indah')
            ->assertSee('Menunggu Verifikasi')
            ->assertSee('LAMPIRAN FOTO BUKTI USAHA')
            ->assertSee('toko_batik.jpg')
            ->assertSee(route('umkm.foto', ['fileId' => 'tg_batik_001']));

        // Pastikan tombol ikon Cetak Profil ada di tabel /umkm
        $this->actingAs($manager)
            ->get(route('umkm.index', ['tab' => 'data']))
            ->assertOk()
            ->assertSee(route('umkm.cetak.pdf', $umkmWithPhoto));
    }
}

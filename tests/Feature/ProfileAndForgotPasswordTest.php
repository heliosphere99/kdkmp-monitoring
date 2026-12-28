<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\TurnstileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAndForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('forgot-fail:acc:'.sha1('user@kdkmp.local|127.0.0.1'));
        RateLimiter::clear('forgot-fail:ip:'.sha1('127.0.0.1'));
    }

    public function test_profile_avatar_upload_replace_stream_delete_and_fallback(): void
    {
        Storage::fake('public');

        $user = User::create([
            'name' => 'Budi Santoso',
            'username' => 'budi_prof',
            'email' => 'budi@kdkmp.local',
            'password' => Hash::make('PasswordLama1!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        // Fallback inisial saat belum ada avatar
        $this->assertNull($user->avatar_url);
        $this->assertSame('B', $user->initials);

        $this->actingAs($user)
            ->get(route('profil.index'))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Read-Only');

        // Upload avatar memakai file fisik sementara seperti /tmp/phpXXXX di produksi
        $tmp1 = tempnam(sys_get_temp_dir(), 'php_av1_');
        $img1 = imagecreatetruecolor(60, 60);
        imagejpeg($img1, $tmp1, 85);
        imagedestroy($img1);
        $file1 = new UploadedFile($tmp1, 'foto-budi.jpg', 'image/jpeg', null, true);

        $this->actingAs($user)->put(route('profil.update'), [
            'name' => 'Budi Santoso Update',
            'username' => 'budi_prof2',
            'email' => 'budi2@kdkmp.local',
            'avatar' => $file1,
        ])->assertRedirect(route('profil.index'));

        $user->refresh();
        $firstPath = $user->avatar_path;
        $this->assertNotNull($firstPath);
        $this->assertStringStartsWith('avatars/', $firstPath);
        $this->assertTrue(Storage::disk('public')->exists($firstPath));
        $this->assertNotNull($user->avatar_url);
        $this->assertStringContainsString('/profil/avatar/', $user->avatar_url);

        // Stream route aman mengembalikan file gambar tanpa butuh storage:link
        $filename1 = basename($firstPath);
        $this->actingAs($user)
            ->get(route('profil.avatar.show', ['filename' => $filename1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Path traversal wajib ditolak 404
        $this->actingAs($user)
            ->get('/profil/avatar/..%2Fsecret.jpg')
            ->assertNotFound();

        // Ganti avatar -> file lama wajib terhapus
        $tmp2 = tempnam(sys_get_temp_dir(), 'php_av2_');
        $img2 = imagecreatetruecolor(60, 60);
        imagepng($img2, $tmp2);
        imagedestroy($img2);
        $file2 = new UploadedFile($tmp2, 'foto-baru.png', 'image/png', null, true);

        $this->actingAs($user)->put(route('profil.update'), [
            'name' => 'Budi Santoso Update',
            'username' => 'budi_prof2',
            'email' => 'budi2@kdkmp.local',
            'avatar' => $file2,
        ])->assertRedirect(route('profil.index'));

        $user->refresh();
        $secondPath = $user->avatar_path;
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertFalse(Storage::disk('public')->exists($firstPath));
        $this->assertTrue(Storage::disk('public')->exists($secondPath));

        // Navbar global menampilkan avatar_url
        $this->actingAs($user)
            ->get(route('profil.index'))
            ->assertOk()
            ->assertSee($user->avatar_url, false);

        // Hapus avatar lewat endpoint delete
        $this->actingAs($user)
            ->delete(route('profil.avatar.destroy'))
            ->assertRedirect(route('profil.index'));

        $user->refresh();
        $this->assertNull($user->avatar_path);
        $this->assertNull($user->avatar_url);
        $this->assertFalse(Storage::disk('public')->exists($secondPath));
    }

    public function test_profile_readonly_fields_cannot_be_spoofed_and_syncs_employee_data(): void
    {
        $user = User::create([
            'name' => 'Siti Aminah',
            'username' => 'siti_pram',
            'email' => 'siti@kdkmp.local',
            'password' => Hash::make('PasswordLama1!'),
            'role_jabatan' => 'Pramuniaga',
            'is_active' => true,
        ]);

        $employee = Employee::create([
            'user_id' => $user->id,
            'no_pegawai' => 'KDKMP-EMP-009',
            'jabatan' => 'Pramuniaga',
            'nama_lengkap' => 'Siti Aminah',
            'jenis_kelamin' => 'Perempuan',
            'agama' => 'Islam',
            'no_whatsapp' => '081111111111',
            'email' => 'siti@kdkmp.local',
            'is_active' => true,
        ]);

        // Coba spoof field terlarang lewat request PUT /profil
        $this->actingAs($user)->put(route('profil.update'), [
            'name' => 'Siti Aminah Baru',
            'username' => 'siti_baru',
            'email' => 'siti.baru@kdkmp.local',
            'no_whatsapp' => '082222222222',
            'role_jabatan' => 'Manajer',
            'is_active' => '0',
            'no_pegawai' => 'HACK-001',
            'jabatan' => 'Manajer',
        ])->assertRedirect(route('profil.index'));

        $user->refresh();
        $employee->refresh();

        // Field editable berubah + tersinkron ke employees
        $this->assertSame('Siti Aminah Baru', $user->name);
        $this->assertSame('siti_baru', $user->username);
        $this->assertSame('siti.baru@kdkmp.local', $user->email);
        $this->assertSame('Siti Aminah Baru', $employee->nama_lengkap);
        $this->assertSame('siti.baru@kdkmp.local', $employee->email);
        $this->assertSame('082222222222', $employee->no_whatsapp);

        // Field read-only tetap utuh 100%
        $this->assertSame('Pramuniaga', $user->role_jabatan);
        $this->assertTrue((bool) $user->is_active);
        $this->assertSame('KDKMP-EMP-009', $employee->no_pegawai);
        $this->assertSame('Pramuniaga', $employee->jabatan);
    }

    public function test_profile_password_change_requires_current_password_and_rotates_remember_token(): void
    {
        $user = User::create([
            'name' => 'Andi Kasir',
            'username' => 'andi_pwd',
            'email' => 'andi@kdkmp.local',
            'password' => Hash::make('PasswordLama1!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);
        $oldToken = 'old-remember-token-12345';
        $user->forceFill(['remember_token' => $oldToken])->save();

        // Salah password lama ditolak
        $this->actingAs($user)->put(route('profil.password.update'), [
            'current_password' => 'SalahBanget!',
            'password' => 'PasswordBaru2!',
            'password_confirmation' => 'PasswordBaru2!',
        ])->assertSessionHasErrors('current_password');

        $user->refresh();
        $this->assertSame($oldToken, $user->remember_token);
        $this->assertTrue(Hash::check('PasswordLama1!', $user->password));

        // Password lama benar -> sukses & rotate remember_token
        $this->actingAs($user)->put(route('profil.password.update'), [
            'current_password' => 'PasswordLama1!',
            'password' => 'PasswordBaru2!',
            'password_confirmation' => 'PasswordBaru2!',
        ])->assertRedirect(route('profil.index'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertNotSame($oldToken, $user->remember_token);
        $this->assertNotEmpty($user->remember_token);
        $this->assertTrue(Hash::check('PasswordBaru2!', $user->password));
    }

    public function test_forgot_password_three_layer_protection_turnstile_honeypot_and_rate_limiter(): void
    {
        Mail::fake();
        $cfg = app(DynamicConfigService::class);
        $turnstile = app(TurnstileService::class);

        $user = User::create([
            'name' => 'Pengguna Lupa',
            'username' => 'lupa_user',
            'email' => 'user@kdkmp.local',
            'password' => Hash::make('Rahasia123!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);

        // 1. Toggle OFF -> halaman tampil tanpa widget & POST normal berjalan
        $cfg->set('turnstile_enabled', '0', 'text', 'security');
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('website_url_hp', false)
            ->assertDontSee('cf-turnstile', false);

        // 2. Honeypot terisi -> langsung ditolak tanpa memanggil Cloudflare
        Http::fake();
        $this->post(route('password.email'), [
            'email' => $user->email,
            'website_url_hp' => 'https://bot.spam',
        ])->assertSessionHas('error');
        Http::assertNothingSent();

        // 3. Aktifkan Turnstile -> widget pakai data-action="forgot_password"
        $cfg->setMany([
            'turnstile_enabled' => '1',
            'turnstile_site_key' => '0x4AAAAAA_SITE_KEY',
            'login_rate_limit_enabled' => '1',
            'login_max_attempts_user' => '3',
            'login_max_attempts_ip' => '10',
            'login_decay_minutes' => '1',
        ], 'security');
        $turnstile->saveSecretKey('0x4AAAAAA_SECRET_KEY');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('cf-turnstile', false)
            ->assertSee('data-action="forgot_password"', false);

        // Action mismatch ('login' dipakai di '/forgot-password') wajib ditolak
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            TurnstileService::VERIFY_URL => Http::response([
                'success' => true,
                'action' => 'login',
                'hostname' => 'localhost',
            ], 200),
        ]);
        $this->post(route('password.email'), [
            'email' => $user->email,
            'cf-turnstile-response' => 'token-wrong-action',
        ])->assertSessionHas('error', 'Token verifikasi keamanan tidak sesuai untuk halaman ini.');

        // Action cocok 'forgot_password' + hostname cocok -> diterima (melewati Turnstile)
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            TurnstileService::VERIFY_URL => Http::response([
                'success' => true,
                'action' => 'forgot_password',
                'hostname' => 'localhost',
            ], 200),
        ]);
        // Hit 3x email tidak terdaftar -> percobaan ke-4 wajib diblokir rate limiter
        for ($i = 0; $i < 3; $i++) {
            $this->post(route('password.email'), [
                'email' => 'missing@kdkmp.local',
                'cf-turnstile-response' => 'valid-token',
            ])->assertSessionHas('error', 'Email tidak terdaftar pada sistem.');
        }

        $this->post(route('password.email'), [
            'email' => 'missing@kdkmp.local',
            'cf-turnstile-response' => 'valid-token',
        ])->assertSessionHas('error', fn ($msg) => str_contains((string) $msg, 'Terlalu banyak permintaan reset kata sandi'));
    }
}

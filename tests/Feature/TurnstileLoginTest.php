<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\TurnstileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class TurnstileLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
        RateLimiter::clear('login-fail:acc:'.sha1('turnstile_user|127.0.0.1'));
        RateLimiter::clear('login-fail:ip:'.sha1('127.0.0.1'));

        $this->manager = User::create([
            'name' => 'Manajer Keamanan',
            'username' => 'turnstile_user',
            'email' => 'turnstile@kdkmp.local',
            'password' => Hash::make('Rahasia123!'),
            'role_jabatan' => 'Manajer',
            'is_active' => true,
        ]);
    }

    private function enableTurnstile(string $siteKey = '0x4AAAAAAATestSite', string $secretKey = '0x4AAAAAAATestSecret'): void
    {
        $cfg = app(DynamicConfigService::class);
        $svc = app(TurnstileService::class);
        $cfg->set('turnstile_enabled', '1', 'text', 'security');
        $cfg->set('turnstile_site_key', $siteKey, 'text', 'security');
        $cfg->set('turnstile_theme', 'light', 'text', 'security');
        if ($secretKey !== '') {
            $svc->saveSecretKey($secretKey);
        } else {
            $cfg->set('turnstile_secret_key', '', 'encrypted', 'security');
        }
    }

    public function test_turnstile_off_allows_normal_login_without_token(): void
    {
        Http::fake();

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('challenges.cloudflare.com/turnstile/v0/api.js', false)
            ->assertSee('name="website_url_hp"', false);

        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->manager);
        Http::assertNothingSent();
    }

    public function test_turnstile_on_with_empty_keys_auto_bypasses(): void
    {
        Http::fake();
        $this->enableTurnstile('', '');

        $this->assertFalse(app(TurnstileService::class)->isActive());

        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->manager);
        Http::assertNothingSent();
    }

    public function test_turnstile_on_blocks_honeypot_and_missing_token_without_calling_cloudflare(): void
    {
        Http::fake();
        $this->enableTurnstile();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false)
            ->assertSee('data-action="login"', false)
            ->assertSee('data-sitekey="0x4AAAAAAATestSite"', false)
            ->assertSee('data-theme="light"', false);

        // Honeypot terisi -> ditolak tanpa memanggil API Cloudflare
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
            'website_url_hp' => 'http://bot.spam',
            'cf-turnstile-response' => 'any-token',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertGuest();

        // Tanpa token -> ditolak tanpa memanggil API Cloudflare
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertGuest();

        Http::assertNothingSent();
    }

    public function test_turnstile_on_accepts_valid_token_and_rejects_mismatch_invalid_and_timeout(): void
    {
        $this->enableTurnstile();

        Http::fake([
            TurnstileService::VERIFY_URL => Http::sequence()
                ->push(['success' => true, 'action' => 'register', 'hostname' => 'localhost'], 200)
                ->push(['success' => true, 'action' => 'login', 'hostname' => 'evil.example.net'], 200)
                ->push(['success' => false, 'error-codes' => ['invalid-input-response']], 200)
                ->push(fn () => throw new ConnectionException('cURL timeout'))
                ->push(['success' => true, 'action' => 'login', 'hostname' => 'localhost'], 200),
        ]);

        // 1. action mismatch
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
            'cf-turnstile-response' => 'tok-wrong-action',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertGuest();

        // 2. hostname mismatch
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
            'cf-turnstile-response' => 'tok-wrong-host',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertGuest();

        // 3. success: false
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
            'cf-turnstile-response' => 'tok-invalid',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertGuest();

        // 4. timeout -> fail-closed tanpa HTTP 500
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
            'cf-turnstile-response' => 'tok-timeout',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertGuest();

        // 5. valid token (success: true, action: login, hostname cocok)
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
            'cf-turnstile-response' => 'tok-valid',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->manager);
    }

    public function test_custom_layered_rate_limiter_blocks_after_configured_attempts(): void
    {
        $cfg = app(DynamicConfigService::class);
        $cfg->setMany([
            'login_rate_limit_enabled' => '1',
            'login_max_attempts_user' => '3',
            'login_max_attempts_ip' => '10',
            'login_decay_minutes' => '2',
        ], 'security');

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('login.post'), [
                'login' => 'turnstile_user',
                'password' => 'salah-banget',
            ])->assertRedirect()->assertSessionHas('error', 'Email/Username atau kata sandi salah.');
        }

        // Percobaan ke-4 wajib diblokir rate limiter meski password benar
        $this->post(route('login.post'), [
            'login' => 'turnstile_user',
            'password' => 'Rahasia123!',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertStringContainsString('Terlalu banyak percobaan', (string) session('error'));
        $this->assertGuest();
    }

    public function test_pengaturan_keamanan_rejects_on_when_keys_missing_and_preserves_secret_and_tests_connection(): void
    {
        // Ditolak jika ON tapi key kosong
        $this->actingAs($this->manager)
            ->post(route('pengaturan.turnstile.save'), [
                'turnstile_enabled' => '1',
                'turnstile_site_key' => '',
                'turnstile_secret_key' => '',
                'turnstile_theme' => 'auto',
                'login_rate_limit_enabled' => '1',
                'login_max_attempts_user' => 5,
                'login_max_attempts_ip' => 20,
                'login_decay_minutes' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('turnstile_enabled');

        // Simpan valid (terenkripsi di DB)
        $this->actingAs($this->manager)
            ->post(route('pengaturan.turnstile.save'), [
                'turnstile_enabled' => '1',
                'turnstile_site_key' => '0x4AAAAAAASavedSite',
                'turnstile_secret_key' => '0x4AAAAAAASavedSecret',
                'turnstile_theme' => 'dark',
                'login_rate_limit_enabled' => '1',
                'login_max_attempts_user' => 7,
                'login_max_attempts_ip' => 30,
                'login_decay_minutes' => 3,
            ])
            ->assertRedirect(route('pengaturan.index', ['tab' => 'keamanan']));

        $rawDbSecret = (string) app(DynamicConfigService::class)->get('turnstile_secret_key');
        $this->assertNotSame('0x4AAAAAAASavedSecret', $rawDbSecret);
        $this->assertSame('0x4AAAAAAASavedSecret', app(TurnstileService::class)->getDecryptedSecretKey());

        // Halaman tab keamanan tidak membocorkan secret key di HTML
        $this->actingAs($this->manager)
            ->get(route('pengaturan.index', ['tab' => 'keamanan']))
            ->assertOk()
            ->assertSee('Keamanan Login')
            ->assertSee('0x4AAAAAAASavedSite')
            ->assertDontSee('0x4AAAAAAASavedSecret');

        // Update tanpa mengisi secret key -> pertahankan key lama
        $this->actingAs($this->manager)
            ->post(route('pengaturan.turnstile.save'), [
                'turnstile_enabled' => '1',
                'turnstile_site_key' => '0x4AAAAAAASavedSite',
                'turnstile_secret_key' => '',
                'turnstile_theme' => 'light',
                'login_rate_limit_enabled' => '1',
                'login_max_attempts_user' => 7,
                'login_max_attempts_ip' => 30,
                'login_decay_minutes' => 3,
            ])
            ->assertRedirect(route('pengaturan.index', ['tab' => 'keamanan']));
        $this->assertSame('0x4AAAAAAASavedSecret', app(TurnstileService::class)->getDecryptedSecretKey());

        // Tes koneksi: ok / invalid secret / timeout menggunakan Http::sequence
        Http::fake([
            TurnstileService::VERIFY_URL => Http::sequence()
                ->push(['success' => false, 'error-codes' => ['invalid-input-response']], 200)
                ->push(['success' => false, 'error-codes' => ['invalid-input-secret']], 200)
                ->push(fn () => throw new ConnectionException('Timeout')),
        ]);

        $this->actingAs($this->manager)
            ->postJson(route('pengaturan.turnstile.test'))
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'ok']);

        $this->actingAs($this->manager)
            ->postJson(route('pengaturan.turnstile.test'))
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'status' => 'invalid_secret']);

        $this->actingAs($this->manager)
            ->postJson(route('pengaturan.turnstile.test'))
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'status' => 'timeout']);
    }

    public function test_remember_token_rotates_on_password_reset_and_sdm_password_or_deactivate_and_login_label(): void
    {
        // Label & preserve old('remember') di halaman login
        $this->withSession(['_old_input' => ['remember' => '1']])
            ->get(route('login'))
            ->assertOk()
            ->assertSee('Ingat saya di perangkat ini')
            ->assertSee('checked', false);

        // 1. Rotasi remember_token saat Reset Kata Sandi
        $oldToken = 'initial-remember-token-1234567890';
        $this->manager->forceFill(['remember_token' => $oldToken])->save();

        \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $this->manager->email],
            ['token' => Hash::make('valid-reset-token'), 'created_at' => now()]
        );

        $this->post(route('password.update'), [
            'token' => 'valid-reset-token',
            'email' => $this->manager->email,
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertRedirect(route('login'));

        $this->manager->refresh();
        $this->assertNotSame($oldToken, $this->manager->remember_token);
        $this->assertNotEmpty($this->manager->remember_token);

        // 2. Rotasi remember_token saat SDM ganti password pegawai
        $staff = User::create([
            'name' => 'Pegawai Uji Remember',
            'username' => 'staff_rem_01',
            'email' => 'staff_rem_01@kdkmp.local',
            'password' => Hash::make('Lama12345!'),
            'role_jabatan' => 'Kasir',
            'is_active' => true,
        ]);
        $emp = \App\Models\Employee::create([
            'user_id' => $staff->id,
            'no_pegawai' => 'KDKMP-REM-01',
            'nama_lengkap' => 'Pegawai Uji Remember',
            'jabatan' => 'Kasir',
            'jenis_kelamin' => 'Laki-laki',
            'agama' => 'Islam',
            'is_active' => true,
        ]);
        $staffToken1 = 'staff-remember-token-first';
        $staff->forceFill(['remember_token' => $staffToken1])->save();

        $this->actingAs($this->manager)->put(route('sdm.update', $emp), [
            'no_pegawai' => 'KDKMP-REM-01',
            'nama_lengkap' => 'Pegawai Uji Remember',
            'jabatan' => 'Kasir',
            'jenis_kelamin' => 'Laki-laki',
            'agama' => 'Islam',
            'is_active' => '1',
            'account_password' => 'Baru54321!',
        ])->assertRedirect(route('sdm.index'));

        $staff->refresh();
        $staffToken2 = $staff->remember_token;
        $this->assertNotSame($staffToken1, $staffToken2);
        $this->assertNotEmpty($staffToken2);

        // 3. Rotasi remember_token saat SDM menonaktifkan akun pegawai
        $this->actingAs($this->manager)->put(route('sdm.update', $emp), [
            'no_pegawai' => 'KDKMP-REM-01',
            'nama_lengkap' => 'Pegawai Uji Remember',
            'jabatan' => 'Kasir',
            'jenis_kelamin' => 'Laki-laki',
            'agama' => 'Islam',
            'is_active' => '0',
        ])->assertRedirect(route('sdm.index'));

        $staff->refresh();
        $this->assertFalse((bool) $staff->is_active);
        $this->assertNotSame($staffToken2, $staff->remember_token);
        $this->assertNotEmpty($staff->remember_token);
    }
}

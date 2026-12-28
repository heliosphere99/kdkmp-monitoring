<?php

namespace Tests\Feature;

use App\Models\AppUpdate;
use App\Models\User;
use App\Services\AppUpdaterService;
use App\Services\DynamicConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class AppUpdaterStepProgressTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $username): User
    {
        return User::create([
            'name' => "{$role} Updater",
            'username' => $username,
            'email' => "{$username}@kdkmp.local",
            'password' => Hash::make('Rahasia123!'),
            'role_jabatan' => $role,
            'is_active' => true,
        ]);
    }

    private function makeZip(string $zipPath, array $files): UploadedFile
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return new UploadedFile($zipPath, basename($zipPath), 'application/zip', null, true);
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    public function test_full_six_step_update_flow_warning_backup_log_download_and_rbac(): void
    {
        $manager = $this->makeUser('Manajer', 'mgr_upd_step');
        $kasir = $this->makeUser('Kasir', 'kasir_upd_step');

        $sandboxTarget = sys_get_temp_dir().'/kdkmp_step_target_'.uniqid();
        $zipPath = sys_get_temp_dir().'/kdkmp_step_pkg_'.uniqid().'.zip';
        @mkdir($sandboxTarget.'/storage/logs', 0775, true);
        file_put_contents($sandboxTarget.'/.env', 'KEEP_ENV=1');
        file_put_contents($sandboxTarget.'/storage/logs/app.log', 'KEEP_LOG');

        config(['app.updater_target_path' => $sandboxTarget]);
        $config = app(DynamicConfigService::class);
        $config->set('app_version', '1.11.0', 'text', 'sistem');
        $config->set('telegram_bot_token', '', 'text', 'integrasi');
        $config->set('telegram_chat_id', '', 'text', 'integrasi');

        $createdLogPath = null;
        $token = '';

        try {
            $zipFile = $this->makeZip($zipPath, [
                'update.json' => json_encode(['version' => '1.12.0', 'changelog' => 'Rilis uji progress bar']),
                'app/Services/DummyStepService.php' => '<?php // updated',
                '.env' => 'OVERWRITE_FORBIDDEN=1',
                'storage/logs/app.log' => 'OVERWRITE_STORAGE_FORBIDDEN',
            ]);

            // Non-manager ditolak 403
            $this->actingAs($kasir)->postJson(route('pengaturan.update-app.init'), [
                'update_zip' => $zipFile,
                'password' => 'Rahasia123!',
            ])->assertForbidden();

            // Password salah ditolak 422
            $this->actingAs($manager)->postJson(route('pengaturan.update-app.init'), [
                'update_zip' => $zipFile,
                'password' => 'SalahBanget',
            ])->assertStatus(422)->assertJsonPath('ok', false);

            // Tahap 1: init (15%)
            $initRes = $this->actingAs($manager)->postJson(route('pengaturan.update-app.init'), [
                'update_zip' => $zipFile,
                'password' => 'Rahasia123!',
                'changelog' => 'Uji bertahap',
            ])->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('step', 'upload')
                ->assertJsonPath('percent', 15)
                ->assertJsonPath('next_step', 'extract_validate');

            $token = (string) $initRes->json('token');
            $this->assertNotEmpty($token);

            // Tahap 2: extract_validate (35%)
            $this->actingAs($manager)->postJson(route('pengaturan.update-app.step'), [
                'token' => $token,
                'step' => 'extract_validate',
            ])->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('percent', 35)
                ->assertJsonPath('target_version', '1.12.0')
                ->assertJsonPath('next_step', 'backup_db');

            // Tahap 3: backup_db (55%) -> warning (kuning) karena Telegram belum diatur, tetapi lanjut
            $this->actingAs($manager)->postJson(route('pengaturan.update-app.step'), [
                'token' => $token,
                'step' => 'backup_db',
            ])->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('percent', 55)
                ->assertJsonPath('step_status', 'warning')
                ->assertJsonPath('next_step', 'apply_files');

            // Tahap 4: apply_files (75%) — terisolasi, maintenance mode otomatis mati
            $updater = app(AppUpdaterService::class);
            $applyRes = $updater->runUpdateStep($token, 'apply_files', $manager, false);
            $this->assertTrue($applyRes['ok']);
            $this->assertSame(75, $applyRes['percent']);
            $this->assertSame(1, $applyRes['files_updated_count']);
            $this->assertFalse(app()->isDownForMaintenance());
            $this->assertSame('KEEP_ENV=1', file_get_contents($sandboxTarget.'/.env'));
            $this->assertSame('KEEP_LOG', file_get_contents($sandboxTarget.'/storage/logs/app.log'));
            $this->assertFileExists($sandboxTarget.'/app/Services/DummyStepService.php');

            // Tahap 5: migrate_cache (90%)
            $migRes = $updater->runUpdateStep($token, 'migrate_cache', $manager, false);
            $this->assertTrue($migRes['ok']);
            $this->assertSame(90, $migRes['percent']);

            // Tahap 6: finalize (100%)
            $finRes = $updater->runUpdateStep($token, 'finalize', $manager, false);
            $this->assertTrue($finRes['ok']);
            $this->assertSame(100, $finRes['percent']);
            $this->assertSame('success', $finRes['status']);

            $this->assertSame('1.12.0', $config->get('app_version'));

            $record = AppUpdate::latest('id')->firstOrFail();
            $this->assertSame('success', $record->status);
            $this->assertSame('1.12.0', $record->version);
            $this->assertNotEmpty($record->log_path);

            $createdLogPath = $updater->resolveLogFilePath((string) $record->log_path);
            $this->assertNotNull($createdLogPath);
            $this->assertFileExists($createdLogPath);

            // Download log .txt oleh Manajer sukses, berisi metadata WIB
            $dlRes = $this->actingAs($manager)->get(route('pengaturan.update-app.log.download', ['filename' => $record->log_path]))
                ->assertOk();
            $this->assertStringContainsString('text/plain', (string) $dlRes->headers->get('Content-Type'));
            $content = file_get_contents($createdLogPath) ?: '';
            $this->assertStringContainsString('Versi Awal      : v1.11.0', $content);
            $this->assertStringContainsString('Versi Target    : v1.12.0', $content);
            $this->assertStringContainsString('WIB', $content);
            $this->assertStringContainsString('[WARN ] backup_db', $content);

            // Non-manager ditolak 403 saat download log
            $this->actingAs($kasir)->get(route('pengaturan.update-app.log.download', ['filename' => $record->log_path]))
                ->assertForbidden();

            // Path traversal ditolak 404
            $this->actingAs($manager)->get('/pengaturan/update-app/log/..%2F..%2F.env/download')
                ->assertNotFound();
            $this->actingAs($manager)->get(route('pengaturan.update-app.log.download', ['filename' => 'not-valid.env']))
                ->assertNotFound();

            // Halaman index menampilkan tombol Download Log untuk entri dengan log_path
            $this->actingAs($manager)->get(route('pengaturan.update-app.index'))
                ->assertOk()
                ->assertSee($record->log_path);
        } finally {
            $this->removeDir($sandboxTarget);
            @unlink($zipPath);
            if ($token !== '') {
                $this->removeDir(storage_path('app/temp_update/'.$token));
                @unlink(storage_path('app/temp_update/sessions/'.$token.'.json'));
            }
            if ($createdLogPath && is_file($createdLogPath)) {
                @unlink($createdLogPath);
            }
        }
    }

    public function test_downgrade_failure_creates_sanitized_error_and_downloadable_log(): void
    {
        $manager = $this->makeUser('Manajer', 'mgr_upd_fail');
        $sandboxTarget = sys_get_temp_dir().'/kdkmp_step_fail_'.uniqid();
        $zipPath = sys_get_temp_dir().'/kdkmp_step_down_'.uniqid().'.zip';
        @mkdir($sandboxTarget, 0775, true);
        config(['app.updater_target_path' => $sandboxTarget]);

        $config = app(DynamicConfigService::class);
        $config->set('app_version', '2.0.0', 'text', 'sistem');
        $config->set('telegram_bot_token', '123456789:ABCDEFGHijklmnopqrstuvwxyz12345678', 'text', 'integrasi');

        $createdLogPath = null;
        $token = '';

        try {
            $zipFile = $this->makeZip($zipPath, [
                'update.json' => json_encode(['version' => '1.9.0']),
                'app/Dummy.php' => '<?php // old',
            ]);

            $initRes = $this->actingAs($manager)->postJson(route('pengaturan.update-app.init'), [
                'update_zip' => $zipFile,
                'password' => 'Rahasia123!',
            ])->assertOk();

            $token = (string) $initRes->json('token');

            $failRes = $this->actingAs($manager)->postJson(route('pengaturan.update-app.step'), [
                'token' => $token,
                'step' => 'extract_validate',
            ])->assertStatus(422)
                ->assertJsonPath('ok', false)
                ->assertJsonPath('step', 'extract_validate')
                ->assertJsonPath('step_status', 'failed');

            $logFileName = (string) $failRes->json('log_file_name');
            $this->assertNotEmpty($logFileName);

            $record = AppUpdate::latest('id')->firstOrFail();
            $this->assertSame('failed', $record->status);
            $this->assertStringContainsString('Downgrade tidak diizinkan', (string) $record->error_message);
            $this->assertSame($logFileName, $record->log_path);

            $updater = app(AppUpdaterService::class);
            $createdLogPath = $updater->resolveLogFilePath($logFileName);
            $this->assertNotNull($createdLogPath);

            // Verifikasi fungsi sanitasi menyembunyikan token Telegram, Gemini key, dan server path
            $dirty = 'Error bot123456789:ABCDEFGHijklmnopqrstuvwxyz12345678 key=AIzaSySecretKey1234567890 path=/home/cpanel/public_html/.env';
            $cleaned = $updater->sanitizeText($dirty);
            $this->assertStringNotContainsString('ABCDEFGHijklmnopqrstuvwxyz12345678', $cleaned);
            $this->assertStringNotContainsString('AIzaSySecretKey1234567890', $cleaned);
            $this->assertStringNotContainsString('/home/cpanel/public_html/.env', $cleaned);
            $this->assertStringContainsString('***HIDDEN***', $cleaned);
            $this->assertStringContainsString('[server-path]', $cleaned);

            // Log tetap bisa diunduh saat gagal
            $this->actingAs($manager)->get(route('pengaturan.update-app.log.download', ['filename' => $logFileName]))
                ->assertOk();
        } finally {
            $this->removeDir($sandboxTarget);
            @unlink($zipPath);
            if ($token !== '') {
                $this->removeDir(storage_path('app/temp_update/'.$token));
                @unlink(storage_path('app/temp_update/sessions/'.$token.'.json'));
            }
            if ($createdLogPath && is_file($createdLogPath)) {
                @unlink($createdLogPath);
            }
        }
    }
}

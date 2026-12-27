<?php

namespace App\Services;

use App\Models\AppUpdate;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

class AppUpdaterService
{
    public const PROTECTED_EXACT = [
        '.env',
        '.htaccess',
        'public/installed.lock',
        'storage/installed.lock',
        'update.json',
    ];

    public const PROTECTED_PREFIXES = [
        'storage/',
        'public/uploads/',
    ];

    public const LARAVEL_ROOT_DIRS = [
        'app',
        'bootstrap',
        'config',
        'database',
        'lang',
        'public',
        'resources',
        'routes',
        'storage',
        'tests',
        'vendor',
    ];

    public function __construct(
        private DynamicConfigService $configService,
        private DatabaseBackupService $databaseBackupService
    ) {}

    public static function protectedPathsList(): array
    {
        return [
            '.env',
            '.htaccess (root)',
            'storage/',
            'public/uploads/',
            'public/installed.lock',
        ];
    }

    public function systemHealth(): array
    {
        $telegramConfigured = trim((string) $this->configService->get('telegram_bot_token', '')) !== ''
            && trim((string) $this->configService->get('telegram_chat_id', '')) !== '';

        return [
            'current_version' => (string) $this->configService->get('app_version', config('app.version', '1.0.0')),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'zip_extension' => extension_loaded('zip') && class_exists(ZipArchive::class),
            'pdo_extension' => extension_loaded('pdo'),
            'root_writable' => is_writable(base_path()),
            'storage_writable' => is_writable(storage_path()),
            'telegram_configured' => $telegramConfigured,
            'protected_paths' => self::protectedPathsList(),
        ];
    }

    private function normalizeRelativePath(string $relativePath): string
    {
        $norm = str_replace('\\', '/', trim($relativePath));
        $norm = (string) preg_replace('#^(?:\./)+#', '', $norm);

        return ltrim($norm, '/');
    }

    public function isProtectedPath(string $relativePath): bool
    {
        $raw = str_replace('\\', '/', trim($relativePath));
        if ($raw === '' || str_contains($raw, '..') || str_starts_with($raw, '/')) {
            return true;
        }

        $norm = $this->normalizeRelativePath($raw);
        if ($norm === '') {
            return true;
        }

        $lower = strtolower($norm);

        if (in_array($lower, self::PROTECTED_EXACT, true)) {
            return true;
        }

        if ($lower === '.env' || (str_starts_with($lower, '.env.') && $lower !== '.env.example')) {
            return true;
        }

        if ($lower === 'storage' || $lower === 'public/uploads') {
            return true;
        }

        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Eksekusi lengkap pembaruan aplikasi dari file ZIP.
     *
     * @param  string|null  $targetBasePath  Override root path untuk isolasi pengujian otomatis.
     */
    public function applyZipUpdate(
        UploadedFile $zipFile,
        User $actor,
        ?string $inputVersion = null,
        ?string $inputChangelog = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $targetBasePath = null,
        bool $runArtisanMaintenance = true
    ): AppUpdate {
        $fileName = $zipFile->getClientOriginalName() ?: 'update-package.zip';
        $targetRoot = rtrim($targetBasePath ?: (config('app.updater_target_path') ?: base_path()), DIRECTORY_SEPARATOR);
        $tempRoot = storage_path('app/temp_update/'.now()->format('Ymd_His').'_'.Str::random(6));
        $extractDir = $tempRoot.DIRECTORY_SEPARATOR.'extracted';
        $resolvedVersion = trim((string) $inputVersion);
        $resolvedChangelog = trim((string) $inputChangelog);
        $filesUpdatedCount = 0;
        $telegramBackupId = null;
        $maintenanceActivated = false;

        if (! extension_loaded('zip') || ! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif pada server ini.');
        }

        if (! is_writable($targetRoot)) {
            throw new RuntimeException('Direktori root aplikasi ('.$targetRoot.') tidak memiliki izin tulis (writable).');
        }

        @mkdir($extractDir, 0777, true);
        @chmod($tempRoot, 0777);
        @chmod($extractDir, 0777);

        if (! is_dir($extractDir) || ! is_writable($extractDir)) {
            $tempRoot = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'kdkmp_update_'.now()->format('Ymd_His').'_'.Str::random(6);
            $extractDir = $tempRoot.DIRECTORY_SEPARATOR.'extracted';
            @mkdir($extractDir, 0777, true);
        }

        try {
            // Langkah 1: Backup DB murni via PHP PDO -> kirim ke Telegram -> catat & rotasi max 10
            $backupResult = $this->databaseBackupService->createAndSendBackup(
                triggerType: 'pre_update',
                userId: $actor->id,
                tempDir: $tempRoot,
                noteLabel: 'Versi target: '.($resolvedVersion ?: 'pre-update')
            );
            $telegramBackupId = $backupResult['telegram_file_id'] ?? null;

            // Langkah 2: Aktifkan mode maintenance selama proses ekstraksi
            if ($runArtisanMaintenance) {
                Artisan::call('down', ['--retry' => 15]);
                $maintenanceActivated = true;
            }

            // Langkah 3: Ekstraksi ZIP cerdas
            $zip = new ZipArchive;
            $openResult = $zip->open($zipFile->getRealPath());
            if ($openResult !== true) {
                throw new RuntimeException('File paket ZIP tidak dapat dibuka atau korup (kode: '.$openResult.').');
            }

            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = $zip->getNameIndex($i);
                    if ($entryName === false) {
                        continue;
                    }
                    $cleanEntry = str_replace('\\', '/', $entryName);
                    if (str_contains($cleanEntry, '../') || str_starts_with($cleanEntry, '/') || preg_match('/^[a-zA-Z]:/', $cleanEntry)) {
                        throw new RuntimeException('Paket ZIP mengandung path traversal tidak aman: '.$cleanEntry);
                    }
                }

                if (! $zip->extractTo($extractDir)) {
                    throw new RuntimeException('Gagal mengekstrak isi file ZIP ke direktori sementara.');
                }
            } finally {
                $zip->close();
            }

            $sourceRoot = $this->resolveUnwrappedSourceRoot($extractDir);

            // Baca manifest update.json jika tersedia
            $manifest = $this->readUpdateManifest($sourceRoot);
            $manifestVersion = $this->normalizeVersion((string) ($manifest['version'] ?? ''));
            if ($manifestVersion !== '') {
                $resolvedVersion = $manifestVersion;
            } elseif ($resolvedVersion === '') {
                $resolvedVersion = $this->normalizeVersion($this->inferVersionFromFilename($fileName));
            }
            if ($resolvedChangelog === '' && ! empty($manifest['changelog'])) {
                $resolvedChangelog = trim((string) $manifest['changelog']);
            }

            // Validasi versi: izinkan versi sama (>=) untuk hotfix, tolak downgrade (<)
            $currentVersion = $this->normalizeVersion((string) $this->configService->get('app_version', config('app.version', '1.0.0')));
            if ($resolvedVersion !== '' && $currentVersion !== '' && $this->isValidComparableVersion($resolvedVersion) && $this->isValidComparableVersion($currentVersion)) {
                if (version_compare($resolvedVersion, $currentVersion, '<')) {
                    throw new RuntimeException("Versi paket (v{$resolvedVersion}) lebih rendah dari versi aplikasi saat ini (v{$currentVersion}). Downgrade tidak diizinkan.");
                }
            }

            // Salin file ke root target dengan melewati Protected Paths
            $filesUpdatedCount = $this->copyDirectoryWithProtection($sourceRoot, $targetRoot);

            // Hapus file lama sesuai update.json->delete_files (tetap mematuhi Protected Paths)
            if (! empty($manifest['delete_files']) && is_array($manifest['delete_files'])) {
                $this->deleteSpecifiedFiles($targetRoot, $manifest['delete_files']);
            }

            // Langkah 4: Jalankan migrasi & bersihkan cache aplikasi
            if ($runArtisanMaintenance) {
                Artisan::call('migrate', ['--force' => true]);
                Artisan::call('optimize:clear');
            }

            $this->configService->set('app_version', $resolvedVersion, 'text', 'sistem');
        } catch (Throwable $e) {
            if ($maintenanceActivated) {
                try {
                    Artisan::call('up');
                } catch (Throwable) {
                }
            }

            $failedRecord = AppUpdate::create([
                'version' => $resolvedVersion !== '' ? $resolvedVersion : $this->inferVersionFromFilename($fileName),
                'file_name' => $fileName,
                'changelog' => $resolvedChangelog !== '' ? $resolvedChangelog : null,
                'files_updated_count' => $filesUpdatedCount,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'updated_by' => $actor->id,
            ]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'app_update_failed',
                'target_type' => 'AppUpdate',
                'target_id' => (string) $failedRecord->id,
                'description' => "Manajer {$actor->name} gagal memperbarui aplikasi dari {$fileName}: {$e->getMessage()}",
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            throw $e;
        } finally {
            if ($maintenanceActivated) {
                try {
                    Artisan::call('up');
                } catch (Throwable) {
                }
            }
            $this->deleteDirectoryRecursively($tempRoot);
        }

        // Langkah 5: Simpan riwayat sukses ke app_updates & audit_logs
        $backupNote = $telegramBackupId
            ? " | Backup DB Telegram OK ({$telegramBackupId})"
            : '';

        $updateRecord = AppUpdate::create([
            'version' => $resolvedVersion,
            'file_name' => $fileName,
            'changelog' => $resolvedChangelog !== '' ? $resolvedChangelog : null,
            'files_updated_count' => $filesUpdatedCount,
            'status' => 'success',
            'error_message' => null,
            'updated_by' => $actor->id,
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'app_update',
            'target_type' => 'AppUpdate',
            'target_id' => (string) $updateRecord->id,
            'description' => "Manajer {$actor->name} memperbarui aplikasi ke versi v{$resolvedVersion} dari paket {$fileName} ({$filesUpdatedCount} file diperbarui{$backupNote}).",
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        return $updateRecord;
    }

    /**
     * Buat dump database (.sql) murni via PHP PDO tanpa CLI mysqldump lalu kirim ke Telegram.
     */
    public function backupDatabaseToTelegram(string $tempDir, string $versionTag = 'pre-update', ?int $userId = null): array
    {
        return $this->databaseBackupService->createAndSendBackup(
            triggerType: 'pre_update',
            userId: $userId,
            tempDir: $tempDir,
            noteLabel: $versionTag
        );
    }

    public function dumpDatabasePurePdo(string $outputSqlPath): void
    {
        $this->databaseBackupService->dumpDatabasePurePdo($outputSqlPath);
    }

    private function resolveUnwrappedSourceRoot(string $extractDir): string
    {
        $current = $extractDir;
        $maxDepth = 5;

        for ($i = 0; $i < $maxDepth; $i++) {
            $entries = array_values(array_filter(
                scandir($current) ?: [],
                fn ($item) => ! in_array($item, ['.', '..', '__MACOSX', '.DS_Store'], true)
            ));

            if (count($entries) !== 1) {
                break;
            }

            $single = (string) $entries[0];
            $candidate = $current.DIRECTORY_SEPARATOR.$single;
            if (! is_dir($candidate)) {
                break;
            }

            // Jangan pernah mengupas folder standar aplikasi Laravel (mis. ZIP hotfix yang hanya berisi app/Services/*)
            if (in_array(strtolower($single), self::LARAVEL_ROOT_DIRS, true)) {
                break;
            }

            $current = $candidate;
        }

        return $current;
    }

    private function normalizeVersion(string $version): string
    {
        return ltrim(trim($version), "vV \t\n\r\0\x0B");
    }

    private function isValidComparableVersion(string $version): bool
    {
        return (bool) preg_match('/^\d+(?:\.\d+)*$/', $version);
    }

    private function readUpdateManifest(string $sourceRoot): array
    {
        $manifestPath = $sourceRoot.DIRECTORY_SEPARATOR.'update.json';
        if (! is_file($manifestPath)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($manifestPath), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function inferVersionFromFilename(string $fileName): string
    {
        if (preg_match('/v?(\d+\.\d+(?:\.\d+)?)/i', $fileName, $m)) {
            return $m[1];
        }

        $base = pathinfo($fileName, PATHINFO_FILENAME);

        return $base !== '' ? Str::limit($base, 40, '') : 'patch-'.now()->format('YmdHis');
    }

    private function copyDirectoryWithProtection(string $sourceRoot, string $targetRoot): int
    {
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $fullPath = $item->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen($sourceRoot))), '/');

            if ($relative === '' || str_starts_with($relative, '__MACOSX/') || basename($relative) === '.DS_Store') {
                continue;
            }

            if ($this->isProtectedPath($relative)) {
                continue;
            }

            $destPath = $targetRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);

            if ($item->isDir()) {
                if (! is_dir($destPath)) {
                    @mkdir($destPath, 0775, true);
                }
                continue;
            }

            $parentDir = dirname($destPath);
            if (! is_dir($parentDir)) {
                @mkdir($parentDir, 0775, true);
            }

            if (! @copy($fullPath, $destPath)) {
                throw new RuntimeException('Gagal menyalin file pembaruan: '.$relative);
            }
            $count++;
        }

        return $count;
    }

    private function deleteSpecifiedFiles(string $targetRoot, array $deleteFiles): void
    {
        $forbiddenRoots = ['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'storage', 'vendor'];

        foreach ($deleteFiles as $rawRel) {
            if (! is_string($rawRel)) {
                continue;
            }
            $rel = $this->normalizeRelativePath($rawRel);
            if ($rel === '' || $this->isProtectedPath($rawRel) || in_array(strtolower($rel), $forbiddenRoots, true)) {
                continue;
            }

            $fullTarget = $targetRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (is_file($fullTarget)) {
                @unlink($fullTarget);
            }
        }
    }

    public function deleteDirectoryRecursively(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();
            if ($item->isDir()) {
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}

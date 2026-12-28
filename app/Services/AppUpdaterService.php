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

    public const UPDATE_LOGS_SUBDIR = 'app/update_logs';

    public const MAX_LOG_FILES = 20;

    public const STEP_ORDER = [
        'extract_validate',
        'backup_db',
        'apply_files',
        'migrate_cache',
        'finalize',
    ];

    public const STEP_PERCENTAGES = [
        'upload' => 15,
        'extract_validate' => 35,
        'backup_db' => 55,
        'apply_files' => 75,
        'migrate_cache' => 90,
        'finalize' => 100,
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

            $safeErr = $this->sanitizeText($e->getMessage());

            $failedRecord = AppUpdate::create([
                'version' => $resolvedVersion !== '' ? $resolvedVersion : $this->inferVersionFromFilename($fileName),
                'file_name' => $fileName,
                'changelog' => $resolvedChangelog !== '' ? $resolvedChangelog : null,
                'files_updated_count' => $filesUpdatedCount,
                'status' => 'failed',
                'error_message' => $safeErr,
                'updated_by' => $actor->id,
            ]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'app_update_failed',
                'target_type' => 'AppUpdate',
                'target_id' => (string) $failedRecord->id,
                'description' => "Manajer {$actor->name} gagal memperbarui aplikasi dari {$fileName}: {$safeErr}",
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
     * Inisialisasi sesi update step-by-step (Tahap 1: upload & validasi awal).
     *
     * @return array<string, mixed>
     */
    public function initUpdateSession(
        UploadedFile $zipFile,
        User $actor,
        ?string $inputChangelog = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $targetBasePath = null
    ): array {
        // Baca metadata file sebelum dipindahkan agar aman dari error /tmp/php...
        $fileName = $zipFile->getClientOriginalName() ?: 'update-package.zip';
        $fileSize = (int) ($zipFile->getSize() ?: 0);
        $targetRoot = rtrim($targetBasePath ?: (config('app.updater_target_path') ?: base_path()), DIRECTORY_SEPARATOR);

        if (! extension_loaded('zip') || ! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif pada server ini.');
        }

        if (! is_writable($targetRoot)) {
            throw new RuntimeException('Direktori root aplikasi tidak memiliki izin tulis (writable).');
        }

        $token = Str::uuid()->toString();
        $tempRoot = $this->createSessionTempDir($token);
        $extractDir = $tempRoot.DIRECTORY_SEPARATOR.'extracted';
        @mkdir($extractDir, 0775, true);

        $packagePath = $tempRoot.DIRECTORY_SEPARATOR.'package.zip';
        $zipFile->move($tempRoot, 'package.zip');

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $currentVersion = $this->normalizeVersion((string) $this->configService->get('app_version', config('app.version', '1.0.0')));
        $appName = (string) $this->configService->get('app_name', config('app.name', 'KDKMP Monitoring'));
        $startedAt = now($tz)->format('d/m/Y H:i:s').' '.kdkmp_tz_label();
        $logFileName = $this->buildLogFileName($currentVersion, $token, $tz);

        $state = [
            'token' => $token,
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'app_name' => $appName,
            'target_root' => $targetRoot,
            'temp_root' => $tempRoot,
            'package_path' => $packagePath,
            'extract_dir' => $extractDir,
            'source_root' => null,
            'manifest_delete_files' => [],
            'from_version' => $currentVersion,
            'target_version' => '',
            'file_name' => $fileName,
            'file_size' => $fileSize,
            'changelog' => trim((string) $inputChangelog),
            'files_updated_count' => 0,
            'telegram_backup_id' => null,
            'backup_warning' => null,
            'started_at_wib' => $startedAt,
            'finished_at_wib' => null,
            'status' => 'running',
            'error_message' => null,
            'failed_step' => null,
            'failed_update_id' => null,
            'completed_steps' => ['upload'],
            'step_statuses' => ['upload' => 'success'],
            'log_file_name' => $logFileName,
            'logs' => [],
        ];

        $sizeKb = number_format(max(1, (int) round($fileSize / 1024)), 0, ',', '.');
        $this->appendLog($state, 'INFO', 'upload', "Sesi pembaruan dimulai. Paket \"{$fileName}\" ({$sizeKb} KB) terunggah dan tervalidasi.");
        $this->writeFormattedLogFile($state);
        $this->saveSessionState($token, $state);

        return $this->formatStepResponse($state, 'upload', 'success', 'extract_validate', "Paket {$fileName} siap diproses.");
    }

    /**
     * Jalankan 1 tahap pembaruan berdasarkan token sesi.
     *
     * @return array<string, mixed>
     */
    public function runUpdateStep(
        string $token,
        string $step,
        User $actor,
        bool $runArtisanMaintenance = true
    ): array {
        if (! in_array($step, self::STEP_ORDER, true)) {
            throw new RuntimeException('Tahap pembaruan tidak dikenali.');
        }

        $state = $this->loadSessionState($token);
        if ((int) ($state['user_id'] ?? 0) !== (int) $actor->id) {
            throw new RuntimeException('Sesi pembaruan ini bukan milik akun Anda.');
        }

        if (($state['status'] ?? '') === 'success') {
            return $this->formatStepResponse($state, 'finalize', 'success', null, 'Pembaruan telah selesai.');
        }

        // Jika tahap sudah sukses sebelumnya (retry idempoten), langsung arahkan ke tahap berikutnya
        if (in_array($step, $state['completed_steps'] ?? [], true)) {
            $next = $this->nextStepAfter($step);
            $prevStatus = $state['step_statuses'][$step] ?? 'success';

            return $this->formatStepResponse($state, $step, $prevStatus, $next, 'Tahap sudah selesai sebelumnya.');
        }

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $state['failed_step'] = null;
        $state['error_message'] = null;
        $state['status'] = 'running';
        $maintenanceActivated = false;

        try {
            switch ($step) {
                case 'extract_validate':
                    $packagePath = (string) ($state['package_path'] ?? '');
                    if ($packagePath === '' || ! is_file($packagePath)) {
                        throw new RuntimeException('File paket ZIP sementara tidak ditemukan. Silakan unggah ulang paket.');
                    }

                    $extractDir = (string) ($state['extract_dir'] ?? '');
                    if (is_dir($extractDir)) {
                        $this->deleteDirectoryRecursively($extractDir);
                    }
                    @mkdir($extractDir, 0775, true);

                    $zip = new ZipArchive;
                    $openResult = $zip->open($packagePath);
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
                    $manifest = $this->readUpdateManifest($sourceRoot);
                    $manifestVersion = $this->normalizeVersion((string) ($manifest['version'] ?? ''));
                    $resolvedVersion = $manifestVersion !== ''
                        ? $manifestVersion
                        : $this->normalizeVersion($this->inferVersionFromFilename((string) $state['file_name']));

                    $currentVersion = $this->normalizeVersion((string) ($state['from_version'] ?? $this->configService->get('app_version', config('app.version', '1.0.0'))));
                    if ($resolvedVersion !== '' && $currentVersion !== '' && $this->isValidComparableVersion($resolvedVersion) && $this->isValidComparableVersion($currentVersion)) {
                        if (version_compare($resolvedVersion, $currentVersion, '<')) {
                            throw new RuntimeException("Versi paket (v{$resolvedVersion}) lebih rendah dari versi aplikasi saat ini (v{$currentVersion}). Downgrade tidak diizinkan.");
                        }
                    }

                    $state['source_root'] = $sourceRoot;
                    $state['target_version'] = $resolvedVersion;
                    $state['manifest_delete_files'] = is_array($manifest['delete_files'] ?? null) ? $manifest['delete_files'] : [];
                    if (($state['changelog'] ?? '') === '' && ! empty($manifest['changelog'])) {
                        $state['changelog'] = trim((string) $manifest['changelog']);
                    }

                    // Perbarui nama file log agar memuat versi target yang sudah diketahui
                    $oldLogName = (string) ($state['log_file_name'] ?? '');
                    $newLogName = $this->buildLogFileName($resolvedVersion, $token, $tz);
                    if ($oldLogName !== '' && $oldLogName !== $newLogName) {
                        $oldPath = $this->resolveLogFilePath($oldLogName);
                        if ($oldPath && is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                        $state['log_file_name'] = $newLogName;
                    }

                    $noteVersion = $resolvedVersion !== '' ? "v{$resolvedVersion}" : 'tidak terbaca';
                    $manifestInfo = $manifestVersion !== '' ? 'Manifest update.json terdeteksi' : 'Tanpa update.json (versi dari nama file)';
                    $this->appendLog($state, 'INFO', 'extract_validate', "Ekstraksi & validasi selesai. {$manifestInfo}, versi target: {$noteVersion} (saat ini: v{$currentVersion}).");
                    $stepStatus = 'success';
                    $message = "Paket valid dan siap diterapkan ke v{$resolvedVersion}.";
                    break;

                case 'backup_db':
                    $tempRoot = (string) ($state['temp_root'] ?? '');
                    $noteLabel = 'Versi target: '.(($state['target_version'] ?? '') !== '' ? 'v'.$state['target_version'] : 'pre-update');

                    try {
                        $backupResult = $this->databaseBackupService->createAndSendBackup(
                            triggerType: 'pre_update',
                            userId: $actor->id,
                            tempDir: $tempRoot !== '' ? $tempRoot : null,
                            noteLabel: $noteLabel
                        );

                        if (! empty($backupResult['sent'])) {
                            $state['telegram_backup_id'] = $backupResult['telegram_file_id'] ?? null;
                            $bSize = number_format(((int) ($backupResult['file_size'] ?? 0)) / 1024, 1, ',', '.');
                            $bName = (string) ($backupResult['file_name'] ?? 'backup.sql');
                            $this->appendLog($state, 'INFO', 'backup_db', "Backup DB pre-update berhasil dikirim ke Telegram ({$bName}, {$bSize} KB).");
                            $stepStatus = 'success';
                            $message = 'Backup database berhasil dikirim ke Telegram.';
                        } else {
                            $rawReason = (string) ($backupResult['error'] ?? 'Telegram Cloud belum dikonfigurasi atau gagal mengirim file backup.');
                            $safeReason = $this->sanitizeText($rawReason);
                            $state['backup_warning'] = $safeReason;
                            $this->appendLog($state, 'WARN', 'backup_db', "Backup DB Telegram dilewati / gagal: {$safeReason}. Proses update tetap dilanjutkan.");
                            $stepStatus = 'warning';
                            $message = 'Peringatan: Backup DB Telegram tidak terkirim, proses tetap dilanjutkan.';
                        }
                    } catch (Throwable $be) {
                        $safeReason = $this->sanitizeText($be->getMessage());
                        $state['backup_warning'] = $safeReason;
                        $this->appendLog($state, 'WARN', 'backup_db', "Backup DB pre-update mengalami kendala: {$safeReason}. Proses update tetap dilanjutkan.");
                        $stepStatus = 'warning';
                        $message = 'Peringatan: Backup DB mengalami kendala, proses tetap dilanjutkan.';
                    }
                    break;

                case 'apply_files':
                    $sourceRoot = (string) ($state['source_root'] ?? '');
                    $targetRoot = (string) ($state['target_root'] ?? '');
                    if ($sourceRoot === '' || ! is_dir($sourceRoot)) {
                        throw new RuntimeException('Folder hasil ekstraksi tidak ditemukan. Silakan ulangi dari awal.');
                    }

                    try {
                        if ($runArtisanMaintenance) {
                            Artisan::call('down', ['--retry' => 15]);
                            $maintenanceActivated = true;
                        }

                        $copiedCount = $this->copyDirectoryWithProtection($sourceRoot, $targetRoot);
                        $state['files_updated_count'] = $copiedCount;

                        $deletedList = $state['manifest_delete_files'] ?? [];
                        if (is_array($deletedList) && count($deletedList) > 0) {
                            $this->deleteSpecifiedFiles($targetRoot, $deletedList);
                        }
                    } finally {
                        if ($maintenanceActivated) {
                            try {
                                Artisan::call('up');
                                $maintenanceActivated = false;
                            } catch (Throwable) {
                            }
                        }
                    }

                    $this->appendLog($state, 'INFO', 'apply_files', "Maintenance singkat aktif & selesai. {$copiedCount} file diperbarui (Protected Paths dilewati dengan aman).");
                    $stepStatus = 'success';
                    $message = "{$copiedCount} file pembaruan berhasil disalin.";
                    break;

                case 'migrate_cache':
                    if ($runArtisanMaintenance) {
                        Artisan::call('migrate', ['--force' => true]);
                        $migrateOut = $this->sanitizeText(trim((string) Artisan::output()));
                        Artisan::call('optimize:clear');
                        $this->appendLog($state, 'INFO', 'migrate_cache', 'Migrasi database & pembersihan cache selesai.'.($migrateOut !== '' ? ' '.$migrateOut : ''));
                    } else {
                        $this->appendLog($state, 'INFO', 'migrate_cache', 'Tahap migrasi & cache dilewati (mode pengujian terisolasi).');
                    }
                    $stepStatus = 'success';
                    $message = 'Migrasi database & pembersihan cache selesai.';
                    break;

                case 'finalize':
                    $resolvedVersion = (string) ($state['target_version'] ?: $state['from_version']);
                    $this->configService->set('app_version', $resolvedVersion, 'text', 'sistem');
                    $state['finished_at_wib'] = now($tz)->format('d/m/Y H:i:s').' '.kdkmp_tz_label();
                    $state['status'] = 'success';

                    $filesCount = (int) ($state['files_updated_count'] ?? 0);
                    $warnSuffix = ! empty($state['backup_warning']) ? ' (dengan peringatan backup Telegram)' : '';
                    $this->appendLog($state, 'INFO', 'finalize', "Versi aplikasi diperbarui ke v{$resolvedVersion}. Pembaruan selesai{$warnSuffix} ({$filesCount} file diperbarui).");

                    $logFileName = $this->writeFormattedLogFile($state);
                    $this->rotateLogFiles();

                    $backupNote = ! empty($state['telegram_backup_id'])
                        ? " | Backup DB Telegram OK ({$state['telegram_backup_id']})"
                        : (! empty($state['backup_warning']) ? ' | Peringatan backup Telegram' : '');

                    $updateRecord = AppUpdate::create([
                        'version' => $resolvedVersion,
                        'file_name' => (string) $state['file_name'],
                        'changelog' => ($state['changelog'] ?? '') !== '' ? (string) $state['changelog'] : null,
                        'files_updated_count' => $filesCount,
                        'status' => 'success',
                        'error_message' => null,
                        'log_path' => $logFileName,
                        'updated_by' => $actor->id,
                    ]);

                    AuditLog::create([
                        'user_id' => $actor->id,
                        'action' => 'app_update',
                        'target_type' => 'AppUpdate',
                        'target_id' => (string) $updateRecord->id,
                        'description' => "Manajer {$actor->name} memperbarui aplikasi ke versi v{$resolvedVersion} dari paket {$state['file_name']} ({$filesCount} file diperbarui{$backupNote}).",
                        'ip_address' => $state['ip_address'] ?? null,
                        'user_agent' => $state['user_agent'] ?? null,
                        'created_at' => now(),
                    ]);

                    ActivityLogger::log('UPDATE_APP', 'Pengaturan', "Menerapkan pembaruan aplikasi v{$resolvedVersion} ({$filesCount} file)", $actor);

                    $state['completed_steps'][] = 'finalize';
                    $state['step_statuses']['finalize'] = 'success';

                    // Bersihkan file paket & ekstraksi sementara (file .txt log tetap aman disimpan)
                    if (! empty($state['temp_root']) && is_dir((string) $state['temp_root'])) {
                        $this->deleteDirectoryRecursively((string) $state['temp_root']);
                    }
                    $this->deleteSessionState($token);

                    return $this->formatStepResponse(
                        $state,
                        'finalize',
                        'success',
                        null,
                        "Pembaruan aplikasi v{$resolvedVersion} berhasil diterapkan ({$filesCount} file diperbarui)."
                    );
            }

            if (! in_array($step, $state['completed_steps'], true)) {
                $state['completed_steps'][] = $step;
            }
            $state['step_statuses'][$step] = $stepStatus;

            $this->writeFormattedLogFile($state);
            $this->saveSessionState($token, $state);

            return $this->formatStepResponse($state, $step, $stepStatus, $this->nextStepAfter($step), $message);
        } catch (Throwable $e) {
            if ($maintenanceActivated) {
                try {
                    Artisan::call('up');
                } catch (Throwable) {
                }
            }

            $safeRaw = $this->sanitizeText($e->getMessage());
            $friendlyMsg = $this->sanitizeFriendlyError($e, 'Proses pembaruan terhenti pada tahap ini. Silakan periksa log.');

            $state['status'] = 'failed';
            $state['failed_step'] = $step;
            $state['error_message'] = $safeRaw;
            $state['step_statuses'][$step] = 'failed';
            $state['finished_at_wib'] = now($tz)->format('d/m/Y H:i:s').' '.kdkmp_tz_label();

            $this->appendLog($state, 'ERROR', $step, "Gagal pada tahap {$step}: {$safeRaw}");
            $logFileName = $this->writeFormattedLogFile($state);
            $this->rotateLogFiles();

            $failVersion = (string) ($state['target_version'] ?: $this->inferVersionFromFilename((string) $state['file_name']));
            $failPayload = [
                'version' => $failVersion,
                'file_name' => (string) $state['file_name'],
                'changelog' => ($state['changelog'] ?? '') !== '' ? (string) $state['changelog'] : null,
                'files_updated_count' => (int) ($state['files_updated_count'] ?? 0),
                'status' => 'failed',
                'error_message' => $safeRaw,
                'log_path' => $logFileName,
                'updated_by' => $actor->id,
            ];

            $existingFailId = (int) ($state['failed_update_id'] ?? 0);
            if ($existingFailId > 0 && ($existing = AppUpdate::find($existingFailId))) {
                $existing->update($failPayload);
                $failedRecord = $existing;
            } else {
                $failedRecord = AppUpdate::create($failPayload);
                $state['failed_update_id'] = $failedRecord->id;
            }

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'app_update_failed',
                'target_type' => 'AppUpdate',
                'target_id' => (string) $failedRecord->id,
                'description' => "Manajer {$actor->name} gagal memperbarui aplikasi dari {$state['file_name']} pada tahap {$step}: {$safeRaw}",
                'ip_address' => $state['ip_address'] ?? null,
                'user_agent' => $state['user_agent'] ?? null,
                'created_at' => now(),
            ]);

            $this->saveSessionState($token, $state);

            return [
                'ok' => false,
                'token' => $token,
                'status' => 'failed',
                'step' => $step,
                'step_status' => 'failed',
                'percent' => self::STEP_PERCENTAGES[$step] ?? 0,
                'next_step' => null,
                'can_retry' => $step !== 'extract_validate' || is_file((string) ($state['package_path'] ?? '')),
                'message' => $friendlyMsg,
                'from_version' => (string) ($state['from_version'] ?? ''),
                'target_version' => (string) ($state['target_version'] ?? ''),
                'files_updated_count' => (int) ($state['files_updated_count'] ?? 0),
                'logs' => $state['logs'] ?? [],
                'log_file_name' => $logFileName,
                'log_download_url' => route('pengaturan.update-app.log.download', ['filename' => $logFileName]),
            ];
        }
    }

    /**
     * Resolusi aman lokasi file log .txt di storage/app/update_logs/.
     */
    public function resolveLogFilePath(string $filename): ?string
    {
        $base = basename(trim($filename));
        if ($base === '' || $base !== trim($filename)) {
            return null;
        }

        if (! preg_match('/^update-log-[A-Za-z0-9._-]+\.txt$/', $base)) {
            return null;
        }

        $dir = $this->updateLogsDir(false);
        $realDir = realpath($dir);
        if (! $realDir) {
            return null;
        }

        $candidate = $realDir.DIRECTORY_SEPARATOR.$base;
        $realCandidate = realpath($candidate);
        if (! $realCandidate || ! is_file($realCandidate)) {
            return null;
        }

        if (! str_starts_with($realCandidate, $realDir.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $realCandidate;
    }

    /**
     * Sanitasi teks agar bebas token Telegram, API key Gemini, password DB, SQL mentah, dan path absolut server.
     */
    public function sanitizeText(?string $text): string
    {
        $secrets = $this->runtimeSecretValues();

        return SecuritySanitizer::maskSensitive($text, $secrets);
    }

    private function sanitizeFriendlyError(Throwable $e, string $fallback): string
    {
        return SecuritySanitizer::friendlyError($e, $fallback, $this->runtimeSecretValues());
    }

    /**
     * @return array<int, string>
     */
    private function runtimeSecretValues(): array
    {
        $values = [];
        try {
            $tg = (string) $this->configService->get('telegram_bot_token', '');
            if (strlen($tg) >= 4) {
                $values[] = $tg;
            }
            $gm = (string) $this->configService->get('gemini_api_key', '');
            if (strlen($gm) >= 4) {
                $values[] = $gm;
            }
            $ts = (string) $this->configService->get('turnstile_secret_key', '');
            if (strlen($ts) >= 4) {
                $values[] = $ts;
            }
        } catch (Throwable) {
        }

        return $values;
    }

    private function nextStepAfter(string $step): ?string
    {
        $idx = array_search($step, self::STEP_ORDER, true);
        if ($idx === false) {
            return self::STEP_ORDER[0];
        }

        return self::STEP_ORDER[$idx + 1] ?? null;
    }

    private function updateLogsDir(bool $create = true): string
    {
        $dir = storage_path(self::UPDATE_LOGS_SUBDIR);
        if ($create && ! is_dir($dir)) {
            @mkdir($dir, 0775, true);
            @chmod($dir, 0775);
        }

        return $dir;
    }

    private function sessionsDir(bool $create = true): string
    {
        $dir = storage_path('app/temp_update/sessions');
        if ($create && ! is_dir($dir)) {
            @mkdir($dir, 0775, true);
            @chmod($dir, 0775);
        }

        return $dir;
    }

    private function createSessionTempDir(string $token): string
    {
        $dir = storage_path('app/temp_update/'.$token);
        @mkdir($dir, 0775, true);
        @chmod($dir, 0775);

        if (! is_dir($dir) || ! is_writable($dir)) {
            $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'kdkmp_update_'.$token;
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    private function saveSessionState(string $token, array $state): void
    {
        $dir = $this->sessionsDir(true);
        $path = $dir.DIRECTORY_SEPARATOR.$token.'.json';
        @file_put_contents($path, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadSessionState(string $token): array
    {
        if (! preg_match('/^[a-f0-9-]{36}$/i', $token)) {
            throw new RuntimeException('Token sesi pembaruan tidak valid.');
        }

        $path = $this->sessionsDir(false).DIRECTORY_SEPARATOR.$token.'.json';
        if (! is_file($path)) {
            throw new RuntimeException('Sesi pembaruan tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang paket ZIP.');
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Data sesi pembaruan rusak. Silakan unggah ulang paket ZIP.');
        }

        return $decoded;
    }

    private function deleteSessionState(string $token): void
    {
        if (! preg_match('/^[a-f0-9-]{36}$/i', $token)) {
            return;
        }

        $path = $this->sessionsDir(false).DIRECTORY_SEPARATOR.$token.'.json';
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function buildLogFileName(string $version, string $token, string $tz): string
    {
        $cleanVer = preg_replace('/[^A-Za-z0-9._-]/', '', $this->normalizeVersion($version)) ?: 'unknown';
        $shortToken = substr(preg_replace('/[^A-Za-z0-9]/', '', $token) ?: 'log', 0, 8);
        $stamp = now($tz)->format('Ymd-His');

        return "update-log-v{$cleanVer}-{$stamp}-{$shortToken}.txt";
    }

    private function appendLog(array &$state, string $level, string $step, string $message): void
    {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $state['logs'][] = [
            'time' => now($tz)->format('d/m/Y H:i:s').' '.kdkmp_tz_label(),
            'level' => strtoupper($level),
            'step' => $step,
            'message' => $this->sanitizeText($message),
        ];
    }

    private function writeFormattedLogFile(array $state): string
    {
        $dir = $this->updateLogsDir(true);
        $fileName = (string) ($state['log_file_name'] ?? 'update-log-'.Str::random(8).'.txt');
        $filePath = $dir.DIRECTORY_SEPARATOR.basename($fileName);

        $fromVer = (string) ($state['from_version'] ?? '-');
        $toVer = ($state['target_version'] ?? '') !== '' ? (string) $state['target_version'] : '-';
        $statusLabel = match ((string) ($state['status'] ?? 'running')) {
            'success' => ! empty($state['backup_warning']) ? 'SUKSES (DENGAN PERINGATAN BACKUP)' : 'SUKSES',
            'failed' => 'GAGAL',
            default => 'BERJALAN',
        };

        $lines = [
            '====================================================================',
            'LOG PEMBARUAN APLIKASI — '.strtoupper((string) ($state['app_name'] ?? 'KDKMP Monitoring')),
            '====================================================================',
            'Status Akhir    : '.$statusLabel,
            'Versi Awal      : v'.$fromVer,
            'Versi Target    : '.($toVer !== '-' ? 'v'.$toVer : '-'),
            'Nama Paket ZIP  : '.$this->sanitizeText((string) ($state['file_name'] ?? '-')),
            'File Diperbarui : '.((int) ($state['files_updated_count'] ?? 0)).' file',
            'Dieksekusi Oleh : '.((string) ($state['user_name'] ?? 'Manajer')),
            'Waktu Mulai     : '.((string) ($state['started_at_wib'] ?? '-')),
            'Waktu Selesai   : '.((string) ($state['finished_at_wib'] ?? '-')),
            'Catatan         : Log ini disanitasi otomatis (tanpa token/API key/password).',
            '--------------------------------------------------------------------',
            'RINCIAN TAHAPAN:',
            '',
        ];

        foreach ($state['logs'] ?? [] as $entry) {
            $t = (string) ($entry['time'] ?? '-');
            $lvl = str_pad((string) ($entry['level'] ?? 'INFO'), 5, ' ', STR_PAD_RIGHT);
            $stp = (string) ($entry['step'] ?? '-');
            $msg = $this->sanitizeText((string) ($entry['message'] ?? ''));
            $lines[] = "[{$t}] [{$lvl}] {$stp} — {$msg}";
        }

        if (! empty($state['error_message'])) {
            $lines[] = '';
            $lines[] = '--------------------------------------------------------------------';
            $lines[] = 'PESAN ERROR (TER-SANITASI):';
            $lines[] = $this->sanitizeText((string) $state['error_message']);
        }

        $lines[] = '';
        $lines[] = '====================================================================';

        @file_put_contents($filePath, implode("\n", $lines)."\n", LOCK_EX);

        return basename($filePath);
    }

    private function rotateLogFiles(): void
    {
        $dir = $this->updateLogsDir(false);
        if (! is_dir($dir)) {
            return;
        }

        $files = glob($dir.DIRECTORY_SEPARATOR.'update-log-*.txt') ?: [];
        if (count($files) <= self::MAX_LOG_FILES) {
            return;
        }

        usort($files, fn (string $a, string $b) => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));
        $toDelete = array_slice($files, self::MAX_LOG_FILES);
        foreach ($toDelete as $old) {
            @unlink($old);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStepResponse(array $state, string $step, string $stepStatus, ?string $nextStep, string $message): array
    {
        $logFileName = (string) ($state['log_file_name'] ?? '');

        return [
            'ok' => true,
            'token' => (string) ($state['token'] ?? ''),
            'status' => (string) ($state['status'] ?? 'running'),
            'step' => $step,
            'step_status' => $stepStatus,
            'percent' => self::STEP_PERCENTAGES[$step] ?? 0,
            'next_step' => $nextStep,
            'message' => $message,
            'from_version' => (string) ($state['from_version'] ?? ''),
            'target_version' => (string) ($state['target_version'] ?? ''),
            'files_updated_count' => (int) ($state['files_updated_count'] ?? 0),
            'has_warning' => ! empty($state['backup_warning']),
            'logs' => $state['logs'] ?? [],
            'log_file_name' => $logFileName,
            'log_download_url' => $logFileName !== ''
                ? route('pengaturan.update-app.log.download', ['filename' => $logFileName])
                : null,
        ];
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

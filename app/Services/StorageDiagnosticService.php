<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\Letter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

class StorageDiagnosticService
{
    public function __construct(
        private DynamicConfigService $configService,
        private AppUpdaterService $updaterService
    ) {}

    public function maskToken(string $token): string
    {
        $clean = trim($token);
        if ($clean === '') {
            return 'Belum diatur';
        }

        if (str_contains($clean, ':')) {
            [$botId, $secret] = explode(':', $clean, 2);
            $maskedId = strlen($botId) > 4 ? substr($botId, 0, 4).'***' : substr($botId, 0, 2).'***';
            $maskedSecret = strlen($secret) > 3 ? substr($secret, 0, 3).'***' : '***';

            return $maskedId.':'.$maskedSecret;
        }

        return substr($clean, 0, 4).'***';
    }

    public function maskChatId(string $chatId): string
    {
        $clean = trim($chatId);
        if ($clean === '') {
            return 'Belum diatur';
        }

        if (strlen($clean) <= 5) {
            return $clean;
        }

        return substr($clean, 0, 4).'***'.substr($clean, -2);
    }

    public function getCredentialSummary(): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        return [
            'configured' => $token !== '' && $chatId !== '',
            'has_token' => $token !== '',
            'has_chat_id' => $chatId !== '',
            'masked_token' => $this->maskToken($token),
            'masked_chat_id' => $this->maskChatId($chatId),
            'raw_chat_id' => $chatId,
        ];
    }

    public function getDirectoryStats(string $absPath): array
    {
        if (! is_dir($absPath)) {
            return ['bytes' => 0, 'files' => 0, 'exists' => false];
        }

        $bytes = 0;
        $files = 0;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($absPath, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                if ($item->isFile()) {
                    $bytes += (int) $item->getSize();
                    $files++;
                }
            }
        } catch (Throwable) {
        }

        return ['bytes' => $bytes, 'files' => $files, 'exists' => true];
    }

    public function getDirectoryBreakdown(): array
    {
        $produk = $this->getDirectoryStats(public_path('uploads/produk'));
        $rak = $this->getDirectoryStats(public_path('uploads/rak'));
        $stb = $this->getDirectoryStats(public_path('uploads/stb'));
        $transfer = $this->getDirectoryStats(public_path('uploads/transfer'));
        $banners = $this->getDirectoryStats(public_path('uploads/banners'));
        $stbTransfer = [
            'bytes' => $stb['bytes'] + $transfer['bytes'],
            'files' => $stb['files'] + $transfer['files'],
            'exists' => $stb['exists'] || $transfer['exists'],
        ];

        $otherUploads = ['bytes' => 0, 'files' => 0, 'exists' => is_dir(public_path('uploads'))];
        if (is_dir(public_path('uploads'))) {
            foreach (scandir(public_path('uploads')) ?: [] as $entry) {
                if (in_array($entry, ['.', '..', 'produk', 'rak', 'stb', 'transfer', 'banners'], true)) {
                    continue;
                }
                $sub = public_path('uploads/'.$entry);
                if (is_dir($sub)) {
                    $stat = $this->getDirectoryStats($sub);
                    $otherUploads['bytes'] += $stat['bytes'];
                    $otherUploads['files'] += $stat['files'];
                } elseif (is_file($sub)) {
                    $otherUploads['bytes'] += (int) @filesize($sub);
                    $otherUploads['files']++;
                }
            }
        }

        $logs = $this->getDirectoryStats(storage_path('logs'));
        $framework = $this->getDirectoryStats(storage_path('framework'));
        $logsFramework = [
            'bytes' => $logs['bytes'] + $framework['bytes'],
            'files' => $logs['files'] + $framework['files'],
            'exists' => $logs['exists'] || $framework['exists'],
        ];

        $tempUpdate = $this->getDirectoryStats(storage_path('app/temp_update'));
        $appCoreCode = $this->computeCodebaseAndVendorSize();

        $mysql = $this->getMysqlDatabaseStats();

        return [
            [
                'key' => 'produk',
                'label' => 'public/uploads/produk/',
                'description' => 'Foto master produk & katalog barang',
                'bytes' => $produk['bytes'],
                'files' => $produk['files'],
                'formatted' => $this->formatBytes($produk['bytes']),
            ],
            [
                'key' => 'rak',
                'label' => 'public/uploads/rak/',
                'description' => 'Foto rak display & stok display',
                'bytes' => $rak['bytes'],
                'files' => $rak['files'],
                'formatted' => $this->formatBytes($rak['bytes']),
            ],
            [
                'key' => 'stb_transfer',
                'label' => 'public/uploads/stb/ & public/uploads/transfer/',
                'description' => 'Foto bukti lokal STB & bukti transfer (jika ada)',
                'bytes' => $stbTransfer['bytes'],
                'files' => $stbTransfer['files'],
                'formatted' => $this->formatBytes($stbTransfer['bytes']),
            ],
            [
                'key' => 'banners',
                'label' => 'public/uploads/banners/',
                'description' => 'Banner slider halaman beranda Portal Publik',
                'bytes' => $banners['bytes'],
                'files' => $banners['files'],
                'formatted' => $this->formatBytes($banners['bytes']),
            ],
            [
                'key' => 'uploads_other',
                'label' => 'public/uploads/* (lainnya)',
                'description' => 'Logo instansi, galeri, pengeluaran, SDM, dll.',
                'bytes' => $otherUploads['bytes'],
                'files' => $otherUploads['files'],
                'formatted' => $this->formatBytes($otherUploads['bytes']),
            ],
            [
                'key' => 'storage_logs_framework',
                'label' => 'storage/logs/ & storage/framework/',
                'description' => 'File log Laravel, cache views, sessions & temp',
                'bytes' => $logsFramework['bytes'],
                'files' => $logsFramework['files'],
                'formatted' => $this->formatBytes($logsFramework['bytes']),
            ],
            [
                'key' => 'temp_update',
                'label' => 'storage/app/temp_update/',
                'description' => 'Sisa folder ekstraksi sementara pembaruan ZIP',
                'bytes' => $tempUpdate['bytes'],
                'files' => $tempUpdate['files'],
                'formatted' => $this->formatBytes($tempUpdate['bytes']),
            ],
            [
                'key' => 'app_core',
                'label' => 'Kode Aplikasi, Public Assets & Vendor',
                'description' => 'app/, config/, resources/, routes/, vendor/, build/',
                'bytes' => $appCoreCode['bytes'],
                'files' => $appCoreCode['files'],
                'formatted' => $this->formatBytes($appCoreCode['bytes']),
            ],
            [
                'key' => 'database',
                'label' => 'Database MySQL ('.$mysql['driver_label'].')',
                'description' => 'Total seluruh tabel & indeks database aktif',
                'bytes' => $mysql['bytes'],
                'files' => $mysql['tables'],
                'files_unit' => 'tabel',
                'formatted' => $this->formatBytes($mysql['bytes']),
            ],
        ];
    }

    private function computeCodebaseAndVendorSize(): array
    {
        $bytes = 0;
        $files = 0;
        $root = base_path();

        foreach (scandir($root) ?: [] as $entry) {
            if (in_array($entry, ['.', '..', '.git', 'node_modules', 'storage'], true)) {
                continue;
            }
            $abs = $root.DIRECTORY_SEPARATOR.$entry;
            if ($entry === 'public') {
                foreach (scandir($abs) ?: [] as $pubEntry) {
                    if (in_array($pubEntry, ['.', '..', 'uploads'], true)) {
                        continue;
                    }
                    $pubSub = $abs.DIRECTORY_SEPARATOR.$pubEntry;
                    if (is_dir($pubSub)) {
                        $s = $this->getDirectoryStats($pubSub);
                        $bytes += $s['bytes'];
                        $files += $s['files'];
                    } elseif (is_file($pubSub)) {
                        $bytes += (int) @filesize($pubSub);
                        $files++;
                    }
                }
                continue;
            }

            if (is_dir($abs)) {
                $s = $this->getDirectoryStats($abs);
                $bytes += $s['bytes'];
                $files += $s['files'];
            } elseif (is_file($abs)) {
                $bytes += (int) @filesize($abs);
                $files++;
            }
        }

        return ['bytes' => $bytes, 'files' => $files];
    }

    public function getMysqlDatabaseStats(): array
    {
        $connection = DB::connection();
        $driver = strtolower((string) $connection->getDriverName());

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            try {
                $row = DB::selectOne(
                    'SELECT COALESCE(SUM(data_length + index_length), 0) AS total_bytes, COUNT(*) AS table_count FROM information_schema.TABLES WHERE table_schema = DATABASE()'
                );

                return [
                    'bytes' => (int) ($row->total_bytes ?? 0),
                    'tables' => (int) ($row->table_count ?? 0),
                    'driver' => $driver,
                    'driver_label' => strtoupper($driver),
                ];
            } catch (Throwable) {
            }
        }

        // SQLite / fallback
        $bytes = 0;
        $tables = 0;
        try {
            $tables = (int) DB::scalar("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            $dbPath = (string) $connection->getDatabaseName();
            if ($dbPath !== ':memory:' && is_file($dbPath)) {
                $bytes = (int) @filesize($dbPath);
            } else {
                $pageSize = (int) (DB::selectOne('PRAGMA page_size')->page_size ?? 4096);
                $pageCount = (int) (DB::selectOne('PRAGMA page_count')->page_count ?? 0);
                $bytes = $pageSize * $pageCount;
            }
        } catch (Throwable) {
        }

        return [
            'bytes' => $bytes,
            'tables' => $tables,
            'driver' => $driver,
            'driver_label' => strtoupper($driver),
        ];
    }

    public function getHostingCapacitySummary(): array
    {
        $breakdown = $this->getDirectoryBreakdown();
        $totalAppFilesBytes = 0;
        $dbBytes = 0;

        foreach ($breakdown as $row) {
            if ($row['key'] === 'database') {
                $dbBytes = (int) $row['bytes'];
            } else {
                $totalAppFilesBytes += (int) $row['bytes'];
            }
        }

        // Tambahkan sisa file lain dalam storage/app agar total disk aplikasi akurat
        $storageApp = $this->getDirectoryStats(storage_path('app'));
        $tempUpdate = $this->getDirectoryStats(storage_path('app/temp_update'));
        $otherStorageBytes = max(0, $storageApp['bytes'] - $tempUpdate['bytes']);

        $totalUsedBytes = $totalAppFilesBytes + $otherStorageBytes + $dbBytes;

        $serverFreeBytes = null;
        $serverTotalBytes = null;
        try {
            if (function_exists('disk_free_space')) {
                $free = @disk_free_space(base_path());
                if ($free !== false && $free >= 0) {
                    $serverFreeBytes = (float) $free;
                }
            }
            if (function_exists('disk_total_space')) {
                $total = @disk_total_space(base_path());
                if ($total !== false && $total > 0) {
                    $serverTotalBytes = (float) $total;
                }
            }
        } catch (Throwable) {
        }

        $manualQuotaMbRaw = trim((string) $this->configService->get('hosting_quota_mb', ''));
        $manualQuotaMb = is_numeric($manualQuotaMbRaw) && (float) $manualQuotaMbRaw > 0
            ? (float) $manualQuotaMbRaw
            : null;

        if ($manualQuotaMb !== null) {
            $quotaBytes = $manualQuotaMb * 1024 * 1024;
            $quotaSource = 'manual';
        } elseif ($serverTotalBytes !== null && $serverTotalBytes > 0) {
            $quotaBytes = $serverTotalBytes;
            $quotaSource = 'server';
        } else {
            $quotaBytes = null;
            $quotaSource = 'unknown';
        }

        $percent = $quotaBytes && $quotaBytes > 0
            ? round(($totalUsedBytes / $quotaBytes) * 100, 2)
            : 0.0;
        $barPercent = min(100, max(0, $percent));

        if ($percent > 85) {
            $statusColor = 'red';
            $barClass = 'bg-rose-600';
            $badgeClass = 'bg-rose-100 text-rose-700 border-rose-200';
            $statusLabel = 'Kritis (> 85%)';
        } elseif ($percent >= 70) {
            $statusColor = 'yellow';
            $barClass = 'bg-amber-500';
            $badgeClass = 'bg-amber-100 text-amber-800 border-amber-200';
            $statusLabel = 'Waspada (70–85%)';
        } else {
            $statusColor = 'green';
            $barClass = 'bg-[#16A34A]';
            $badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-200';
            $statusLabel = 'Sehat (< 70%)';
        }

        return [
            'breakdown' => $breakdown,
            'total_app_files_bytes' => $totalAppFilesBytes + $otherStorageBytes,
            'total_db_bytes' => $dbBytes,
            'total_used_bytes' => $totalUsedBytes,
            'total_used_formatted' => $this->formatBytes($totalUsedBytes),
            'manual_quota_mb' => $manualQuotaMb,
            'quota_bytes' => $quotaBytes,
            'quota_formatted' => $quotaBytes !== null ? $this->formatBytes($quotaBytes) : 'Tidak terdeteksi',
            'quota_source' => $quotaSource,
            'percent' => $percent,
            'bar_percent' => $barPercent,
            'status_color' => $statusColor,
            'bar_class' => $barClass,
            'badge_class' => $badgeClass,
            'status_label' => $statusLabel,
            'server_free_formatted' => $serverFreeBytes !== null ? $this->formatBytes($serverFreeBytes) : 'Dinonaktifkan Hosting',
            'server_total_formatted' => $serverTotalBytes !== null ? $this->formatBytes($serverTotalBytes) : 'Dinonaktifkan Hosting',
        ];
    }

    public function clearSystemCache(): string
    {
        Artisan::call('optimize:clear');

        return 'Cache route, config, compiled views, dan cache aplikasi berhasil dibersihkan.';
    }

    public function cleanOldLogsAndTempUpdates(int $days = 7): array
    {
        $deletedTempItems = 0;
        $deletedLogFiles = 0;
        $freedBytes = 0;

        $tempRoot = storage_path('app/temp_update');
        if (is_dir($tempRoot)) {
            foreach (scandir($tempRoot) ?: [] as $entry) {
                if (in_array($entry, ['.', '..'], true)) {
                    continue;
                }
                $target = $tempRoot.DIRECTORY_SEPARATOR.$entry;
                if (is_dir($target)) {
                    $stat = $this->getDirectoryStats($target);
                    $freedBytes += $stat['bytes'];
                    $this->updaterService->deleteDirectoryRecursively($target);
                    $deletedTempItems++;
                } elseif (is_file($target)) {
                    $freedBytes += (int) @filesize($target);
                    @unlink($target);
                    $deletedTempItems++;
                }
            }
        }

        $logsDir = storage_path('logs');
        $cutoff = now()->subDays($days)->getTimestamp();
        if (is_dir($logsDir)) {
            foreach (scandir($logsDir) ?: [] as $entry) {
                if (in_array($entry, ['.', '..', '.gitignore'], true)) {
                    continue;
                }
                $logFile = $logsDir.DIRECTORY_SEPARATOR.$entry;
                if (is_file($logFile) && str_ends_with(strtolower($entry), '.log')) {
                    $mtime = (int) @filemtime($logFile);
                    if ($mtime > 0 && $mtime < $cutoff) {
                        $freedBytes += (int) @filesize($logFile);
                        if (@unlink($logFile)) {
                            $deletedLogFiles++;
                        }
                    }
                }
            }
        }

        return [
            'deleted_temp_items' => $deletedTempItems,
            'deleted_log_files' => $deletedLogFiles,
            'freed_bytes' => $freedBytes,
            'freed_formatted' => $this->formatBytes($freedBytes),
        ];
    }

    public function inspectTelegramHealth(): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        $result = [
            'configured' => $token !== '' && $chatId !== '',
            'bot_ok' => false,
            'bot_name' => null,
            'bot_username' => null,
            'bot_error' => null,
            'chat_ok' => false,
            'chat_title' => null,
            'chat_type' => null,
            'chat_error' => null,
            'latency_ms' => null,
        ];

        if ($token === '') {
            $result['bot_error'] = 'Bot Token belum dikonfigurasi.';
            $result['chat_error'] = 'Chat ID tidak dapat dicek tanpa Bot Token.';

            return $result;
        }

        $latencies = [];

        try {
            $t0 = microtime(true);
            $botResp = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getMe");
            $latencies[] = (int) round((microtime(true) - $t0) * 1000);

            if ($botResp->successful() && ($botResp->json('ok') === true)) {
                $bot = $botResp->json('result') ?? [];
                $result['bot_ok'] = true;
                $result['bot_name'] = $bot['first_name'] ?? 'Bot Telegram';
                $result['bot_username'] = ! empty($bot['username']) ? '@'.$bot['username'] : null;
            } else {
                $result['bot_error'] = $botResp->json('description') ?: ('HTTP '.$botResp->status());
            }
        } catch (Throwable $e) {
            $result['bot_error'] = $e->getMessage();
        }

        if ($chatId === '') {
            $result['chat_error'] = 'Chat ID tujuan belum dikonfigurasi.';
        } else {
            try {
                $t1 = microtime(true);
                $chatResp = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getChat", [
                    'chat_id' => $chatId,
                ]);
                $latencies[] = (int) round((microtime(true) - $t1) * 1000);

                if ($chatResp->successful() && ($chatResp->json('ok') === true)) {
                    $chat = $chatResp->json('result') ?? [];
                    $result['chat_ok'] = true;
                    $title = trim((string) ($chat['title'] ?? ''));
                    if ($title === '') {
                        $title = trim(((string) ($chat['first_name'] ?? '')).' '.((string) ($chat['last_name'] ?? '')));
                    }
                    if ($title === '' && ! empty($chat['username'])) {
                        $title = '@'.$chat['username'];
                    }
                    $result['chat_title'] = $title !== '' ? $title : 'Chat ID '.$chatId;
                    $result['chat_type'] = $chat['type'] ?? '-';
                } else {
                    $result['chat_error'] = $chatResp->json('description') ?: ('HTTP '.$chatResp->status());
                }
            } catch (Throwable $e) {
                $result['chat_error'] = $e->getMessage();
            }
        }

        if (! empty($latencies)) {
            $result['latency_ms'] = (int) round(array_sum($latencies) / count($latencies));
        }

        return $result;
    }

    public function sendTestMessage(): array
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $this->configService->get('telegram_chat_id', ''));

        if ($token === '' || $chatId === '') {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'message' => 'Bot Token atau Chat ID Telegram belum diisi pada Master Pengaturan.',
            ];
        }

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $timestampWib = now($tz)->format('d/m/Y H:i:s').' WIB';
        $text = "✅ Tes Koneksi KDKMP Monitoring Desa Lawatan Berhasil — {$timestampWib}";

        try {
            $t0 = microtime(true);
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $text,
            ]);
            $latency = (int) round((microtime(true) - $t0) * 1000);

            if ($response->successful() && ($response->json('ok') === true)) {
                return [
                    'ok' => true,
                    'latency_ms' => $latency,
                    'message' => "Pesan tes berhasil dikirim ke Telegram ({$latency} ms).",
                ];
            }

            return [
                'ok' => false,
                'latency_ms' => $latency,
                'message' => 'Gagal mengirim pesan tes: '.($response->json('description') ?: 'HTTP '.$response->status()),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'message' => 'Error koneksi Telegram: '.$e->getMessage(),
            ];
        }
    }

    public function getTelegramArchiveStats(): array
    {
        $lettersCount = 0;
        $lettersBytes = 0;

        if (Schema::hasTable('letters')) {
            Letter::query()->select(['id', 'attachments'])->chunkById(200, function ($rows) use (&$lettersCount, &$lettersBytes) {
                foreach ($rows as $row) {
                    $atts = $row->attachments;
                    if (is_string($atts)) {
                        $atts = json_decode($atts, true);
                    }
                    foreach ((array) ($atts ?? []) as $att) {
                        if (is_array($att) && ! empty($att['telegram_file_id'])) {
                            $lettersCount++;
                            $lettersBytes += (int) ($att['file_size'] ?? ($att['size'] ?? 0));
                        }
                    }
                }
            });
        }

        $operationalCount = 0;
        $operationalBytes = 0;

        $accumulateMediaItem = function ($item) use (&$operationalCount, &$operationalBytes) {
            if (is_string($item)) {
                $decoded = json_decode($item, true);
                if (is_array($decoded)) {
                    $item = $decoded;
                }
            }
            $tgFileId = is_array($item) ? ($item['telegram_file_id'] ?? ($item['file_id'] ?? null)) : null;
            if (is_array($item) && ! empty($tgFileId)) {
                $operationalCount++;
                $size = (int) ($item['file_size'] ?? ($item['size'] ?? 0));
                if ($size <= 0 && ! empty($item['local_path']) && is_string($item['local_path'])) {
                    $abs = public_path(ltrim($item['local_path'], '/'));
                    if (is_file($abs)) {
                        $size = (int) (@filesize($abs) ?: 0);
                    }
                }
                $operationalBytes += $size;
            }
        };

        $mediaSources = [
            'stbs' => ['model' => \App\Models\Stb::class, 'list' => ['photos'], 'single' => []],
            'agrinas_transfers' => ['model' => \App\Models\AgrinasTransfer::class, 'list' => ['photos', 'extra_attachments'], 'single' => ['struk_close_shift_doc', 'bukti_transfer_doc']],
            'operational_expenses' => ['model' => \App\Models\OperationalExpense::class, 'list' => ['photos', 'reimburse_photos'], 'single' => []],
            'attendances' => ['model' => \App\Models\Attendance::class, 'list' => [], 'single' => ['foto_selfie']],
            'products' => ['model' => \App\Models\Product::class, 'list' => ['photos'], 'single' => []],
            'returns' => ['model' => \App\Models\ReturnItem::class, 'list' => ['photos'], 'single' => []],
            'coop_documents' => ['model' => \App\Models\CoopDocument::class, 'list' => ['photos'], 'single' => ['pdf_file']],
            'employees' => ['model' => \App\Models\Employee::class, 'list' => [], 'single' => ['foto_ktp', 'pas_foto']],
            'customers' => ['model' => \App\Models\Customer::class, 'list' => ['dokumen_petani'], 'single' => []],
            'gallery_photos' => ['model' => \App\Models\GalleryPhoto::class, 'list' => [], 'single' => ['photo']],
            'guest_books' => ['model' => \App\Models\GuestBook::class, 'list' => ['photos'], 'single' => []],
            'sales' => ['model' => \App\Models\Sale::class, 'list' => ['proof_files', 'foto_penyerahan_pupuk'], 'single' => []],
            'umkms' => ['model' => \App\Models\Umkm::class, 'list' => ['photos'], 'single' => []],
            'sarpras_assets' => ['model' => \App\Models\SarprasAsset::class, 'list' => ['photos'], 'single' => []],
            'sarpras_incidents' => ['model' => \App\Models\SarprasIncident::class, 'list' => ['photos_before', 'photos_after'], 'single' => []],
            'sarpras_handovers' => ['model' => \App\Models\SarprasHandover::class, 'list' => ['photos'], 'single' => []],
            'utility_logs' => ['model' => \App\Models\UtilityLog::class, 'list' => ['photo_struk'], 'single' => []],
            'sarpras_fuel_logs' => ['model' => \App\Models\SarprasFuelLog::class, 'list' => ['photo_struk'], 'single' => []],
            'notes_accounts' => ['model' => \App\Models\NoteAccount::class, 'list' => ['attachments'], 'single' => []],
        ];

        foreach ($mediaSources as $table => $cfg) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $listCols = array_values(array_filter($cfg['list'], fn (string $c) => Schema::hasColumn($table, $c)));
            $singleCols = array_values(array_filter($cfg['single'], fn (string $c) => Schema::hasColumn($table, $c)));
            $selectCols = array_merge(['id'], $listCols, $singleCols);
            if (count($selectCols) <= 1) {
                continue;
            }

            $cfg['model']::query()->select($selectCols)->chunkById(200, function ($rows) use ($listCols, $singleCols, $accumulateMediaItem) {
                foreach ($rows as $row) {
                    foreach ($listCols as $col) {
                        foreach ((array) ($row->{$col} ?? []) as $item) {
                            $accumulateMediaItem($item);
                        }
                    }
                    foreach ($singleCols as $col) {
                        $accumulateMediaItem($row->{$col});
                    }
                }
            });
        }

        $sqlBackupsCount = 0;
        $sqlBackupsBytes = 0;
        $lastSqlBackupAt = null;
        if (Schema::hasTable('database_backups')) {
            $sqlBackupsCount = (int) DatabaseBackup::count();
            $sqlBackupsBytes = (int) DatabaseBackup::sum('file_size');
            $lastSqlBackupAt = DatabaseBackup::latest('created_at')->latest('id')->first()?->created_at;
        }

        // Integrasi media Portal Publik di Telegram Cloud (Artikel, Infografis, Unduhan, Testimoni, Struktur)
        if (Schema::hasTable('portal_articles')) {
            \App\Models\PortalArticle::query()
                ->select(['id', 'thumbnail_file_id', 'thumbnail_size', 'attachments'])
                ->chunkById(200, function ($rows) use (&$operationalCount, &$operationalBytes, $accumulateMediaItem) {
                    foreach ($rows as $row) {
                        if (! empty($row->thumbnail_file_id)) {
                            $operationalCount++;
                            $operationalBytes += (int) ($row->thumbnail_size ?? 0);
                        }
                        foreach ((array) ($row->attachments ?? []) as $att) {
                            $accumulateMediaItem($att);
                        }
                    }
                });
        }
        if (Schema::hasTable('portal_infographics')) {
            \App\Models\PortalInfographic::query()
                ->whereNotNull('file_id')
                ->select(['id', 'file_id', 'file_size'])
                ->chunkById(200, function ($rows) use (&$operationalCount, &$operationalBytes) {
                    foreach ($rows as $row) {
                        if (! empty($row->file_id)) {
                            $operationalCount++;
                            $operationalBytes += (int) ($row->file_size ?? 0);
                        }
                    }
                });
        }
        if (Schema::hasTable('portal_downloads')) {
            \App\Models\PortalDownload::query()
                ->where('source_type', 'telegram')
                ->whereNotNull('file_id')
                ->select(['id', 'file_id', 'file_size'])
                ->chunkById(200, function ($rows) use (&$operationalCount, &$operationalBytes) {
                    foreach ($rows as $row) {
                        if (! empty($row->file_id)) {
                            $operationalCount++;
                            $operationalBytes += (int) ($row->file_size ?? 0);
                        }
                    }
                });
        }
        if (Schema::hasTable('portal_testimonials')) {
            \App\Models\PortalTestimonial::query()
                ->whereNotNull('photo_file_id')
                ->select(['id', 'photo_file_id', 'photo_size'])
                ->chunkById(200, function ($rows) use (&$operationalCount, &$operationalBytes) {
                    foreach ($rows as $row) {
                        if (! empty($row->photo_file_id)) {
                            $operationalCount++;
                            $operationalBytes += (int) ($row->photo_size ?? 0);
                        }
                    }
                });
        }
        if (Schema::hasTable('portal_structures')) {
            \App\Models\PortalStructure::query()
                ->whereNotNull('photo_file_id')
                ->select(['id', 'photo_file_id', 'photo_size'])
                ->chunkById(200, function ($rows) use (&$operationalCount, &$operationalBytes) {
                    foreach ($rows as $row) {
                        if (! empty($row->photo_file_id)) {
                            $operationalCount++;
                            $operationalBytes += (int) ($row->photo_size ?? 0);
                        }
                    }
                });
        }

        $totalFiles = $lettersCount + $operationalCount + $sqlBackupsCount;
        $totalBytes = $lettersBytes + $operationalBytes + $sqlBackupsBytes;

        return [
            'letters_count' => $lettersCount,
            'letters_bytes' => $lettersBytes,
            'letters_formatted' => $this->formatBytes($lettersBytes),
            'operational_count' => $operationalCount,
            'operational_bytes' => $operationalBytes,
            'operational_formatted' => $this->formatBytes($operationalBytes),
            'sql_backups_count' => $sqlBackupsCount,
            'sql_backups_bytes' => $sqlBackupsBytes,
            'sql_backups_formatted' => $this->formatBytes($sqlBackupsBytes),
            'last_sql_backup_at' => $lastSqlBackupAt,
            'total_files' => $totalFiles,
            'total_bytes' => $totalBytes,
            'total_formatted' => $this->formatBytes($totalBytes),
        ];
    }

    public function formatBytes(int|float $bytes): string
    {
        $val = max(0, (float) $bytes);
        if ($val >= 1024 * 1024 * 1024) {
            return number_format($val / (1024 * 1024 * 1024), 2, ',', '.').' GB';
        }
        if ($val >= 1024 * 1024) {
            return number_format($val / (1024 * 1024), 2, ',', '.').' MB';
        }
        if ($val >= 1024) {
            return number_format($val / 1024, 1, ',', '.').' KB';
        }

        return number_format($val, 0, ',', '.').' B';
    }
}

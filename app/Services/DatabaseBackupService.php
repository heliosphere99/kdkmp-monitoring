<?php

namespace App\Services;

use App\Models\DatabaseBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseBackupService
{
    public const MAX_BACKUPS = 10;

    public function __construct(
        private DynamicConfigService $configService,
        private HybridMediaService $mediaService
    ) {}

    /**
     * Buat dump database (.sql) murni PHP PDO, kirim ke Telegram (sendDocument),
     * simpan metadata ke database_backups, dan lakukan rotasi otomatis > 10 file.
     *
     * @return array{
     *     sent: bool,
     *     backup: ?DatabaseBackup,
     *     telegram_file_id: ?string,
     *     telegram_message_id: ?int,
     *     file_size: int,
     *     file_name: string,
     *     pruned_count: int,
     *     error: ?string
     * }
     */
    public function createAndSendBackup(
        string $triggerType = 'manual',
        ?int $userId = null,
        ?string $tempDir = null,
        ?string $noteLabel = null
    ): array {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $workDir = $tempDir ?: storage_path('app/temp_update/db_backup_'.now()->format('Ymd_His').'_'.Str::random(5));
        $createdTempWorkDir = false;

        if (! is_dir($workDir)) {
            @mkdir($workDir, 0777, true);
            @chmod($workDir, 0777);
            $createdTempWorkDir = is_dir($workDir);
        }

        // Fallback ke sys_get_temp_dir() apabila direktori storage/app tidak dapat dibuat/ditulis (mis. perbedaan user Apache XAMPP)
        if (! is_dir($workDir) || ! is_writable($workDir)) {
            $workDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'kdkmp_db_backup_'.now()->format('Ymd_His').'_'.Str::random(5);
            if (! is_dir($workDir)) {
                @mkdir($workDir, 0777, true);
                $createdTempWorkDir = is_dir($workDir);
            }
        }

        $fileName = 'backup_kdkmp_'.now($tz)->format('Ymd_His').'.sql';
        $sqlPath = rtrim($workDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$fileName;

        $this->dumpDatabasePurePdo($sqlPath);
        clearstatcache(true, $sqlPath);
        $localSize = (int) (@filesize($sqlPath) ?: 0);

        $triggerHeader = match ($triggerType) {
            'pre_update' => '🔒 PRE-UPDATE DB BACKUP KDKMP',
            'scheduled' => '⏰ SCHEDULED DB BACKUP KDKMP',
            default => '🛡️ MANUAL DB BACKUP KDKMP',
        };

        $captionLines = [
            $triggerHeader,
            'File: '.$fileName,
            $noteLabel ? 'Keterangan: '.$noteLabel : null,
            'Waktu: '.now($tz)->format('d/m/Y H:i:s').' WIB',
        ];
        $caption = implode("\n", array_filter($captionLines));

        $tgResult = [
            'ok' => false,
            'file_id' => null,
            'file_size' => 0,
            'message_id' => null,
            'chat_id' => '',
            'error' => null,
        ];

        try {
            $tgResult = $this->mediaService->backupToTelegramDetailed($sqlPath, $caption, true);
        } finally {
            @unlink($sqlPath);
            if ($tempDir === null || $createdTempWorkDir) {
                @rmdir($workDir);
            }
        }

        if (! ($tgResult['ok'] ?? false) || empty($tgResult['file_id'])) {
            return [
                'sent' => false,
                'backup' => null,
                'telegram_file_id' => null,
                'telegram_message_id' => null,
                'file_size' => $localSize,
                'file_name' => $fileName,
                'pruned_count' => 0,
                'error' => $tgResult['error'] ?? 'Gagal mengirim file backup SQL ke Telegram.',
            ];
        }

        $finalSize = (int) (($tgResult['file_size'] ?? 0) ?: $localSize);

        $backup = DatabaseBackup::create([
            'file_name' => $fileName,
            'file_size' => $finalSize,
            'telegram_chat_id' => (string) ($tgResult['chat_id'] ?? $this->configService->get('telegram_chat_id', '')),
            'telegram_message_id' => $tgResult['message_id'] ?? null,
            'telegram_file_id' => (string) $tgResult['file_id'],
            'trigger_type' => $triggerType,
            'created_by' => $userId,
        ]);

        $prunedCount = $this->pruneOldBackups(self::MAX_BACKUPS);

        return [
            'sent' => true,
            'backup' => $backup,
            'telegram_file_id' => $backup->telegram_file_id,
            'telegram_message_id' => $backup->telegram_message_id,
            'file_size' => $finalSize,
            'file_name' => $fileName,
            'pruned_count' => $prunedCount,
            'error' => null,
        ];
    }

    public function pruneOldBackups(int $keepLimit = self::MAX_BACKUPS): int
    {
        $total = DatabaseBackup::count();
        if ($total <= $keepLimit) {
            return 0;
        }

        $oldBackups = DatabaseBackup::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip($keepLimit)
            ->take(max(50, $total - $keepLimit))
            ->get();

        $pruned = 0;
        foreach ($oldBackups as $old) {
            $this->deleteBackup($old);
            $pruned++;
        }

        return $pruned;
    }

    public function deleteBackup(DatabaseBackup $backup): void
    {
        $token = trim((string) $this->configService->get('telegram_bot_token', ''));

        if ($token !== '' && ! empty($backup->telegram_chat_id) && ! empty($backup->telegram_message_id)) {
            try {
                Http::timeout(8)->post("https://api.telegram.org/bot{$token}/deleteMessage", [
                    'chat_id' => $backup->telegram_chat_id,
                    'message_id' => $backup->telegram_message_id,
                ]);
            } catch (Throwable) {
                // Tetap lanjut hapus metadata lokal apabila pesan sudah dihapus manual di Telegram
            }
        }

        $backup->delete();
    }

    /**
     * Unduh langsung konten file .sql dari Telegram Cloud berdasarkan telegram_file_id.
     *
     * @return array{body: string, file_path: string, size: int}
     */
    public function downloadBackupContent(DatabaseBackup $backup): array
    {
        if (empty($backup->telegram_file_id)) {
            throw new RuntimeException('Backup ini tidak memiliki telegram_file_id yang valid.');
        }

        return $this->mediaService->streamFileFromTelegram((string) $backup->telegram_file_id);
    }

    public function dumpDatabasePurePdo(string $outputSqlPath): void
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $driver = strtolower((string) $connection->getDriverName());

        $fh = fopen($outputSqlPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException('Gagal membuat file backup SQL sementara: '.$outputSqlPath);
        }

        try {
            fwrite($fh, "-- KDKMP Monitoring Pure PHP PDO SQL Backup\n");
            fwrite($fh, '-- Generated at: '.now()->toDateTimeString()."\n");
            fwrite($fh, "-- Driver: {$driver}\n\n");

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");
                $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

                foreach ($tables as $table) {
                    $quotedTable = '`'.str_replace('`', '``', (string) $table).'`';
                    $createRow = $pdo->query("SHOW CREATE TABLE {$quotedTable}")->fetch(PDO::FETCH_NUM);
                    if ($createRow && ! empty($createRow[1])) {
                        fwrite($fh, "DROP TABLE IF EXISTS {$quotedTable};\n");
                        fwrite($fh, $createRow[1].";\n\n");
                    }

                    $this->writeTableInserts($fh, $pdo, (string) $table, $quotedTable);
                }

                fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
            } else {
                // SQLite fallback untuk pengujian / instalasi ringan
                $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
                    ->fetchAll(PDO::FETCH_ASSOC);

                foreach ($tables as $tableInfo) {
                    $table = (string) ($tableInfo['name'] ?? '');
                    if ($table === '') {
                        continue;
                    }
                    $quotedTable = '"'.str_replace('"', '""', $table).'"';
                    fwrite($fh, "DROP TABLE IF EXISTS {$quotedTable};\n");
                    if (! empty($tableInfo['sql'])) {
                        fwrite($fh, $tableInfo['sql'].";\n\n");
                    }
                    $this->writeTableInserts($fh, $pdo, $table, $quotedTable);
                }
            }
        } finally {
            fclose($fh);
        }
    }

    private function writeTableInserts($fh, PDO $pdo, string $rawTable, string $quotedTable): void
    {
        $stmt = $pdo->query("SELECT * FROM {$quotedTable}");
        if (! $stmt) {
            return;
        }

        $batch = [];
        $columnsSql = null;

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($columnsSql === null) {
                $cols = array_map(fn ($col) => '`'.str_replace('`', '``', (string) $col).'`', array_keys($row));
                $columnsSql = '('.implode(', ', $cols).')';
            }

            $values = [];
            foreach ($row as $val) {
                if ($val === null) {
                    $values[] = 'NULL';
                } elseif (is_int($val) || is_float($val)) {
                    $values[] = (string) $val;
                } else {
                    $values[] = $pdo->quote((string) $val);
                }
            }
            $batch[] = '('.implode(', ', $values).')';

            if (count($batch) >= 100) {
                fwrite($fh, "INSERT INTO {$quotedTable} {$columnsSql} VALUES\n".implode(",\n", $batch).";\n");
                $batch = [];
            }
        }

        if (! empty($batch) && $columnsSql !== null) {
            fwrite($fh, "INSERT INTO {$quotedTable} {$columnsSql} VALUES\n".implode(",\n", $batch).";\n\n");
        }
    }
}

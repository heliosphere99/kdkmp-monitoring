<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Services\DatabaseBackupService;
use App\Services\DynamicConfigService;
use App\Services\StorageDiagnosticService;
use Illuminate\Http\Request;
use Throwable;

class StorageTelegramController extends Controller
{
    public function index(StorageDiagnosticService $diagnostic)
    {
        $credentials = $diagnostic->getCredentialSummary();
        $capacity = $diagnostic->getHostingCapacitySummary();
        $telegramHealth = $diagnostic->inspectTelegramHealth();
        $telegramArchive = $diagnostic->getTelegramArchiveStats();
        $databaseBackups = DatabaseBackup::with('creator')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(DatabaseBackupService::MAX_BACKUPS)
            ->get();

        return view('pengaturan.storage-telegram', compact(
            'credentials',
            'capacity',
            'telegramHealth',
            'telegramArchive',
            'databaseBackups'
        ));
    }

    public function saveQuota(Request $request, DynamicConfigService $configService)
    {
        $validated = $request->validate([
            'hosting_quota_mb' => ['nullable', 'numeric', 'min:100', 'max:10485760'],
        ], [
            'hosting_quota_mb.numeric' => 'Kuota hosting harus berupa angka (MB).',
            'hosting_quota_mb.min' => 'Kuota hosting minimal 100 MB jika diisi.',
        ]);

        $quotaValue = isset($validated['hosting_quota_mb']) && $validated['hosting_quota_mb'] !== ''
            ? (string) ((int) round((float) $validated['hosting_quota_mb']))
            : '';

        $configService->set('hosting_quota_mb', $quotaValue, 'text', 'sistem');

        return redirect()
            ->route('pengaturan.storage-telegram.index')
            ->with('success', $quotaValue !== ''
                ? "Batas kuota hosting disetel ke {$quotaValue} MB."
                : 'Batas kuota manual dikosongkan (menggunakan deteksi otomatis disk server bila tersedia).');
    }

    public function clearCache(StorageDiagnosticService $diagnostic)
    {
        $msg = $diagnostic->clearSystemCache();

        return redirect()
            ->route('pengaturan.storage-telegram.index')
            ->with('success', $msg);
    }

    public function cleanLogsAndTemp(StorageDiagnosticService $diagnostic)
    {
        $res = $diagnostic->cleanOldLogsAndTempUpdates(7);

        return redirect()
            ->route('pengaturan.storage-telegram.index')
            ->with('success', "Pembersihan selesai: {$res['deleted_temp_items']} item temp_update & {$res['deleted_log_files']} file log lama (> 7 hari) dihapus (ruang lega {$res['freed_formatted']}).");
    }

    public function testTelegramMessage(Request $request, StorageDiagnosticService $diagnostic)
    {
        $res = $diagnostic->sendTestMessage();

        if ($request->expectsJson()) {
            return response()->json($res, $res['ok'] ? 200 : 502);
        }

        return redirect()
            ->route('pengaturan.storage-telegram.index')
            ->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function testSqlBackup(Request $request, DatabaseBackupService $backupService, StorageDiagnosticService $diagnostic)
    {
        $user = $request->user();

        try {
            $t0 = microtime(true);
            $backup = $backupService->createAndSendBackup(
                triggerType: 'manual',
                userId: $user?->id,
                noteLabel: 'Tes & Backup Manual Manajer'
            );
            $latency = (int) round((microtime(true) - $t0) * 1000);

            if (! ($backup['sent'] ?? false)) {
                $detailError = $backup['error'] ?? 'pastikan Bot Token & Chat ID valid.';
                $msg = 'Dump SQL berhasil dibuat, tetapi pengiriman ke Telegram gagal ('.$detailError.').';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'latency_ms' => $latency, 'message' => $msg], 502);
                }

                return redirect()->route('pengaturan.storage-telegram.index')->with('error', $msg);
            }

            AuditLog::create([
                'user_id' => $user?->id,
                'action' => 'telegram_sql_backup_test',
                'target_type' => 'DatabaseBackup',
                'target_id' => (string) ($backup['backup']?->id ?? ''),
                'description' => "Manajer {$user?->name} mengirim backup database SQL ({$backup['file_name']}) ke Telegram Cloud ({$backup['pruned_count']} backup lama dirotasi).",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);

            $archiveStats = $diagnostic->getTelegramArchiveStats();
            $msg = "Backup SQL ({$backup['file_name']}, ".$diagnostic->formatBytes($backup['file_size']).") berhasil dikirim ke Telegram ({$latency} ms)."
                .($backup['pruned_count'] > 0 ? " {$backup['pruned_count']} backup lama otomatis dihapus." : '');

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'latency_ms' => $latency,
                    'telegram_file_id' => $backup['telegram_file_id'],
                    'file_name' => $backup['file_name'],
                    'file_size' => $backup['file_size'],
                    'sql_backups_count' => $archiveStats['sql_backups_count'],
                    'sql_backups_formatted' => $archiveStats['sql_backups_formatted'],
                    'pruned_count' => $backup['pruned_count'],
                    'message' => $msg,
                ]);
            }

            return redirect()->route('pengaturan.storage-telegram.index')->with('success', $msg);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'latency_ms' => 0, 'message' => 'Gagal backup SQL: '.$e->getMessage()], 502);
            }

            return redirect()->route('pengaturan.storage-telegram.index')->with('error', 'Gagal backup SQL: '.$e->getMessage());
        }
    }

    public function downloadBackup(DatabaseBackup $databaseBackup, DatabaseBackupService $backupService)
    {
        try {
            $stream = $backupService->downloadBackupContent($databaseBackup);
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $databaseBackup->file_name) ?: 'backup.sql';

            return response($stream['body'], 200, [
                'Content-Type' => 'application/sql; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
                'Content-Length' => (string) $stream['size'],
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        } catch (Throwable $e) {
            return redirect()
                ->route('pengaturan.storage-telegram.index')
                ->with('error', 'Gagal mengunduh file SQL dari Telegram: '.$e->getMessage());
        }
    }

    public function destroyBackup(Request $request, DatabaseBackup $databaseBackup, DatabaseBackupService $backupService)
    {
        $name = $databaseBackup->file_name;
        $backupId = $databaseBackup->id;

        $backupService->deleteBackup($databaseBackup);

        AuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'database_backup_deleted',
            'target_type' => 'DatabaseBackup',
            'target_id' => (string) $backupId,
            'description' => "Manajer {$request->user()?->name} menghapus backup database {$name} dari database dan Telegram Cloud.",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return redirect()
            ->route('pengaturan.storage-telegram.index')
            ->with('success', "Backup {$name} berhasil dihapus dari Telegram Cloud dan riwayat.");
    }
}

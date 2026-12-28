<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

class JsonBackupRestoreService
{
    public const TABLES_ORDER = [
        'users',
        'app_settings',
        'module_permissions',
        'employees',
        'store_schedules',
        'store_holidays',
        'employee_day_offs',
        'attendances',
        'units',
        'suppliers',
        'payment_methods',
        'expense_categories',
        'products',
        'subsidy_rules',
        'product_price_histories',
        'racks',
        'rack_items',
        'customers',
        'umkms',
        'umkm_invite_links',
        'stbs',
        'stb_items',
        'product_batches',
        'qc_inspections',
        'returns',
        'qc_retur_to_sale_logs',
        'gas_cylinder_balances',
        'gas_circulation_logs',
        'shift_reconciliations',
        'sales',
        'sale_items',
        'agrinas_bank_accounts',
        'agrinas_transfers',
        'operational_expenses',
        'sarpras_categories',
        'sarpras_assets',
        'sarpras_incidents',
        'sarpras_handovers',
        'sarpras_handover_items',
        'utility_accounts',
        'utility_logs',
        'sarpras_fuel_logs',
        'visit_logs',
        'coop_documents',
        'letters',
        'tiktok_contents',
        'external_reports',
        'wa_templates',
        'gallery_photos',
        'guest_books',
        'app_updates',
        'database_backups',
        'audit_logs',
    ];

    public function exportDatabaseJson(): string
    {
        $tablesData = [];
        foreach (self::TABLES_ORDER as $table) {
            if (Schema::hasTable($table)) {
                $tablesData[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
            }
        }

        $payloadJson = json_encode($tablesData, JSON_UNESCAPED_UNICODE);
        $checksum = hash('sha256', $payloadJson);

        $wrapper = [
            'app' => 'kdkmp-monitoring',
            'version' => '1.0',
            'exported_at' => now()->toIso8601String(),
            'checksum_sha256' => $checksum,
            'tables' => $tablesData,
        ];

        return json_encode($wrapper, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function restoreDatabaseJson(string $jsonContent): array
    {
        $decoded = json_decode($jsonContent, true);
        if (! is_array($decoded) || empty($decoded['tables']) || empty($decoded['checksum_sha256'])) {
            throw new RuntimeException('Format file backup JSON tidak valid.');
        }

        $recomputed = hash('sha256', json_encode($decoded['tables'], JSON_UNESCAPED_UNICODE));
        if (! hash_equals($decoded['checksum_sha256'], $recomputed)) {
            throw new RuntimeException('Checksum SHA-256 tidak cocok! File backup mungkin rusak atau dimodifikasi.');
        }

        $driver = DB::getDriverName();
        $restoredCounts = [];

        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        } elseif ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');
        }

        try {
            DB::beginTransaction();

            foreach (array_reverse(self::TABLES_ORDER) as $table) {
                if (Schema::hasTable($table) && array_key_exists($table, $decoded['tables'])) {
                    DB::table($table)->delete();
                }
            }

            foreach (self::TABLES_ORDER as $table) {
                $rows = $decoded['tables'][$table] ?? [];
                if (Schema::hasTable($table) && ! empty($rows)) {
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                    $restoredCounts[$table] = count($rows);
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON;');
            }
        }

        return $restoredCounts;
    }

    public function createUploadsZipArchive(): string
    {
        $uploadsDir = public_path('uploads');
        if (! is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0755, true);
        }

        $zipPath = storage_path('app/kdkmp-media-'.now()->format('Ymd-His').'.zip');
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP media.');
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            if (! $file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = 'uploads/'.ltrim(str_replace($uploadsDir, '', $filePath), DIRECTORY_SEPARATOR);
                $zip->addFile($filePath, $relativePath);
            }
        }

        if ($zip->numFiles === 0) {
            $zip->addFromString('uploads/.keep', '');
        }

        $zip->close();

        return $zipPath;
    }
}

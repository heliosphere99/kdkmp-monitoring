<?php

namespace App\Http\Controllers;

use App\Services\MasterExcelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MasterImportExportController extends Controller
{
    public function __construct(private readonly MasterExcelService $excel) {}

    /**
     * Download filtered/active Master Barang or Master Warga data as .xlsx.
     */
    public function export(Request $request, string $type)
    {
        abort_unless(MasterExcelService::isValidType($type), 404);

        $spreadsheet = $this->excel->buildExportSpreadsheet($type, $request);
        $prefix = $type === MasterExcelService::TYPE_BARANG ? 'export_master_barang' : 'export_master_warga';
        $tempPath = $this->excel->writeSpreadsheetToTempFile($spreadsheet, $prefix);
        $downloadName = $prefix . '_' . now('Asia/Jakarta')->format('Ymd_His') . '.xlsx';

        return response()->download(
            $tempPath,
            $downloadName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    /**
     * Download .xlsx import template with headers, examples, and Panduan Pengisian sheet.
     */
    public function template(string $type)
    {
        abort_unless(MasterExcelService::isValidType($type), 404);

        $spreadsheet = $this->excel->buildTemplateSpreadsheet($type);
        $downloadName = $type === MasterExcelService::TYPE_BARANG
            ? 'template_import_barang.xlsx'
            : 'template_import_warga.xlsx';
        $tempPath = $this->excel->writeSpreadsheetToTempFile($spreadsheet, "template_{$type}");

        return response()->download(
            $tempPath,
            $downloadName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    /**
     * Stage 1 Import: Validate & preview Excel rows WITHOUT writing to database.
     */
    public function preview(Request $request, string $type)
    {
        abort_unless(MasterExcelService::isValidType($type), 404);

        $validated = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:5120',
            'mode' => 'required|in:insert_only,upsert',
        ], [
            'file.required' => 'Silakan pilih file Excel (.xlsx) terlebih dahulu.',
            'file.mimes' => 'Format file harus .xlsx atau .xls.',
            'file.max' => 'Ukuran maksimal file import adalah 5 MB.',
        ]);

        try {
            $preview = $this->excel->parseAndValidateUpload(
                type: $type,
                file: $validated['file'],
                mode: $validated['mode']
            );
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Gagal membaca file Excel: ' . $e->getMessage(),
            ], 422);
        }

        $token = Str::uuid()->toString();
        $preview['user_id'] = $request->user()->id;
        $preview['created_at'] = now()->toIso8601String();

        $previewDir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($previewDir);
        File::put($previewDir . "/preview_{$token}.json", json_encode($preview, JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok' => true,
            'token' => $token,
            'type' => $preview['type'],
            'mode' => $preview['mode'],
            'filename' => $preview['filename'],
            'summary' => $preview['summary'],
            'columns' => $preview['columns'],
            'rows' => $preview['rows'],
        ]);
    }

    /**
     * Stage 2 Import: Commit validated preview into DB inside a single transaction + write log.txt.
     */
    public function commit(Request $request, string $type)
    {
        abort_unless(MasterExcelService::isValidType($type), 404);

        $validated = $request->validate([
            'token' => 'required|uuid',
            'ignore_errors' => 'nullable|boolean',
        ]);

        $previewPath = storage_path('app/temp_exports/preview_' . $validated['token'] . '.json');
        if (! is_file($previewPath)) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi preview import tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang file Excel.',
            ], 404);
        }

        $preview = json_decode((string) File::get($previewPath), true);
        if (! is_array($preview)
            || ($preview['type'] ?? null) !== $type
            || (int) ($preview['user_id'] ?? 0) !== (int) $request->user()->id
        ) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi preview import tidak cocok dengan akun atau modul saat ini.',
            ], 403);
        }

        try {
            $result = $this->excel->commitPreview(
                preview: $preview,
                ignoreErrors: (bool) ($validated['ignore_errors'] ?? false),
                actor: $request->user()
            );
            @unlink($previewPath);

            \App\Services\ActivityLogger::log('IMPORT_MASTER', 'Master Data', "Import Master {$type}: {$result['inserted']} baru, {$result['updated']} diperbarui, {$result['skipped']} dilewati", $request->user(), $request);

            return response()->json([
                'ok' => true,
                'message' => "Import selesai: {$result['inserted']} data baru ditambahkan, {$result['updated']} diperbarui, {$result['skipped']} dilewati.",
                'result' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Download plain-text import audit log securely (path traversal protected).
     */
    public function downloadLog(string $filename)
    {
        $safeName = basename($filename);
        if (! preg_match('/^import_(barang|warga)_\d{8}_\d{6}(?:_[a-zA-Z0-9]+)?\.txt$/', $safeName)) {
            abort(404);
        }

        $fullPath = MasterExcelService::logDirectory() . '/' . $safeName;
        abort_unless(is_file($fullPath), 404);

        return response()->download($fullPath, $safeName, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}

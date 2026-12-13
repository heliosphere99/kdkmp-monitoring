<?php

namespace App\Http\Controllers;

use App\Services\MasterExcelService;
use App\Services\StbExcelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class StbImportExportController extends Controller
{
    public function __construct(private readonly StbExcelService $excel) {}

    public function export(Request $request)
    {
        $spreadsheet = $this->excel->buildExportSpreadsheet($request);
        $tempPath = $this->excel->writeSpreadsheetToTempFile($spreadsheet, 'export_stb');
        $downloadName = 'export_stb_'.now('Asia/Jakarta')->format('Ymd_His').'.xlsx';

        return response()->download(
            $tempPath,
            $downloadName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    public function template()
    {
        $spreadsheet = $this->excel->buildTemplateSpreadsheet();
        $tempPath = $this->excel->writeSpreadsheetToTempFile($spreadsheet, 'template_stb');

        return response()->download(
            $tempPath,
            'template_import_stb.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    public function preview(Request $request)
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:5120',
            'mode' => 'required|in:skip_existing,auto_number',
        ], [
            'file.required' => 'Silakan pilih file Excel (.xlsx) STB terlebih dahulu.',
            'file.mimes' => 'Format file harus .xlsx atau .xls.',
            'file.max' => 'Ukuran maksimal file import adalah 5 MB.',
        ]);

        try {
            $preview = $this->excel->parseAndValidateUpload(
                file: $validated['file'],
                mode: $validated['mode']
            );
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Gagal membaca file Excel STB: '.$e->getMessage(),
            ], 422);
        }

        $token = Str::uuid()->toString();
        $preview['user_id'] = $request->user()->id;

        $dir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($dir);
        File::put($dir."/preview_stb_{$token}.json", json_encode($preview, JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok' => true,
            'token' => $token,
            'mode' => $preview['mode'],
            'filename' => $preview['filename'],
            'summary' => $preview['summary'],
            'rows' => $preview['rows'],
        ]);
    }

    public function commit(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|uuid',
            'ignore_errors' => 'nullable|boolean',
        ]);

        $path = storage_path('app/temp_exports/preview_stb_'.$validated['token'].'.json');
        if (! is_file($path)) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi preview import STB tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $preview = json_decode((string) File::get($path), true);
        if (! is_array($preview) || (int) ($preview['user_id'] ?? 0) !== (int) $request->user()->id) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi preview import STB tidak cocok dengan akun Anda.',
            ], 403);
        }

        try {
            $result = $this->excel->commitPreview(
                preview: $preview,
                ignoreErrors: (bool) ($validated['ignore_errors'] ?? false),
                actor: $request->user()
            );
            @unlink($path);

            \App\Services\ActivityLogger::log('INPUT_STB', 'STB', "Import Excel STB: {$result['created_stbs']} STB ({$result['created_items']} item)", $request->user(), $request);

            return response()->json([
                'ok' => true,
                'message' => "Import STB selesai: {$result['created_stbs']} STB ({$result['created_items']} item) berhasil ditambahkan.",
                'result' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function downloadLog(string $filename)
    {
        $safeName = basename($filename);
        if (! preg_match('/^import_stb_\d{8}_\d{6}(?:_[a-zA-Z0-9]+)?\.txt$/', $safeName)) {
            abort(404);
        }

        $fullPath = MasterExcelService::logDirectory().'/'.$safeName;
        abort_unless(is_file($fullPath), 404);

        return response()->download($fullPath, $safeName, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}

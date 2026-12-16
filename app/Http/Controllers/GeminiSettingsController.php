<?php

namespace App\Http\Controllers;

use App\Exceptions\GeminiQuotaExhaustedException;
use App\Services\ActivityLogger;
use App\Services\GeminiAiService;
use Illuminate\Http\Request;
use Throwable;

class GeminiSettingsController extends Controller
{
    public function index(GeminiAiService $gemini)
    {
        $status = $gemini->getStatusPayload();

        return view('pengaturan.gemini-ai', compact('status'));
    }

    public function save(Request $request, GeminiAiService $gemini)
    {
        $validated = $request->validate([
            'gemini_api_key' => ['nullable', 'string', 'max:300'],
            'gemini_model' => ['required', 'string', 'max:120'],
            'ai_daily_request_limit' => ['nullable', 'integer', 'min:10', 'max:10000'],
        ], [
            'gemini_model.required' => 'Model Gemini wajib dipilih.',
        ]);

        $wantsEnable = $request->boolean('ai_enabled');
        $rawKey = trim((string) ($validated['gemini_api_key'] ?? ''));

        if ($wantsEnable && ($rawKey === '' || $gemini->isMaskedPlaceholder($rawKey)) && ! $gemini->hasApiKey()) {
            $msg = 'Masukkan Gemini API Key yang valid sebelum mengaktifkan fitur AI.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg, 'errors' => ['gemini_api_key' => [$msg]]], 422);
            }

            return back()->withInput($request->except('gemini_api_key'))->withErrors(['gemini_api_key' => $msg]);
        }

        if ($wantsEnable && $gemini->isInQuotaCooldown()) {
            $until = $gemini->getQuotaExhaustedUntil();
            $hhmm = $gemini->formatRemainingHhMm($until);
            $msg = 'Kuota harian AI masih terkunci sementara hingga '.($until?->format('H.i').' WIB')." (sisa {$hhmm}). Gunakan tombol 'Aktifkan Kembali Secara Manual' bila kuota API Key Anda sudah tersedia kembali.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $gemini->saveConfiguration([
            'gemini_api_key' => $rawKey,
            'gemini_model' => $validated['gemini_model'],
            'ai_enabled' => $wantsEnable,
            'ai_daily_request_limit' => $validated['ai_daily_request_limit'] ?? GeminiAiService::DAILY_SAFETY_LIMIT,
        ], $request->user());

        $successMsg = 'Konfigurasi Integrasi Gemini AI berhasil disimpan.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $successMsg,
                'status' => $gemini->getStatusPayload(),
            ]);
        }

        return redirect()->route('pengaturan.gemini-ai.index')->with('success', $successMsg);
    }

    public function revealKey(Request $request, GeminiAiService $gemini)
    {
        $plain = $gemini->getDecryptedApiKey();
        if ($plain === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Belum ada Gemini API Key tersimpan.',
            ], 404);
        }

        ActivityLogger::log('EDIT_MASTER', 'Pengaturan', 'Manajer melihat (reveal) Gemini API Key terenkripsi', $request->user(), $request);

        return response()->json([
            'ok' => true,
            'api_key' => $plain,
        ]);
    }

    public function deleteKey(Request $request, GeminiAiService $gemini)
    {
        $gemini->deleteApiKey($request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Gemini API Key berhasil dihapus dan fitur AI dinonaktifkan.',
                'status' => $gemini->getStatusPayload(),
            ]);
        }

        return redirect()->route('pengaturan.gemini-ai.index')
            ->with('success', 'Gemini API Key berhasil dihapus dan fitur AI dinonaktifkan.');
    }

    public function syncModels(Request $request, GeminiAiService $gemini)
    {
        $overrideKey = trim((string) $request->input('gemini_api_key', ''));

        try {
            $models = $gemini->fetchOfficialModels($overrideKey, $request->user());

            return response()->json([
                'ok' => true,
                'message' => count($models).' model resmi Google Gemini yang mendukung generateContent berhasil dimuat.',
                'models' => $models,
                'status' => $gemini->getStatusPayload(),
            ]);
        } catch (GeminiQuotaExhaustedException $e) {
            return response()->json(array_merge($e->toArray(), [
                'status' => $gemini->getStatusPayload(),
            ]), 429);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal memuat daftar model Gemini AI.'),
                'status' => $gemini->getStatusPayload(),
            ], 422);
        }
    }

    public function testConnection(Request $request, GeminiAiService $gemini)
    {
        $overrideKey = trim((string) $request->input('gemini_api_key', ''));
        $overrideModel = trim((string) $request->input('gemini_model', ''));

        try {
            $result = $gemini->testConnectionAndContext(
                $request->user(),
                $overrideKey !== '' ? $overrideKey : null,
                $overrideModel !== '' ? $overrideModel : null
            );

            return response()->json($result);
        } catch (GeminiQuotaExhaustedException $e) {
            return response()->json(array_merge($e->toArray(), [
                'status' => $gemini->getStatusPayload(),
            ]), 429);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal menguji koneksi Gemini AI.'),
                'status' => $gemini->getStatusPayload(),
            ], 422);
        }
    }

    public function reactivate(Request $request, GeminiAiService $gemini)
    {
        try {
            $status = $gemini->reactivateManually($request->user());

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => 'Fitur Gemini AI berhasil diaktifkan kembali secara manual.',
                    'status' => $status,
                ]);
            }

            return redirect()->route('pengaturan.gemini-ai.index')
                ->with('success', 'Fitur Gemini AI berhasil diaktifkan kembali secara manual.');
        } catch (Throwable $e) {
            $safeErr = \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal mengaktifkan ulang Gemini AI.');
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $safeErr,
                ], 422);
            }

            return redirect()->route('pengaturan.gemini-ai.index')->with('error', $safeErr);
        }
    }
}

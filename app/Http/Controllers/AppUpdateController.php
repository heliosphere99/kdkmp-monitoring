<?php

namespace App\Http\Controllers;

use App\Models\AppUpdate;
use App\Services\ActivityLogger;
use App\Services\AppUpdaterService;
use App\Services\SecuritySanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Throwable;

class AppUpdateController extends Controller
{
    public function index(AppUpdaterService $updater)
    {
        $health = $updater->systemHealth();
        $updates = AppUpdate::with('updater')->latest('id')->paginate(10);

        $availableLogUrls = [];
        foreach ($updates as $upd) {
            if (! empty($upd->log_path) && $updater->resolveLogFilePath((string) $upd->log_path) !== null) {
                $availableLogUrls[$upd->id] = route('pengaturan.update-app.log.download', ['filename' => basename((string) $upd->log_path)]);
            }
        }

        return view('pengaturan.update-app', compact('health', 'updates', 'availableLogUrls'));
    }

    public function init(Request $request, AppUpdaterService $updater)
    {
        $validated = $request->validate([
            'update_zip' => ['required', 'file', 'mimes:zip', 'max:51200'],
            'changelog' => ['nullable', 'string', 'max:5000'],
            'password' => ['required', 'string'],
        ], [
            'update_zip.required' => 'Paket pembaruan (.zip) wajib diunggah.',
            'update_zip.mimes' => 'File paket pembaruan harus berformat .zip.',
            'update_zip.max' => 'Ukuran maksimal file paket .zip adalah 50 MB (51200 KB).',
            'password.required' => 'Password konfirmasi Manajer wajib diisi sebelum menjalankan pembaruan.',
        ]);

        $user = $request->user();
        if (! $user || ! $user->isManager()) {
            return response()->json([
                'ok' => false,
                'message' => 'Hanya Manajer yang berhak menjalankan pembaruan aplikasi.',
            ], 403);
        }

        if (! Hash::check($validated['password'], (string) $user->password)) {
            return response()->json([
                'ok' => false,
                'message' => 'Password konfirmasi Manajer tidak sesuai.',
                'errors' => ['password' => ['Password konfirmasi Manajer tidak sesuai.']],
            ], 422);
        }

        try {
            $payload = $updater->initUpdateSession(
                zipFile: $request->file('update_zip'),
                actor: $user,
                inputChangelog: $validated['changelog'] ?? null,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent()
            );

            return response()->json($payload);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'step' => 'upload',
                'step_status' => 'failed',
                'message' => SecuritySanitizer::friendlyError($e, 'Gagal mengunggah atau memvalidasi paket ZIP.'),
            ], 422);
        }
    }

    public function step(Request $request, AppUpdaterService $updater)
    {
        $validated = $request->validate([
            'token' => ['required', 'uuid'],
            'step' => ['required', 'in:'.implode(',', AppUpdaterService::STEP_ORDER)],
        ], [
            'token.required' => 'Token sesi pembaruan tidak ditemukan.',
            'token.uuid' => 'Token sesi pembaruan tidak valid.',
            'step.in' => 'Tahap pembaruan tidak dikenali.',
        ]);

        $user = $request->user();
        if (! $user || ! $user->isManager()) {
            return response()->json([
                'ok' => false,
                'message' => 'Hanya Manajer yang berhak menjalankan pembaruan aplikasi.',
            ], 403);
        }

        try {
            $result = $updater->runUpdateStep(
                token: $validated['token'],
                step: $validated['step'],
                actor: $user
            );
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'step' => $validated['step'],
                'step_status' => 'failed',
                'can_retry' => false,
                'message' => SecuritySanitizer::friendlyError($e, 'Sesi pembaruan tidak valid atau sudah kedaluwarsa.'),
            ], 422);
        }

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function downloadLog(string $filename, AppUpdaterService $updater)
    {
        $path = $updater->resolveLogFilePath($filename);
        abort_unless($path !== null, 404, 'File log pembaruan tidak ditemukan.');

        $safeDownloadName = basename($path);

        return response()->download($path, $safeDownloadName, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, AppUpdaterService $updater)
    {
        $validated = $request->validate([
            'update_zip' => ['required', 'file', 'mimes:zip', 'max:51200'],
            'changelog' => ['nullable', 'string', 'max:5000'],
            'password' => ['required', 'string'],
        ], [
            'update_zip.required' => 'Paket pembaruan (.zip) wajib diunggah.',
            'update_zip.mimes' => 'File paket pembaruan harus berformat .zip.',
            'update_zip.max' => 'Ukuran maksimal file paket .zip adalah 50 MB (51200 KB).',
            'password.required' => 'Password konfirmasi Manajer wajib diisi sebelum menjalankan pembaruan.',
        ]);

        $user = $request->user();
        if (! $user || ! $user->isManager()) {
            abort(403, 'Hanya Manajer yang berhak menjalankan pembaruan aplikasi.');
        }

        if (! Hash::check($validated['password'], (string) $user->password)) {
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['password' => 'Password konfirmasi Manajer tidak sesuai.']);
        }

        try {
            $update = $updater->applyZipUpdate(
                zipFile: $request->file('update_zip'),
                actor: $user,
                inputVersion: null,
                inputChangelog: $validated['changelog'] ?? null,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent()
            );

            ActivityLogger::log('UPDATE_APP', 'Pengaturan', "Menerapkan pembaruan aplikasi v{$update->version} ({$update->files_updated_count} file)", $user, $request);

            return redirect()
                ->route('pengaturan.update-app.index')
                ->with('success', "Pembaruan aplikasi v{$update->version} berhasil diterapkan ({$update->files_updated_count} file diperbarui).");
        } catch (Throwable $e) {
            return redirect()
                ->route('pengaturan.update-app.index')
                ->with('error', 'Gagal memperbarui aplikasi: '.SecuritySanitizer::friendlyError($e, 'Format paket ZIP atau proses pembaruan tidak valid.'));
        }
    }
}

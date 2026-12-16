<?php

namespace App\Http\Controllers;

use App\Models\AppUpdate;
use App\Services\AppUpdaterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Throwable;

class AppUpdateController extends Controller
{
    public function index(AppUpdaterService $updater)
    {
        $health = $updater->systemHealth();
        $updates = AppUpdate::with('updater')->latest('id')->paginate(10);

        return view('pengaturan.update-app', compact('health', 'updates'));
    }

    public function store(Request $request, AppUpdaterService $updater)
    {
        $validated = $request->validate([
            'update_zip' => ['required', 'file', 'mimes:zip', 'max:51200'],
            'version' => ['nullable', 'string', 'max:60'],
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
                inputVersion: $validated['version'] ?? null,
                inputChangelog: $validated['changelog'] ?? null,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent()
            );

            \App\Services\ActivityLogger::log('UPDATE_APP', 'Pengaturan', "Menerapkan pembaruan aplikasi v{$update->version} ({$update->files_updated_count} file)", $user, $request);

            return redirect()
                ->route('pengaturan.update-app.index')
                ->with('success', "Pembaruan aplikasi v{$update->version} berhasil diterapkan ({$update->files_updated_count} file diperbarui).");
        } catch (Throwable $e) {
            return redirect()
                ->route('pengaturan.update-app.index')
                ->with('error', 'Gagal memperbarui aplikasi: '.\App\Services\SecuritySanitizer::friendlyError($e, 'Format paket ZIP atau proses pembaruan tidak valid.'));
        }
    }
}

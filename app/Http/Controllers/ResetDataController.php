<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackupService;
use App\Services\DataResetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ResetDataController extends Controller
{
    public function index(Request $request, DataResetService $resetService)
    {
        $this->ensureManager($request);

        $metrics = $resetService->getOverviewMetrics();

        return view('pengaturan.reset-data', compact('metrics'));
    }

    public function downloadSqlBackup(Request $request, DatabaseBackupService $backupService)
    {
        $this->ensureManager($request);

        $dir = storage_path('app/temp_update');
        if (! is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        if (! is_dir($dir) || ! is_writable($dir)) {
            $dir = sys_get_temp_dir();
        }

        $fileName = 'backup_sebelum_reset_' . now('Asia/Jakarta')->format('Ymd_His') . '.sql';
        $sqlPath = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'reset_dl_' . Str::random(6) . '_' . $fileName;

        $backupService->dumpDatabasePurePdo($sqlPath);

        return response()
            ->download($sqlPath, $fileName, ['Content-Type' => 'application/sql; charset=UTF-8'])
            ->deleteFileAfterSend(true);
    }

    public function sendSqlBackupTelegram(Request $request, DatabaseBackupService $backupService)
    {
        $user = $this->ensureManager($request);

        try {
            $result = $backupService->createAndSendBackup(
                triggerType: 'manual',
                userId: $user->id,
                noteLabel: 'Backup Pra-Reset Data'
            );

            if (! $result['sent']) {
                return redirect()
                    ->route('pengaturan.reset-data.index')
                    ->with('error', 'Backup ke Telegram gagal: ' . ($result['error'] ?? 'Pastikan Bot Token & Chat ID valid.'));
            }

            return redirect()
                ->route('pengaturan.reset-data.index')
                ->with('success', "Backup SQL {$result['file_name']} berhasil dikirim ke Telegram Cloud sebelum reset.");
        } catch (Throwable $e) {
            return redirect()
                ->route('pengaturan.reset-data.index')
                ->with('error', 'Gagal membuat backup SQL ke Telegram: ' . $e->getMessage());
        }
    }

    public function resetFreshCooperative(Request $request, DataResetService $resetService)
    {
        $actor = $this->ensureManager($request);
        $metrics = $resetService->getOverviewMetrics();

        $this->validateResetConfirmation(
            $request,
            expectedPhrase: DataResetService::CONFIRM_FRESH,
            requireSafetyLock: $metrics['is_production_active'],
            actorPassword: (string) $actor->password
        );

        $summary = $resetService->resetForFreshCooperative($actor);

        return redirect()
            ->route('pengaturan.reset-data.index')
            ->with('success', "Bersihkan Total Koperasi Baru selesai: {$summary['deleted_rows']} baris data dibersihkan. Akun SDM, Pegawai, Kategori Barang & Pengaturan tetap dipertahankan.");
    }

    public function resetTransactionsOnly(Request $request, DataResetService $resetService)
    {
        $actor = $this->ensureManager($request);
        $metrics = $resetService->getOverviewMetrics();

        $this->validateResetConfirmation(
            $request,
            expectedPhrase: DataResetService::CONFIRM_TRANSACTIONS,
            requireSafetyLock: $metrics['is_production_active'],
            actorPassword: (string) $actor->password
        );

        $summary = $resetService->resetTransactionsAndZeroStocks($actor);

        return redirect()
            ->route('pengaturan.reset-data.index')
            ->with('success', "Reset transaksi selesai: {$summary['deleted_rows']} baris riwayat transaksi dihapus dan {$summary['zeroed_products']} produk di-nol-kan saldonya.");
    }

    public function resetSettings(Request $request, DataResetService $resetService)
    {
        $actor = $this->ensureManager($request);

        $this->validateResetConfirmation(
            $request,
            expectedPhrase: DataResetService::CONFIRM_SETTINGS,
            requireSafetyLock: false,
            actorPassword: (string) $actor->password
        );

        $clearedCount = $resetService->resetIdentityAndTelegramSettings($actor);

        return redirect()
            ->route('pengaturan.reset-data.index')
            ->with('success', "{$clearedCount} pengaturan identitas koperasi & koneksi Telegram berhasil dikosongkan.")
            ->with('settings_reset_notice', true);
    }

    private function ensureManager(Request $request)
    {
        $user = $request->user();
        if (! $user || ! $user->isManager()) {
            abort(403, 'Hanya Manajer yang berhak mengakses Manajemen & Reset Data.');
        }

        return $user;
    }

    private function validateResetConfirmation(
        Request $request,
        string $expectedPhrase,
        bool $requireSafetyLock,
        string $actorPassword
    ): void {
        $rules = [
            'confirm_text' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];

        if ($requireSafetyLock) {
            $rules['safety_acknowledged'] = ['accepted'];
        }

        $validated = $request->validate($rules, [
            'confirm_text.required' => 'Kata kunci konfirmasi wajib diisi.',
            'password.required' => 'Password akun Manajer wajib diisi.',
            'safety_acknowledged.accepted' => 'Anda wajib mencentang persetujuan risiko karena database sudah berisi data operasional aktif.',
        ]);

        if (mb_strtoupper(trim((string) $validated['confirm_text'])) !== $expectedPhrase) {
            throw ValidationException::withMessages([
                'confirm_text' => "Kata kunci konfirmasi tidak sesuai. Ketik persis: {$expectedPhrase}",
            ]);
        }

        if (! Hash::check((string) $validated['password'], $actorPassword)) {
            throw ValidationException::withMessages([
                'password' => 'Password akun Manajer tidak sesuai.',
            ]);
        }
    }
}

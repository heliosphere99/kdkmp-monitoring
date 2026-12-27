<?php

namespace App\Http\Controllers;

use App\Models\AgrinasBankAccount;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgrinasBankAccountController extends Controller
{
    public function index(): JsonResponse
    {
        $accounts = AgrinasBankAccount::withCount('transfers')
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('nama_bank')
            ->get();

        return response()->json([
            'ok' => true,
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama_bank' => 'required|string|max:100',
            'nomor_rekening' => 'required|string|max:50',
            'atas_nama' => 'required|string|max:160',
            'catatan' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
            'is_default' => 'nullable|boolean',
        ], [
            'nama_bank.required' => 'Nama bank wajib diisi.',
            'nomor_rekening.required' => 'Nomor rekening wajib diisi.',
            'atas_nama.required' => 'Nama pemilik rekening (atas nama) wajib diisi.',
        ]);

        // Jaga nomor rekening sebagai teks murni (pertahankan angka 0 di depan)
        $rekeningClean = preg_replace('/[^\d\-\s]/', '', trim($data['nomor_rekening'])) ?: trim($data['nomor_rekening']);
        $isFirst = AgrinasBankAccount::count() === 0;
        $setDefault = (bool) ($data['is_default'] ?? false) || $isFirst;
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        if ($setDefault) {
            $isActive = true;
        }

        $account = DB::transaction(function () use ($data, $rekeningClean, $isActive, $setDefault) {
            if ($setDefault) {
                AgrinasBankAccount::query()->update(['is_default' => false]);
            }

            return AgrinasBankAccount::create([
                'nama_bank' => trim($data['nama_bank']),
                'nomor_rekening' => trim($rekeningClean),
                'atas_nama' => trim($data['atas_nama']),
                'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
                'is_active' => $isActive,
                'is_default' => $setDefault,
            ]);
        });

        ActivityLogger::log('TAMBAH_REKENING_AGRINAS', 'Penjualan', "Menambah rekening Agrinas: {$account->nama_bank} ({$account->nomor_rekening})", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Rekening {$account->nama_bank} ({$account->nomor_rekening}) berhasil ditambahkan.",
            'account' => $account,
            'accounts' => $this->sortedAccounts(),
        ], 201);
    }

    public function update(Request $request, AgrinasBankAccount $account): JsonResponse
    {
        $data = $request->validate([
            'nama_bank' => 'required|string|max:100',
            'nomor_rekening' => 'required|string|max:50',
            'atas_nama' => 'required|string|max:160',
            'catatan' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
            'is_default' => 'nullable|boolean',
        ]);

        $rekeningClean = preg_replace('/[^\d\-\s]/', '', trim($data['nomor_rekening'])) ?: trim($data['nomor_rekening']);
        $setDefault = array_key_exists('is_default', $data) ? (bool) $data['is_default'] : $account->is_default;
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $account->is_active;
        if ($setDefault) {
            $isActive = true;
        }

        DB::transaction(function () use ($account, $data, $rekeningClean, $isActive, $setDefault) {
            if ($setDefault) {
                AgrinasBankAccount::where('id', '!=', $account->id)->update(['is_default' => false]);
            }

            $account->update([
                'nama_bank' => trim($data['nama_bank']),
                'nomor_rekening' => trim($rekeningClean),
                'atas_nama' => trim($data['atas_nama']),
                'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
                'is_active' => $isActive,
                'is_default' => $setDefault,
            ]);
        });

        ActivityLogger::log('EDIT_REKENING_AGRINAS', 'Penjualan', "Memperbarui rekening Agrinas: {$account->nama_bank} ({$account->nomor_rekening})", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Rekening {$account->nama_bank} berhasil diperbarui.",
            'account' => $account->fresh(),
            'accounts' => $this->sortedAccounts(),
        ]);
    }

    public function toggleActive(Request $request, AgrinasBankAccount $account): JsonResponse
    {
        $newState = ! $account->is_active;
        $payload = ['is_active' => $newState];
        if (! $newState && $account->is_default) {
            $payload['is_default'] = false;
        }
        $account->update($payload);

        return response()->json([
            'ok' => true,
            'message' => $newState ? 'Rekening diaktifkan.' : 'Rekening dinonaktifkan.',
            'accounts' => $this->sortedAccounts(),
        ]);
    }

    public function setDefault(Request $request, AgrinasBankAccount $account): JsonResponse
    {
        DB::transaction(function () use ($account) {
            AgrinasBankAccount::query()->update(['is_default' => false]);
            $account->update([
                'is_default' => true,
                'is_active' => true,
            ]);
        });

        return response()->json([
            'ok' => true,
            'message' => "{$account->nama_bank} ({$account->nomor_rekening}) diset sebagai rekening default.",
            'accounts' => $this->sortedAccounts(),
        ]);
    }

    public function destroy(Request $request, AgrinasBankAccount $account): JsonResponse
    {
        $label = "{$account->nama_bank} ({$account->nomor_rekening})";
        $wasDefault = $account->is_default;
        $account->delete(); // snapshot di agrinas_transfers tetap aman (nullOnDelete)

        if ($wasDefault) {
            $next = AgrinasBankAccount::where('is_active', true)->orderBy('id')->first();
            if ($next) {
                $next->update(['is_default' => true]);
            }
        }

        ActivityLogger::log('HAPUS_REKENING_AGRINAS', 'Penjualan', "Menghapus master rekening Agrinas: {$label} (snapshot histori tetap aman)", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Rekening {$label} dihapus. Histori setoran lama tetap aman.",
            'accounts' => $this->sortedAccounts(),
        ]);
    }

    private function sortedAccounts()
    {
        return AgrinasBankAccount::withCount('transfers')
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('nama_bank')
            ->get();
    }
}

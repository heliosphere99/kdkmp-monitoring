<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\OperationalExpense;
use App\Models\VisitLog;
use App\Services\HybridMediaService;
use Illuminate\Http\Request;

class OperasionalController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab', 'pengeluaran');
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $categories = ExpenseCategory::where('is_active', true)->orderBy('nama')->get();
        $expenses = null;
        $visits = null;

        if ($tab === 'pengeluaran') {
            $query = OperationalExpense::with(['category', 'creator']);
            if ($q !== '') {
                $query->where(fn ($sub) => $sub
                    ->where('keterangan', 'like', "%{$q}%")
                    ->orWhere('penanggung_jawab', 'like', "%{$q}%")
                    ->orWhere('id_pelanggan', 'like', "%{$q}%")
                    ->orWhere('kode_voucher', 'like', "%{$q}%"));
            }
            if ($catId = $request->query('category_id')) {
                $query->where('expense_category_id', $catId);
            }
            if ($sumberDana = $request->query('sumber_dana')) {
                $query->where('sumber_dana', $sumberDana);
            }
            if ($reimburseStatus = $request->query('reimburse_status')) {
                $query->where('reimburse_status', $reimburseStatus);
            }
            if (in_array($sort, ['tanggal', 'nominal', 'penanggung_jawab'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->latest('tanggal');
            }
            $expenses = $query->paginate($perPage)->withQueryString();
        } else {
            $query = VisitLog::with('creator');
            if ($q !== '') {
                $query->where(fn ($sub) => $sub->where('nama_instansi', 'like', "%{$q}%")->orWhere('pic_nama', 'like', "%{$q}%")->orWhere('hasil_output', 'like', "%{$q}%"));
            }
            if ($tujuan = $request->query('tujuan')) {
                $query->where('tujuan', $tujuan);
            }
            if (in_array($sort, ['tanggal', 'tujuan', 'nama_instansi'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->latest('tanggal');
            }
            $visits = $query->paginate($perPage)->withQueryString();
        }

        return view('operasional.index', compact('tab', 'categories', 'expenses', 'visits'));
    }

    public function storeExpense(Request $request, HybridMediaService $media)
    {
        $payload = $this->buildExpensePayload($request, null, $media);
        $payload['created_by'] = $request->user()->id;

        OperationalExpense::create($payload);

        return redirect()->route('operasional.index', ['tab' => 'pengeluaran'])->with('success', 'Pengeluaran operasional berhasil dicatat.');
    }

    public function updateExpense(Request $request, OperationalExpense $expense, HybridMediaService $media)
    {
        if ($expense->isAutoSynced()) {
            $badge = $expense->autoSourceBadge() ?? 'Auto Sync';
            $msg = "Entri [{$badge}] disinkronkan otomatis dari modul SARPRAS & Utilitas. Silakan edit melalui modul SARPRAS & Utilitas agar angka kWh, liter, dan rupiah tetap sinkron.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $payload = $this->buildExpensePayload($request, $expense, $media);
        $expense->update($payload);

        return redirect()->route('operasional.index', ['tab' => 'pengeluaran'])->with('success', 'Catatan pengeluaran operasional berhasil diperbarui.');
    }

    private function buildExpensePayload(Request $request, ?OperationalExpense $existing, HybridMediaService $media): array
    {
        $sumberDana = (string) $request->input('sumber_dana', 'kas_gerai');
        if (! in_array($sumberDana, array_keys(OperationalExpense::SUMBER_DANA_LABELS), true)) {
            $sumberDana = 'kas_gerai';
        }

        $isVoucher = in_array($sumberDana, ['voucher_agrinas', 'voucher_bantuan'], true);
        $nominalRule = $isVoucher ? 'nullable|numeric|min:0' : 'required|numeric|min:1';

        $data = $request->validate([
            'tanggal' => 'required|date',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'sumber_dana' => 'nullable|in:kas_gerai,voucher_agrinas,voucher_bantuan,dana_pribadi',
            'nominal' => $nominalRule,
            'id_pelanggan' => 'nullable|string|max:100',
            'kode_voucher' => 'nullable|string|max:120',
            'reimburse_status' => 'nullable|in:belum,sudah',
            'reimburse_at' => 'nullable|date',
            'keterangan' => 'required|string|max:500',
            'penanggung_jawab' => 'required|string|max:120',
            'photos' => 'nullable|array|max:2',
            'reimburse_photos' => 'nullable|array|max:2',
        ], [
            'photos.max' => 'Foto nota pengeluaran maksimal 2 foto (otomatis dibackup ke Telegram).',
            'reimburse_photos.max' => 'Foto bukti reimburse maksimal 2 foto (otomatis dibackup ke Telegram).',
        ]);

        // Nota pengeluaran: maks 2 foto, wajib backup ke Telegram
        $photos = $media->processUploaderItems(
            $existing?->photos ?? [],
            $request->input('photos', []),
            'pengeluaran',
            "Nota Pengeluaran: {$data['keterangan']}",
            2,
            true
        );

        $reimburseStatus = null;
        $reimburseAt = null;
        $reimbursePhotos = [];

        if ($sumberDana === 'dana_pribadi') {
            $reimburseStatus = in_array($data['reimburse_status'] ?? '', ['belum', 'sudah'], true)
                ? $data['reimburse_status']
                : 'belum';

            if ($reimburseStatus === 'sudah') {
                $reimburseAt = ! empty($data['reimburse_at']) ? $data['reimburse_at'] : ($existing?->reimburse_at ?? now());
            }

            // Bukti reimburse: maks 2 foto, simpan & backup ke Telegram
            $reimbursePhotos = $media->processUploaderItems(
                $existing?->reimburse_photos ?? [],
                $request->input('reimburse_photos', []),
                'reimburse',
                "Bukti Reimburse ({$data['penanggung_jawab']}): {$data['keterangan']}",
                2,
                true
            );
        }

        return [
            'tanggal' => $data['tanggal'],
            'expense_category_id' => $data['expense_category_id'],
            'sumber_dana' => $sumberDana,
            'nominal' => $request->filled('nominal') ? (float) $data['nominal'] : 0.0,
            'id_pelanggan' => trim((string) ($data['id_pelanggan'] ?? '')) ?: null,
            'kode_voucher' => $isVoucher ? (trim((string) ($data['kode_voucher'] ?? '')) ?: null) : null,
            'reimburse_status' => $reimburseStatus,
            'reimburse_at' => $reimburseAt,
            'keterangan' => $data['keterangan'],
            'penanggung_jawab' => $data['penanggung_jawab'],
            'photos' => $photos,
            'reimburse_photos' => $reimbursePhotos,
        ];
    }

    public function destroyExpense(Request $request, OperationalExpense $expense)
    {
        if ($expense->isAutoSynced()) {
            $badge = $expense->autoSourceBadge() ?? 'Auto Sync';
            $msg = "Entri [{$badge}] terkunci otomatis. Hapus melalui modul SARPRAS & Utilitas agar riwayat Utilitas/BBM tetap konsisten.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $expense->delete();
        return back()->with('success', 'Catatan pengeluaran dihapus.');
    }

    public function storeVisit(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'tanggal' => 'required|date',
            'tujuan' => 'required|string|max:80',
            'nama_instansi' => 'required|string|max:160',
            'pic_nama' => 'required|string|max:120',
            'pic_hp' => 'nullable|string|max:30',
            'hasil_output' => 'required|string|max:1000',
            'photos' => 'nullable|array|max:5',
        ]);

        $photos = $media->processUploaderItems([], $request->input('photos', []), 'kunjungan', "Kunjungan {$data['nama_instansi']}", 5);
        VisitLog::create(array_merge($data, [
            'photos' => $photos,
            'created_by' => $request->user()->id,
        ]));

        return redirect()->route('operasional.index', ['tab' => 'kunjungan'])->with('success', 'Log kunjungan & kemitraan berhasil disimpan.');
    }

    public function updateVisit(Request $request, VisitLog $visit, HybridMediaService $media)
    {
        $data = $request->validate([
            'tanggal' => 'required|date',
            'tujuan' => 'required|string|max:80',
            'nama_instansi' => 'required|string|max:160',
            'pic_nama' => 'required|string|max:120',
            'pic_hp' => 'nullable|string|max:30',
            'hasil_output' => 'required|string|max:1000',
            'photos' => 'nullable|array|max:5',
        ]);

        $photos = $media->processUploaderItems($visit->photos ?? [], $request->input('photos', []), 'kunjungan', "Update Kunjungan {$data['nama_instansi']}", 5);
        $visit->update(array_merge($data, [
            'photos' => $photos,
        ]));

        return redirect()->route('operasional.index', ['tab' => 'kunjungan'])->with('success', 'Log kunjungan & kemitraan berhasil diperbarui.');
    }

    public function destroyVisit(VisitLog $visit)
    {
        $visit->delete();
        return back()->with('success', 'Log kunjungan dihapus.');
    }
}

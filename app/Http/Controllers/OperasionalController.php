<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\OperationalExpense;
use App\Models\SarprasFuelLog;
use App\Models\User;
use App\Models\UtilityLog;
use App\Models\VisitLog;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\StbPublicReportService;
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
        $startDate = trim((string) $request->query('start_date', ''));
        $endDate = trim((string) $request->query('end_date', ''));

        $categories = ExpenseCategory::where('is_active', true)->orderBy('nama')->get();
        $expenses = null;
        $visits = null;
        $expenseMetaById = [];
        $expenseSummary = [
            'total_kas' => 0.0,
            'total_count' => 0,
            'voucher_count' => 0,
            'belum_reimburse_count' => 0,
            'belum_reimburse_total' => 0.0,
        ];
        $visitSummary = [
            'total_visits' => 0,
            'unique_instansi' => 0,
            'unique_tujuan' => 0,
        ];

        if ($tab === 'pengeluaran') {
            $query = OperationalExpense::with(['category', 'creator']);
            if ($startDate !== '') {
                $query->whereDate('tanggal', '>=', $startDate);
            }
            if ($endDate !== '') {
                $query->whereDate('tanggal', '<=', $endDate);
            }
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

            $summaryBase = clone $query;
            $expenseSummary = [
                'total_kas' => (float) (clone $summaryBase)->whereNotIn('sumber_dana', ['voucher_agrinas', 'voucher_bantuan'])->sum('nominal'),
                'total_count' => (int) (clone $summaryBase)->count(),
                'voucher_count' => (int) (clone $summaryBase)->whereIn('sumber_dana', ['voucher_agrinas', 'voucher_bantuan'])->count(),
                'belum_reimburse_count' => (int) (clone $summaryBase)->where('sumber_dana', 'dana_pribadi')->where('reimburse_status', 'belum')->count(),
                'belum_reimburse_total' => (float) (clone $summaryBase)->where('sumber_dana', 'dana_pribadi')->where('reimburse_status', 'belum')->sum('nominal'),
            ];

            if (in_array($sort, ['tanggal', 'nominal', 'penanggung_jawab'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->latest('tanggal');
            }
            $expenses = $query->paginate($perPage)->withQueryString();
            $expenseMetaById = OperationalExpense::buildDisplayMetaMap($expenses->getCollection());
        } else {
            $query = VisitLog::with('creator');
            if ($startDate !== '') {
                $query->whereDate('tanggal', '>=', $startDate);
            }
            if ($endDate !== '') {
                $query->whereDate('tanggal', '<=', $endDate);
            }
            if ($q !== '') {
                $query->where(fn ($sub) => $sub->where('nama_instansi', 'like', "%{$q}%")->orWhere('pic_nama', 'like', "%{$q}%")->orWhere('hasil_output', 'like', "%{$q}%"));
            }
            if ($tujuan = $request->query('tujuan')) {
                $query->where('tujuan', $tujuan);
            }

            $visitSummaryBase = clone $query;
            $visitSummary = [
                'total_visits' => (int) (clone $visitSummaryBase)->count(),
                'unique_instansi' => (int) (clone $visitSummaryBase)->distinct('nama_instansi')->count('nama_instansi'),
                'unique_tujuan' => (int) (clone $visitSummaryBase)->distinct('tujuan')->count('tujuan'),
            ];

            if (in_array($sort, ['tanggal', 'tujuan', 'nama_instansi'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->latest('tanggal');
            }
            $visits = $query->paginate($perPage)->withQueryString();
        }

        return view('operasional.index', compact(
            'tab',
            'categories',
            'expenses',
            'visits',
            'startDate',
            'endDate',
            'expenseMetaById',
            'expenseSummary',
            'visitSummary'
        ));
    }

    public function expensePdf(OperationalExpense $expense, DynamicConfigService $configService)
    {
        $expense->loadMissing(['category', 'creator']);
        $utilityLog = $expense->auto_source === 'utility_log' && $expense->auto_source_id
            ? UtilityLog::with('account')->find($expense->auto_source_id)
            : null;
        $fuelLog = $expense->auto_source === 'fuel_log' && $expense->auto_source_id
            ? SarprasFuelLog::with('asset')->find($expense->auto_source_id)
            : null;

        $meta = $expense->buildDisplayMeta($utilityLog, $fuelLog);
        $kopData = $configService->kopSuratWebData();
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $kabupatenKota = $kopData['identitas']['kabupaten_kota'] ?? 'Indonesia';
        $managerName = User::where('role_jabatan', 'Manajer')->where('is_active', true)->orderBy('id')->value('name') ?: 'Manajer KDKMP';

        $notaPhotos = collect($expense->photos ?? [])->values()->map(function ($ph, int $idx) use ($expense) {
            if (empty($ph['local_path']) && empty($ph['telegram_file_id']) && empty($ph['file_id'])) {
                return null;
            }

            return [
                'url' => route('operasional.pengeluaran.foto', ['expense' => $expense->id, 'type' => 'nota', 'photo' => $idx]),
                'label' => 'Bukti Nota #'.($idx + 1),
            ];
        })->filter()->values()->all();

        $reimbursePhotos = collect($expense->reimburse_photos ?? [])->values()->map(function ($ph, int $idx) use ($expense) {
            if (empty($ph['local_path']) && empty($ph['telegram_file_id']) && empty($ph['file_id'])) {
                return null;
            }

            return [
                'url' => route('operasional.pengeluaran.foto', ['expense' => $expense->id, 'type' => 'reimburse', 'photo' => $idx]),
                'label' => 'Bukti Reimburse #'.($idx + 1),
            ];
        })->filter()->values()->all();

        return view('operasional.pengeluaran-pdf', array_merge($kopData, [
            'expense' => $expense,
            'meta' => $meta,
            'sumberLabel' => OperationalExpense::SUMBER_DANA_LABELS[$expense->sumber_dana ?? 'kas_gerai'] ?? 'Kas / Dana Gerai',
            'isVoucher' => in_array($expense->sumber_dana, ['voucher_agrinas', 'voucher_bantuan'], true),
            'notaPhotos' => $notaPhotos,
            'reimbursePhotos' => $reimbursePhotos,
            'kabupatenKota' => $kabupatenKota,
            'managerName' => $managerName,
            'printedAt' => format_tanggal_id($nowTz, true),
            'printedDateOnly' => format_tanggal_id_lengkap($nowTz),
        ]));
    }

    public function expensePhoto(Request $request, OperationalExpense $expense, string $type, string $photo, StbPublicReportService $reportService)
    {
        $rawPhotos = $type === 'reimburse'
            ? (array) ($expense->reimburse_photos ?? [])
            : (array) ($expense->photos ?? []);

        return $reportService->streamPhotoByIndex($rawPhotos, $photo, $request->boolean('download'));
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

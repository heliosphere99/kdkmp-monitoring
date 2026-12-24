<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStbShareRequest;
use App\Models\SarprasAsset;
use App\Models\SarprasCategory;
use App\Models\SarprasFuelLog;
use App\Models\SarprasHandover;
use App\Models\SarprasHandoverItem;
use App\Models\SarprasIncident;
use App\Models\UtilityAccount;
use App\Models\UtilityLog;
use App\Services\ActivityLogger;
use App\Services\HybridMediaService;
use App\Services\SarprasAssetExcelService;
use App\Services\SarprasService;
use App\Services\StbPublicReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SarprasController extends Controller
{
    public function index(Request $request, SarprasService $sarpras)
    {
        $tab = $request->query('tab', 'aset');
        if (! in_array($tab, ['aset', 'kejadian', 'utilitas', 'bbm', 'penerimaan'], true)) {
            $tab = 'aset';
        }

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $monthYm = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan', ''))
            ? (string) $request->query('bulan')
            : now($tz)->format('Y-m');

        $hasExplicitStart = $request->query->has('start_date');
        $hasExplicitEnd = $request->query->has('end_date');
        $rawStart = trim((string) $request->query('start_date', ''));
        $rawEnd = trim((string) $request->query('end_date', ''));
        $startDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawStart) ? $rawStart : '';
        $endDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawEnd) ? $rawEnd : '';

        // Tab 3, 4 & 5 default ke Bulan Ini bila belum memilih rentang maupun Semua Waktu
        if (in_array($tab, ['utilitas', 'bbm', 'penerimaan'], true) && ! $hasExplicitStart && ! $hasExplicitEnd && ! $request->boolean('all_time')) {
            $monthStartObj = Carbon::createFromFormat('Y-m', $monthYm, $tz)->startOfMonth();
            $startDate = $monthStartObj->toDateString();
            $endDate = $monthStartObj->copy()->endOfMonth()->toDateString();
        }
        if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $periodLabel = match (true) {
            $startDate === '' && $endDate === '' => 'Semua Waktu',
            $startDate !== '' && $endDate !== '' && $startDate === $endDate => format_tanggal_id($startDate),
            $startDate !== '' && $endDate !== '' => format_tanggal_id($startDate).' — '.format_tanggal_id($endDate),
            $startDate !== '' => 'Mulai '.format_tanggal_id($startDate),
            default => 's/d '.format_tanggal_id($endDate),
        };

        $categories = SarprasCategory::withCount('assets')
            ->orderByDesc('is_vehicle')
            ->orderBy('nama')
            ->get();
        $activeCategories = $categories->where('is_active', true)->values();

        $allAssets = SarprasAsset::with('category')->orderBy('nama_aset')->get();
        $vehicleAssets = $allAssets->filter(fn (SarprasAsset $a) => (bool) $a->category?->is_vehicle)->values();

        $assets = null;
        $assetSummary = null;
        $incidents = null;
        $incidentSummary = null;
        $incidentSharePayloads = [];
        $utilityAccounts = collect();
        $electricAccounts = collect();
        $utilityLogs = null;
        $utilitySummary = null;
        $fuelLogs = null;
        $fuelSummary = null;
        $fuelTypes = collect();
        $latestOdoMap = [];
        $handovers = null;
        $handoverSummary = null;
        $handoverSharePayloads = [];

        if ($tab === 'aset') {
            $query = SarprasAsset::with('category', 'creator')->withCount(['incidents', 'fuelLogs']);
            if ($q !== '') {
                $query->where(function ($sub) use ($q) {
                    $sub->where('kode_aset', 'like', "%{$q}%")
                        ->orWhere('nama_aset', 'like', "%{$q}%")
                        ->orWhere('merk_tipe', 'like', "%{$q}%")
                        ->orWhere('nomor_seri_atau_plat', 'like', "%{$q}%")
                        ->orWhere('lokasi_penempatan', 'like', "%{$q}%")
                        ->orWhere('penanggung_jawab', 'like', "%{$q}%");
                });
            }
            if ($catId = $request->query('category_id')) {
                $query->where('category_id', (int) $catId);
            }
            if ($kondisi = $request->query('kondisi')) {
                $query->where('kondisi_saat_ini', $kondisi);
            }
            if ($sumber = $request->query('sumber')) {
                $query->where('sumber_perolehan', $sumber);
            }
            $assetSummary = $sarpras->buildAssetSummary($query);
            $assets = $query->latest('id')->paginate($perPage)->withQueryString();
        } elseif ($tab === 'kejadian') {
            $query = SarprasIncident::with(['asset.category', 'reporter', 'handler']);
            if ($startDate !== '') {
                $query->where('tanggal_kejadian', '>=', Carbon::parse($startDate, $tz)->startOfDay()->toDateTimeString());
            }
            if ($endDate !== '') {
                $query->where('tanggal_kejadian', '<=', Carbon::parse($endDate, $tz)->endOfDay()->toDateTimeString());
            }
            if ($q !== '') {
                $query->where(function ($sub) use ($q) {
                    $sub->where('kode_laporan', 'like', "%{$q}%")
                        ->orWhere('identitas_unit', 'like', "%{$q}%")
                        ->orWhere('bagian_atau_lokasi', 'like', "%{$q}%")
                        ->orWhere('deskripsi_kejadian', 'like', "%{$q}%")
                        ->orWhereHas('asset', fn ($a) => $a->where('nama_aset', 'like', "%{$q}%")->orWhere('kode_aset', 'like', "%{$q}%"));
                });
            }
            if ($cakupan = $request->query('cakupan')) {
                $query->where('cakupan_laporan', $cakupan);
            }
            if ($prioritas = $request->query('prioritas')) {
                $query->where('prioritas', $prioritas);
            }
            if ($status = $request->query('status')) {
                $query->where('status_penanganan', $status);
            }
            $incidentSummary = $sarpras->buildIncidentSummary($query);
            $incidents = $query->latest('tanggal_kejadian')->latest('id')->paginate($perPage)->withQueryString();

            foreach ($incidents as $inc) {
                $incidentSharePayloads[(string) $inc->id] = $sarpras->incidentShareModalPayload($inc);
            }
        } elseif ($tab === 'utilitas') {
            $utilityAccounts = UtilityAccount::with(['linkedElectricAccount', 'creator'])
                ->withCount('logs')
                ->orderBy('utility_type')
                ->orderBy('nama_akun')
                ->get();
            $electricAccounts = $utilityAccounts->whereIn('utility_type', ['listrik_prabayar', 'listrik_pascabayar'])->where('is_active', true)->values();

            $logQuery = UtilityLog::with(['account', 'creator', 'expense']);
            if ($startDate !== '') {
                $logQuery->where('tanggal_transaksi', '>=', Carbon::parse($startDate, $tz)->startOfDay()->toDateTimeString());
            }
            if ($endDate !== '') {
                $logQuery->where('tanggal_transaksi', '<=', Carbon::parse($endDate, $tz)->endOfDay()->toDateTimeString());
            }
            if ($q !== '') {
                $logQuery->where(function ($sub) use ($q) {
                    $sub->where('kode_voucher_atau_paket', 'like', "%{$q}%")
                        ->orWhere('pemberi_voucher', 'like', "%{$q}%")
                        ->orWhere('catatan', 'like', "%{$q}%")
                        ->orWhereHas('account', fn ($a) => $a->where('nama_akun', 'like', "%{$q}%")->orWhere('nomor_pelanggan_atau_meter', 'like', "%{$q}%"));
                });
            }
            if ($accId = $request->query('account_id')) {
                $logQuery->where('utility_account_id', (int) $accId);
            }
            if ($uType = $request->query('utility_type')) {
                $logQuery->whereHas('account', fn ($a) => $a->where('utility_type', $uType));
            }
            if ($sumberBiaya = $request->query('sumber_biaya')) {
                $logQuery->where('sumber_biaya', $sumberBiaya);
            }
            $utilitySummary = $sarpras->buildUtilitySummaryForRange($startDate ?: null, $endDate ?: null, $tz, $logQuery);
            $utilityLogs = $logQuery->latest('tanggal_transaksi')->latest('id')->paginate($perPage)->withQueryString();
        } elseif ($tab === 'bbm') {
            $vehicleKey = trim((string) $request->query('vehicle_key', ''));
            $vehicleId = $request->filled('asset_id') ? (int) $request->query('asset_id') : null;
            $filterPlat = null;
            if ($vehicleKey !== '' && str_contains($vehicleKey, '|')) {
                [$kAssetId, $kPlat] = explode('|', $vehicleKey, 2);
                $vehicleId = ctype_digit($kAssetId) ? (int) $kAssetId : null;
                $filterPlat = trim($kPlat) !== '' ? trim($kPlat) : null;
            }
            $fuelTypes = SarprasFuelLog::query()->distinct()->orderBy('jenis_bbm')->pluck('jenis_bbm')->filter()->values();
            if ($fuelTypes->isEmpty()) {
                $fuelTypes = collect(['Pertalite', 'Pertamax', 'Bio Solar', 'Dexlite', 'Pertamina Dex']);
            }

            $fuelQuery = SarprasFuelLog::with(['asset.category', 'creator', 'expense']);
            if ($startDate !== '') {
                $fuelQuery->where('tanggal_isi', '>=', Carbon::parse($startDate, $tz)->startOfDay()->toDateTimeString());
            }
            if ($endDate !== '') {
                $fuelQuery->where('tanggal_isi', '<=', Carbon::parse($endDate, $tz)->endOfDay()->toDateTimeString());
            }
            if ($vehicleId) {
                $fuelQuery->where('asset_id', $vehicleId);
            }
            if ($filterPlat !== null) {
                $fuelQuery->where('plat_nomor', $filterPlat);
            }
            if ($jenisBbm = trim((string) $request->query('jenis_bbm', ''))) {
                $fuelQuery->where('jenis_bbm', $jenisBbm);
            }
            if ($q !== '') {
                $fuelQuery->where(function ($sub) use ($q) {
                    $sub->where('keperluan', 'like', "%{$q}%")
                        ->orWhere('plat_nomor', 'like', "%{$q}%")
                        ->orWhere('jenis_bbm', 'like', "%{$q}%")
                        ->orWhere('spbu_lokasi', 'like', "%{$q}%")
                        ->orWhere('petugas_nama', 'like', "%{$q}%")
                        ->orWhereHas('asset', fn ($a) => $a->where('nama_aset', 'like', "%{$q}%")->orWhere('nomor_seri_atau_plat', 'like', "%{$q}%"));
                });
            }
            if ($sumberBiaya = $request->query('sumber_biaya')) {
                $fuelQuery->where('sumber_biaya', $sumberBiaya);
            }
            $fuelSummary = $sarpras->buildFuelSummaryForRange($startDate ?: null, $endDate ?: null, $tz, $vehicleId, $fuelQuery, $filterPlat);
            $fuelLogs = $fuelQuery->latest('tanggal_isi')->latest('id')->paginate($perPage)->withQueryString();

            // Peta odometer terakhir per unit (asset_id|plat_nomor)
            foreach ($vehicleAssets as $va) {
                $plates = $va->effectivePlates();
                if ($plates === []) {
                    $latest = SarprasFuelLog::where('asset_id', $va->id)
                        ->whereNotNull('odometer_km')
                        ->latest('tanggal_isi')
                        ->latest('id')
                        ->value('odometer_km');
                    $latestOdoMap[$va->id.'|'] = $latest !== null ? (int) $latest : null;
                } else {
                    foreach ($plates as $pl) {
                        $latest = SarprasFuelLog::where('asset_id', $va->id)
                            ->where('plat_nomor', $pl)
                            ->whereNotNull('odometer_km')
                            ->latest('tanggal_isi')
                            ->latest('id')
                            ->value('odometer_km');
                        $latestOdoMap[$va->id.'|'.$pl] = $latest !== null ? (int) $latest : null;
                    }
                }
            }
        } elseif ($tab === 'penerimaan') {
            $handoverQuery = SarprasHandover::with(['items.asset.category', 'creator']);
            if ($startDate !== '') {
                $handoverQuery->whereDate('tanggal_serah_terima', '>=', $startDate);
            }
            if ($endDate !== '') {
                $handoverQuery->whereDate('tanggal_serah_terima', '<=', $endDate);
            }
            if ($jenis = $request->query('jenis')) {
                if (in_array($jenis, ['penerimaan', 'pengambilan'], true)) {
                    $handoverQuery->where('jenis_aktivitas', $jenis);
                }
            }
            if ($statusQc = $request->query('status_qc')) {
                if (in_array($statusQc, ['belum_qc', 'sudah_qc'], true)) {
                    $handoverQuery->where('status_qc', $statusQc);
                }
            }
            if ($q !== '') {
                $handoverQuery->where(function ($sub) use ($q) {
                    $sub->where('nomor_dokumen', 'like', "%{$q}%")
                        ->orWhere('nomor_referensi', 'like', "%{$q}%")
                        ->orWhere('perusahaan_pengirim', 'like', "%{$q}%")
                        ->orWhere('nama_kurir', 'like', "%{$q}%")
                        ->orWhere('nama_penerima', 'like', "%{$q}%")
                        ->orWhere('plat_kendaraan_pengantar', 'like', "%{$q}%")
                        ->orWhere('asal_pengambilan', 'like', "%{$q}%")
                        ->orWhereHas('items', fn ($i) => $i->where('nama_aset_snapshot', 'like', "%{$q}%")
                            ->orWhere('kode_aset_snapshot', 'like', "%{$q}%")
                            ->orWhere('identitas_unit', 'like', "%{$q}%"));
                });
            }
            $handoverSummary = $sarpras->buildHandoverSummary($handoverQuery);
            $handovers = $handoverQuery->latest('tanggal_serah_terima')->latest('id')->paginate($perPage)->withQueryString();

            foreach ($handovers as $hv) {
                $handoverSharePayloads[(string) $hv->id] = $sarpras->handoverShareModalPayload($hv);
            }
        }

        $nextAssetCode = $sarpras->generateNextAssetCode();
        $nextIncidentCode = $sarpras->generateNextIncidentCode();
        $nextHandoverNumber = $sarpras->generateNextHandoverNumber();

        return view('sarpras.index', compact(
            'tab',
            'tz',
            'monthYm',
            'startDate',
            'endDate',
            'periodLabel',
            'categories',
            'activeCategories',
            'allAssets',
            'vehicleAssets',
            'assets',
            'assetSummary',
            'incidents',
            'incidentSummary',
            'incidentSharePayloads',
            'utilityAccounts',
            'electricAccounts',
            'utilityLogs',
            'utilitySummary',
            'fuelLogs',
            'fuelSummary',
            'fuelTypes',
            'latestOdoMap',
            'handovers',
            'handoverSummary',
            'handoverSharePayloads',
            'nextAssetCode',
            'nextIncidentCode',
            'nextHandoverNumber'
        ));
    }

    // ==================== TAB 1: KATEGORI & ASET ====================

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', 'unique:sarpras_categories,nama'],
            'is_vehicle' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $cat = SarprasCategory::create([
            'nama' => trim($data['nama']),
            'is_vehicle' => $request->boolean('is_vehicle'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        ActivityLogger::log('TAMBAH_KATEGORI_SARPRAS', 'SARPRAS', "Menambah kategori SARPRAS: {$cat->nama}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'aset'])->with('success', "Kategori SARPRAS '{$cat->nama}' berhasil ditambahkan.");
    }

    public function updateCategory(Request $request, SarprasCategory $category)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', Rule::unique('sarpras_categories', 'nama')->ignore($category->id)],
            'is_vehicle' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category->update([
            'nama' => trim($data['nama']),
            'is_vehicle' => $request->boolean('is_vehicle'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        ActivityLogger::log('EDIT_KATEGORI_SARPRAS', 'SARPRAS', "Memperbarui kategori SARPRAS: {$category->nama}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'aset'])->with('success', "Kategori '{$category->nama}' diperbarui.");
    }

    public function destroyCategory(Request $request, SarprasCategory $category)
    {
        $usedCount = $category->assets()->count();
        if ($usedCount > 0) {
            $msg = "Kategori '{$category->nama}' masih dipakai oleh {$usedCount} aset SARPRAS sehingga tidak dapat dihapus. Nonaktifkan saja bila tidak ingin dipakai lagi.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $nama = $category->nama;
        $category->delete();

        ActivityLogger::log('HAPUS_KATEGORI_SARPRAS', 'SARPRAS', "Menghapus kategori SARPRAS: {$nama}", $request->user(), $request);

        return back()->with('success', "Kategori '{$nama}' berhasil dihapus.");
    }

    public function storeAsset(Request $request, HybridMediaService $media)
    {
        $data = $this->validateAsset($request, null);
        $photos = $media->processUploaderItems([], $request->input('photos', []), 'sarpras_assets', "Aset {$data['kode_aset']}", 5, true);

        $asset = SarprasAsset::create([
            'kode_aset' => strtoupper(trim($data['kode_aset'])),
            'category_id' => $data['category_id'],
            'nama_aset' => trim($data['nama_aset']),
            'tipe_aset' => $data['tipe_aset'],
            'qty' => $data['resolved_qty'],
            'merk_tipe' => trim((string) ($data['merk_tipe'] ?? '')) ?: null,
            'nomor_seri_atau_plat' => $data['resolved_serial'],
            'plat_nomor_list' => $data['resolved_plate_list'],
            'lokasi_penempatan' => trim((string) ($data['lokasi_penempatan'] ?? '')) ?: null,
            'penanggung_jawab' => trim((string) ($data['penanggung_jawab'] ?? '')) ?: null,
            'sumber_perolehan' => $data['sumber_perolehan'],
            'tanggal_perolehan' => $data['tanggal_perolehan'] ?? null,
            'nilai_perolehan' => $data['nilai_perolehan'] ?? null,
            'kondisi_saat_ini' => $data['kondisi_saat_ini'],
            'photos' => $photos,
            'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
            'created_by' => $request->user()->id,
        ]);

        ActivityLogger::log('TAMBAH_ASET_SARPRAS', 'SARPRAS', "Mencatat aset {$asset->kode_aset} — {$asset->nama_aset}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'aset'])->with('success', "Aset {$asset->kode_aset} ({$asset->nama_aset}) berhasil dicatat.");
    }

    public function updateAsset(Request $request, SarprasAsset $asset, HybridMediaService $media)
    {
        $data = $this->validateAsset($request, $asset);
        $photos = $media->processUploaderItems($asset->photos ?? [], $request->input('photos', []), 'sarpras_assets', "Aset {$data['kode_aset']}", 5, true);

        $asset->update([
            'kode_aset' => strtoupper(trim($data['kode_aset'])),
            'category_id' => $data['category_id'],
            'nama_aset' => trim($data['nama_aset']),
            'tipe_aset' => $data['tipe_aset'],
            'qty' => $data['resolved_qty'],
            'merk_tipe' => trim((string) ($data['merk_tipe'] ?? '')) ?: null,
            'nomor_seri_atau_plat' => $data['resolved_serial'],
            'plat_nomor_list' => $data['resolved_plate_list'],
            'lokasi_penempatan' => trim((string) ($data['lokasi_penempatan'] ?? '')) ?: null,
            'penanggung_jawab' => trim((string) ($data['penanggung_jawab'] ?? '')) ?: null,
            'sumber_perolehan' => $data['sumber_perolehan'],
            'tanggal_perolehan' => $data['tanggal_perolehan'] ?? null,
            'nilai_perolehan' => $data['nilai_perolehan'] ?? null,
            'kondisi_saat_ini' => $data['kondisi_saat_ini'],
            'photos' => $photos,
            'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
        ]);

        ActivityLogger::log('EDIT_ASET_SARPRAS', 'SARPRAS', "Memperbarui aset {$asset->kode_aset} — {$asset->nama_aset}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'aset'])->with('success', "Aset {$asset->kode_aset} berhasil diperbarui.");
    }

    public function destroyAsset(Request $request, SarprasAsset $asset)
    {
        $incCount = $asset->incidents()->count();
        $fuelCount = $asset->fuelLogs()->count();
        if ($incCount > 0 || $fuelCount > 0) {
            $msg = "Aset '{$asset->nama_aset}' ({$asset->kode_aset}) tidak dapat dihapus karena masih memiliki riwayat ({$incCount} laporan kejadian, {$fuelCount} riwayat BBM). Ubah kondisinya menjadi 'Dihapuskan' jika sudah tidak dipakai.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $kode = $asset->kode_aset;
        $this->cleanupLocalAssetPhotos($asset);
        $asset->delete();

        ActivityLogger::log('HAPUS_ASET_SARPRAS', 'SARPRAS', "Menghapus aset {$kode}", $request->user(), $request);

        return back()->with('success', "Aset {$kode} berhasil dihapus.");
    }

    public function bulkDestroyAssets(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'exists:sarpras_assets,id'],
        ], [
            'ids.required' => 'Pilih minimal 1 aset SARPRAS untuk dihapus.',
            'ids.min' => 'Pilih minimal 1 aset SARPRAS untuk dihapus.',
        ]);

        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $assets = SarprasAsset::withCount(['incidents', 'fuelLogs'])
            ->whereIn('id', $ids)
            ->orderBy('kode_aset')
            ->get();

        $deletedCodes = [];
        $skippedItems = [];

        foreach ($assets as $asset) {
            $reasons = [];
            if ((int) $asset->incidents_count > 0) {
                $reasons[] = "masih memiliki {$asset->incidents_count} laporan kejadian";
            }
            if ((int) $asset->fuel_logs_count > 0) {
                $reasons[] = "masih memiliki {$asset->fuel_logs_count} log BBM";
            }

            if ($reasons !== []) {
                $skippedItems[] = [
                    'id' => $asset->id,
                    'kode_aset' => $asset->kode_aset,
                    'nama_aset' => $asset->nama_aset,
                    'reason' => implode(' dan ', $reasons),
                ];
                continue;
            }

            $deletedCodes[] = "{$asset->kode_aset} ({$asset->nama_aset})";
            $this->cleanupLocalAssetPhotos($asset);
            $asset->delete();
        }

        $deletedCount = count($deletedCodes);
        $skippedCount = count($skippedItems);

        if ($deletedCount > 0) {
            $sample = implode(', ', array_slice($deletedCodes, 0, 5)).($deletedCount > 5 ? ' dll.' : '');
            ActivityLogger::log('HAPUS_MASSAL_ASET_SARPRAS', 'SARPRAS', "Hapus massal {$deletedCount} aset SARPRAS: {$sample}", $request->user(), $request);
        }

        if ($deletedCount > 0 && $skippedCount > 0) {
            $message = "{$deletedCount} aset berhasil dihapus, {$skippedCount} aset dilewati karena masih memiliki riwayat.";
        } elseif ($deletedCount === 0) {
            $message = "Tidak ada aset yang dihapus. {$skippedCount} aset dipilih masih memiliki riwayat.";
        } else {
            $message = "{$deletedCount} aset berhasil dihapus.";
        }

        return response()->json([
            'ok' => true,
            'deleted_count' => $deletedCount,
            'skipped_count' => $skippedCount,
            'skipped_items' => $skippedItems,
            'message' => $message,
        ]);
    }

    private function cleanupLocalAssetPhotos(SarprasAsset $asset): void
    {
        foreach ((array) ($asset->photos ?? []) as $photo) {
            $local = is_array($photo) ? (string) ($photo['local_path'] ?? '') : (is_string($photo) ? $photo : '');
            $normalized = ltrim(str_replace('\\', '/', trim($local)), '/');
            if ($normalized !== '' && ! str_contains($normalized, '..') && str_starts_with($normalized, 'uploads/')) {
                $abs = public_path($normalized);
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }
    }

    public function exportAssets(Request $request, SarprasAssetExcelService $excel)
    {
        $spreadsheet = $excel->buildExportSpreadsheet($request);
        $path = $excel->writeSpreadsheetToTempFile($spreadsheet, 'sarpras_aset_export');
        $filename = 'data_aset_sarpras_'.date('Ymd_His').'.xlsx';

        ActivityLogger::log('EXPORT_ASET_SARPRAS', 'SARPRAS', "Mengunduh export Excel data aset SARPRAS ({$filename})", $request->user(), $request);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function downloadAssetTemplate(SarprasAssetExcelService $excel)
    {
        $spreadsheet = $excel->buildBlankTemplateSpreadsheet();
        $path = $excel->writeSpreadsheetToTempFile($spreadsheet, 'template_kosong_sarpras');

        return response()->download($path, 'template_kosong_aset_sarpras.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function downloadKemenkopTemplate(SarprasAssetExcelService $excel)
    {
        $spreadsheet = $excel->buildKemenkop70TemplateSpreadsheet();
        $path = $excel->writeSpreadsheetToTempFile($spreadsheet, 'template_verval_kemenkop_70');

        return response()->download($path, 'template_verval_kemenkop_70_subitem_sarpras.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function previewAssetImport(Request $request, SarprasAssetExcelService $excel)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'file.mimes' => 'Format file harus .xlsx.',
            'file.max' => 'Ukuran file Excel maksimal 5 MB.',
        ]);

        try {
            $preview = $excel->parseAndValidateUpload($request->file('file'));
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Gagal membaca file Excel: '.$e->getMessage(),
            ], 422);
        }

        $token = Str::uuid()->toString();
        $preview['user_id'] = $request->user()->id;
        $preview['created_at'] = now()->toIso8601String();

        $dir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($dir);
        File::put($dir."/sarpras_preview_{$token}.json", json_encode($preview, JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok' => true,
            'token' => $token,
            'filename' => $preview['filename'],
            'summary' => $preview['summary'],
            'rows' => $preview['rows'],
        ]);
    }

    public function commitAssetImport(Request $request, SarprasAssetExcelService $excel)
    {
        $validated = $request->validate([
            'token' => ['required', 'uuid'],
            'skip_errors' => ['nullable', 'boolean'],
        ]);

        $previewPath = storage_path("app/temp_exports/sarpras_preview_{$validated['token']}.json");
        if (! File::exists($previewPath)) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi preview import sudah kedaluwarsa. Silakan unggah ulang file Excel.',
            ], 422);
        }

        $preview = json_decode((string) File::get($previewPath), true);
        if (! is_array($preview) || (int) ($preview['user_id'] ?? 0) !== (int) $request->user()->id) {
            return response()->json([
                'ok' => false,
                'message' => 'Token sesi preview tidak valid untuk akun Anda.',
            ], 403);
        }

        try {
            $result = $excel->commitPreview($preview, (bool) ($validated['skip_errors'] ?? true), $request->user());
            File::delete($previewPath);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        ActivityLogger::log(
            'IMPORT_ASET_SARPRAS',
            'SARPRAS',
            "Import Excel Aset SARPRAS ({$preview['filename']}): {$result['inserted']} baru, {$result['updated']} update, {$result['skipped']} dilewati.",
            $request->user(),
            $request
        );

        return response()->json([
            'ok' => true,
            'result' => $result,
            'log_filename' => $result['log_filename'],
            'log_url' => $result['log_url'],
            'message' => "Import Aset SARPRAS selesai: {$result['inserted']} baru, {$result['updated']} diperbarui, {$result['skipped']} dilewati.",
        ]);
    }

    public function downloadImportLog(string $filename)
    {
        abort_unless(preg_match('/^[A-Za-z0-9_.-]+\.txt$/', $filename) === 1, 404);
        $path = SarprasAssetExcelService::logDirectory().'/'.$filename;
        abort_unless(File::exists($path), 404, 'File log import tidak ditemukan.');

        return response()->download($path, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function validateAsset(Request $request, ?SarprasAsset $existing): array
    {
        $kodeInput = strtoupper(trim((string) $request->input('kode_aset', '')));
        $request->merge(['kode_aset' => $kodeInput]);

        $validated = $request->validate([
            'kode_aset' => [
                'required',
                'string',
                'max:60',
                Rule::unique('sarpras_assets', 'kode_aset')->ignore($existing?->id),
            ],
            'category_id' => ['required', 'exists:sarpras_categories,id'],
            'nama_aset' => ['required', 'string', 'max:180'],
            'tipe_aset' => ['required', 'in:unit,massal'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'merk_tipe' => ['nullable', 'string', 'max:150'],
            'nomor_seri_atau_plat' => ['nullable', 'string', 'max:100'],
            'plat_nomor_list' => ['nullable', 'array'],
            'plat_nomor_list.*' => ['nullable', 'string', 'max:40'],
            'plat_belum_ada' => ['nullable', 'array'],
            'lokasi_penempatan' => ['nullable', 'string', 'max:160'],
            'penanggung_jawab' => ['nullable', 'string', 'max:120'],
            'sumber_perolehan' => ['required', Rule::in(SarprasAsset::SOURCES)],
            'tanggal_perolehan' => ['nullable', 'date'],
            'nilai_perolehan' => ['nullable', 'numeric', 'min:0'],
            'kondisi_saat_ini' => ['required', Rule::in(SarprasAsset::CONDITIONS)],
            'photos' => ['nullable', 'array', 'max:5'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $qty = $validated['tipe_aset'] === 'unit' ? 1 : max(1, (int) ($validated['qty'] ?? 1));
        $category = SarprasCategory::find($validated['category_id']);
        $isVehicle = (bool) ($category?->is_vehicle);

        if ($isVehicle) {
            $rawPlates = $request->input('plat_nomor_list');
            $belumAdaFlags = (array) $request->input('plat_belum_ada', []);
            $plates = [];
            $errors = [];

            if (is_array($rawPlates) || ! empty($belumAdaFlags)) {
                $rawPlatesArr = is_array($rawPlates) ? array_values($rawPlates) : [];
                $seen = [];
                for ($i = 0; $i < $qty; $i++) {
                    $isNoPlate = ! empty($belumAdaFlags[$i]) && (string) $belumAdaFlags[$i] !== '0' && $belumAdaFlags[$i] !== false;
                    $val = $isNoPlate
                        ? SarprasAsset::NO_PLATE_LABEL
                        : SarprasAsset::normalizePlate($rawPlatesArr[$i] ?? '');

                    if ($val === '') {
                        $errors["plat_nomor_list.{$i}"] = 'Plat nomor Unit '.($i + 1).' wajib diisi atau centang "Belum ada plat".';
                        continue;
                    }
                    if ($val !== SarprasAsset::NO_PLATE_LABEL) {
                        if (isset($seen[$val])) {
                            $errors["plat_nomor_list.{$i}"] = "Plat nomor '{$val}' duplikat dengan Unit ".($seen[$val] + 1).'.';
                            continue;
                        }
                        $seen[$val] = $i;
                    }
                    $plates[] = $val;
                }
            } elseif (trim((string) ($validated['nomor_seri_atau_plat'] ?? '')) !== '') {
                $parts = preg_split('/[;,]+/', (string) $validated['nomor_seri_atau_plat']) ?: [(string) $validated['nomor_seri_atau_plat']];
                $seen = [];
                foreach (array_values($parts) as $idx => $p) {
                    $norm = SarprasAsset::normalizePlate($p);
                    if ($norm === '') {
                        continue;
                    }
                    if ($norm !== SarprasAsset::NO_PLATE_LABEL && isset($seen[$norm])) {
                        $errors["plat_nomor_list.{$idx}"] = "Plat nomor '{$norm}' duplikat.";
                        continue;
                    }
                    $seen[$norm] = $idx;
                    $plates[] = $norm;
                }
            } else {
                // Backward-compatible: bila API/test lama tidak mengirim plat untuk kendaraan tunggal, izinkan kosong hanya jika memang tidak ada input array
                $plates = [];
            }

            if ($errors !== []) {
                throw \Illuminate\Validation\ValidationException::withMessages($errors);
            }

            $validated['resolved_qty'] = $qty;
            $validated['resolved_plate_list'] = $plates !== [] ? $plates : null;
            $validated['resolved_serial'] = $plates !== [] ? \Illuminate\Support\Str::limit(implode(', ', $plates), 100, '') : null;
        } else {
            $validated['resolved_qty'] = $qty;
            $validated['resolved_plate_list'] = null;
            $validated['resolved_serial'] = trim((string) ($validated['nomor_seri_atau_plat'] ?? '')) ?: null;
        }

        return $validated;
    }

    // ==================== TAB 2: KEJADIAN, KERUSAKAN & BENCANA ====================

    public function storeIncident(Request $request, HybridMediaService $media, SarprasService $sarpras)
    {
        $data = $this->validateIncident($request, null);

        $photosBefore = $media->processUploaderItems([], $request->input('photos_before', []), 'sarpras_incidents', "Kejadian {$data['kode_laporan']} (Sebelum)", 5, true);
        $photosAfter = $media->processUploaderItems([], $request->input('photos_after', []), 'sarpras_incidents', "Kejadian {$data['kode_laporan']} (Sesudah)", 5, true);

        $incident = DB::transaction(function () use ($request, $data, $photosBefore, $photosAfter, $sarpras) {
            $isAssetScope = $data['cakupan_laporan'] === 'aset_sarpras';
            $inc = SarprasIncident::create([
                'kode_laporan' => strtoupper(trim($data['kode_laporan'])),
                'cakupan_laporan' => $data['cakupan_laporan'],
                'asset_id' => $isAssetScope ? ($data['asset_id'] ?? null) : ($data['asset_id'] ?? null),
                'identitas_unit' => trim((string) ($data['identitas_unit'] ?? '')) ?: null,
                'bagian_atau_lokasi' => trim((string) ($data['bagian_atau_lokasi'] ?? '')) ?: null,
                'tanggal_kejadian' => $data['tanggal_kejadian'],
                'jenis_kejadian' => $data['jenis_kejadian'],
                'prioritas' => $data['prioritas'],
                'dampak_operasional' => $data['dampak_operasional'],
                'pihak_terkait' => trim((string) ($data['pihak_terkait'] ?? '')) ?: null,
                'deskripsi_kejadian' => trim($data['deskripsi_kejadian']),
                'status_penanganan' => $data['status_penanganan'],
                'tindakan_perbaikan' => trim((string) ($data['tindakan_perbaikan'] ?? '')) ?: null,
                'tanggal_selesai' => in_array($data['status_penanganan'], ['Selesai', 'Dihapuskan'], true)
                    ? (($data['tanggal_selesai'] ?? null) ?: now())
                    : (($data['tanggal_selesai'] ?? null) ?: null),
                'estimasi_kerugian' => $data['estimasi_kerugian'] ?? null,
                'biaya_perbaikan' => $data['biaya_perbaikan'] ?? null,
                'photos_before' => $photosBefore,
                'photos_after' => $photosAfter,
                'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
                'reported_by' => $request->user()->id,
                'handled_by' => $data['status_penanganan'] !== 'Dilaporkan' ? $request->user()->id : null,
            ]);

            $sarpras->syncAssetConditionFromIncident($inc);

            return $inc;
        });

        ActivityLogger::log('LAPOR_KEJADIAN_SARPRAS', 'SARPRAS', "Mencatat laporan kejadian {$incident->kode_laporan} ({$incident->objectTitle()})", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'kejadian'])->with('success', "Laporan kejadian {$incident->kode_laporan} berhasil dicatat.");
    }

    public function updateIncident(Request $request, SarprasIncident $incident, HybridMediaService $media, SarprasService $sarpras)
    {
        $data = $this->validateIncident($request, $incident);

        $photosBefore = $media->processUploaderItems($incident->photos_before ?? [], $request->input('photos_before', []), 'sarpras_incidents', "Kejadian {$data['kode_laporan']} (Sebelum)", 5, true);
        $photosAfter = $media->processUploaderItems($incident->photos_after ?? [], $request->input('photos_after', []), 'sarpras_incidents', "Kejadian {$data['kode_laporan']} (Sesudah)", 5, true);

        DB::transaction(function () use ($request, $incident, $data, $photosBefore, $photosAfter, $sarpras) {
            $incident->update([
                'kode_laporan' => strtoupper(trim($data['kode_laporan'])),
                'cakupan_laporan' => $data['cakupan_laporan'],
                'asset_id' => ($data['asset_id'] ?? null) ?: null,
                'identitas_unit' => trim((string) ($data['identitas_unit'] ?? '')) ?: null,
                'bagian_atau_lokasi' => trim((string) ($data['bagian_atau_lokasi'] ?? '')) ?: null,
                'tanggal_kejadian' => $data['tanggal_kejadian'],
                'jenis_kejadian' => $data['jenis_kejadian'],
                'prioritas' => $data['prioritas'],
                'dampak_operasional' => $data['dampak_operasional'],
                'pihak_terkait' => trim((string) ($data['pihak_terkait'] ?? '')) ?: null,
                'deskripsi_kejadian' => trim($data['deskripsi_kejadian']),
                'status_penanganan' => $data['status_penanganan'],
                'tindakan_perbaikan' => trim((string) ($data['tindakan_perbaikan'] ?? '')) ?: null,
                'tanggal_selesai' => in_array($data['status_penanganan'], ['Selesai', 'Dihapuskan'], true)
                    ? (($data['tanggal_selesai'] ?? null) ?: ($incident->tanggal_selesai ?? now()))
                    : (($data['tanggal_selesai'] ?? null) ?: null),
                'estimasi_kerugian' => $data['estimasi_kerugian'] ?? null,
                'biaya_perbaikan' => $data['biaya_perbaikan'] ?? null,
                'photos_before' => $photosBefore,
                'photos_after' => $photosAfter,
                'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
                'handled_by' => $incident->handled_by ?: ($data['status_penanganan'] !== 'Dilaporkan' ? $request->user()->id : null),
            ]);

            $sarpras->syncAssetConditionFromIncident($incident->fresh());
        });

        ActivityLogger::log('EDIT_KEJADIAN_SARPRAS', 'SARPRAS', "Memperbarui laporan kejadian {$incident->kode_laporan}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'kejadian'])->with('success', "Laporan {$incident->kode_laporan} berhasil diperbarui.");
    }

    public function destroyIncident(Request $request, SarprasIncident $incident)
    {
        $kode = $incident->kode_laporan;
        $incident->delete();

        ActivityLogger::log('HAPUS_KEJADIAN_SARPRAS', 'SARPRAS', "Menghapus laporan kejadian {$kode}", $request->user(), $request);

        return back()->with('success', "Laporan kejadian {$kode} dihapus.");
    }

    public function incidentPdf(SarprasIncident $incident, SarprasService $sarpras)
    {
        $data = $sarpras->buildIncidentReport($incident, null);

        return view('sarpras.kejadian-pdf', $data);
    }

    public function incidentPhoto(Request $request, SarprasIncident $incident, string $photo, SarprasService $sarpras, StbPublicReportService $reportService)
    {
        [$groupList, $idxStr] = $sarpras->resolveIncidentPhotoPayload($incident, $photo);

        return $reportService->streamPhotoByIndex($groupList, $idxStr, $request->boolean('download'));
    }

    public function saveIncidentShareLink(SaveStbShareRequest $request, SarprasIncident $incident, SarprasService $sarpras)
    {
        $validated = $request->validated();
        $action = (string) ($validated['action_mode'] ?? 'save');
        $hadToken = $incident->getShareToken() !== null;

        $updated = $sarpras->updateIncidentShareSettings($incident, $validated, $action);

        $logMsg = $action === 'regenerate' || ! $hadToken
            ? "Membuat link publik kejadian {$updated->kode_laporan}"
            : "Memperbarui pengaturan link publik kejadian {$updated->kode_laporan}";
        ActivityLogger::log('SHARE_KEJADIAN_SARPRAS', 'SARPRAS', $logMsg, $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => $action === 'regenerate'
                ? 'Link publik Berita Acara baru berhasil dibuat dan link lama dinonaktifkan.'
                : 'Pengaturan link publik Berita Acara Kejadian berhasil disimpan.',
            'share' => $sarpras->incidentShareModalPayload($updated),
        ]);
    }

    public function revokeIncidentShareLink(Request $request, SarprasIncident $incident, SarprasService $sarpras)
    {
        $updated = $sarpras->revokeIncidentShareLink($incident);
        ActivityLogger::log('REVOKE_SHARE_KEJADIAN', 'SARPRAS', "Mencabut link publik kejadian {$updated->kode_laporan}", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Link publik Berita Acara {$updated->kode_laporan} berhasil dicabut dan dikunci.",
            'share' => $sarpras->incidentShareModalPayload($updated),
        ]);
    }

    private function validateIncident(Request $request, ?SarprasIncident $existing): array
    {
        $kodeInput = strtoupper(trim((string) $request->input('kode_laporan', '')));
        $request->merge(['kode_laporan' => $kodeInput]);

        $validated = $request->validate([
            'kode_laporan' => [
                'required',
                'string',
                'max:60',
                Rule::unique('sarpras_incidents', 'kode_laporan')->ignore($existing?->id),
            ],
            'cakupan_laporan' => ['required', Rule::in(array_keys(SarprasIncident::SCOPES))],
            'asset_id' => ['nullable', 'required_if:cakupan_laporan,aset_sarpras', 'exists:sarpras_assets,id'],
            'identitas_unit' => ['nullable', 'string', 'max:200'],
            'bagian_atau_lokasi' => ['nullable', 'string', 'max:180'],
            'tanggal_kejadian' => ['required', 'date'],
            'jenis_kejadian' => ['required', Rule::in(SarprasIncident::TYPES)],
            'prioritas' => ['required', Rule::in(array_keys(SarprasIncident::PRIORITIES))],
            'dampak_operasional' => ['required', Rule::in(array_keys(SarprasIncident::IMPACTS))],
            'pihak_terkait' => ['nullable', 'string', 'max:180'],
            'deskripsi_kejadian' => ['required', 'string', 'max:2000'],
            'status_penanganan' => ['required', Rule::in(SarprasIncident::STATUSES)],
            'tindakan_perbaikan' => ['nullable', 'string', 'max:2000'],
            'tanggal_selesai' => ['nullable', 'date'],
            'estimasi_kerugian' => ['nullable', 'numeric', 'min:0'],
            'biaya_perbaikan' => ['nullable', 'numeric', 'min:0'],
            'photos_before' => ['nullable', 'array', 'max:5'],
            'photos_after' => ['nullable', 'array', 'max:5'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'asset_id.required_if' => 'Pilih aset SARPRAS yang terdampak jika cakupan laporan adalah Aset SARPRAS Terdata.',
        ]);

        if (! empty($validated['asset_id'])) {
            $asset = SarprasAsset::with('category')->find($validated['asset_id']);
            if ($asset && $asset->category?->is_vehicle) {
                $plates = $asset->effectivePlates();
                $inputUnit = SarprasAsset::normalizePlate($validated['identitas_unit'] ?? '');
                if (count($plates) === 1) {
                    $validated['identitas_unit'] = $plates[0];
                } elseif (count($plates) > 1) {
                    $keepHistorical = $existing
                        && (int) $existing->asset_id === (int) $asset->id
                        && $inputUnit === SarprasAsset::normalizePlate($existing->identitas_unit);
                    if ($inputUnit === '') {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'identitas_unit' => 'Pilih unit plat nomor kendaraan yang terdampak.',
                        ]);
                    }
                    if (! $keepHistorical && ! in_array($inputUnit, $plates, true)) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'identitas_unit' => "Plat nomor '{$inputUnit}' tidak terdaftar pada unit kendaraan ini.",
                        ]);
                    }
                    $validated['identitas_unit'] = $inputUnit;
                }
                // Jika aset kendaraan belum memiliki daftar plat, biarkan identitas_unit sebagai teks bebas apa adanya
            }
        }

        return $validated;
    }

    // ==================== TAB 3: LISTRIK, WI-FI & AIR ====================

    public function storeUtilityAccount(Request $request)
    {
        $data = $this->validateUtilityAccount($request);
        $acc = UtilityAccount::create(array_merge($data, [
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'created_by' => $request->user()->id,
        ]));

        ActivityLogger::log('TAMBAH_AKUN_UTILITAS', 'SARPRAS', "Menambah akun utilitas: {$acc->nama_akun}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'utilitas'])->with('success', "Akun utilitas '{$acc->nama_akun}' berhasil disimpan.");
    }

    public function updateUtilityAccount(Request $request, UtilityAccount $account)
    {
        $data = $this->validateUtilityAccount($request, $account);
        if ((int) ($data['linked_utility_account_id'] ?? 0) === (int) $account->id) {
            $data['linked_utility_account_id'] = null;
        }
        $account->update(array_merge($data, [
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]));

        ActivityLogger::log('EDIT_AKUN_UTILITAS', 'SARPRAS', "Memperbarui akun utilitas: {$account->nama_akun}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'utilitas'])->with('success', "Akun utilitas '{$account->nama_akun}' diperbarui.");
    }

    public function destroyUtilityAccount(Request $request, UtilityAccount $account)
    {
        $logsCount = $account->logs()->count();
        $linkedCount = UtilityAccount::where('linked_utility_account_id', $account->id)->count();
        if ($logsCount > 0 || $linkedCount > 0) {
            $msg = "Akun '{$account->nama_akun}' tidak dapat dihapus karena masih memiliki {$logsCount} riwayat transaksi atau ditautkan ke {$linkedCount} akun pompa sumur.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $nama = $account->nama_akun;
        $account->delete();

        return back()->with('success', "Akun utilitas '{$nama}' dihapus.");
    }

    private function validateUtilityAccount(Request $request, ?UtilityAccount $existing = null): array
    {
        return $request->validate([
            'utility_type' => ['required', Rule::in(array_keys(UtilityAccount::TYPES))],
            'nama_akun' => ['required', 'string', 'max:150'],
            'nomor_pelanggan_atau_meter' => ['nullable', 'string', 'max:100'],
            'daya_atau_paket' => ['nullable', 'string', 'max:100'],
            'linked_utility_account_id' => ['nullable', 'exists:utility_accounts,id'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);
    }

    public function storeUtilityLog(Request $request, HybridMediaService $media, SarprasService $sarpras)
    {
        $data = $this->validateUtilityLog($request);
        $photos = $media->processUploaderItems([], $request->input('photo_struk', []), 'sarpras_utilitas', "Struk Utilitas {$data['tanggal_transaksi']}", 2, true);

        $log = DB::transaction(function () use ($request, $data, $photos, $sarpras) {
            $log = UtilityLog::create(array_merge($data, [
                'photo_struk' => $photos,
                'created_by' => $request->user()->id,
            ]));

            $sarpras->syncUtilityLogToExpense($log, $request->user()->id, $request->user()->name);

            return $log;
        });

        ActivityLogger::log('CATAT_UTILITAS_SARPRAS', 'SARPRAS', "Mencatat transaksi utilitas {$log->account?->nama_akun}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'utilitas'])->with('success', 'Catatan utilitas berhasil disimpan dan disinkronkan ke Pengeluaran Operasional.');
    }

    public function updateUtilityLog(Request $request, UtilityLog $utilityLog, HybridMediaService $media, SarprasService $sarpras)
    {
        $data = $this->validateUtilityLog($request);
        if ($data['kode_token'] === null && ! empty($utilityLog->kode_token)) {
            $data['kode_token'] = $utilityLog->kode_token;
        }
        $photos = $media->processUploaderItems($utilityLog->photo_struk ?? [], $request->input('photo_struk', []), 'sarpras_utilitas', "Update Struk Utilitas {$data['tanggal_transaksi']}", 2, true);

        DB::transaction(function () use ($request, $utilityLog, $data, $photos, $sarpras) {
            $utilityLog->update(array_merge($data, [
                'photo_struk' => $photos,
            ]));

            $sarpras->syncUtilityLogToExpense($utilityLog->fresh(), $request->user()->id, $request->user()->name);
        });

        ActivityLogger::log('EDIT_UTILITAS_SARPRAS', 'SARPRAS', "Memperbarui transaksi utilitas #{$utilityLog->id}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'utilitas'])->with('success', 'Catatan utilitas & entri Pengeluaran Operasional berhasil diperbarui.');
    }

    public function destroyUtilityLog(Request $request, UtilityLog $utilityLog, SarprasService $sarpras)
    {
        DB::transaction(function () use ($utilityLog, $sarpras) {
            $expenseId = $utilityLog->expense_id;
            $id = $utilityLog->id;
            $utilityLog->delete();
            $sarpras->deleteLinkedExpense($expenseId, 'utility_log', $id);
        });

        ActivityLogger::log('HAPUS_UTILITAS_SARPRAS', 'SARPRAS', "Menghapus transaksi utilitas #{$utilityLog->id}", $request->user(), $request);

        return back()->with('success', 'Catatan utilitas dan baris sinkronisasi di Operasional berhasil dihapus.');
    }

    private function validateUtilityLog(Request $request): array
    {
        $sumber = (string) $request->input('sumber_biaya', 'kas_sendiri');
        $isKas = $sumber === 'kas_sendiri';

        $data = $request->validate([
            'utility_account_id' => ['required', 'exists:utility_accounts,id'],
            'tanggal_transaksi' => ['required', 'date'],
            'periode_bulan' => ['nullable', 'string', 'max:20'],
            'sumber_biaya' => ['required', 'in:kas_sendiri,voucher_bantuan'],
            'nominal_bayar' => [$isKas ? 'required' : 'nullable', 'numeric', $isKas ? 'min:1' : 'min:0'],
            'biaya_admin' => ['nullable', 'numeric', 'min:0'],
            'nominal_nilai_voucher' => ['nullable', 'numeric', 'min:0'],
            'pemberi_voucher' => ['nullable', 'string', 'max:120'],
            'jumlah_kwh' => ['nullable', 'numeric', 'min:0'],
            'kode_token' => ['nullable', 'string', 'max:80'],
            'meter_sebelum' => ['nullable', 'numeric', 'min:0'],
            'meter_sesudah' => ['nullable', 'numeric', 'min:0'],
            'kode_voucher_atau_paket' => ['nullable', 'string', 'max:120'],
            'masa_aktif_sampai' => ['nullable', 'date'],
            'meter_m3_sebelum' => ['nullable', 'numeric', 'min:0'],
            'meter_m3_sesudah' => ['nullable', 'numeric', 'min:0'],
            'pemakaian_m3' => ['nullable', 'numeric', 'min:0'],
            'photo_struk' => ['nullable', 'array', 'max:2'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'photo_struk.max' => 'Foto struk utilitas maksimal 2 foto.',
        ]);

        $mBefore = isset($data['meter_m3_sebelum']) && $data['meter_m3_sebelum'] !== '' ? (float) $data['meter_m3_sebelum'] : null;
        $mAfter = isset($data['meter_m3_sesudah']) && $data['meter_m3_sesudah'] !== '' ? (float) $data['meter_m3_sesudah'] : null;
        $pemakaian = isset($data['pemakaian_m3']) && $data['pemakaian_m3'] !== ''
            ? (float) $data['pemakaian_m3']
            : (($mBefore !== null && $mAfter !== null && $mAfter >= $mBefore) ? round($mAfter - $mBefore, 2) : null);

        return [
            'utility_account_id' => $data['utility_account_id'],
            'tanggal_transaksi' => $data['tanggal_transaksi'],
            'periode_bulan' => trim((string) ($data['periode_bulan'] ?? '')) ?: null,
            'sumber_biaya' => $sumber,
            'nominal_bayar' => $isKas ? (float) $data['nominal_bayar'] : 0.0,
            'biaya_admin' => $isKas ? (float) ($data['biaya_admin'] ?? 0) : 0.0,
            'nominal_nilai_voucher' => ! $isKas && isset($data['nominal_nilai_voucher']) && $data['nominal_nilai_voucher'] !== ''
                ? (float) $data['nominal_nilai_voucher']
                : null,
            'pemberi_voucher' => ! $isKas ? (trim((string) ($data['pemberi_voucher'] ?? '')) ?: null) : null,
            'jumlah_kwh' => isset($data['jumlah_kwh']) && $data['jumlah_kwh'] !== '' ? (float) $data['jumlah_kwh'] : null,
            'kode_token' => trim((string) ($data['kode_token'] ?? '')) ?: null,
            'meter_sebelum' => isset($data['meter_sebelum']) && $data['meter_sebelum'] !== '' ? (float) $data['meter_sebelum'] : null,
            'meter_sesudah' => isset($data['meter_sesudah']) && $data['meter_sesudah'] !== '' ? (float) $data['meter_sesudah'] : null,
            'kode_voucher_atau_paket' => trim((string) ($data['kode_voucher_atau_paket'] ?? '')) ?: null,
            'masa_aktif_sampai' => ($data['masa_aktif_sampai'] ?? null) ?: null,
            'meter_m3_sebelum' => $mBefore,
            'meter_m3_sesudah' => $mAfter,
            'pemakaian_m3' => $pemakaian,
            'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
        ];
    }

    // ==================== TAB 4: BBM KENDARAAN ====================

    public function storeFuelLog(Request $request, HybridMediaService $media, SarprasService $sarpras)
    {
        [$data, $odoWarning] = $this->validateFuelLog($request, null);
        $photos = $media->processUploaderItems([], $request->input('photo_struk', []), 'sarpras_bbm', "Struk BBM {$data['tanggal_isi']}", 2, true);

        $fuelLog = DB::transaction(function () use ($request, $data, $photos, $sarpras) {
            $fl = SarprasFuelLog::create(array_merge($data, [
                'photo_struk' => $photos,
                'created_by' => $request->user()->id,
            ]));

            $sarpras->syncFuelLogToExpense($fl, $request->user()->id);

            return $fl;
        });

        ActivityLogger::log('CATAT_BBM_SARPRAS', 'SARPRAS', "Mencatat pengisian BBM {$fuelLog->jenis_bbm} ({$fuelLog->liter} L) untuk {$fuelLog->asset?->nama_aset}", $request->user(), $request);

        $redirect = redirect()->route('sarpras.index', ['tab' => 'bbm'])
            ->with('success', 'Pengisian BBM berhasil dicatat & disinkronkan ke Pengeluaran Operasional.');
        if ($odoWarning !== null) {
            $redirect->with('warning', $odoWarning);
        }

        return $redirect;
    }

    public function updateFuelLog(Request $request, SarprasFuelLog $fuelLog, HybridMediaService $media, SarprasService $sarpras)
    {
        [$data, $odoWarning] = $this->validateFuelLog($request, $fuelLog);
        $photos = $media->processUploaderItems($fuelLog->photo_struk ?? [], $request->input('photo_struk', []), 'sarpras_bbm', "Update Struk BBM {$data['tanggal_isi']}", 2, true);

        DB::transaction(function () use ($request, $fuelLog, $data, $photos, $sarpras) {
            $fuelLog->update(array_merge($data, [
                'photo_struk' => $photos,
            ]));

            $sarpras->syncFuelLogToExpense($fuelLog->fresh(), $request->user()->id);
        });

        ActivityLogger::log('EDIT_BBM_SARPRAS', 'SARPRAS', "Memperbarui pengisian BBM #{$fuelLog->id}", $request->user(), $request);

        $redirect = redirect()->route('sarpras.index', ['tab' => 'bbm'])
            ->with('success', 'Catatan BBM & entri Pengeluaran Operasional berhasil diperbarui.');
        if ($odoWarning !== null) {
            $redirect->with('warning', $odoWarning);
        }

        return $redirect;
    }

    public function destroyFuelLog(Request $request, SarprasFuelLog $fuelLog, SarprasService $sarpras)
    {
        DB::transaction(function () use ($fuelLog, $sarpras) {
            $expenseId = $fuelLog->expense_id;
            $id = $fuelLog->id;
            $fuelLog->delete();
            $sarpras->deleteLinkedExpense($expenseId, 'fuel_log', $id);
        });

        ActivityLogger::log('HAPUS_BBM_SARPRAS', 'SARPRAS', "Menghapus pengisian BBM #{$fuelLog->id}", $request->user(), $request);

        return back()->with('success', 'Catatan BBM dan baris sinkronisasi di Operasional berhasil dihapus.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function validateFuelLog(Request $request, ?SarprasFuelLog $existing): array
    {
        $sumber = (string) $request->input('sumber_biaya', 'kas_sendiri');
        $isKas = $sumber === 'kas_sendiri';

        $data = $request->validate([
            'asset_id' => [
                'required',
                'exists:sarpras_assets,id',
                function ($attribute, $value, $fail) {
                    $asset = SarprasAsset::with('category')->find($value);
                    if (! $asset || ! $asset->category?->is_vehicle) {
                        $fail('Aset yang dipilih bukan kategori Kendaraan (is_vehicle = true).');
                    }
                },
            ],
            'plat_nomor' => ['nullable', 'string', 'max:30'],
            'tanggal_isi' => ['required', 'date'],
            'jenis_bbm' => ['required', 'string', 'max:60'],
            'keperluan' => ['required', 'string', 'max:255'],
            'liter' => ['required', 'numeric', 'min:0.01'],
            'total_biaya' => [$isKas ? 'required' : 'nullable', 'numeric', $isKas ? 'min:1' : 'min:0'],
            'odometer_km' => ['nullable', 'integer', 'min:0'],
            'spbu_lokasi' => ['nullable', 'string', 'max:150'],
            'petugas_nama' => ['required', 'string', 'max:120'],
            'metode_bayar' => ['required', 'in:Tunai,QRIS,Transfer'],
            'sumber_biaya' => ['required', 'in:kas_sendiri,voucher_bantuan'],
            'nominal_nilai_voucher' => ['nullable', 'numeric', 'min:0'],
            'pemberi_voucher' => ['nullable', 'string', 'max:120'],
            'photo_struk' => ['nullable', 'array', 'max:2'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'photo_struk.max' => 'Foto struk BBM maksimal 2 foto.',
        ]);

        $vehicle = SarprasAsset::with('category')->findOrFail($data['asset_id']);
        $plates = $vehicle->effectivePlates();
        $resolvedPlat = SarprasAsset::normalizePlate($data['plat_nomor'] ?? '');
        if (count($plates) === 1) {
            $resolvedPlat = $plates[0];
        } elseif (count($plates) > 1) {
            $keepHistorical = $existing
                && (int) $existing->asset_id === (int) $vehicle->id
                && $resolvedPlat !== ''
                && $resolvedPlat === SarprasAsset::normalizePlate($existing->plat_nomor);
            if ($resolvedPlat === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'plat_nomor' => 'Pilih plat nomor unit kendaraan yang diisi BBM.',
                ]);
            }
            if (! $keepHistorical && ! in_array($resolvedPlat, $plates, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'plat_nomor' => "Plat nomor '{$resolvedPlat}' tidak terdaftar pada kendaraan ini.",
                ]);
            }
        }
        $resolvedPlatFinal = $resolvedPlat !== '' ? mb_substr($resolvedPlat, 0, 30) : null;

        $liter = (float) $data['liter'];
        $totalBiaya = $isKas ? (float) $data['total_biaya'] : 0.0;
        $hargaPerLiter = ($liter > 0 && $totalBiaya > 0) ? round($totalBiaya / $liter, 2) : 0.0;

        $odoKm = isset($data['odometer_km']) && $data['odometer_km'] !== '' ? (int) $data['odometer_km'] : null;
        $odoWarning = null;
        if ($odoKm !== null) {
            $prevOdo = SarprasFuelLog::where('asset_id', $data['asset_id'])
                ->when($resolvedPlatFinal !== null, fn ($q) => $q->where('plat_nomor', $resolvedPlatFinal))
                ->whereNotNull('odometer_km')
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                ->orderByDesc('tanggal_isi')
                ->orderByDesc('id')
                ->value('odometer_km');
            if ($prevOdo !== null && $odoKm < (int) $prevOdo) {
                $unitDesc = $resolvedPlatFinal ? " ({$resolvedPlatFinal})" : '';
                $odoWarning = "Peringatan Odometer: Angka odometer yang diinput (".number_format($odoKm, 0, ',', '.')." km) lebih kecil dari riwayat terakhir kendaraan ini{$unitDesc} (".number_format((int) $prevOdo, 0, ',', '.')." km).";
            }
        }

        return [[
            'asset_id' => (int) $data['asset_id'],
            'plat_nomor' => $resolvedPlatFinal,
            'tanggal_isi' => $data['tanggal_isi'],
            'jenis_bbm' => trim($data['jenis_bbm']),
            'keperluan' => trim($data['keperluan']),
            'liter' => $liter,
            'total_biaya' => $totalBiaya,
            'harga_per_liter' => $hargaPerLiter,
            'odometer_km' => $odoKm,
            'spbu_lokasi' => trim((string) ($data['spbu_lokasi'] ?? '')) ?: null,
            'petugas_nama' => trim($data['petugas_nama']),
            'metode_bayar' => $data['metode_bayar'],
            'sumber_biaya' => $sumber,
            'nominal_nilai_voucher' => ! $isKas && isset($data['nominal_nilai_voucher']) && $data['nominal_nilai_voucher'] !== ''
                ? (float) $data['nominal_nilai_voucher']
                : null,
            'pemberi_voucher' => ! $isKas ? (trim((string) ($data['pemberi_voucher'] ?? '')) ?: null) : null,
            'catatan' => trim((string) ($data['catatan'] ?? '')) ?: null,
        ], $odoWarning];
    }

    // ==================== TAB 5: BERITA ACARA PENERIMAAN / PENGAMBILAN SARPRAS ====================

    public function storeHandover(Request $request, HybridMediaService $media, SarprasService $sarpras)
    {
        [$headerData, $itemsData] = $this->validateHandover($request, null, $sarpras);

        $photos = $media->processUploaderItems([], $request->input('photos', []), 'sarpras_handovers', "BAST {$headerData['nomor_dokumen']}", 5, true);

        $handover = DB::transaction(function () use ($request, $headerData, $itemsData, $photos, $sarpras) {
            $hv = SarprasHandover::create(array_merge($headerData, [
                'photos' => $photos,
                'created_by' => $request->user()->id,
            ]));

            foreach ($itemsData as $itemRow) {
                $hv->items()->create($itemRow);
            }

            return $sarpras->ensureHandoverPublicToken($hv, 3);
        });

        ActivityLogger::log('TAMBAH_BAST_SARPRAS', 'SARPRAS', "Mencatat Berita Acara {$handover->nomor_dokumen} ({$handover->activityShortLabel()} — {$handover->perusahaan_pengirim})", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'penerimaan'])
            ->with('success', "Berita Acara {$handover->nomor_dokumen} berhasil disimpan (data Buku Induk Aset tidak berubah).");
    }

    public function updateHandover(Request $request, SarprasHandover $handover, HybridMediaService $media, SarprasService $sarpras)
    {
        [$headerData, $itemsData] = $this->validateHandover($request, $handover, $sarpras);

        $photos = $media->processUploaderItems($handover->photos ?? [], $request->input('photos', []), 'sarpras_handovers', "BAST {$headerData['nomor_dokumen']}", 5, true);

        DB::transaction(function () use ($handover, $headerData, $itemsData, $photos) {
            $handover->update(array_merge($headerData, [
                'photos' => $photos,
            ]));

            $handover->items()->delete();
            foreach ($itemsData as $itemRow) {
                $handover->items()->create($itemRow);
            }
        });

        ActivityLogger::log('EDIT_BAST_SARPRAS', 'SARPRAS', "Memperbarui Berita Acara {$handover->nomor_dokumen}", $request->user(), $request);

        return redirect()->route('sarpras.index', ['tab' => 'penerimaan'])
            ->with('success', "Berita Acara {$handover->nomor_dokumen} berhasil diperbarui.");
    }

    public function destroyHandover(Request $request, SarprasHandover $handover)
    {
        $nomor = $handover->nomor_dokumen;
        foreach ((array) ($handover->photos ?? []) as $photo) {
            $local = is_array($photo) ? (string) ($photo['local_path'] ?? '') : (is_string($photo) ? $photo : '');
            $normalized = ltrim(str_replace('\\', '/', trim($local)), '/');
            if ($normalized !== '' && ! str_contains($normalized, '..') && str_starts_with($normalized, 'uploads/')) {
                $abs = public_path($normalized);
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }
        $handover->delete();

        ActivityLogger::log('HAPUS_BAST_SARPRAS', 'SARPRAS', "Menghapus Berita Acara {$nomor}", $request->user(), $request);

        return back()->with('success', "Berita Acara {$nomor} berhasil dihapus.");
    }

    public function handoverPdf(SarprasHandover $handover, SarprasService $sarpras)
    {
        $data = $sarpras->buildHandoverReport($handover, null);

        return view('sarpras.penerimaan-pdf', $data);
    }

    public function handoverPhoto(Request $request, SarprasHandover $handover, string $photo, StbPublicReportService $reportService)
    {
        return $reportService->streamPhotoByIndex((array) ($handover->photos ?? []), $photo, $request->boolean('download'));
    }

    public function saveHandoverShareLink(SaveStbShareRequest $request, SarprasHandover $handover, SarprasService $sarpras)
    {
        $validated = $request->validated();
        $action = (string) ($validated['action_mode'] ?? 'save');
        $hadToken = $handover->getShareToken() !== null;

        $updated = $sarpras->updateHandoverShareSettings($handover, $validated, $action);

        $logMsg = $action === 'regenerate' || ! $hadToken
            ? "Membuat link publik BAST SARPRAS {$updated->nomor_dokumen}"
            : "Memperbarui pengaturan link publik BAST SARPRAS {$updated->nomor_dokumen}";
        ActivityLogger::log('SHARE_BAST_SARPRAS', 'SARPRAS', $logMsg, $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => $action === 'regenerate'
                ? 'Link publik Berita Acara baru berhasil dibuat dan link lama dinonaktifkan.'
                : 'Pengaturan link publik Berita Acara berhasil disimpan.',
            'share' => $sarpras->handoverShareModalPayload($updated),
        ]);
    }

    public function revokeHandoverShareLink(Request $request, SarprasHandover $handover, SarprasService $sarpras)
    {
        $updated = $sarpras->revokeHandoverShareLink($handover);
        ActivityLogger::log('REVOKE_SHARE_BAST_SARPRAS', 'SARPRAS', "Mencabut link publik BAST SARPRAS {$updated->nomor_dokumen}", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Link publik BAST {$updated->nomor_dokumen} berhasil dicabut.",
            'share' => $sarpras->handoverShareModalPayload($updated),
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}
     */
    private function validateHandover(Request $request, ?SarprasHandover $existing, SarprasService $sarpras): array
    {
        $data = $request->validate([
            'nomor_dokumen' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('sarpras_handovers', 'nomor_dokumen')->ignore($existing?->id),
            ],
            'jenis_aktivitas' => ['required', 'in:penerimaan,pengambilan'],
            'tanggal_serah_terima' => ['required', 'date'],
            'jam_wib' => ['required', 'string', 'max:10', 'regex:/^\d{1,2}:\d{2}$/'],
            'nomor_referensi' => ['nullable', 'string', 'max:120'],
            'perusahaan_pengirim' => ['required', 'string', 'max:180'],
            'asal_pengambilan' => ['nullable', 'string', 'max:200'],
            'plat_kendaraan_pengantar' => ['nullable', 'string', 'max:30'],
            'nama_kurir' => ['required', 'string', 'max:140'],
            'wa_kurir' => ['required', 'string', 'max:25'],
            'nama_penerima' => ['required', 'string', 'max:140'],
            'jabatan_penerima' => ['nullable', 'string', 'max:120'],
            'wa_penerima' => ['required', 'string', 'max:25'],
            'keterangan' => ['nullable', 'string', 'max:3000'],
            'status_qc' => ['nullable', 'in:belum_qc,sudah_qc'],
            'tanggal_qc' => ['nullable', 'date'],
            'nama_pemeriksa_qc' => ['nullable', 'string', 'max:140'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.asset_id' => ['required', 'integer', 'exists:sarpras_assets,id'],
            'items.*.identitas_unit' => ['nullable', 'string', 'max:120'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.kondisi' => ['required', Rule::in(array_keys(SarprasHandoverItem::CONDITIONS))],
            'items.*.catatan_item' => ['nullable', 'string', 'max:255'],
        ], [
            'jenis_aktivitas.required' => 'Pilih jenis aktivitas (Penerimaan atau Pengambilan).',
            'tanggal_serah_terima.required' => 'Tanggal serah terima wajib diisi.',
            'jam_wib.required' => 'Jam serah terima (WIB) wajib diisi.',
            'jam_wib.regex' => 'Format jam harus HH:MM (contoh 13:30).',
            'perusahaan_pengirim.required' => 'Nama perusahaan pengirim / vendor wajib diisi.',
            'nama_kurir.required' => 'Nama kurir / pengantar wajib diisi.',
            'wa_kurir.required' => 'Nomor WA kurir wajib diisi.',
            'nama_penerima.required' => 'Nama penerima wajib diisi.',
            'wa_penerima.required' => 'Nomor WA penerima wajib diisi.',
            'items.required' => 'Tambahkan minimal 1 barang SARPRAS ke dalam Berita Acara.',
            'items.min' => 'Tambahkan minimal 1 barang SARPRAS ke dalam Berita Acara.',
            'items.*.asset_id.required' => 'Aset SARPRAS pada setiap baris wajib dipilih.',
            'items.*.qty.min' => 'Qty barang minimal 1.',
        ]);

        $rawNomor = strtoupper(trim((string) ($data['nomor_dokumen'] ?? '')));
        $nomorDokumen = $rawNomor !== ''
            ? $rawNomor
            : ($existing?->nomor_dokumen ?: $sarpras->generateNextHandoverNumber($data['tanggal_serah_terima']));

        $assetIds = collect($data['items'])->pluck('asset_id')->map(fn ($id) => (int) $id)->unique()->all();
        $assetsMap = SarprasAsset::with('category')->whereIn('id', $assetIds)->get()->keyBy('id');

        $existingItemKeys = [];
        if ($existing) {
            foreach ($existing->items as $oldIt) {
                $existingItemKeys[$oldIt->asset_id.'|'.SarprasAsset::normalizePlate($oldIt->identitas_unit)] = true;
            }
        }

        $seenNonVehicle = [];
        $seenVehicleCombos = [];
        $preparedItems = [];
        $errors = [];

        foreach (array_values($data['items']) as $idx => $row) {
            $assetId = (int) $row['asset_id'];
            /** @var SarprasAsset|null $asset */
            $asset = $assetsMap->get($assetId);
            if (! $asset) {
                $errors["items.{$idx}.asset_id"] = 'Aset SARPRAS tidak ditemukan.';
                continue;
            }

            $isVehicle = (bool) ($asset->category?->is_vehicle);
            $rawUnit = trim((string) ($row['identitas_unit'] ?? ''));

            if ($isVehicle) {
                $plates = $asset->effectivePlates();
                $normUnit = $plates !== [] ? SarprasAsset::normalizePlate($rawUnit) : $rawUnit;

                if (count($plates) === 1) {
                    $normUnit = $plates[0];
                } elseif (count($plates) > 1) {
                    if ($normUnit === '') {
                        $errors["items.{$idx}.identitas_unit"] = "Pilih plat nomor unit untuk kendaraan '{$asset->nama_aset}'.";
                        continue;
                    }
                    $comboHistKey = $assetId.'|'.$normUnit;
                    if (! isset($existingItemKeys[$comboHistKey]) && ! in_array($normUnit, $plates, true)) {
                        $errors["items.{$idx}.identitas_unit"] = "Plat nomor '{$normUnit}' tidak terdaftar pada '{$asset->nama_aset}'.";
                        continue;
                    }
                }

                $comboKey = $assetId.'|'.strtoupper($normUnit);
                if (isset($seenVehicleCombos[$comboKey])) {
                    $unitLabel = $normUnit !== '' ? " ({$normUnit})" : '';
                    $errors["items.{$idx}.identitas_unit"] = "Duplikat: '{$asset->nama_aset}'{$unitLabel} sudah ada di daftar barang.";
                    continue;
                }
                $seenVehicleCombos[$comboKey] = true;
                $finalUnit = $normUnit !== '' ? mb_substr($normUnit, 0, 120) : null;
            } else {
                if (isset($seenNonVehicle[$assetId])) {
                    $errors["items.{$idx}.asset_id"] = "Duplikat: '{$asset->nama_aset}' ({$asset->kode_aset}) sudah ada di daftar barang. Aset non-kendaraan hanya boleh 1 baris per dokumen.";
                    continue;
                }
                $seenNonVehicle[$assetId] = true;
                $finalUnit = $rawUnit !== '' ? mb_substr($rawUnit, 0, 120) : null;
            }

            $preparedItems[] = [
                'asset_id' => $asset->id,
                'kode_aset_snapshot' => (string) $asset->kode_aset,
                'nama_aset_snapshot' => (string) $asset->nama_aset,
                'identitas_unit' => $finalUnit,
                'qty' => (int) $row['qty'],
                'kondisi' => (string) $row['kondisi'],
                'catatan_item' => trim((string) ($row['catatan_item'] ?? '')) ?: null,
            ];
        }

        $statusQc = (string) ($data['status_qc'] ?? 'belum_qc');
        if (! in_array($statusQc, ['belum_qc', 'sudah_qc'], true)) {
            $statusQc = 'belum_qc';
        }

        if ($statusQc === 'sudah_qc') {
            foreach ($preparedItems as $idx => $pi) {
                if ($pi['kondisi'] === 'belum_qc') {
                    $errors["items.{$idx}.kondisi"] = "Barang '{$pi['nama_aset_snapshot']}' masih berstatus 'Belum di-QC'. Tentukan kondisi akhirnya sebelum menyimpan status Sudah di-QC.";
                }
            }
        }

        if ($errors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $tanggalQc = null;
        $namaPemeriksaQc = null;
        if ($statusQc === 'sudah_qc') {
            $rawTglQc = trim((string) ($data['tanggal_qc'] ?? ''));
            $tanggalQc = $rawTglQc !== ''
                ? Carbon::parse($rawTglQc, $tz)
                : ($existing?->tanggal_qc ?? now($tz));
            $namaPemeriksaQc = trim((string) ($data['nama_pemeriksa_qc'] ?? ''))
                ?: ($existing?->nama_pemeriksa_qc ?: (string) ($request->user()?->name ?? ''));
        }

        // Simpan nomor WA sebagai teks murni (jaga angka 0 di depan, hilangkan hanya karakter spasi/simbol tak perlu kecuali +)
        $cleanWa = static function (string $val): string {
            $trimmed = trim($val);
            $cleaned = preg_replace('/[^\d+]/', '', $trimmed) ?: '';

            return mb_substr($cleaned !== '' ? $cleaned : $trimmed, 0, 25);
        };

        $platPengantarRaw = trim((string) ($data['plat_kendaraan_pengantar'] ?? ''));
        $platPengantar = $platPengantarRaw !== '' ? SarprasAsset::normalizePlate($platPengantarRaw) : null;

        $header = [
            'nomor_dokumen' => $nomorDokumen,
            'jenis_aktivitas' => $data['jenis_aktivitas'],
            'tanggal_serah_terima' => $data['tanggal_serah_terima'],
            'jam_wib' => trim($data['jam_wib']),
            'nomor_referensi' => trim((string) ($data['nomor_referensi'] ?? '')) ?: null,
            'perusahaan_pengirim' => trim($data['perusahaan_pengirim']),
            'asal_pengambilan' => $data['jenis_aktivitas'] === 'pengambilan'
                ? (trim((string) ($data['asal_pengambilan'] ?? '')) ?: null)
                : null,
            'plat_kendaraan_pengantar' => $platPengantar,
            'nama_kurir' => trim($data['nama_kurir']),
            'wa_kurir' => $cleanWa($data['wa_kurir']),
            'nama_penerima' => trim($data['nama_penerima']),
            'jabatan_penerima' => trim((string) ($data['jabatan_penerima'] ?? '')) ?: null,
            'wa_penerima' => $cleanWa($data['wa_penerima']),
            'keterangan' => trim((string) ($data['keterangan'] ?? '')) ?: null,
            'status_qc' => $statusQc,
            'tanggal_qc' => $tanggalQc,
            'nama_pemeriksa_qc' => $namaPemeriksaQc,
        ];

        return [$header, $preparedItems];
    }
}

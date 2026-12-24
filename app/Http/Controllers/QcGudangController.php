<?php

namespace App\Http\Controllers;

use App\Exports\ExpiredBatchExport;
use App\Http\Requests\SaveStbShareRequest;
use App\Http\Requests\StoreProductBatchRequest;
use App\Models\GasCirculationLog;
use App\Models\GasCylinderBalance;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\QcInspection;
use App\Models\QcReturToSaleLog;
use App\Models\ReturnItem;
use App\Models\SaleItem;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\WaTemplate;
use App\Services\ActivityLogger;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\QrService;
use App\Services\StbPublicReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QcGudangController extends Controller
{
    public function index(Request $request, StbPublicReportService $reportService)
    {
        $tab = $request->query('tab', 'qc');
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $pendingStbs = null;
        $pendingTotalCount = 0;
        $qcQ = trim((string) $request->query('qc_q', ''));
        $inspections = null;
        $products = null;
        $batches = null;
        $batchStats = null;
        $returns = null;
        $gasBalances = null;
        $gasLogs = null;

        $timezone = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $thresholdDays = max(1, (int) kdkmp_setting('expired_threshold_days', 30));
        $nextBatchCode = ProductBatch::generateNextBatchCode();
        $categories = Product::categoryNames(false);

        $suppliers = Supplier::where('is_active', true)->orderBy('nama')->get();
        $allProducts = Product::with('unit')->where('is_active', true)->orderBy('nama')->get();
        $waReturTemplates = WaTemplate::where('is_active', true)->whereIn('kategori', ['retur', 'umum'])->get();

        $qcSharePayloads = [];
        if ($tab === 'qc') {
            $qcPerPage = in_array((int) $request->query('qc_per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('qc_per_page', 10) : 10;

            $pendingTotalCount = Stb::where('qc_status', 'pending')->count();

            $pendingQuery = Stb::with(['supplier', 'items.product.unit'])
                ->where('qc_status', 'pending');

            if ($qcQ !== '') {
                $pendingQuery->where(function (Builder $sub) use ($qcQ) {
                    $sub->where('no_stb', 'like', "%{$qcQ}%")
                        ->orWhere('no_do', 'like', "%{$qcQ}%")
                        ->orWhere('no_po', 'like', "%{$qcQ}%")
                        ->orWhereHas('supplier', fn (Builder $s) => $s->where('nama', 'like', "%{$qcQ}%"));
                });
            }

            $pendingStbs = (clone $pendingQuery)
                ->latest('tanggal_terima')
                ->paginate($qcPerPage, ['*'], 'qc_page')
                ->withQueryString();

            if ($pendingStbs->isEmpty() && $pendingStbs->currentPage() > 1 && $pendingStbs->total() > 0) {
                $pendingStbs = $pendingQuery
                    ->latest('tanggal_terima')
                    ->paginate($qcPerPage, ['*'], 'qc_page', $pendingStbs->lastPage())
                    ->withQueryString();
            }

            $insQuery = QcInspection::with(['stb.supplier', 'inspector']);
            if ($q !== '') {
                $insQuery->whereHas('stb', fn ($s) => $s->where('no_stb', 'like', "%{$q}%"));
            }
            $inspections = $insQuery->latest('inspected_at')->paginate($perPage)->withQueryString();

            foreach ($inspections as $ins) {
                if ($ins->stb && ! isset($qcSharePayloads[(string) $ins->stb->id])) {
                    $qcSharePayloads[(string) $ins->stb->id] = $reportService->adminModalPayload($ins->stb, 'qc');
                }
            }
        } elseif ($tab === 'stok') {
            $prodQuery = Product::with('unit')->where('is_active', true);
            if ($q !== '') {
                $prodQuery->where(fn ($sub) => $sub->where('nama', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"));
            }
            if ($segmenBarang = $request->query('segmen_barang')) {
                $prodQuery->filterSegment($segmenBarang);
            }
            if ($request->query('filter') === 'kritis') {
                $prodQuery->whereColumn('stok_jual', '<=', 'stok_kritis');
            }
            if (in_array($sort, ['nama', 'stok_gudang', 'stok_jual', 'stok_kritis'], true)) {
                $prodQuery->orderBy($sort, $dir);
            } else {
                $prodQuery->orderBy('nama');
            }
            $products = $prodQuery->paginate($perPage)->withQueryString();

            $batchPerPage = in_array((int) $request->query('batch_per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('batch_per_page', 10) : 10;
            $batchQ = trim((string) $request->query('batch_q', ''));
            $batchesQuery = ProductBatch::with(['product.unit', 'supplier'])
                ->where('qty_sisa', '>', 0)
                ->whereNotNull('expired_date')
                ->orderBy('expired_date');
            if ($batchQ !== '') {
                $batchesQuery->where(function ($sub) use ($batchQ) {
                    $sub->where('kode_batch', 'like', "%{$batchQ}%")
                        ->orWhereHas('product', fn ($p) => $p->where('nama', 'like', "%{$batchQ}%")->orWhere('sku', 'like', "%{$batchQ}%"));
                });
            }
            $batches = $batchesQuery->paginate($batchPerPage, ['*'], 'batch_page')->withQueryString();
        } elseif ($tab === 'kadaluwarsa') {
            $today = Carbon::now($timezone)->toDateString();
            $cutoff = Carbon::now($timezone)->addDays($thresholdDays)->toDateString();

            $batchStats = [
                'total_aktif' => ProductBatch::where('qty_sisa', '>', 0)->whereNotNull('expired_date')->count(),
                'mendekati' => ProductBatch::where('qty_sisa', '>', 0)->whereNotNull('expired_date')
                    ->whereDate('expired_date', '>=', $today)
                    ->whereDate('expired_date', '<=', $cutoff)
                    ->count(),
                'kadaluwarsa' => ProductBatch::where('qty_sisa', '>', 0)->whereNotNull('expired_date')
                    ->whereDate('expired_date', '<', $today)
                    ->count(),
                'non_expired' => ProductBatch::where('qty_sisa', '>', 0)->whereNull('expired_date')->count(),
            ];

            $batchQuery = $this->buildBatchQuery($request, $timezone, $thresholdDays);
            if (in_array($sort, ['kode_batch', 'expired_date', 'qty_awal', 'qty_sisa', 'created_at'], true)) {
                $batchQuery->orderBy($sort, $dir);
            } else {
                $batchQuery->orderByRaw('CASE WHEN expired_date IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('expired_date', 'asc')
                    ->orderByDesc('id');
            }

            $batches = $batchQuery->paginate($perPage)->withQueryString();
        } elseif ($tab === 'retur') {
            $retQuery = ReturnItem::with([
                'supplier',
                'product.unit',
                'stb',
                'creator',
                'resolver',
                'reallocationLogs.creator',
                'reallocationLogs.canceller',
                'reallocationLogs.stockBatch',
            ]);
            if ($q !== '') {
                $retQuery->where(function ($sub) use ($q) {
                    $sub->where('no_retur', 'like', "%{$q}%")
                        ->orWhere('alasan', 'like', "%{$q}%")
                        ->orWhereHas('product', fn ($p) => $p->where('nama', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"))
                        ->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', "%{$q}%"));
                });
            }
            if ($status = $request->query('status')) {
                $retQuery->where('status', $status);
            }
            if (in_array($sort, ['no_retur', 'tanggal_retur', 'status', 'qty'], true)) {
                $retQuery->orderBy($sort, $dir);
            } else {
                $retQuery->latest('tanggal_retur')->latest('id');
            }
            $returns = $retQuery->paginate($perPage)->withQueryString();

            // Peta HPP asal per retur (untuk tampilan modal Alihkan ke Stok Jual)
            $returns->getCollection()->each(function (ReturnItem $r) {
                $r->setAttribute('hpp_satuan_preview', $this->resolveHppForReturn($r));
            });
        } elseif ($tab === 'gas') {
            $gasBalances = GasCylinderBalance::orderBy('ukuran_gas')->get();
            $logQuery = GasCirculationLog::with(['supplier', 'creator']);
            if ($q !== '') {
                $logQuery->where(fn ($sub) => $sub->where('ukuran_gas', 'like', "%{$q}%")->orWhere('catatan', 'like', "%{$q}%"));
            }
            $gasLogs = $logQuery->latest('tanggal')->paginate($perPage)->withQueryString();
        }

        return view('qc-gudang.index', compact(
            'tab',
            'pendingStbs',
            'pendingTotalCount',
            'qcQ',
            'inspections',
            'products',
            'batches',
            'batchStats',
            'returns',
            'gasBalances',
            'gasLogs',
            'suppliers',
            'allProducts',
            'waReturTemplates',
            'timezone',
            'thresholdDays',
            'nextBatchCode',
            'categories',
            'qcSharePayloads'
        ));
    }

    public function submitQc(Request $request, Stb $stb, HybridMediaService $media)
    {
        if ($stb->qc_status === 'completed') {
            return back()->with('warning', 'STB ini sudah selesai diperiksa QC.');
        }

        $data = $request->validate([
            'catatan' => 'nullable|string|max:500',
            'photos' => 'nullable|array|max:5',
            'items' => 'required|array',
            'items.*.qty_baik' => 'required|numeric|min:0',
            'items.*.qty_rusak' => 'required|numeric|min:0',
            'items.*.expired_date' => 'nullable|date',
            'items.*.kode_batch' => 'nullable|string|max:80',
            'items.*.alasan_rusak' => 'nullable|string|max:300',
        ]);

        $photos = $media->processUploaderItems([], $request->input('photos', []), 'qc', "QC {$stb->no_stb}", 5);

        DB::transaction(function () use ($request, $stb, $data, $photos) {
            $stb->load('items.product');

            QcInspection::create([
                'stb_id' => $stb->id,
                'inspected_by' => $request->user()->id,
                'inspected_at' => now(),
                'catatan' => $data['catatan'] ?? null,
                'photos' => $photos,
            ]);

            foreach ($stb->items as $stbItem) {
                $input = $data['items'][$stbItem->id] ?? ['qty_baik' => $stbItem->qty_diterima, 'qty_rusak' => 0];
                $baik = (float) $input['qty_baik'];
                $rusak = (float) $input['qty_rusak'];
                $product = $stbItem->product;
                $expiredDate = $product?->tanpa_kadaluarsa
                    ? null
                    : (! empty($input['expired_date']) ? $input['expired_date'] : $stbItem->expired_date);
                $kodeBatchInput = trim((string) ($input['kode_batch'] ?? $stbItem->kode_batch ?? ''));

                $stbItem->update([
                    'qty_baik' => $baik,
                    'qty_rusak' => $rusak,
                    'expired_date' => $expiredDate,
                    'kode_batch' => $kodeBatchInput ?: null,
                    'qc_checked' => true,
                ]);

                if ($product && $baik > 0) {
                    $product->increment('stok_gudang', $baik);

                    if ($expiredDate || ($product->tanpa_kadaluarsa && $kodeBatchInput !== '')) {
                        ProductBatch::create([
                            'product_id' => $product->id,
                            'supplier_id' => $stb->supplier_id,
                            'stb_id' => $stb->id,
                            'stb_item_id' => $stbItem->id,
                            'kode_batch' => $kodeBatchInput !== '' ? strtoupper($kodeBatchInput) : ProductBatch::generateNextBatchCode(),
                            'expired_date' => $expiredDate,
                            'qty_awal' => $baik,
                            'qty_sisa' => $baik,
                            'notes' => "Masuk otomatis via QC Droping {$stb->no_stb}".($product->tanpa_kadaluarsa ? ' (Tanpa Kedaluwarsa)' : ''),
                            'created_by' => $request->user()->id,
                        ]);
                    }

                    if ($product->is_gas_lpg && $product->ukuran_gas) {
                        $qtyInt = (int) round($baik);
                        $bal = GasCylinderBalance::firstOrCreate(['ukuran_gas' => $product->ukuran_gas], ['product_id' => $product->id]);
                        $kondisi = $stbItem->kondisi_gas ?: 'Tabung Isi';
                        $isiDelta = 0;
                        $kosongDelta = 0;
                        $rusakDelta = 0;

                        if ($kondisi === 'Tabung Isi') {
                            $bal->increment('isi_layak_jual', $qtyInt);
                            $isiDelta = $qtyInt;
                        } elseif ($kondisi === 'Tabung Kosong') {
                            $bal->increment('kosong_layak_tukar', $qtyInt);
                            $kosongDelta = $qtyInt;
                        } else {
                            $bal->increment('tabung_rusak', $qtyInt);
                            $rusakDelta = $qtyInt;
                        }

                        GasCirculationLog::create([
                            'ukuran_gas' => $product->ukuran_gas,
                            'tipe_aktivitas' => 'masuk_stb',
                            'supplier_id' => $stb->supplier_id,
                            'qty_isi_delta' => $isiDelta,
                            'qty_kosong_delta' => $kosongDelta,
                            'qty_rusak_delta' => $rusakDelta,
                            'catatan' => "QC Droping {$stb->no_stb} ({$kondisi})",
                            'created_by' => $request->user()->id,
                            'tanggal' => now(),
                        ]);
                    }
                }

                if ($product && $rusak > 0) {
                    ReturnItem::create([
                        'no_retur' => $this->generateNextNoRetur(),
                        'stb_id' => $stb->id,
                        'supplier_id' => $stb->supplier_id,
                        'product_id' => $product->id,
                        'qty' => $rusak,
                        'alasan' => $input['alasan_rusak'] ?: "Kerusakan ditemukan saat QC Droping {$stb->no_stb}",
                        'sumber_retur' => 'qc_droping',
                        'status' => 'menunggu',
                        'tanggal_retur' => now(),
                        'photos' => $photos,
                        'created_by' => $request->user()->id,
                    ]);
                }
            }

            $stb->update(['qc_status' => 'completed']);
        });

        return redirect()->route('qc.index', ['tab' => 'qc'])->with('success', "QC Droping {$stb->no_stb} selesai. Stok gudang & antrean retur disinkronkan.");
    }

    public function transferDisplayStock(Request $request, Product $product)
    {
        $data = $request->validate(['qty' => 'required|numeric|min:0.01']);
        $qty = min((float) $data['qty'], (float) $product->stok_gudang);
        if ($qty <= 0) {
            return back()->with('warning', 'Stok gudang kosong.');
        }

        DB::transaction(function () use ($request, $product, $qty) {
            $beforeGudang = (float) $product->stok_gudang;
            $beforeJual = (float) $product->stok_jual;

            $product->decrement('stok_gudang', $qty);
            $product->increment('stok_jual', $qty);

            StockMovement::recordSafe([
                'product_id' => $product->id,
                'movement_type' => 'transfer_etalase',
                'direction' => 'internal',
                'location' => 'gudang_ke_etalase',
                'qty' => $qty,
                'qty_before_gudang' => $beforeGudang,
                'qty_after_gudang' => max(0, $beforeGudang - $qty),
                'qty_before_jual' => $beforeJual,
                'qty_after_jual' => $beforeJual + $qty,
                'description' => "Transfer {$qty} ".($product->unit?->nama ?? '')." dari Stok Gudang ke Etalase / POS",
                'occurred_at' => now(),
                'created_by' => $request->user()?->id,
            ]);
        });

        return back()->with('success', "{$qty} {$product->unit?->nama} {$product->nama} dipindahkan ke Stok Jual.");
    }

    public function storeReturn(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'product_id' => 'required|exists:products,id',
            'qty' => 'required|numeric|min:0.01',
            'alasan' => 'required|string|max:500',
            'photos' => 'nullable|array|max:5',
        ]);

        $noRetur = $this->generateNextNoRetur();
        $photos = $media->processUploaderItems([], $request->input('photos', []), 'retur', "Retur {$noRetur}", 5);

        ReturnItem::create([
            'no_retur' => $noRetur,
            'supplier_id' => $data['supplier_id'],
            'product_id' => $data['product_id'],
            'qty' => $data['qty'],
            'alasan' => $data['alasan'],
            'sumber_retur' => 'mandiri',
            'status' => 'menunggu',
            'tanggal_retur' => now(),
            'photos' => $photos,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('qc.index', ['tab' => 'retur'])->with('success', "Retur {$noRetur} berhasil dicatat.");
    }

    public function resolveReturn(Request $request, ReturnItem $returnItem)
    {
        if (in_array($returnItem->status, ['selesai', 'dialihkan_penuh'], true)) {
            return back()->with('warning', 'Retur ini sudah diselesaikan.');
        }

        $data = $request->validate([
            'jenis_penyelesaian' => 'required|in:Ganti Barang Baru,Potong Tagihan',
        ]);

        DB::transaction(function () use ($request, $returnItem, $data) {
            $locked = ReturnItem::with('product')->lockForUpdate()->findOrFail($returnItem->id);
            $sisa = $locked->sisaRetur();

            $locked->update([
                'status' => 'selesai',
                'jenis_penyelesaian' => $data['jenis_penyelesaian'],
                'tanggal_selesai' => now(),
                'resolved_by' => $request->user()->id,
            ]);

            if ($data['jenis_penyelesaian'] === 'Ganti Barang Baru' && $locked->product && $sisa > 0) {
                $locked->product->increment('stok_gudang', $sisa);
            }
        });

        return back()->with('success', "Retur {$returnItem->no_retur} diselesaikan ({$data['jenis_penyelesaian']}).");
    }

    public function reallocateReturnToSale(Request $request, ReturnItem $returnItem)
    {
        $data = $request->validate([
            'qty' => 'required|numeric|min:0.01',
            'alasan' => 'required|string|max:500',
        ], [
            'qty.required' => 'Jumlah (qty) yang dialihkan wajib diisi.',
            'qty.min' => 'Jumlah yang dialihkan minimal 0,01.',
            'alasan.required' => 'Alasan pengalihan ke stok jual wajib diisi.',
        ]);

        $wantsJson = $request->expectsJson() || $request->ajax() || $request->header('X-Kdkmp-Modal-Ajax') === '1';

        try {
            $result = DB::transaction(function () use ($request, $returnItem, $data) {
                $locked = ReturnItem::with(['product.unit', 'stb'])->lockForUpdate()->findOrFail($returnItem->id);

                if (in_array($locked->status, ['selesai', 'dialihkan_penuh'], true)) {
                    throw new \RuntimeException('Retur ini sudah selesai / telah dialihkan seluruhnya sehingga tidak dapat dialihkan lagi.');
                }

                $sisa = $locked->sisaRetur();
                $qty = round((float) $data['qty'], 2);

                if ($qty <= 0 || $qty > $sisa + 0.0001) {
                    $sisaFmt = rtrim(rtrim(number_format($sisa, 2, ',', '.'), '0'), ',');
                    throw new \RuntimeException("Qty melebihi sisa retur yang tersedia ({$sisaFmt}).");
                }

                $product = Product::lockForUpdate()->findOrFail($locked->product_id);
                $hppSatuan = $this->resolveHppForReturn($locked);
                $hargaJualPos = (float) ($product->harga_jual ?? 0);
                $alasan = trim((string) $data['alasan']);

                $originExpired = null;
                $originStbItemId = null;
                if ($locked->stb_id) {
                    $stbItem = StbItem::where('stb_id', $locked->stb_id)
                        ->where('product_id', $product->id)
                        ->latest('id')
                        ->first();
                    if ($stbItem) {
                        $originExpired = $product->tanpa_kadaluarsa ? null : $stbItem->expired_date;
                        $originStbItemId = $stbItem->id;
                    }
                }

                $batchCode = $this->generateExReturBatchCode();
                $batch = ProductBatch::create([
                    'product_id' => $product->id,
                    'supplier_id' => $locked->supplier_id,
                    'stb_id' => $locked->stb_id,
                    'stb_item_id' => $originStbItemId,
                    'kode_batch' => $batchCode,
                    'expired_date' => $originExpired,
                    'qty_awal' => $qty,
                    'qty_sisa' => $qty,
                    'notes' => "Ex-Retur QC (#{$locked->no_retur}) — HPP: ".rupiah($hppSatuan)." | {$alasan}",
                    'created_by' => $request->user()->id,
                ]);

                $beforeGudang = (float) $product->stok_gudang;
                $beforeJual = (float) $product->stok_jual;

                $product->increment('stok_jual', $qty);

                StockMovement::recordSafe([
                    'product_id' => $product->id,
                    'movement_type' => 'retur_ke_stok_jual',
                    'direction' => 'in',
                    'location' => 'retur_ke_etalase',
                    'qty' => $qty,
                    'qty_before_gudang' => $beforeGudang,
                    'qty_after_gudang' => $beforeGudang,
                    'qty_before_jual' => $beforeJual,
                    'qty_after_jual' => $beforeJual + $qty,
                    'reference_number' => $locked->no_retur,
                    'description' => "Ex-Retur QC (#{$locked->no_retur}) dialihkan ke Stok Jual [Batch: {$batchCode}] — HPP: ".rupiah($hppSatuan)." | {$alasan}",
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                ]);

                $log = QcReturToSaleLog::create([
                    'retur_id' => $locked->id,
                    'product_id' => $product->id,
                    'stock_batch_id' => $batch->id,
                    'qty' => $qty,
                    'hpp_satuan' => $hppSatuan,
                    'harga_jual_pos' => $hargaJualPos,
                    'alasan' => $alasan,
                    'status' => 'aktif',
                    'created_by' => $request->user()->id,
                ]);

                $newDialihkan = round((float) ($locked->qty_dialihkan_jual ?? 0) + $qty, 2);
                $newSisa = max(0.0, round((float) $locked->qty - $newDialihkan, 2));

                $updateHeader = [
                    'qty_dialihkan_jual' => $newDialihkan,
                ];
                if ($newSisa <= 0.0001) {
                    $updateHeader['status'] = 'dialihkan_penuh';
                    $updateHeader['jenis_penyelesaian'] = 'Dialihkan ke Stok Jual';
                    $updateHeader['tanggal_selesai'] = now();
                    $updateHeader['resolved_by'] = $request->user()->id;
                } else {
                    $updateHeader['status'] = 'dialihkan_sebagian';
                }
                $locked->update($updateHeader);

                return [
                    'retur' => $locked->fresh(),
                    'log' => $log,
                    'batch' => $batch,
                    'new_sisa' => $newSisa,
                    'qty' => $qty,
                    'product_name' => $product->nama,
                    'unit_name' => $product->unit?->nama ?? '',
                ];
            });
        } catch (\RuntimeException $e) {
            if ($wantsJson) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        $qtyFmt = rtrim(rtrim(number_format($result['qty'], 2, ',', '.'), '0'), ',');
        $sisaFmt = rtrim(rtrim(number_format($result['new_sisa'], 2, ',', '.'), '0'), ',');
        $msg = "{$qtyFmt} {$result['unit_name']} {$result['product_name']} dialihkan ke Stok Jual (Batch {$result['batch']->kode_batch}). Sisa klaim retur: {$sisaFmt}.";

        ActivityLogger::log(
            'ALIH_RETUR_KE_JUAL',
            'QC Gudang',
            "Mengalihkan {$qtyFmt} {$result['unit_name']} dari {$result['retur']->no_retur} ke Stok Jual (Batch {$result['batch']->kode_batch}, HPP ".rupiah($result['log']->hpp_satuan).')',
            $request->user(),
            $request
        );

        if ($wantsJson) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'retur_status' => $result['retur']->status,
                'qty_dialihkan_jual' => (float) $result['retur']->qty_dialihkan_jual,
                'sisa_retur' => (float) $result['new_sisa'],
                'batch_code' => $result['batch']->kode_batch,
                'hpp_satuan' => (float) $result['log']->hpp_satuan,
            ]);
        }

        return redirect()->route('qc.index', ['tab' => 'retur'])->with('success', $msg);
    }

    public function cancelReallocateReturn(Request $request, QcReturToSaleLog $log)
    {
        $data = $request->validate([
            'cancel_reason' => 'nullable|string|max:255',
        ]);

        $wantsJson = $request->expectsJson() || $request->ajax() || $request->header('X-Kdkmp-Modal-Ajax') === '1';

        try {
            $result = DB::transaction(function () use ($request, $log, $data) {
                $lockedLog = QcReturToSaleLog::lockForUpdate()->findOrFail($log->id);
                if ($lockedLog->status !== 'aktif') {
                    throw new \RuntimeException('Pengalihan ini sudah pernah dibatalkan sebelumnya.');
                }

                $retur = ReturnItem::lockForUpdate()->findOrFail($lockedLog->retur_id);
                if ($retur->status === 'selesai') {
                    throw new \RuntimeException('Dokumen retur sudah diselesaikan dengan supplier sehingga pengalihan tidak dapat dibatalkan.');
                }

                $product = Product::with('unit')->lockForUpdate()->findOrFail($lockedLog->product_id);
                $batch = $lockedLog->stock_batch_id
                    ? ProductBatch::lockForUpdate()->find($lockedLog->stock_batch_id)
                    : null;

                $qty = round((float) $lockedLog->qty, 2);

                // 1. Cek sisa stok batch Ex-Retur QC
                if (! $batch || (float) $batch->qty_sisa + 0.0001 < $qty) {
                    throw new \RuntimeException('Tidak dapat dibatalkan karena sebagian/seluruh stok pada batch Ex-Retur sudah berkurang atau terjual.');
                }

                // 2. Cek apakah sudah ada penjualan POS atas produk ini sejak log dibuat
                $soldSince = (float) SaleItem::where('product_id', $product->id)
                    ->where('created_at', '>=', $lockedLog->created_at)
                    ->sum('qty');
                if ($soldSince > 0.0001) {
                    $soldFmt = rtrim(rtrim(number_format($soldSince, 2, ',', '.'), '0'), ',');
                    throw new \RuntimeException("Tidak dapat dibatalkan karena sebagian/seluruh stok Ex-Retur sudah terjual ({$soldFmt} unit terjual di POS sejak pengalihan).");
                }

                // 3. Cek kecukupan stok jual aktual
                if ((float) $product->stok_jual + 0.0001 < $qty) {
                    throw new \RuntimeException('Tidak dapat dibatalkan karena sebagian/seluruh stok Ex-Retur sudah terjual atau berkurang dari stok etalase.');
                }

                $reason = trim((string) ($data['cancel_reason'] ?? '')) ?: 'Dibatalkan oleh petugas';

                $beforeGudang = (float) $product->stok_gudang;
                $beforeJual = (float) $product->stok_jual;

                $product->decrement('stok_jual', $qty);

                $batch->update([
                    'qty_sisa' => 0,
                    'notes' => trim(($batch->notes ? $batch->notes.' | ' : '')."Dibatalkan ({$reason})"),
                ]);

                StockMovement::recordSafe([
                    'product_id' => $product->id,
                    'movement_type' => 'batal_retur_ke_stok_jual',
                    'direction' => 'out',
                    'location' => 'etalase_ke_retur',
                    'qty' => $qty,
                    'qty_before_gudang' => $beforeGudang,
                    'qty_after_gudang' => $beforeGudang,
                    'qty_before_jual' => $beforeJual,
                    'qty_after_jual' => $beforeJual - $qty,
                    'reference_number' => $retur->no_retur,
                    'description' => "Batal Alih Ex-Retur QC (#{$retur->no_retur}) [Batch: {$batch->kode_batch}] — {$reason}",
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                ]);

                $lockedLog->update([
                    'status' => 'dibatalkan',
                    'cancelled_by' => $request->user()->id,
                    'cancelled_at' => now(),
                    'cancel_reason' => $reason,
                ]);

                $newDialihkan = max(0.0, round((float) ($retur->qty_dialihkan_jual ?? 0) - $qty, 2));
                $updateRetur = [
                    'qty_dialihkan_jual' => $newDialihkan,
                ];
                if ($newDialihkan <= 0.0001) {
                    $updateRetur['status'] = 'menunggu';
                    $updateRetur['jenis_penyelesaian'] = null;
                    $updateRetur['tanggal_selesai'] = null;
                    $updateRetur['resolved_by'] = null;
                } else {
                    $updateRetur['status'] = 'dialihkan_sebagian';
                    $updateRetur['jenis_penyelesaian'] = null;
                    $updateRetur['tanggal_selesai'] = null;
                    $updateRetur['resolved_by'] = null;
                }
                $retur->update($updateRetur);

                return [
                    'retur' => $retur->fresh(),
                    'qty' => $qty,
                    'product_name' => $product->nama,
                    'unit_name' => $product->unit?->nama ?? '',
                ];
            });
        } catch (\RuntimeException $e) {
            if ($wantsJson) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        $qtyFmt = rtrim(rtrim(number_format($result['qty'], 2, ',', '.'), '0'), ',');
        $sisaFmt = rtrim(rtrim(number_format($result['retur']->sisaRetur(), 2, ',', '.'), '0'), ',');
        $msg = "Batal Alih berhasil: {$qtyFmt} {$result['unit_name']} {$result['product_name']} dikembalikan ke klaim {$result['retur']->no_retur}. Sisa klaim: {$sisaFmt}.";

        ActivityLogger::log('BATAL_ALIH_RETUR', 'QC Gudang', $msg, $request->user(), $request);

        if ($wantsJson) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'retur_status' => $result['retur']->status,
                'qty_dialihkan_jual' => (float) $result['retur']->qty_dialihkan_jual,
                'sisa_retur' => (float) $result['retur']->sisaRetur(),
            ]);
        }

        return redirect()->route('qc.index', ['tab' => 'retur'])->with('success', $msg);
    }

    private function resolveHppForReturn(ReturnItem $retur): float
    {
        if ($retur->stb_id && $retur->product_id) {
            $originCost = StbItem::where('stb_id', $retur->stb_id)
                ->where('product_id', $retur->product_id)
                ->where('harga_beli_satuan', '>', 0)
                ->latest('id')
                ->value('harga_beli_satuan');
            if ($originCost !== null && (float) $originCost > 0) {
                return round((float) $originCost, 2);
            }
        }

        if ($retur->product_id) {
            $latestStbCost = StbItem::where('product_id', $retur->product_id)
                ->where('harga_beli_satuan', '>', 0)
                ->latest('id')
                ->value('harga_beli_satuan');
            if ($latestStbCost !== null && (float) $latestStbCost > 0) {
                return round((float) $latestStbCost, 2);
            }
        }

        $masterCost = (float) ($retur->product?->harga_beli ?? 0);

        return round(max(0.0, $masterCost), 2);
    }

    private function generateExReturBatchCode(): string
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $datePart = Carbon::now($tz)->format('Ymd');
        $prefix = "EXR-{$datePart}-";
        $seq = ProductBatch::where('kode_batch', 'like', $prefix.'%')->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (ProductBatch::where('kode_batch', $candidate)->exists());

        return $candidate;
    }

    public function returnPdf(Request $request, ReturnItem $returnItem, DynamicConfigService $configService, QrService $qr)
    {
        $returnItem->load(['supplier', 'product.unit', 'stb', 'creator', 'resolver', 'reallocationLogs.creator']);
        $photoUrls = [];
        foreach ($returnItem->photos ?? [] as $p) {
            $path = is_array($p) ? ($p['local_path'] ?? null) : $p;
            if ($path && file_exists(public_path($path))) {
                $photoUrls[] = asset($path);
            }
        }

        $includeReallocated = $request->boolean('include_reallocated', false);
        $qtyAwal = (float) $returnItem->qty;
        $qtyDialihkan = (float) ($returnItem->qty_dialihkan_jual ?? 0);
        $sisaRetur = $returnItem->sisaRetur();
        $activeReallocLogs = $includeReallocated
            ? $returnItem->reallocationLogs->where('status', 'aktif')->values()
            : collect();

        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');

        return view('qc-gudang.retur-pdf', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'retur' => $returnItem,
            'qrUri' => $qr->toDataUri("RETUR|{$returnItem->no_retur}|{$sisaRetur}", 4),
            'photoUrls' => $photoUrls,
            'includeReallocated' => $includeReallocated,
            'qtyAwal' => $qtyAwal,
            'qtyDialihkan' => $qtyDialihkan,
            'sisaRetur' => $sisaRetur,
            'activeReallocLogs' => $activeReallocLogs,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function submitGasOpname(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'ukuran_gas' => 'required|string|max:30',
            'tipe_aktivitas' => 'required|in:pengambilan_agen,stock_opname',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'isi_layak_jual' => 'nullable|integer|min:0',
            'kosong_layak_tukar' => 'nullable|integer|min:0',
            'tabung_rusak' => 'nullable|integer|min:0',
            'qty_ambil_kosong' => 'nullable|integer|min:1',
            'catatan' => 'nullable|string|max:500',
            'photos' => 'nullable|array|max:5',
        ]);

        $photos = $media->processUploaderItems([], $request->input('photos', []), 'gas', "Sirkulasi Gas {$data['ukuran_gas']}", 5);

        DB::transaction(function () use ($request, $data, $photos) {
            $bal = GasCylinderBalance::firstOrCreate(['ukuran_gas' => $data['ukuran_gas']]);

            if ($data['tipe_aktivitas'] === 'pengambilan_agen') {
                $ambil = (int) ($data['qty_ambil_kosong'] ?? 0);
                $bal->kosong_layak_tukar = max(0, $bal->kosong_layak_tukar - $ambil);
                $bal->save();

                GasCirculationLog::create([
                    'ukuran_gas' => $data['ukuran_gas'],
                    'tipe_aktivitas' => 'pengambilan_agen',
                    'supplier_id' => $data['supplier_id'] ?? null,
                    'qty_isi_delta' => 0,
                    'qty_kosong_delta' => -$ambil,
                    'qty_rusak_delta' => 0,
                    'catatan' => ($data['catatan'] ?? null) ?: "Pengambilan {$ambil} tabung kosong oleh agen",
                    'photos' => $photos,
                    'created_by' => $request->user()->id,
                    'tanggal' => now(),
                ]);
            } else {
                $newIsi = (int) ($data['isi_layak_jual'] ?? $bal->isi_layak_jual);
                $newKosong = (int) ($data['kosong_layak_tukar'] ?? $bal->kosong_layak_tukar);
                $newRusak = (int) ($data['tabung_rusak'] ?? $bal->tabung_rusak);

                GasCirculationLog::create([
                    'ukuran_gas' => $data['ukuran_gas'],
                    'tipe_aktivitas' => 'stock_opname',
                    'qty_isi_delta' => $newIsi - $bal->isi_layak_jual,
                    'qty_kosong_delta' => $newKosong - $bal->kosong_layak_tukar,
                    'qty_rusak_delta' => $newRusak - $bal->tabung_rusak,
                    'catatan' => ($data['catatan'] ?? null) ?: 'Stock Opname fisik tabung gas',
                    'photos' => $photos,
                    'created_by' => $request->user()->id,
                    'tanggal' => now(),
                ]);

                $bal->update([
                    'isi_layak_jual' => $newIsi,
                    'kosong_layak_tukar' => $newKosong,
                    'tabung_rusak' => $newRusak,
                ]);
            }
        });

        return redirect()->route('qc.index', ['tab' => 'gas'])->with('success', 'Data sirkulasi tabung gas berhasil diperbarui.');
    }

    // ==================== PENCATATAN BATCH & KEDALUWARSA ====================
    public function storeBatch(StoreProductBatchRequest $request)
    {
        $data = $request->validated();
        $kodeBatch = trim((string) ($data['kode_batch'] ?? '')) !== ''
            ? strtoupper(trim($data['kode_batch']))
            : ProductBatch::generateNextBatchCode();
        $tanpaKadaluarsa = $request->boolean('tanpa_kadaluarsa') || empty($data['expired_date']);

        ProductBatch::create([
            'product_id' => $data['product_id'],
            'supplier_id' => $data['supplier_id'] ?? null,
            'stb_id' => null,
            'stb_item_id' => null,
            'kode_batch' => $kodeBatch,
            'qty_awal' => (int) $data['qty'],
            'qty_sisa' => (int) ($data['qty_sisa'] ?? $data['qty']),
            'expired_date' => $tanpaKadaluarsa ? null : $data['expired_date'],
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('qc.index', ['tab' => 'kadaluwarsa'])
            ->with('success', "Batch {$kodeBatch} berhasil dicatat.");
    }

    public function updateBatch(StoreProductBatchRequest $request, ProductBatch $batch)
    {
        $data = $request->validated();
        $kodeBatch = trim((string) ($data['kode_batch'] ?? '')) !== ''
            ? strtoupper(trim($data['kode_batch']))
            : $batch->kode_batch;
        $tanpaKadaluarsa = $request->boolean('tanpa_kadaluarsa') || empty($data['expired_date']);

        $batch->update([
            'product_id' => $data['product_id'],
            'supplier_id' => $data['supplier_id'] ?? null,
            'kode_batch' => $kodeBatch,
            'qty_awal' => (int) $data['qty'],
            'qty_sisa' => (int) $data['qty_sisa'],
            'expired_date' => $tanpaKadaluarsa ? null : $data['expired_date'],
            'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('qc.index', ['tab' => 'kadaluwarsa'])
            ->with('success', "Batch {$kodeBatch} berhasil diperbarui.");
    }

    public function destroyBatch(ProductBatch $batch)
    {
        $kode = $batch->kode_batch;
        $batch->delete();

        return redirect()->route('qc.index', ['tab' => 'kadaluwarsa'])
            ->with('success', "Batch {$kode} berhasil dihapus.");
    }

    public function quickReturnFromBatch(Request $request, ProductBatch $batch)
    {
        $batch->load(['product.unit', 'supplier', 'stb.supplier']);
        $supplierId = $batch->supplier_id ?: $batch->stb?->supplier_id;

        if (! $supplierId) {
            return back()->with('error', "Batch {$batch->kode_batch} belum memiliki data Penyalur / Supplier. Edit batch terlebih dahulu untuk memilih penyalur.");
        }

        $maxQty = max(1, (int) round((float) $batch->qty_sisa));
        $qtyInput = (int) $request->input('qty', $maxQty);
        $qty = max(1, min($maxQty, $qtyInput));

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $threshold = max(1, (int) kdkmp_setting('expired_threshold_days', 30));
        $statusLabel = $batch->expiryStatusLabel($threshold, $tz);
        $expStr = $batch->expired_date ? $batch->expired_date->format('d/m/Y') : '-';
        $alasan = trim((string) $request->input('alasan', ''))
            ?: "Pengajuan retur cepat batch {$batch->kode_batch} ({$statusLabel}, Exp: {$expStr})";

        $noRetur = DB::transaction(function () use ($request, $batch, $supplierId, $qty, $alasan) {
            $noRetur = $this->generateNextNoRetur();

            ReturnItem::create([
                'no_retur' => $noRetur,
                'stb_id' => $batch->stb_id,
                'supplier_id' => $supplierId,
                'product_id' => $batch->product_id,
                'qty' => $qty,
                'alasan' => $alasan,
                'sumber_retur' => 'mandiri',
                'status' => 'menunggu',
                'tanggal_retur' => now(),
                'photos' => [],
                'created_by' => $request->user()->id,
            ]);

            $batch->update([
                'qty_sisa' => max(0, (float) $batch->qty_sisa - $qty),
                'notes' => trim(($batch->notes ? $batch->notes.' | ' : '')."Diajukan retur {$noRetur} ({$qty})"),
            ]);

            return $noRetur;
        });

        return redirect()->route('qc.index', ['tab' => 'retur'])
            ->with('success', "Antrean Retur {$noRetur} untuk batch {$batch->kode_batch} berhasil dibuat.");
    }

    public function exportExpiredBatches(Request $request, DynamicConfigService $configService)
    {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $threshold = max(1, (int) $configService->get('expired_threshold_days', 30));

        $batches = $this->buildBatchQuery($request, $tz, $threshold)
            ->orderBy('expired_date', 'asc')
            ->orderByDesc('id')
            ->get();

        $filterSummary = [];
        if ($q = trim((string) $request->query('q', ''))) {
            $filterSummary[] = "Cari: \"{$q}\"";
        }
        if ($supplierId = $request->query('supplier_id')) {
            $supName = Supplier::find($supplierId)?->nama ?? "#{$supplierId}";
            $filterSummary[] = "Penyalur: {$supName}";
        }
        if ($from = $request->query('expired_from')) {
            $filterSummary[] = "Exp Dari: {$from}";
        }
        if ($to = $request->query('expired_to')) {
            $filterSummary[] = "Exp Sampai: {$to}";
        }
        if ($kat = $request->query('kategori')) {
            $filterSummary[] = "Kategori: {$kat}";
        }
        if ($sumber = $request->query('sumber_barang')) {
            $filterSummary[] = "Sumber: {$sumber}";
        }
        if ($status = $request->query('expiry_status')) {
            $statusMap = ['aman' => 'Aman', 'mendekati' => 'Mendekati Kedaluwarsa', 'kadaluwarsa' => 'Sudah Kedaluwarsa', 'non_expired' => 'Tanpa Kedaluwarsa'];
            $filterSummary[] = 'Status: '.($statusMap[$status] ?? $status);
        }

        $filename = 'Batch-Kedaluwarsa-KDKMP-'.Carbon::now($tz)->format('Ymd-His').'.xlsx';

        return (new ExpiredBatchExport($batches, $filterSummary, $configService, $threshold, $tz))
            ->download($filename);
    }

    private function buildBatchQuery(Request $request, string $tz, int $threshold): Builder
    {
        $query = ProductBatch::with(['product.unit', 'supplier', 'stb.supplier', 'creator']);

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(function (Builder $sub) use ($q) {
                $sub->where('kode_batch', 'like', "%{$q}%")
                    ->orWhere('notes', 'like', "%{$q}%")
                    ->orWhereHas('product', function (Builder $pq) use ($q) {
                        $pq->where('nama', 'like', "%{$q}%")
                            ->orWhere('sku', 'like', "%{$q}%")
                            ->orWhere('barcode', 'like', "%{$q}%");
                    });
            });
        }

        if ($supplierId = $request->query('supplier_id')) {
            $query->where(function (Builder $sub) use ($supplierId) {
                $sub->where('supplier_id', $supplierId)
                    ->orWhereHas('stb', fn (Builder $sq) => $sq->where('supplier_id', $supplierId));
            });
        }

        if ($from = $request->query('expired_from')) {
            $query->whereDate('expired_date', '>=', $from);
        }
        if ($to = $request->query('expired_to')) {
            $query->whereDate('expired_date', '<=', $to);
        }

        if ($kat = $request->query('kategori')) {
            $query->whereHas('product', function (Builder $pq) use ($kat) {
                $pq->where('kategori', $kat);
            });
        }

        if ($sumber = $request->query('sumber_barang')) {
            $query->whereHas('product', function (Builder $pq) use ($sumber) {
                $pq->where('sumber_barang', $sumber);
            });
        }

        if ($status = $request->query('expiry_status')) {
            $today = Carbon::now($tz)->toDateString();
            $cutoff = Carbon::now($tz)->addDays($threshold)->toDateString();

            if ($status === 'aman') {
                $query->whereNotNull('expired_date')->whereDate('expired_date', '>', $cutoff);
            } elseif ($status === 'mendekati') {
                $query->whereNotNull('expired_date')->whereDate('expired_date', '>=', $today)
                    ->whereDate('expired_date', '<=', $cutoff);
            } elseif ($status === 'kadaluwarsa') {
                $query->whereNotNull('expired_date')->whereDate('expired_date', '<', $today);
            } elseif ($status === 'non_expired') {
                $query->whereNull('expired_date');
            }
        }

        return $query;
    }

    private function generateNextNoRetur(): string
    {
        $prefix = kdkmp_setting('prefix_retur', 'RTR-');
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $today = now($tz);
        $datePart = $today->format('Ymd');
        $seq = ReturnItem::count() + 1;
        do {
            $candidate = $prefix.$datePart.'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (ReturnItem::where('no_retur', $candidate)->exists());

        return $candidate;
    }

    public function qcReportPdf(Stb $stb, StbPublicReportService $reportService)
    {
        if ($stb->qc_status !== 'completed') {
            return redirect()->route('qc.index', ['tab' => 'qc'])->with('warning', 'Laporan PDF Hasil QC hanya tersedia untuk STB yang sudah selesai diperiksa.');
        }

        $data = $reportService->buildQcReport($stb, null);

        return view('public-share.qc-pdf', array_merge($data, [
            'backUrl' => route('qc.index', ['tab' => 'qc']),
        ]));
    }

    public function qcReportPhoto(Request $request, Stb $stb, string $photo, StbPublicReportService $reportService)
    {
        $inspection = $stb->inspections()->latest('inspected_at')->first();

        return $reportService->streamPhotoByIndex((array) ($inspection?->photos ?? []), $photo, $request->boolean('download'));
    }

    public function saveQcShareLink(SaveStbShareRequest $request, Stb $stb, StbPublicReportService $reportService)
    {
        if ($stb->qc_status !== 'completed') {
            return response()->json([
                'ok' => false,
                'message' => 'Link publik Hasil QC hanya dapat dibuat setelah pemeriksaan QC selesai.',
            ], 422);
        }

        $validated = $request->validated();
        $action = (string) ($validated['action_mode'] ?? 'save');
        $hadToken = $stb->getShareToken('qc') !== null;

        $updated = $reportService->updateShareSettings($stb, 'qc', $validated, $action);

        $logMsg = $action === 'regenerate' || ! $hadToken
            ? "Membuat link publik Hasil QC {$updated->no_stb}"
            : "Memperbarui pengaturan link publik Hasil QC {$updated->no_stb}";
        \App\Services\ActivityLogger::log('SHARE_QC', 'QC Gudang', $logMsg, $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => $action === 'regenerate'
                ? 'Link publik Hasil QC baru berhasil dibuat dan token lama dinonaktifkan.'
                : 'Pengaturan link publik Hasil QC berhasil disimpan.',
            'share' => $reportService->adminModalPayload($updated, 'qc'),
        ]);
    }

    public function revokeQcShareLink(Request $request, Stb $stb, StbPublicReportService $reportService)
    {
        $updated = $reportService->revokeShareLink($stb, 'qc');

        \App\Services\ActivityLogger::log('REVOKE_SHARE_QC', 'QC Gudang', "Mencabut link publik Hasil QC {$updated->no_stb}", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Link publik Hasil QC {$updated->no_stb} berhasil dicabut dan langsung dikunci.",
            'share' => $reportService->adminModalPayload($updated, 'qc'),
        ]);
    }
}

<?php

namespace App\Services;

use App\Models\GasCirculationLog;
use App\Models\GasCylinderBalance;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ReturnItem;
use App\Models\SaleItem;
use App\Models\StbItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StockMovementService
{
    public function __construct(private readonly DynamicConfigService $config) {}

    public function resolveFilters(Request $request): array
    {
        $tz = (string) $this->config->get('timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);

        $startDate = trim((string) $request->query('start_date', $now->copy()->startOfMonth()->toDateString()));
        $endDate = trim((string) $request->query('end_date', $now->copy()->toDateString()));

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = $now->copy()->startOfMonth()->toDateString();
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $endDate = $now->copy()->toDateString();
        }
        if ($endDate < $startDate) {
            $endDate = $startDate;
        }

        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10)
            : 10;

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'product_id' => $request->filled('product_id') ? (int) $request->query('product_id') : null,
            'subsidi' => trim((string) $request->query('subsidi', '')),
            'segmen_barang' => trim((string) $request->query('segmen_barang', '')),
            'kategori' => trim((string) $request->query('kategori', '')),
            'direction' => trim((string) $request->query('direction', '')),
            'supplier_id' => $request->filled('supplier_id') ? (int) $request->query('supplier_id') : null,
            'only_with_activity' => $request->boolean('only_with_activity'),
            'q' => trim((string) $request->query('q', '')),
            'per_page' => $perPage,
            'timezone' => $tz,
        ];
    }

    /**
     * Build product summary rows + KPI + pagination for /riwayat-barang.
     */
    public function buildIndexData(Request $request): array
    {
        $filters = $this->resolveFilters($request);

        $productQuery = Product::with('unit')
            ->where('is_active', true)
            ->orderBy('nama');

        if ($filters['product_id']) {
            $productQuery->where('id', $filters['product_id']);
        }
        if ($filters['segmen_barang'] !== '') {
            $productQuery->filterSegment($filters['segmen_barang']);
        }
        if ($filters['kategori'] !== '') {
            $productQuery->where('kategori', $filters['kategori']);
        }
        if ($filters['subsidi'] === 'subsidi') {
            $productQuery->where(fn ($sub) => $sub->where('is_subsidi', true)->orWhere('is_pupuk_subsidi', true));
        } elseif ($filters['subsidi'] === 'pupuk_subsidi') {
            $productQuery->where('is_pupuk_subsidi', true);
        } elseif ($filters['subsidi'] === 'gas_lpg') {
            $productQuery->where('is_gas_lpg', true);
        } elseif ($filters['subsidi'] === 'non_subsidi') {
            $productQuery->where('is_subsidi', false)->where('is_pupuk_subsidi', false);
        }

        $candidateProducts = $productQuery->get();
        $candidateIds = $candidateProducts->pluck('id')->all();

        $eventsByProduct = $this->collectNormalizedEvents($candidateIds, $filters);

        $rows = $candidateProducts->map(function (Product $product) use ($eventsByProduct, $filters) {
            $events = $eventsByProduct[$product->id] ?? collect();

            $matchesProductText = true;
            if ($filters['q'] !== '') {
                $needle = mb_strtolower($filters['q']);
                $prodHay = mb_strtolower(implode(' ', array_filter([
                    $product->nama,
                    $product->sku,
                    $product->barcode,
                    $product->kategori_display,
                    $product->segment_label,
                ])));
                $matchesProductText = str_contains($prodHay, $needle);
            }

            if ($filters['q'] !== '' && ! $matchesProductText && $events->isEmpty()) {
                return null;
            }
            if (($filters['only_with_activity'] || $filters['direction'] !== '' || $filters['supplier_id']) && $events->isEmpty()) {
                return null;
            }

            $qtyIn = (float) $events->where('direction', 'in')->sum('qty');
            $countIn = $events->where('direction', 'in')->count();
            $qtyOut = (float) $events->where('direction', 'out')->sum('qty');
            $countOut = $events->where('direction', 'out')->count();
            $qtyPendingQc = (float) $events->where('direction', 'pending_qc')->sum('qty');
            $countPendingQc = $events->where('direction', 'pending_qc')->count();
            $countInternal = $events->where('direction', 'internal')->count();
            $lastEvent = $events->sortByDesc('sort_ts')->first();

            return [
                'product' => $product,
                'qty_in' => $qtyIn,
                'count_in' => $countIn,
                'qty_out' => $qtyOut,
                'count_out' => $countOut,
                'qty_pending_qc' => $qtyPendingQc,
                'count_pending_qc' => $countPendingQc,
                'count_internal' => $countInternal,
                'total_events' => $events->count(),
                'last_activity_wib' => $lastEvent['tanggal_wib'] ?? null,
                'last_activity_label' => $lastEvent['via_label'] ?? null,
            ];
        })->filter()->values();

        $kpi = [
            'total_produk' => $rows->count(),
            'total_masuk' => (float) $rows->sum('qty_in'),
            'count_masuk' => (int) $rows->sum('count_in'),
            'total_keluar' => (float) $rows->sum('qty_out'),
            'count_keluar' => (int) $rows->sum('count_out'),
            'total_pending_qc' => (float) $rows->sum('qty_pending_qc'),
            'total_stok_tersedia' => (float) $rows->sum(fn ($r) => (float) $r['product']->stok_gudang + (float) $r['product']->stok_jual),
            'total_aktivitas' => (int) $rows->sum('total_events'),
        ];

        $paginator = $this->paginateCollection($rows, $filters['per_page'], $request);

        return [
            'filters' => $filters,
            'kpi' => $kpi,
            'rows' => $paginator,
            'allProducts' => Product::with('unit')->where('is_active', true)->orderBy('nama')->get(),
            'suppliers' => Supplier::where('is_active', true)->orderBy('nama')->get(),
            'categories' => Product::categoryNames(false),
        ];
    }

    /**
     * Paginated detailed movement history for a single product (for AJAX modal).
     */
    public function getProductHistory(Product $product, Request $request): array
    {
        $product->load('unit');
        $filters = $this->resolveFilters($request);
        $modalDirection = trim((string) $request->query('modal_direction', $filters['direction']));
        $modalQ = trim((string) $request->query('modal_q', ''));
        $sortOrder = strtolower((string) $request->query('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';
        $page = max(1, (int) $request->query('page', 1));
        $perPage = in_array((int) $request->query('modal_per_page', 10), [10, 25, 50], true)
            ? (int) $request->query('modal_per_page', 10)
            : 10;

        // Collect all events in date range (ignoring top-level direction/q so modal shows accurate summary tabs)
        $baseFilters = array_merge($filters, [
            'direction' => '',
            'q' => '',
        ]);
        $allEvents = ($this->collectNormalizedEvents([$product->id], $baseFilters)[$product->id] ?? collect());

        $summary = [
            'total_events' => $allEvents->count(),
            'total_in' => (float) $allEvents->where('direction', 'in')->sum('qty'),
            'total_in_fmt' => $this->fmtNum((float) $allEvents->where('direction', 'in')->sum('qty')),
            'count_in' => $allEvents->where('direction', 'in')->count(),
            'total_out' => (float) $allEvents->where('direction', 'out')->sum('qty'),
            'total_out_fmt' => $this->fmtNum((float) $allEvents->where('direction', 'out')->sum('qty')),
            'count_out' => $allEvents->where('direction', 'out')->count(),
            'total_pending_qc' => (float) $allEvents->where('direction', 'pending_qc')->sum('qty'),
            'total_pending_qc_fmt' => $this->fmtNum((float) $allEvents->where('direction', 'pending_qc')->sum('qty')),
            'count_pending_qc' => $allEvents->where('direction', 'pending_qc')->count(),
            'count_internal' => $allEvents->where('direction', 'internal')->count(),
        ];

        $filtered = $allEvents->filter(function (array $ev) use ($modalDirection, $modalQ) {
            if ($modalDirection !== '' && $ev['direction'] !== $modalDirection) {
                return false;
            }
            if ($modalQ !== '' && ! str_contains($ev['search_blob'], mb_strtolower($modalQ))) {
                return false;
            }

            return true;
        });

        $sorted = $sortOrder === 'asc'
            ? $filtered->sortBy('sort_ts')->values()
            : $filtered->sortByDesc('sort_ts')->values();

        $total = $sorted->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $slice = $sorted->forPage($page, $perPage)->values();

        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to = $total > 0 ? ($from + $slice->count() - 1) : 0;

        $unitName = $product->unit?->nama ?? 'Pcs';

        return [
            'ok' => true,
            'product' => [
                'id' => $product->id,
                'nama' => $product->nama,
                'sku' => $product->sku,
                'barcode' => $product->barcode ?? '-',
                'kategori' => $product->kategori_display,
                'sumber_barang' => $product->sumber_barang,
                'segment_label' => $product->segment_label,
                'is_subsidi' => (bool) ($product->is_subsidi || $product->is_pupuk_subsidi),
                'is_pupuk_subsidi' => (bool) $product->is_pupuk_subsidi,
                'is_gas_lpg' => (bool) $product->is_gas_lpg,
                'unit' => $unitName,
                'stok_gudang' => (float) $product->stok_gudang,
                'stok_gudang_fmt' => $this->fmtNum((float) $product->stok_gudang),
                'stok_jual' => (float) $product->stok_jual,
                'stok_jual_fmt' => $this->fmtNum((float) $product->stok_jual),
                'thumb' => $product->thumbnail_url,
            ],
            'period_label' => format_tanggal_id($filters['start_date']).' — '.format_tanggal_id($filters['end_date']),
            'summary' => $summary,
            'pagination' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $from,
                'to' => $to,
            ],
            'items' => $slice->map(fn (array $ev) => collect($ev)->except(['sort_ts', 'search_blob'])->all())->all(),
        ];
    }

    /**
     * Build Export .xlsx (Sheet 1: Ringkasan per Barang, Sheet 2: Rincian Riwayat Pergerakan).
     */
    public function buildExportSpreadsheet(Request $request): Spreadsheet
    {
        $filters = $this->resolveFilters($request);

        $productQuery = Product::with('unit')
            ->where('is_active', true)
            ->orderBy('nama');

        if ($filters['product_id']) {
            $productQuery->where('id', $filters['product_id']);
        }
        if ($filters['segmen_barang'] !== '') {
            $productQuery->filterSegment($filters['segmen_barang']);
        }
        if ($filters['kategori'] !== '') {
            $productQuery->where('kategori', $filters['kategori']);
        }
        if ($filters['subsidi'] === 'subsidi') {
            $productQuery->where(fn ($sub) => $sub->where('is_subsidi', true)->orWhere('is_pupuk_subsidi', true));
        } elseif ($filters['subsidi'] === 'pupuk_subsidi') {
            $productQuery->where('is_pupuk_subsidi', true);
        } elseif ($filters['subsidi'] === 'gas_lpg') {
            $productQuery->where('is_gas_lpg', true);
        } elseif ($filters['subsidi'] === 'non_subsidi') {
            $productQuery->where('is_subsidi', false)->where('is_pupuk_subsidi', false);
        }

        $products = $productQuery->get();
        $eventsByProduct = $this->collectNormalizedEvents($products->pluck('id')->all(), $filters);

        $summaryRows = [];
        $detailRows = [];

        $noSummary = 1;
        $noDetail = 1;

        foreach ($products as $product) {
            $events = $eventsByProduct[$product->id] ?? collect();
            $matchesProd = true;
            if ($filters['q'] !== '') {
                $needle = mb_strtolower($filters['q']);
                $matchesProd = str_contains(mb_strtolower("{$product->nama} {$product->sku} {$product->barcode}"), $needle);
            }
            if ($filters['q'] !== '' && ! $matchesProd && $events->isEmpty()) {
                continue;
            }
            if (($filters['only_with_activity'] || $filters['direction'] !== '' || $filters['supplier_id']) && $events->isEmpty()) {
                continue;
            }

            $unit = $product->unit?->nama ?? 'Pcs';
            $qtyIn = (float) $events->where('direction', 'in')->sum('qty');
            $qtyOut = (float) $events->where('direction', 'out')->sum('qty');
            $qtyPending = (float) $events->where('direction', 'pending_qc')->sum('qty');

            $summaryRows[] = [
                $noSummary++,
                $product->sku,
                $product->nama,
                $product->kategori_display,
                $product->segment_label,
                ($product->is_subsidi || $product->is_pupuk_subsidi) ? 'Subsidi' : 'Non-Subsidi',
                $unit,
                $qtyIn,
                $qtyOut,
                $qtyPending,
                (float) $product->stok_gudang,
                (float) $product->stok_jual,
                $events->count(),
            ];

            foreach ($events->sortByDesc('sort_ts') as $ev) {
                $detailStr = collect($ev['party_details'] ?? [])
                    ->map(fn ($d) => ($d['label'] ?? '').': '.($d['value'] ?? ''))
                    ->implode(' | ');
                $subRefStr = collect($ev['sub_references'] ?? [])
                    ->map(fn ($d) => ($d['label'] ?? '').': '.($d['value'] ?? ''))
                    ->implode(' | ');

                $detailRows[] = [
                    $noDetail++,
                    $ev['tanggal_wib'],
                    $product->sku,
                    $product->nama,
                    $ev['direction_label'],
                    $ev['via_label'],
                    $ev['reference_no'] ?: '-',
                    (float) $ev['qty'],
                    $unit,
                    $ev['packaging_info'] ?: '-',
                    $ev['party_name'] ?: '-',
                    trim($detailStr.($subRefStr ? ' | '.$subRefStr : ''), ' |') ?: '-',
                    $ev['actor_label'] ?: '-',
                    $ev['notes'] ?: '-',
                ];
            }
        }

        $spreadsheet = new Spreadsheet();
        $this->populateStyledWorksheet(
            sheet: $spreadsheet->getActiveSheet(),
            title: 'Ringkasan per Barang',
            headers: ['No', 'SKU', 'Nama Barang', 'Kategori', 'Segmen', 'Status Subsidi', 'Satuan', 'Total Masuk', 'Total Keluar', 'Menunggu QC', 'Stok Gudang', 'Stok Etalase POS', 'Jumlah Aktivitas'],
            rows: $summaryRows,
            textColumnIndexes: [2]
        );

        $detailSheet = $spreadsheet->createSheet();
        $this->populateStyledWorksheet(
            sheet: $detailSheet,
            title: 'Rincian Riwayat',
            headers: ['No', 'Waktu (WIB)', 'SKU', 'Nama Barang', 'Arah', 'Masuk / Keluar Via', 'No. Referensi', 'Qty', 'Satuan', 'Kemasan / Konversi', 'Penyalur / Pembeli', 'Detail Pihak & Transaksi', 'Petugas', 'Catatan'],
            rows: $detailRows,
            textColumnIndexes: [2, 3, 7]
        );

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function writeSpreadsheetToTempFile(Spreadsheet $spreadsheet, string $prefix = 'riwayat_barang'): string
    {
        $dir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($dir);
        $path = $dir.'/'.$prefix.'_'.date('Ymd_His').'_'.Str::random(6).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    /**
     * Collect normalized movement events grouped by product_id across all transactional tables.
     *
     * @param  array<int>  $productIds
     * @return array<int, Collection<int, array<string, mixed>>>
     */
    private function collectNormalizedEvents(array $productIds, array $filters): array
    {
        if (empty($productIds)) {
            return [];
        }

        $tz = $filters['timezone'] ?? 'Asia/Jakarta';
        $startBound = $filters['start_date'].' 00:00:00';
        $endBound = $filters['end_date'].' 23:59:59';
        $startCarbon = Carbon::parse($startBound, $tz);
        $endCarbon = Carbon::parse($endBound, $tz);

        $grouped = [];
        $pushEvent = function (int $productId, array $event) use (&$grouped, $filters): void {
            if ($filters['direction'] !== '' && $event['direction'] !== $filters['direction']) {
                return;
            }
            if ($filters['supplier_id']) {
                $evSup = $event['supplier_id'] ?? null;
                if ((int) $evSup !== (int) $filters['supplier_id']) {
                    return;
                }
            }
            if ($filters['q'] !== '' && ! str_contains($event['search_blob'], mb_strtolower($filters['q']))) {
                // Keep event if product itself matches q (checked in caller), otherwise filter out
                if (! ($event['matches_product_only_fallback'] ?? false)) {
                    $event['matched_q_event'] = false;
                }
            } else {
                $event['matched_q_event'] = true;
            }

            if ($filters['q'] !== '' && ! $event['matched_q_event']) {
                // Check if caller product name matches q directly; if not, skip unrelated events
                if (! str_contains($event['product_search_blob'], mb_strtolower($filters['q']))) {
                    return;
                }
            }

            $grouped[$productId] ??= collect();
            $grouped[$productId]->push($event);
        };

        $stbMetaCache = [];
        $loadStbMeta = function (int $stbId) use (&$stbMetaCache): array {
            if (! array_key_exists($stbId, $stbMetaCache)) {
                $raw = $this->config->get("stb_item_meta_{$stbId}");
                $stbMetaCache[$stbId] = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
            }

            return $stbMetaCache[$stbId];
        };

        $canViewStb = kdkmp_can('stb', 'can_view');
        $canViewSale = kdkmp_can('penjualan', 'can_view');
        $canViewQc = kdkmp_can('qc_gudang', 'can_view');

        // 1. STB Items (Masuk via STB & QC Droping or Antrean Menunggu QC)
        $stbItems = StbItem::with([
            'product.unit',
            'stb.supplier',
            'stb.receiver',
            'stb.inspections.inspector',
        ])
            ->whereIn('product_id', $productIds)
            ->whereHas('stb', function ($q) use ($startBound, $endBound) {
                $q->whereBetween('tanggal_terima', [$startBound, $endBound])
                    ->orWhereHas('inspections', fn ($iq) => $iq->whereBetween('inspected_at', [$startBound, $endBound]));
            })
            ->get();

        foreach ($stbItems as $item) {
            $stb = $item->stb;
            $product = $item->product;
            if (! $stb || ! $product) {
                continue;
            }

            $inspection = $stb->inspections->sortByDesc('inspected_at')->first();
            $isCompleted = $stb->qc_status === 'completed' || $item->qc_checked;
            $eventDt = $isCompleted && $inspection?->inspected_at
                ? $inspection->inspected_at->copy()->setTimezone($tz)
                : ($stb->tanggal_terima ? $stb->tanggal_terima->copy()->setTimezone($tz) : now($tz));

            if ($eventDt->lt($startCarbon) || $eventDt->gt($endCarbon)) {
                continue;
            }

            $qtyShown = $isCompleted ? (float) $item->qty_baik : (float) $item->qty_diterima;
            if ($isCompleted && $qtyShown <= 0) {
                // Full damaged items appear in ReturnItem (sumber_retur = qc_droping)
                continue;
            }

            $metaMap = $loadStbMeta($stb->id);
            $meta = $metaMap[(string) $item->id] ?? [];
            $unit = $product->unit?->nama ?? 'Pcs';
            $qtyAtas = ! empty($meta['qty_atas']) ? (float) $meta['qty_atas'] : null;
            $satuanAtas = ! empty($meta['satuan_atas']) ? (string) $meta['satuan_atas'] : null;

            $packagingInfo = null;
            if ($qtyAtas && $satuanAtas) {
                $packagingInfo = "Cetak STB: {$this->fmtNum($qtyAtas)} {$satuanAtas} (= {$this->fmtNum((float) $item->qty_diterima)} {$unit})";
                if (! empty($meta['keterangan']) && str_contains((string) $meta['keterangan'], 'Konversi:')) {
                    $packagingInfo .= ' • '.$meta['keterangan'];
                }
            } elseif (! empty($meta['keterangan'])) {
                $packagingInfo = (string) $meta['keterangan'];
            }

            $subRefs = array_values(array_filter([
                $stb->no_do ? ['label' => 'No. DO', 'value' => $stb->no_do] : null,
                $stb->no_po ? ['label' => 'No. PO', 'value' => $stb->no_po] : null,
                ['label' => 'Tgl Terima STB', 'value' => format_tanggal_id($stb->tanggal_terima, true)],
                $item->kode_batch ? ['label' => 'Kode Batch', 'value' => $item->kode_batch] : null,
                $item->expired_date ? ['label' => 'Expired', 'value' => format_tanggal_id($item->expired_date)] : null,
                $item->kondisi_gas ? ['label' => 'Kondisi Tabung', 'value' => $item->kondisi_gas] : null,
            ]));

            $sup = $stb->supplier;
            $partyDetails = array_values(array_filter([
                $sup?->kategori ? ['label' => 'Kategori Penyalur', 'value' => $sup->kategori] : null,
                $sup?->pic ? ['label' => 'PIC Penyalur', 'value' => $sup->pic] : null,
                $item->harga_beli_satuan > 0 ? ['label' => 'Harga Beli Satuan', 'value' => $this->fmtRp((float) $item->harga_beli_satuan)] : null,
                ((float) $item->qty_rusak > 0) ? ['label' => 'Qty Rusak ke Retur', 'value' => $this->fmtNum((float) $item->qty_rusak).' '.$unit] : null,
            ]));

            $actors = [];
            if ($stb->receiver) {
                $actors[] = 'Penerima: '.$stb->receiver->name;
            }
            if ($inspection?->inspector) {
                $actors[] = 'QC: '.$inspection->inspector->name;
            }

            $direction = $isCompleted ? 'in' : 'pending_qc';
            $viaLabel = $isCompleted
                ? 'Masuk via STB & QC Droping'
                : 'Penerimaan STB (Menunggu QC)';

            $prodSearch = mb_strtolower("{$product->nama} {$product->sku} {$product->barcode}");
            $searchBlob = mb_strtolower(implode(' ', array_filter([
                $prodSearch,
                $stb->no_stb,
                $stb->no_do,
                $stb->no_po,
                $sup?->nama,
                $sup?->kode,
                $sup?->pic,
                $item->kode_batch,
                $viaLabel,
                $stb->receiver?->name,
                $inspection?->inspector?->name,
                $stb->catatan,
                $packagingInfo,
            ])));

            $pushEvent($product->id, [
                'id' => 'stb-item-'.$item->id,
                'sort_ts' => $eventDt->timestamp,
                'tanggal_wib' => format_tanggal_id($eventDt, true),
                'direction' => $direction,
                'direction_label' => $isCompleted ? 'MASUK' : 'MENUNGGU QC',
                'via_label' => $viaLabel,
                'qty' => $qtyShown,
                'qty_fmt' => ($isCompleted ? '+' : '~').$this->fmtNum($qtyShown),
                'unit' => $unit,
                'packaging_info' => $packagingInfo,
                'reference_no' => $stb->no_stb,
                'sub_references' => $subRefs,
                'supplier_id' => $stb->supplier_id,
                'party_role' => 'Penyalur / Agen',
                'party_name' => $sup?->nama ?? '-',
                'party_badges' => array_values(array_filter([
                    $sup?->kategori,
                    $isCompleted ? 'Lolos QC → Masuk Gudang' : 'Belum QC (Belum Masuk Stok)',
                ])),
                'party_details' => $partyDetails,
                'actor_label' => implode(' • ', $actors) ?: '-',
                'notes' => $inspection?->catatan ?: ($stb->catatan ?: null),
                'doc_url' => $canViewStb ? route('stb.pdf', $stb) : null,
                'doc_label' => $canViewStb ? 'PDF STB' : null,
                'product_search_blob' => $prodSearch,
                'search_blob' => $searchBlob,
            ]);
        }

        // 2. Sale Items (Keluar via Penjualan POS — detail pembeli & transaksi selengkap mungkin)
        $saleItems = SaleItem::with([
            'product.unit',
            'sale.customer',
            'sale.cashier',
            'sale.paymentMethod',
        ])
            ->whereIn('product_id', $productIds)
            ->whereHas('sale', fn ($q) => $q->whereBetween('tanggal_transaksi', [$startBound, $endBound]))
            ->get();

        foreach ($saleItems as $sItem) {
            $sale = $sItem->sale;
            $product = $sItem->product;
            if (! $sale || ! $product) {
                continue;
            }

            $eventDt = $sale->tanggal_transaksi ? $sale->tanggal_transaksi->copy()->setTimezone($tz) : now($tz);
            $cust = $sale->customer;
            $unit = $product->unit?->nama ?? 'Pcs';

            $partyBadges = [];
            if ($cust) {
                $partyBadges[] = $cust->asal_wilayah ?: 'Terdaftar';
                if ($cust->is_anggota_koperasi) {
                    $partyBadges[] = 'Anggota'.($cust->nomor_anggota ? " ({$cust->nomor_anggota})" : '');
                }
                if ($cust->is_petani_erdkk) {
                    $partyBadges[] = 'Petani e-RDKK';
                }
            } else {
                $partyBadges[] = 'Pembeli Umum / Walk-in';
            }
            if ($sale->external_app_source) {
                $partyBadges[] = $sale->external_app_source;
            }

            $partyDetails = array_values(array_filter([
                ['label' => 'Harga Satuan', 'value' => $this->fmtRp((float) $sItem->harga_satuan)],
                ['label' => 'Subtotal', 'value' => $this->fmtRp((float) $sItem->subtotal)],
                ['label' => 'Pembayaran', 'value' => ($sale->paymentMethod?->nama ?? strtoupper((string) $sale->tipe_pembayaran)).' ('.($sale->tipe_pembayaran === 'tunai' ? 'Tunai' : 'Non-Tunai').')'],
                $cust?->nik_masked ? ['label' => 'NIK', 'value' => $cust->nik_masked] : null,
                $cust?->no_whatsapp ? ['label' => 'No. HP/WA', 'value' => $cust->no_whatsapp] : null,
                $cust?->alamat_singkat ? ['label' => 'Alamat', 'value' => $cust->alamat_singkat] : null,
                $cust?->nama_poktan ? ['label' => 'Poktan', 'value' => $cust->nama_poktan] : null,
                ($sale->has_pupuk_subsidi || $product->is_pupuk_subsidi) && $sale->musim_tanam
                    ? ['label' => 'Musim Tanam', 'value' => $sale->musim_tanam]
                    : null,
                ($sale->has_pupuk_subsidi || $product->is_pupuk_subsidi) && $sale->status_pengambilan_pupuk
                    ? ['label' => 'Pengambilan', 'value' => $sale->status_pengambilan_pupuk.($sale->nama_pengambil ? " (Pengambil: {$sale->nama_pengambil})" : '')]
                    : null,
            ]));

            $subRefs = array_values(array_filter([
                ['label' => 'Sumber Barang', 'value' => $sItem->sumber_barang ?: $product->sumber_barang],
                $sale->external_app_source ? ['label' => 'Aplikasi Luar', 'value' => $sale->external_app_source.($sale->external_ref_number ? " ({$sale->external_ref_number})" : '')] : null,
            ]));

            $buyerName = $cust?->nama_lengkap ?: 'Pembeli Umum (Walk-in)';
            $prodSearch = mb_strtolower("{$product->nama} {$product->sku} {$product->barcode}");
            $searchBlob = mb_strtolower(implode(' ', array_filter([
                $prodSearch,
                $sale->no_nota,
                $buyerName,
                $cust?->asal_wilayah,
                $cust?->nik_masked,
                $cust?->no_whatsapp,
                $cust?->alamat_singkat,
                $cust?->nama_poktan,
                $cust?->nomor_anggota,
                $sale->nama_pengambil,
                $sale->musim_tanam,
                $sale->external_app_source,
                $sale->external_ref_number,
                $sale->paymentMethod?->nama,
                $sale->cashier?->name,
                $sale->catatan,
                'keluar penjualan pos',
            ])));

            $pushEvent($product->id, [
                'id' => 'sale-item-'.$sItem->id,
                'sort_ts' => $eventDt->timestamp,
                'tanggal_wib' => format_tanggal_id($eventDt, true),
                'direction' => 'out',
                'direction_label' => 'KELUAR',
                'via_label' => 'Keluar via Penjualan POS',
                'qty' => (float) $sItem->qty,
                'qty_fmt' => '-'.$this->fmtNum((float) $sItem->qty),
                'unit' => $unit,
                'packaging_info' => null,
                'reference_no' => $sale->no_nota,
                'sub_references' => $subRefs,
                'supplier_id' => null,
                'party_role' => 'Pembeli / Konsumen',
                'party_name' => $buyerName,
                'party_badges' => $partyBadges,
                'party_details' => $partyDetails,
                'actor_label' => 'Kasir: '.($sale->cashier?->name ?? '-'),
                'notes' => $sale->catatan,
                'doc_url' => $canViewSale ? route('penjualan.nota-pdf', $sale) : null,
                'doc_label' => $canViewSale ? 'Nota PDF' : null,
                'product_search_blob' => $prodSearch,
                'search_blob' => $searchBlob,
            ]);
        }

        // 3. Returns (Keluar Retur ke Penyalur + Masuk Retur Pengganti jika Ganti Barang Baru)
        $returns = ReturnItem::with(['product.unit', 'supplier', 'stb', 'creator', 'resolver'])
            ->whereIn('product_id', $productIds)
            ->where(function ($q) use ($startBound, $endBound) {
                $q->whereBetween('tanggal_retur', [$startBound, $endBound])
                    ->orWhereBetween('tanggal_selesai', [$startBound, $endBound]);
            })
            ->get();

        foreach ($returns as $ret) {
            $product = $ret->product;
            if (! $product) {
                continue;
            }
            $unit = $product->unit?->nama ?? 'Pcs';
            $sup = $ret->supplier;
            $prodSearch = mb_strtolower("{$product->nama} {$product->sku} {$product->barcode}");

            // 3a. Pengeluaran / Pengajuan Retur
            if ($ret->tanggal_retur) {
                $retDt = $ret->tanggal_retur->copy()->setTimezone($tz);
                if ($retDt->gte($startCarbon) && $retDt->lte($endCarbon)) {
                    $sumberLabel = $ret->sumber_retur === 'qc_droping' ? 'QC Droping' : 'Retur Mandiri / Batch';
                    $searchBlob = mb_strtolower(implode(' ', array_filter([
                        $prodSearch,
                        $ret->no_retur,
                        $ret->stb?->no_stb,
                        $sup?->nama,
                        $ret->alasan,
                        $ret->status,
                        $ret->jenis_penyelesaian,
                        $ret->creator?->name,
                        'retur keluar penyalur',
                    ])));

                    $pushEvent($product->id, [
                        'id' => 'retur-out-'.$ret->id,
                        'sort_ts' => $retDt->timestamp,
                        'tanggal_wib' => format_tanggal_id($retDt, true),
                        'direction' => 'out',
                        'direction_label' => 'KELUAR (RETUR)',
                        'via_label' => 'Retur Barang ke Penyalur',
                        'qty' => (float) $ret->qty,
                        'qty_fmt' => '-'.$this->fmtNum((float) $ret->qty),
                        'unit' => $unit,
                        'packaging_info' => null,
                        'reference_no' => $ret->no_retur,
                        'sub_references' => array_values(array_filter([
                            ['label' => 'Sumber Retur', 'value' => $sumberLabel],
                            $ret->stb?->no_stb ? ['label' => 'Asal STB', 'value' => $ret->stb->no_stb] : null,
                            ['label' => 'Status', 'value' => strtoupper((string) $ret->status)],
                        ])),
                        'supplier_id' => $ret->supplier_id,
                        'party_role' => 'Penyalur Tujuan Retur',
                        'party_name' => $sup?->nama ?? '-',
                        'party_badges' => array_values(array_filter([
                            $sumberLabel,
                            $ret->jenis_penyelesaian ?: 'Menunggu Penyelesaian',
                        ])),
                        'party_details' => [
                            ['label' => 'Alasan Retur', 'value' => $ret->alasan],
                        ],
                        'actor_label' => 'Dicatat oleh: '.($ret->creator?->name ?? '-'),
                        'notes' => $ret->alasan,
                        'doc_url' => $canViewQc ? route('qc.retur.pdf', $ret) : null,
                        'doc_label' => $canViewQc ? 'PDF Retur' : null,
                        'product_search_blob' => $prodSearch,
                        'search_blob' => $searchBlob,
                    ]);
                }
            }

            // 3b. Masuk Retur Pengganti (Ganti Barang Baru -> increment stok_gudang)
            if ($ret->status === 'selesai' && $ret->jenis_penyelesaian === 'Ganti Barang Baru' && $ret->tanggal_selesai) {
                $doneDt = $ret->tanggal_selesai->copy()->setTimezone($tz);
                if ($doneDt->gte($startCarbon) && $doneDt->lte($endCarbon)) {
                    $searchBlob = mb_strtolower(implode(' ', array_filter([
                        $prodSearch,
                        $ret->no_retur,
                        $sup?->nama,
                        'ganti barang baru masuk retur pengganti',
                        $ret->resolver?->name,
                    ])));

                    $pushEvent($product->id, [
                        'id' => 'retur-in-'.$ret->id,
                        'sort_ts' => $doneDt->timestamp,
                        'tanggal_wib' => format_tanggal_id($doneDt, true),
                        'direction' => 'in',
                        'direction_label' => 'MASUK',
                        'via_label' => 'Masuk via Retur Pengganti',
                        'qty' => (float) $ret->qty,
                        'qty_fmt' => '+'.$this->fmtNum((float) $ret->qty),
                        'unit' => $unit,
                        'packaging_info' => null,
                        'reference_no' => $ret->no_retur,
                        'sub_references' => [
                            ['label' => 'Penyelesaian', 'value' => 'Ganti Barang Baru (Masuk Gudang)'],
                        ],
                        'supplier_id' => $ret->supplier_id,
                        'party_role' => 'Penyalur Pengganti',
                        'party_name' => $sup?->nama ?? '-',
                        'party_badges' => ['Pengganti Retur Selesai'],
                        'party_details' => [
                            ['label' => 'Alasan Awal', 'value' => $ret->alasan],
                        ],
                        'actor_label' => 'Diselesaikan: '.($ret->resolver?->name ?? '-'),
                        'notes' => 'Penggantian fisik barang baru masuk ke Stok Gudang.',
                        'doc_url' => $canViewQc ? route('qc.retur.pdf', $ret) : null,
                        'doc_label' => $canViewQc ? 'PDF Retur' : null,
                        'product_search_blob' => $prodSearch,
                        'search_blob' => $searchBlob,
                    ]);
                }
            }
        }

        // 4. Product Batches Manual (stb_id IS NULL)
        $manualBatches = ProductBatch::with(['product.unit', 'supplier', 'creator'])
            ->whereIn('product_id', $productIds)
            ->whereNull('stb_id')
            ->whereBetween('created_at', [$startBound, $endBound])
            ->get();

        foreach ($manualBatches as $batch) {
            $product = $batch->product;
            if (! $product) {
                continue;
            }
            $eventDt = $batch->created_at ? $batch->created_at->copy()->setTimezone($tz) : now($tz);
            $unit = $product->unit?->nama ?? 'Pcs';
            $sup = $batch->supplier;
            $prodSearch = mb_strtolower("{$product->nama} {$product->sku} {$product->barcode}");
            $searchBlob = mb_strtolower(implode(' ', array_filter([
                $prodSearch,
                $batch->kode_batch,
                $sup?->nama,
                $batch->notes,
                $batch->creator?->name,
                'batch manual kedaluwarsa masuk',
            ])));

            $pushEvent($product->id, [
                'id' => 'batch-'.$batch->id,
                'sort_ts' => $eventDt->timestamp,
                'tanggal_wib' => format_tanggal_id($eventDt, true),
                'direction' => 'in',
                'direction_label' => 'MASUK',
                'via_label' => 'Input Batch Manual',
                'qty' => (float) $batch->qty_awal,
                'qty_fmt' => '+'.$this->fmtNum((float) $batch->qty_awal),
                'unit' => $unit,
                'packaging_info' => null,
                'reference_no' => $batch->kode_batch,
                'sub_references' => array_values(array_filter([
                    $batch->expired_date ? ['label' => 'Expired Date', 'value' => format_tanggal_id($batch->expired_date)] : ['label' => 'Kedaluwarsa', 'value' => 'Non-Expired'],
                    ['label' => 'Qty Sisa Batch', 'value' => $this->fmtNum((float) $batch->qty_sisa).' '.$unit],
                ])),
                'supplier_id' => $batch->supplier_id,
                'party_role' => 'Penyalur / Sumber Batch',
                'party_name' => $sup?->nama ?? 'Pencatatan Manual Gudang',
                'party_badges' => ['Batch Produk'],
                'party_details' => [],
                'actor_label' => 'Petugas: '.($batch->creator?->name ?? '-'),
                'notes' => $batch->notes,
                'doc_url' => null,
                'doc_label' => null,
                'product_search_blob' => $prodSearch,
                'search_blob' => $searchBlob,
            ]);
        }

        // 5. StockMovement records (Transfer Gudang -> Etalase POS, Stok Awal Master, Koreksi Master)
        if (Schema::hasTable('stock_movements')) {
            $movements = StockMovement::with(['product.unit', 'creator'])
                ->whereIn('product_id', $productIds)
                ->whereBetween('occurred_at', [$startBound, $endBound])
                ->get();

            foreach ($movements as $mv) {
                $product = $mv->product;
                if (! $product) {
                    continue;
                }
                $eventDt = $mv->occurred_at ? $mv->occurred_at->copy()->setTimezone($tz) : now($tz);
                $unit = $product->unit?->nama ?? 'Pcs';

                [$dirLabel, $viaLabel, $qtyPrefix] = match ($mv->movement_type) {
                    'transfer_etalase' => ['INTERNAL', 'Transfer Gudang → Etalase POS', '⇄ '],
                    'stok_awal_master' => ['MASUK', 'Stok Awal Master Produk', '+'],
                    'stock_opname_rak' => match ($mv->direction) {
                        'in' => ['MASUK', 'Stock Opname Rak / Display (+)', '+'],
                        'out' => ['KELUAR', 'Stock Opname Rak / Display (-)', '-'],
                        default => ['INTERNAL', 'Stock Opname Rak / Display (Cocok)', '⇄ '],
                    },
                    default => match ($mv->direction) {
                        'in' => ['MASUK', 'Koreksi Stok Masuk (Master Produk)', '+'],
                        'out' => ['KELUAR', 'Koreksi Stok Keluar (Master Produk)', '-'],
                        default => ['INTERNAL', 'Penyesuaian Saldo Gudang / POS', '⇄ '],
                    },
                };

                $details = [];
                if ($mv->qty_before_gudang !== null && $mv->qty_after_gudang !== null) {
                    $details[] = [
                        'label' => 'Stok Gudang',
                        'value' => $this->fmtNum((float) $mv->qty_before_gudang).' → '.$this->fmtNum((float) $mv->qty_after_gudang).' '.$unit,
                    ];
                }
                if ($mv->qty_before_jual !== null && $mv->qty_after_jual !== null) {
                    $details[] = [
                        'label' => 'Stok Etalase POS',
                        'value' => $this->fmtNum((float) $mv->qty_before_jual).' → '.$this->fmtNum((float) $mv->qty_after_jual).' '.$unit,
                    ];
                }

                $prodSearch = mb_strtolower("{$product->nama} {$product->sku} {$product->barcode}");
                $searchBlob = mb_strtolower(implode(' ', array_filter([
                    $prodSearch,
                    $viaLabel,
                    $mv->reference_number,
                    $mv->description,
                    $mv->creator?->name,
                ])));

                $pushEvent($product->id, [
                    'id' => 'mv-'.$mv->id,
                    'sort_ts' => $eventDt->timestamp,
                    'tanggal_wib' => format_tanggal_id($eventDt, true),
                    'direction' => $mv->direction,
                    'direction_label' => $dirLabel,
                    'via_label' => $viaLabel,
                    'qty' => (float) $mv->qty,
                    'qty_fmt' => $qtyPrefix.$this->fmtNum((float) $mv->qty),
                    'unit' => $unit,
                    'packaging_info' => null,
                    'reference_no' => $mv->reference_number ?: ('MV-'.str_pad((string) $mv->id, 5, '0', STR_PAD_LEFT)),
                    'sub_references' => [],
                    'supplier_id' => null,
                    'party_role' => 'Operasional Internal',
                    'party_name' => 'Gudang / Etalase KDKMP',
                    'party_badges' => [$dirLabel],
                    'party_details' => $details,
                    'actor_label' => 'Petugas: '.($mv->creator?->name ?? '-'),
                    'notes' => $mv->description,
                    'doc_url' => null,
                    'doc_label' => null,
                    'product_search_blob' => $prodSearch,
                    'search_blob' => $searchBlob,
                ]);
            }
        }

        // 6. Gas Circulation Logs (pengambilan_agen & stock_opname) linked to Gas LPG products
        $gasBalancesBySize = GasCylinderBalance::with('product.unit')
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy('ukuran_gas');

        if ($gasBalancesBySize->isNotEmpty()) {
            $gasLogs = GasCirculationLog::with(['supplier', 'creator'])
                ->whereIn('ukuran_gas', $gasBalancesBySize->keys()->all())
                ->whereIn('tipe_aktivitas', ['pengambilan_agen', 'stock_opname'])
                ->whereBetween('tanggal', [$startBound, $endBound])
                ->get();

            foreach ($gasLogs as $gl) {
                $bal = $gasBalancesBySize->get($gl->ukuran_gas);
                $product = $bal?->product;
                if (! $product) {
                    continue;
                }
                $eventDt = $gl->tanggal ? $gl->tanggal->copy()->setTimezone($tz) : now($tz);
                $unit = $product->unit?->nama ?? 'Tabung';
                $isAgen = $gl->tipe_aktivitas === 'pengambilan_agen';
                $qtyShown = $isAgen
                    ? abs((int) $gl->qty_kosong_delta)
                    : (abs((int) $gl->qty_isi_delta) + abs((int) $gl->qty_kosong_delta) + abs((int) $gl->qty_rusak_delta));

                if ($qtyShown <= 0) {
                    continue;
                }

                $direction = $isAgen ? 'out' : 'internal';
                $dirLabel = $isAgen ? 'KELUAR (GAS)' : 'INTERNAL';
                $viaLabel = $isAgen
                    ? 'Pengambilan Tabung Gas Kosong oleh Agen'
                    : 'Stock Opname Sirkulasi Tabung Gas';
                $sup = $gl->supplier;
                $prodSearch = mb_strtolower("{$product->nama} {$product->sku} {$product->barcode}");
                $searchBlob = mb_strtolower(implode(' ', array_filter([
                    $prodSearch,
                    $viaLabel,
                    $gl->ukuran_gas,
                    $sup?->nama,
                    $gl->catatan,
                    $gl->creator?->name,
                ])));

                $pushEvent($product->id, [
                    'id' => 'gas-log-'.$gl->id,
                    'sort_ts' => $eventDt->timestamp,
                    'tanggal_wib' => format_tanggal_id($eventDt, true),
                    'direction' => $direction,
                    'direction_label' => $dirLabel,
                    'via_label' => $viaLabel,
                    'qty' => (float) $qtyShown,
                    'qty_fmt' => ($isAgen ? '-' : '⇄ ').$this->fmtNum((float) $qtyShown),
                    'unit' => $unit,
                    'packaging_info' => "Gas LPG {$gl->ukuran_gas}",
                    'reference_no' => 'GAS-'.str_pad((string) $gl->id, 5, '0', STR_PAD_LEFT),
                    'sub_references' => array_values(array_filter([
                        $gl->qty_isi_delta !== 0 ? ['label' => 'Delta Isi', 'value' => ($gl->qty_isi_delta > 0 ? '+' : '').$gl->qty_isi_delta] : null,
                        $gl->qty_kosong_delta !== 0 ? ['label' => 'Delta Kosong', 'value' => ($gl->qty_kosong_delta > 0 ? '+' : '').$gl->qty_kosong_delta] : null,
                        $gl->qty_rusak_delta !== 0 ? ['label' => 'Delta Rusak', 'value' => ($gl->qty_rusak_delta > 0 ? '+' : '').$gl->qty_rusak_delta] : null,
                    ])),
                    'supplier_id' => $gl->supplier_id,
                    'party_role' => $isAgen ? 'Agen / Penyalur Gas' : 'Opname Gudang Gas',
                    'party_name' => $sup?->nama ?? 'Gudang Gas KDKMP',
                    'party_badges' => ["LPG {$gl->ukuran_gas}"],
                    'party_details' => [],
                    'actor_label' => 'Petugas: '.($gl->creator?->name ?? '-'),
                    'notes' => $gl->catatan,
                    'doc_url' => null,
                    'doc_label' => null,
                    'product_search_blob' => $prodSearch,
                    'search_blob' => $searchBlob,
                ]);
            }
        }

        return $grouped;
    }

    private function paginateCollection(Collection $items, int $perPage, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));
        $total = $items->count();
        $slice = $items->forPage($page, $perPage)->values();

        return new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );
    }

    private function populateStyledWorksheet($sheet, string $title, array $headers, array $rows, array $textColumnIndexes = []): void
    {
        $sheet->setTitle(mb_substr($title, 0, 31));
        $colCount = count($headers);

        foreach ($headers as $idx => $heading) {
            $colNum = $idx + 1;
            $coord = Coordinate::stringFromColumnIndex($colNum).'1';
            $sheet->setCellValue($coord, $heading);
            $sheet->getStyle($coord)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '134E5E']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
        }
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->freezePane('A2');

        $r = 2;
        foreach ($rows as $rowValues) {
            foreach ($rowValues as $idx => $val) {
                $colNum = $idx + 1;
                $coord = Coordinate::stringFromColumnIndex($colNum).$r;
                if (in_array($colNum, $textColumnIndexes, true)) {
                    $sheet->setCellValueExplicit($coord, (string) ($val ?? ''), DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($coord, $val);
                }
                $sheet->getStyle($coord)->applyFromArray([
                    'font' => ['size' => 10],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
                ]);
            }
            $r++;
        }

        for ($col = 1; $col <= $colCount; $col++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }
    }

    private function fmtNum(float $num): string
    {
        if (abs($num - round($num)) < 0.005) {
            return number_format($num, 0, ',', '.');
        }

        return rtrim(rtrim(number_format($num, 2, ',', '.'), '0'), ',');
    }

    private function fmtRp(float $val): string
    {
        return 'Rp '.number_format($val, 0, ',', '.');
    }
}

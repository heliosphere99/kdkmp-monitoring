<?php

namespace App\Http\Controllers;

use App\Exports\RackDisplayExport;
use App\Exports\StockOpnameExport;
use App\Http\Requests\StoreRackItemRequest;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DynamicConfigService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RackDisplayController extends Controller
{
    protected function ensureModuleEnabled(): void
    {
        abort_if(
            kdkmp_setting('enable_rack_module', '1') !== '1',
            403,
            'Modul Manajemen Rak & Barang Display sedang dinonaktifkan di Master Pengaturan.'
        );
    }

    public function index(Request $request)
    {
        $this->ensureModuleEnabled();

        $activeTab = $request->query('tab', 'display') === 'stock-opname' ? 'stock-opname' : 'display';

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $filters = $this->extractFilters($request);
        $selectedRack = $filters['rack_id']
            ? Rack::withCount('items')->find($filters['rack_id'])
            : null;

        // Tab Display wajib memilih rak terlebih dahulu agar halaman ringan & fokus
        if ($selectedRack) {
            $rackItems = $this->buildFilteredQuery($filters)
                ->paginate($perPage)
                ->withQueryString();
            $fefoMap = $this->buildFefoMap($rackItems->getCollection());
            $productLocationsMap = $this->buildProductLocationsMap($rackItems->getCollection());
        } else {
            $rackItems = new LengthAwarePaginator([], 0, $perPage, 1, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);
            $fefoMap = [];
            $productLocationsMap = [];
        }

        // Data khusus Tab Stock Opname (semua produk aktif, termasuk yang belum disusun di rak)
        $opnameFilters = $this->extractOpnameFilters($request);
        $opnameProducts = $this->buildStockOpnameQuery($opnameFilters)
            ->paginate($perPage)
            ->withQueryString();
        $opnameCategories = Product::categoryNames(false);
        $opnameBaseActive = Product::query()->where('is_active', true);
        $opnameStats = [
            'total_products' => (clone $opnameBaseActive)->count(),
            'arranged_count' => (clone $opnameBaseActive)->whereHas('rackItems')->count(),
            'unarranged_count' => (clone $opnameBaseActive)->whereDoesntHave('rackItems')->count(),
            'zero_or_minus_count' => (clone $opnameBaseActive)->where('stok_jual', '<=', 0)->count(),
        ];

        $racksForFilter = Rack::query()
            ->withCount('items')
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (Rack $rack) => [
                'id' => $rack->id,
                'code' => $rack->code,
                'name' => $rack->name,
                'label' => $rack->code.' — '.$rack->name,
                'has_side_a' => (bool) $rack->has_side_a,
                'has_side_b' => (bool) $rack->has_side_b,
                'sides' => $rack->sides_list,
                'sides_badge' => $rack->sides_badge_label,
                'levels' => (int) $rack->levels,
                'location_detail' => $rack->location_detail,
                'photo_url' => $rack->photo_url,
                'photo_path' => $rack->photo_path,
                'is_active' => (bool) $rack->is_active,
                'items_count' => (int) $rack->items_count,
                'update_url' => route('rak.update', $rack),
            ])
            ->values();

        // Denah rak (planogram): jumlah barang per Sisi x Tingkat untuk rak terpilih
        $rackGrid = [];
        if ($selectedRack) {
            $counts = RackItem::query()
                ->where('rack_id', $selectedRack->id)
                ->selectRaw('side, level_number, COUNT(*) as total')
                ->groupBy('side', 'level_number')
                ->get();
            foreach ($counts as $row) {
                $rackGrid[$row->side][(int) $row->level_number] = (int) $row->total;
            }
        }

        // Statistik ringkas: hitung detail hanya bila rak sudah dipilih
        if ($selectedRack) {
            $statsItems = $this->buildFilteredQuery($filters)->get();
            $statsFefo = $this->buildFefoMap($statsItems);
            $stats = [
                'total_items' => $statsItems->count(),
                'total_products' => $statsItems->pluck('product_id')->unique()->count(),
                'expired' => collect($statsFefo)->filter(fn ($f) => $f && $f['status'] === 'kadaluwarsa')->count(),
                'near_expiry' => collect($statsFefo)->filter(fn ($f) => $f && $f['status'] === 'mendekati')->count(),
                'empty_stock' => $statsItems->filter(fn ($i) => (float) ($i->product?->stok_jual ?? 0) <= 0)->count(),
            ];
        } else {
            $totalPlaced = (int) $racksForFilter->sum('items_count');
            $stats = [
                'total_items' => $totalPlaced,
                'total_products' => 0,
                'expired' => 0,
                'near_expiry' => 0,
                'empty_stock' => 0,
            ];
        }

        $nextRackCode = Rack::generateNextCode();
        $totalRacks = Rack::count();

        $productsForSelect = Product::query()
            ->with('unit')
            ->where('is_active', true)
            ->orderBy('nama')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'nama' => strtoupper((string) $p->nama),
                'barcode' => (string) ($p->barcode ?: ($p->sku ?: '-')),
                'sku' => (string) ($p->sku ?: ''),
                'label' => strtoupper((string) $p->nama).' ['.($p->barcode ?: $p->sku ?: '-').']',
                'unit_name' => $p->unit?->nama ?? '-',
                'kemasan' => (string) ($p->keterangan_kemasan ?? ''),
                'thumb' => $p->thumbnail_url,
                'harga_jual' => (float) $p->harga_jual,
                'stok_jual' => (float) $p->stok_jual,
            ])
            ->values();

        return view('rak.display', compact(
            'activeTab',
            'rackItems',
            'fefoMap',
            'productLocationsMap',
            'filters',
            'opnameFilters',
            'opnameProducts',
            'opnameCategories',
            'opnameStats',
            'perPage',
            'racksForFilter',
            'selectedRack',
            'productsForSelect',
            'rackGrid',
            'stats',
            'nextRackCode',
            'totalRacks'
        ));
    }

    public function store(StoreRackItemRequest $request)
    {
        $this->ensureModuleEnabled();

        $rackId = (int) $request->input('rack_id');
        $side = strtoupper((string) $request->input('side'));
        $level = (int) $request->input('level_number');
        $notes = trim((string) $request->input('notes', '')) ?: null;

        $productIds = collect($request->input('product_ids', []))
            ->push($request->input('product_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $existing = RackItem::where('rack_id', $rackId)
            ->where('side', $side)
            ->where('level_number', $level)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $nextOrder = $request->filled('sort_order')
            ? (int) $request->input('sort_order')
            : ((int) RackItem::where('rack_id', $rackId)
                ->where('side', $side)
                ->where('level_number', $level)
                ->max('sort_order')) + 1;

        $added = 0;
        $skipped = 0;
        foreach ($productIds as $productId) {
            if (in_array($productId, $existing, true)) {
                $skipped++;
                continue;
            }
            RackItem::create([
                'rack_id' => $rackId,
                'product_id' => $productId,
                'side' => $side,
                'level_number' => $level,
                'sort_order' => $nextOrder++,
                'notes' => $notes,
            ]);
            $existing[] = $productId;
            $added++;
        }

        $rack = Rack::find($rackId);
        $position = ($rack?->name ?? 'Rak')." · Sisi {$side} · Tingkat {$level}";

        if ($added === 0) {
            return back()->with('warning', "Tidak ada barang baru ditambahkan — semua barang terpilih sudah ada di {$position}.");
        }

        $message = "{$added} barang berhasil disusun ke {$position}.";
        if ($skipped > 0) {
            $message .= " {$skipped} barang dilewati karena sudah ada di posisi tersebut.";
        }

        return back()->with('success', $message);
    }

    public function update(StoreRackItemRequest $request, RackItem $rackItem)
    {
        $this->ensureModuleEnabled();

        $rackItem->update([
            'rack_id' => (int) $request->input('rack_id'),
            'product_id' => (int) $request->input('product_id'),
            'side' => strtoupper((string) $request->input('side')),
            'level_number' => (int) $request->input('level_number'),
            'sort_order' => (int) ($request->input('sort_order') ?? 0),
            'notes' => trim((string) $request->input('notes', '')) ?: null,
        ]);

        return back()->with('success', 'Posisi susunan barang di rak berhasil diperbarui.');
    }

    public function destroy(RackItem $rackItem)
    {
        $this->ensureModuleEnabled();

        $rackItem->delete();

        return back()->with('success', 'Barang berhasil dihapus dari susunan rak.');
    }

    public function printA4(Request $request, DynamicConfigService $configService)
    {
        $this->ensureModuleEnabled();

        $filters = $this->extractFilters($request);
        $allItems = $this->buildFilteredQuery($filters)->get();
        $fefoMap = $this->buildFefoMap($allItems);
        $productLocationsMap = $this->buildProductLocationsMap($allItems);
        $filterInfo = $this->resolveFilterInfo($filters);
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';
        $managerName = $this->resolveManagerName();

        return view('rak.display-print', array_merge($configService->kopSuratWebData(), compact(
            'allItems',
            'fefoMap',
            'productLocationsMap',
            'filterInfo',
            'printedAt',
            'filters',
            'managerName'
        )));
    }

    public function exportExcel(Request $request)
    {
        $this->ensureModuleEnabled();

        $filters = $this->extractFilters($request);
        $allItems = $this->buildFilteredQuery($filters)->get();
        $fefoMap = $this->buildFefoMap($allItems);
        $productLocationsMap = $this->buildProductLocationsMap($allItems);
        $filterInfo = $this->resolveFilterInfo($filters);
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';

        $rows = $allItems->map(function (RackItem $item) use ($fefoMap, $productLocationsMap) {
            $fefo = $fefoMap[$item->product_id] ?? null;

            return [
                'item' => $item,
                'nearest_exp_label' => $fefo ? $fefo['date_formatted'].' ('.$fefo['status_text'].')' : '-',
                'all_locations' => $productLocationsMap[$item->product_id] ?? [],
            ];
        });

        $summaryText = $filterInfo['rack'].' • '.$filterInfo['side'].' • '.$filterInfo['level'];
        $filename = 'SO-Rak-Display-'.now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('Ymd-His').'.xlsx';

        return (new RackDisplayExport($rows, $summaryText, $printedAt))->download($filename);
    }

    public function saveStockOpname(Request $request, Product $product)
    {
        $this->ensureModuleEnabled();

        $validated = $request->validate([
            'stok_fisik' => ['required', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:300'],
        ], [
            'stok_fisik.required' => 'Stok fisik wajib diisi.',
            'stok_fisik.numeric' => 'Stok fisik harus berupa angka.',
            'stok_fisik.min' => 'Stok fisik tidak boleh negatif.',
        ]);

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $oldJual = (float) $product->stok_jual;
        $oldGudang = (float) $product->stok_gudang;
        $newJual = (float) $validated['stok_fisik'];
        $delta = round($newJual - $oldJual, 2);
        $note = trim((string) ($validated['catatan'] ?? ''));
        if ($note === '') {
            $note = 'Penyesuaian Stock Opname Rak / Display';
        }
        $nowTz = now($tz);
        $refNo = 'SO-'.$nowTz->format('Ymd-His');

        DB::transaction(function () use ($request, $product, $oldJual, $oldGudang, $newJual, $delta, $note, $nowTz, $refNo) {
            $product->update([
                'stok_jual' => $newJual,
            ]);

            $direction = $delta > 0.0001 ? 'in' : ($delta < -0.0001 ? 'out' : 'internal');

            StockMovement::recordSafe([
                'product_id' => $product->id,
                'movement_type' => 'stock_opname_rak',
                'direction' => $direction,
                'location' => 'stock_opname_rak',
                'qty' => abs($delta),
                'qty_before_gudang' => $oldGudang,
                'qty_after_gudang' => $oldGudang,
                'qty_before_jual' => $oldJual,
                'qty_after_jual' => $newJual,
                'reference_number' => $refNo,
                'description' => $note,
                'occurred_at' => $nowTz,
                'created_by' => $request->user()?->id,
            ]);
        });

        ActivityLogger::log(
            'STOCK_OPNAME',
            'Rak & Display',
            "Stock Opname {$product->nama} (SKU: {$product->sku}) — Stok Jual: {$oldJual} → {$newJual} | Selisih: {$delta} | Catatan: {$note}",
            $request->user(),
            $request
        );

        $fmtNew = number_format($newJual, fmod($newJual, 1) !== 0.0 ? 2 : 0, ',', '.');
        $fmtOld = number_format($oldJual, fmod($oldJual, 1) !== 0.0 ? 2 : 0, ',', '.');
        $msg = "Stock Opname {$product->nama} disimpan: {$fmtOld} → {$fmtNew} (tercatat di Riwayat Barang).";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'product_id' => $product->id,
                'stok_jual' => $newJual,
                'stok_jual_fmt' => $fmtNew,
                'selisih' => $delta,
                'reference_number' => $refNo,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function printStockOpnameA4(Request $request, DynamicConfigService $configService)
    {
        $this->ensureModuleEnabled();

        $filters = $this->extractOpnameFilters($request);
        $allProducts = $this->buildStockOpnameQuery($filters)->get();
        $filterInfo = $this->resolveOpnameFilterInfo($filters);
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';
        $managerName = $this->resolveManagerName();

        return view('rak.stock-opname-print', array_merge($configService->kopSuratWebData(), compact(
            'allProducts',
            'filterInfo',
            'printedAt',
            'filters',
            'managerName'
        )));
    }

    public function exportStockOpnameExcel(Request $request)
    {
        $this->ensureModuleEnabled();

        $filters = $this->extractOpnameFilters($request);
        $allProducts = $this->buildStockOpnameQuery($filters)->get();
        $filterInfo = $this->resolveOpnameFilterInfo($filters);
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';

        $summaryParts = [
            $filterInfo['rack_status'],
            $filterInfo['rack'],
            $filterInfo['kategori'],
        ];
        if ($filterInfo['q'] !== '-') {
            $summaryParts[] = 'Cari: '.$filterInfo['q'];
        }
        $summaryText = implode(' • ', $summaryParts);
        $filename = 'Stock-Opname-Semua-Produk-'.now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('Ymd-His').'.xlsx';

        return (new StockOpnameExport($allProducts, $summaryText, $printedAt))->download($filename);
    }

    protected function extractOpnameFilters(Request $request): array
    {
        $rackStatus = (string) $request->input('rack_status', '');
        if (! in_array($rackStatus, ['arranged', 'unarranged'], true)) {
            $rackStatus = '';
        }

        return [
            'q' => trim((string) $request->input('q', '')),
            'rack_status' => $rackStatus,
            'rack_id' => $request->filled('rack_id') ? (int) $request->input('rack_id') : null,
            'kategori' => trim((string) $request->input('kategori', '')),
        ];
    }

    protected function buildStockOpnameQuery(array $filters): Builder
    {
        $hasCatTable = Schema::hasTable('product_categories');
        $query = Product::query()
            ->with($hasCatTable ? ['unit', 'category', 'rackItems.rack'] : ['unit', 'rackItems.rack'])
            ->where('is_active', true);

        if ($filters['rack_status'] === 'arranged') {
            $query->whereHas('rackItems');
        } elseif ($filters['rack_status'] === 'unarranged') {
            $query->whereDoesntHave('rackItems');
        }

        if (! empty($filters['rack_id'])) {
            $query->whereHas('rackItems', fn ($q) => $q->where('rack_id', $filters['rack_id']));
        }

        if ($filters['kategori'] !== '') {
            $cat = $filters['kategori'];
            $query->where(function ($sub) use ($cat, $hasCatTable) {
                $sub->where('kategori', $cat);
                if ($hasCatTable) {
                    $sub->orWhereHas('category', fn ($cq) => $cq->where('nama', $cat));
                }
            });
        }

        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('nama', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%")
                    ->orWhereHas('rackItems.rack', function ($r) use ($q) {
                        $r->where('name', 'like', "%{$q}%")
                            ->orWhere('code', 'like', "%{$q}%");
                    });
            });
        }

        return $query->orderBy('nama');
    }

    protected function resolveOpnameFilterInfo(array $filters): array
    {
        $rackStatusLabel = match ($filters['rack_status']) {
            'arranged' => 'Sudah disusun di rak',
            'unarranged' => 'Belum disusun di rak',
            default => 'Semua status rak',
        };

        $rackLabel = 'Semua Rak';
        if (! empty($filters['rack_id'])) {
            $rack = Rack::find($filters['rack_id']);
            if ($rack) {
                $rackLabel = $rack->code.' — '.$rack->name;
            }
        }

        return [
            'rack_status' => $rackStatusLabel,
            'rack' => $rackLabel,
            'kategori' => $filters['kategori'] !== '' ? $filters['kategori'] : 'Semua Kategori',
            'q' => $filters['q'] !== '' ? $filters['q'] : '-',
        ];
    }

    protected function extractFilters(Request $request): array
    {
        return [
            'rack_id' => $request->filled('rack_id') ? (int) $request->input('rack_id') : null,
            'side' => in_array(strtoupper((string) $request->input('side', '')), ['A', 'B'], true)
                ? strtoupper((string) $request->input('side'))
                : '',
            'level_number' => $request->filled('level_number') ? (int) $request->input('level_number') : null,
            'q' => trim((string) $request->input('q', '')),
        ];
    }

    protected function buildFilteredQuery(array $filters): Builder
    {
        $query = RackItem::query()
            ->with([
                'rack',
                'product.unit',
                'product.batches' => fn ($q) => $q
                    ->where('qty_sisa', '>', 0)
                    ->whereNotNull('expired_date')
                    ->orderBy('expired_date', 'asc'),
            ]);

        if (! empty($filters['rack_id'])) {
            $query->where('rack_id', $filters['rack_id']);
        }

        if ($filters['side'] !== '') {
            $query->where('side', $filters['side']);
        }

        if (! empty($filters['level_number'])) {
            $query->where('level_number', $filters['level_number']);
        }

        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('notes', 'like', "%{$q}%")
                    ->orWhereHas('product', function ($p) use ($q) {
                        $p->where('nama', 'like', "%{$q}%")
                            ->orWhere('barcode', 'like', "%{$q}%")
                            ->orWhere('sku', 'like', "%{$q}%");
                    })
                    ->orWhereHas('rack', function ($r) use ($q) {
                        $r->where('name', 'like', "%{$q}%")
                            ->orWhere('code', 'like', "%{$q}%");
                    });
            });
        }

        return $query
            ->orderBy('rack_id')
            ->orderBy('side')
            ->orderBy('level_number')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    protected function buildFefoMap(Collection $rackItems): array
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $threshold = (int) kdkmp_setting('expired_threshold_days', 30);
        $map = [];

        foreach ($rackItems as $rackItem) {
            $product = $rackItem->product;
            if (! $product || isset($map[$product->id])) {
                continue;
            }

            if ($product->tanpa_kadaluarsa) {
                $map[$product->id] = null;
                continue;
            }

            $nearest = $product->batches->first();
            if (! $nearest || ! $nearest->expired_date) {
                $map[$product->id] = null;
                continue;
            }

            $days = $nearest->remainingDays($tz);
            $status = $nearest->expiryStatus($threshold, $tz);

            $badgeClass = match ($status) {
                'kadaluwarsa' => 'bg-rose-100 text-rose-700 border-rose-200',
                'mendekati' => 'bg-amber-100 text-amber-800 border-amber-200',
                default => 'bg-emerald-100 text-emerald-700 border-emerald-200',
            };

            $statusText = match ($status) {
                'kadaluwarsa' => 'Expired '.abs((int) $days).' hr lalu',
                'mendekati' => $days === 0 ? 'Hari ini!' : $days.' hari lagi',
                default => 'Aman ('.$days.' hr)',
            };

            $map[$product->id] = [
                'date_formatted' => $nearest->expired_date->format('d/m/Y'),
                'days_left' => $days,
                'status' => $status,
                'status_text' => $statusText,
                'badge_class' => $badgeClass,
                'batch_code' => $nearest->kode_batch,
            ];
        }

        return $map;
    }

    protected function buildProductLocationsMap(Collection $rackItems): array
    {
        $productIds = $rackItems->pluck('product_id')->filter()->unique()->values();
        if ($productIds->isEmpty()) {
            return [];
        }

        $allSlots = RackItem::query()
            ->with('rack')
            ->whereIn('product_id', $productIds)
            ->orderBy('rack_id')
            ->orderBy('side')
            ->orderBy('level_number')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $map = [];
        foreach ($allSlots as $slot) {
            $rackName = $slot->rack?->name ?? '-';
            $map[$slot->product_id][] = [
                'id' => $slot->id,
                'rack_id' => $slot->rack_id,
                'rack_code' => $slot->rack?->code ?? '-',
                'rack_name' => $rackName,
                'side' => $slot->side,
                'level_number' => (int) $slot->level_number,
                'label' => "{$rackName} · Sisi {$slot->side} · Tkt {$slot->level_number}",
            ];
        }

        return $map;
    }

    protected function resolveFilterInfo(array $filters): array
    {
        $rackLabel = 'Semua Rak';
        if (! empty($filters['rack_id'])) {
            $rack = Rack::find($filters['rack_id']);
            if ($rack) {
                $rackLabel = $rack->code.' — '.$rack->name;
            }
        }

        return [
            'rack' => $rackLabel,
            'side' => $filters['side'] !== '' ? 'Sisi '.$filters['side'] : 'Semua Sisi',
            'level' => ! empty($filters['level_number']) ? 'Tingkat '.$filters['level_number'] : 'Semua Tingkat',
            'q' => $filters['q'] !== '' ? $filters['q'] : '-',
        ];
    }

    protected function resolveManagerName(): ?string
    {
        $fromEmployee = Employee::query()
            ->where('jabatan', 'Manajer')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('nama_lengkap')
            ?: Employee::query()
                ->where('jabatan', 'Manajer')
                ->orderBy('id')
                ->value('nama_lengkap');

        if (! empty($fromEmployee)) {
            return (string) $fromEmployee;
        }

        $fromUser = User::query()
            ->where('role_jabatan', 'Manajer')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('name')
            ?: User::query()
                ->where('role_jabatan', 'Manajer')
                ->orderBy('id')
                ->value('name');

        return $fromUser ? (string) $fromUser : (kdkmp_setting('nama_ketua') ?: null);
    }
}

<?php

namespace App\Http\Controllers;

use App\Exports\RackDisplayExport;
use App\Http\Requests\StoreRackItemRequest;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\User;
use App\Services\DynamicConfigService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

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

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $filters = $this->extractFilters($request);
        $rackItems = $this->buildFilteredQuery($filters)
            ->paginate($perPage)
            ->withQueryString();

        $fefoMap = $this->buildFefoMap($rackItems->getCollection());
        $productLocationsMap = $this->buildProductLocationsMap($rackItems->getCollection());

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

        $selectedRack = $filters['rack_id']
            ? Rack::withCount('items')->find($filters['rack_id'])
            : null;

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

        // Statistik ringkas sesuai filter aktif (semua halaman)
        $statsItems = $this->buildFilteredQuery($filters)->get();
        $statsFefo = $this->buildFefoMap($statsItems);
        $stats = [
            'total_items' => $statsItems->count(),
            'total_products' => $statsItems->pluck('product_id')->unique()->count(),
            'expired' => collect($statsFefo)->filter(fn ($f) => $f && $f['status'] === 'kadaluwarsa')->count(),
            'near_expiry' => collect($statsFefo)->filter(fn ($f) => $f && $f['status'] === 'mendekati')->count(),
            'empty_stock' => $statsItems->filter(fn ($i) => (float) ($i->product?->stok_jual ?? 0) <= 0)->count(),
        ];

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
            'rackItems',
            'fefoMap',
            'productLocationsMap',
            'filters',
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

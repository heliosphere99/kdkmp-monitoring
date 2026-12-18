<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStbShareRequest;
use App\Models\AppSetting;
use App\Models\Product;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\Supplier;
use App\Models\WaTemplate;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\QrService;
use App\Services\StbPublicReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StbController extends Controller
{
    public function index(Request $request, DynamicConfigService $config, StbPublicReportService $reportService)
    {
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = Stb::with(['supplier', 'receiver', 'items.product.unit', 'inspections.inspector']);
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('no_stb', 'like', "%{$q}%")
                    ->orWhere('no_do', 'like', "%{$q}%")
                    ->orWhere('no_po', 'like', "%{$q}%");
            });
        }
        if ($supplierId = $request->query('supplier_id')) {
            $query->where('supplier_id', $supplierId);
        }
        if ($qc = $request->query('qc_status')) {
            $query->where('qc_status', $qc);
        }
        if ($tanggalDari = $request->query('tanggal_dari')) {
            $query->whereDate('tanggal_terima', '>=', $tanggalDari);
        }
        if ($tanggalSampai = $request->query('tanggal_sampai')) {
            $query->whereDate('tanggal_terima', '<=', $tanggalSampai);
        }

        if (in_array($sort, ['no_stb', 'no_do', 'tanggal_terima', 'qc_status'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->latest('tanggal_terima');
        }

        $stbs = $query->paginate($perPage)->withQueryString();
        $suppliers = Supplier::where('is_active', true)->orderBy('nama')->get();
        $products = Product::with('unit')->where('is_active', true)->orderBy('nama')->get();
        $waTemplates = WaTemplate::where('is_active', true)->whereIn('kategori', ['stb', 'umum'])->orderBy('nama')->get();

        $nextNoStb = $this->generateNextNoStb();
        $lastConversions = $this->loadLastConversions($config);
        $sharePayloads = $stbs->getCollection()->mapWithKeys(fn (Stb $stbItem) => [
            (string) $stbItem->id => $reportService->adminModalPayload($stbItem, 'stb'),
        ])->all();

        return view('stb.index', compact('stbs', 'suppliers', 'products', 'waTemplates', 'nextNoStb', 'lastConversions', 'sharePayloads'));
    }

    public function create(DynamicConfigService $config)
    {
        return view('stb.form', array_merge($this->formCatalogData($config), [
            'mode' => 'create',
            'stb' => null,
            'nextNoStb' => $this->generateNextNoStb(),
            'existingItems' => [],
            'baseCatatan' => '',
        ]));
    }

    public function edit(Stb $stb, DynamicConfigService $config)
    {
        $stb->load(['supplier', 'receiver', 'items.product.unit']);
        $rawMeta = $config->get("stb_item_meta_{$stb->id}");
        $itemMetaMap = is_string($rawMeta) ? (json_decode($rawMeta, true) ?: []) : (is_array($rawMeta) ? $rawMeta : []);

        $existingItems = $stb->items->map(function (StbItem $item) use ($itemMetaMap) {
            $meta = is_array($itemMetaMap[(string) $item->id] ?? null) ? $itemMetaMap[(string) $item->id] : [];
            $convNote = (string) ($meta['keterangan'] ?? '');
            $preset = $this->extractConversionPreset(null, $convNote);

            return [
                'product_id' => (string) $item->product_id,
                'qty_diterima' => (float) $item->qty_diterima,
                'harga_beli_satuan' => $item->harga_beli_satuan !== null ? (float) $item->harga_beli_satuan : '',
                'expired_date' => $item->expired_date ? $item->expired_date->format('Y-m-d') : '',
                'kode_batch' => (string) ($item->kode_batch ?? ''),
                'kondisi_gas' => (string) ($item->kondisi_gas ?: 'Tabung Isi'),
                'kondisi_item' => (string) ($meta['kondisi'] ?? 'Baik'),
                'catatan_konversi' => $convNote,
                'conv_preset' => $preset,
            ];
        })->values()->all();

        $rawCatatan = (string) ($stb->catatan ?? '');
        $baseCatatan = $rawCatatan;
        if ($stb->qc_status !== 'completed') {
            $markerPos = mb_strpos($rawCatatan, "\n\nRincian Konversi Kemasan:\n");
            if ($markerPos !== false) {
                $baseCatatan = trim(mb_substr($rawCatatan, 0, $markerPos));
            } elseif (str_starts_with($rawCatatan, "Rincian Konversi Kemasan:\n")) {
                $baseCatatan = '';
            }
        }

        return view('stb.form', array_merge($this->formCatalogData($config), [
            'mode' => 'edit',
            'stb' => $stb,
            'nextNoStb' => $stb->no_stb,
            'existingItems' => $existingItems,
            'baseCatatan' => $baseCatatan,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function formCatalogData(DynamicConfigService $config): array
    {
        return [
            'suppliers' => Supplier::where('is_active', true)->orderBy('nama')->get(),
            'products' => Product::with('unit')->where('is_active', true)->orderBy('nama')->get(),
            'lastConversions' => $this->loadLastConversions($config),
        ];
    }

    /**
     * @return array{0: ?string, 1: array<string, mixed>}
     */
    private function buildFinalCatatanAndPresets(?string $rawCatatan, array $items, $productNames, DynamicConfigService $config): array
    {
        $conversionLines = [];
        $updatedPresets = $this->loadLastConversions($config);

        foreach ($items as $item) {
            $pid = (string) $item['product_id'];
            $pName = $productNames[$item['product_id']] ?? "Produk #{$pid}";
            $convNote = trim((string) ($item['catatan_konversi'] ?? ''));

            if ($convNote !== '') {
                $conversionLines[] = "• {$pName} — {$convNote}";
            }

            $preset = $this->extractConversionPreset($item['conv_preset'] ?? null, $convNote);
            if ($preset !== null) {
                $updatedPresets[$pid] = $preset;
            }
        }

        $baseCatatan = trim((string) ($rawCatatan ?? ''));
        if (count($conversionLines) > 0) {
            $traceBlock = "Rincian Konversi Kemasan:\n".implode("\n", $conversionLines);
            $finalCatatan = $baseCatatan !== '' ? ($baseCatatan."\n\n".$traceBlock) : $traceBlock;
        } else {
            $finalCatatan = $baseCatatan !== '' ? $baseCatatan : null;
        }

        return [$finalCatatan, $updatedPresets];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function syncStbItems(Stb $stb, array $items): array
    {
        $itemPrintMeta = [];

        foreach ($items as $item) {
            $product = Product::with('unit')->find($item['product_id']);
            $stbItem = StbItem::create([
                'stb_id' => $stb->id,
                'product_id' => $item['product_id'],
                'qty_diterima' => $item['qty_diterima'],
                'harga_beli_satuan' => (isset($item['harga_beli_satuan']) && $item['harga_beli_satuan'] !== '') ? $item['harga_beli_satuan'] : ($product?->harga_beli ?? null),
                'expired_date' => ($item['expired_date'] ?? null) ?: null,
                'kode_batch' => ! empty($item['kode_batch']) ? strtoupper(trim($item['kode_batch'])) : null,
                'kondisi_gas' => ($product && $product->is_gas_lpg) ? (($item['kondisi_gas'] ?? null) ?: 'Tabung Isi') : null,
            ]);

            $convNote = trim((string) ($item['catatan_konversi'] ?? ''));
            $topPackaging = $this->extractTopLevelPackaging($item['conv_preset'] ?? null, $convNote, $product);
            $kondisiVal = ($product && $product->is_gas_lpg)
                ? ($stbItem->kondisi_gas ?: 'Tabung Isi')
                : (trim((string) ($item['kondisi_item'] ?? '')) ?: 'Baik');

            $itemPrintMeta[(string) $stbItem->id] = [
                'qty_atas' => $topPackaging['qty_atas'],
                'satuan_atas' => $topPackaging['satuan_atas'],
                'spesifikasi' => $topPackaging['spesifikasi'],
                'kondisi' => $kondisiVal,
                'keterangan' => $convNote,
            ];
        }

        return $itemPrintMeta;
    }

    public function store(Request $request, HybridMediaService $media, DynamicConfigService $config)
    {
        $data = $request->validate([
            'no_stb' => 'required|string|max:60|unique:stbs,no_stb',
            'no_do' => 'nullable|string|max:80',
            'no_po' => 'nullable|string|max:80',
            'tanggal_terima' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'catatan' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:5',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty_diterima' => 'required|numeric|min:0.01',
            'items.*.harga_beli_satuan' => 'nullable|numeric|min:0',
            'items.*.expired_date' => 'nullable|date',
            'items.*.kode_batch' => 'nullable|string|max:80',
            'items.*.kondisi_gas' => 'nullable|in:Tabung Isi,Tabung Kosong,Tabung Isi Rusak,Tabung Kosong Rusak',
            'items.*.kondisi_item' => 'nullable|string|max:80',
            'items.*.catatan_konversi' => 'nullable|string|max:255',
            'items.*.conv_preset' => 'nullable|array',
            'items.*.conv_preset.level' => 'nullable|in:2,3',
            'items.*.conv_preset.unit_besar' => 'nullable|string|max:40',
            'items.*.conv_preset.qty_besar' => 'nullable|numeric|min:0.01',
            'items.*.conv_preset.isi_menengah' => 'nullable|numeric|min:0.01',
            'items.*.conv_preset.unit_menengah' => 'nullable|string|max:40',
            'items.*.conv_preset.isi_kecil' => 'nullable|numeric|min:0.01',
        ]);

        $photos = $media->processUploaderItems([], $request->input('photos', []), 'stb', "STB {$data['no_stb']}", 5);
        $productNames = Product::whereIn('id', collect($data['items'])->pluck('product_id'))->pluck('nama', 'id');
        [$finalCatatan, $updatedPresets] = $this->buildFinalCatatanAndPresets($data['catatan'] ?? null, $data['items'], $productNames, $config);

        $stbCreated = null;
        $itemPrintMeta = [];

        DB::transaction(function () use ($request, $data, $photos, $finalCatatan, &$stbCreated, &$itemPrintMeta) {
            $stb = Stb::create([
                'no_stb' => strtoupper(trim($data['no_stb'])),
                'no_do' => $data['no_do'] ?? null,
                'no_po' => $data['no_po'] ?? null,
                'tanggal_terima' => $data['tanggal_terima'],
                'supplier_id' => $data['supplier_id'],
                'received_by' => $request->user()->id,
                'catatan' => $finalCatatan,
                'photos' => $photos,
                'qc_status' => 'pending',
            ]);
            $stbCreated = $stb;
            $itemPrintMeta = $this->syncStbItems($stb, $data['items']);
        });

        if ($stbCreated && ! empty($itemPrintMeta)) {
            $config->set("stb_item_meta_{$stbCreated->id}", $itemPrintMeta, 'json', 'stb');
        }

        if (count($updatedPresets) > 0) {
            $config->set('stb_last_conversions', $updatedPresets, 'json', 'stb');
        }

        if ($stbCreated) {
            $stbCreated->loadMissing('supplier');
            $supplierName = $stbCreated->supplier?->nama ?? '-';
            \App\Services\ActivityLogger::log('INPUT_STB', 'STB', "Menyimpan STB {$stbCreated->no_stb} ({$supplierName})", $request->user(), $request);
        }

        return redirect()->route('stb.index')->with('success', 'Penerimaan Barang (STB) berhasil dicatat. Silakan lanjutkan ke QC Droping.');
    }

    private function loadLastConversions(DynamicConfigService $config): array
    {
        $raw = $config->get('stb_last_conversions');
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);

        return is_array($decoded) ? $decoded : [];
    }

    private function extractConversionPreset(?array $rawPreset, string $note): ?array
    {
        if (is_array($rawPreset) && ! empty($rawPreset['level']) && ! empty($rawPreset['unit_besar']) && ! empty($rawPreset['isi_kecil'])) {
            $level = (int) $rawPreset['level'];
            if ($level === 3 && ! empty($rawPreset['unit_menengah']) && ! empty($rawPreset['isi_menengah'])) {
                return [
                    'level' => 3,
                    'unit_besar' => trim((string) $rawPreset['unit_besar']),
                    'isi_menengah' => (float) $rawPreset['isi_menengah'],
                    'unit_menengah' => trim((string) $rawPreset['unit_menengah']),
                    'isi_kecil' => (float) $rawPreset['isi_kecil'],
                ];
            }
            if ($level === 2) {
                return [
                    'level' => 2,
                    'unit_besar' => trim((string) $rawPreset['unit_besar']),
                    'isi_kecil' => (float) $rawPreset['isi_kecil'],
                ];
            }
        }

        if (preg_match('/Konversi:\s*[\d.,]+\s+([^\s×]+)\s*×\s*([\d.,]+)\s+([^\s×]+)\s*×\s*([\d.,]+)\s+([^\s=]+)/u', $note, $m)) {
            return [
                'level' => 3,
                'unit_besar' => $m[1],
                'isi_menengah' => (float) str_replace(',', '.', $m[2]),
                'unit_menengah' => $m[3],
                'isi_kecil' => (float) str_replace(',', '.', $m[4]),
            ];
        }

        if (preg_match('/Konversi:\s*[\d.,]+\s+([^\s×]+)\s*×\s*([\d.,]+)\s+([^\s=]+)/u', $note, $m)) {
            return [
                'level' => 2,
                'unit_besar' => $m[1],
                'isi_kecil' => (float) str_replace(',', '.', $m[2]),
            ];
        }

        return null;
    }

    public function update(Request $request, Stb $stb, HybridMediaService $media, DynamicConfigService $config)
    {
        $canEditItems = $stb->qc_status !== 'completed' && $request->has('items');

        $rules = [
            'no_do' => 'nullable|string|max:80',
            'no_po' => 'nullable|string|max:80',
            'tanggal_terima' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'catatan' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:5',
        ];

        if ($canEditItems) {
            $rules = array_merge($rules, [
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.qty_diterima' => 'required|numeric|min:0.01',
                'items.*.harga_beli_satuan' => 'nullable|numeric|min:0',
                'items.*.expired_date' => 'nullable|date',
                'items.*.kode_batch' => 'nullable|string|max:80',
                'items.*.kondisi_gas' => 'nullable|in:Tabung Isi,Tabung Kosong,Tabung Isi Rusak,Tabung Kosong Rusak',
                'items.*.kondisi_item' => 'nullable|string|max:80',
                'items.*.catatan_konversi' => 'nullable|string|max:255',
                'items.*.conv_preset' => 'nullable|array',
                'items.*.conv_preset.level' => 'nullable|in:2,3',
                'items.*.conv_preset.unit_besar' => 'nullable|string|max:40',
                'items.*.conv_preset.qty_besar' => 'nullable|numeric|min:0.01',
                'items.*.conv_preset.isi_menengah' => 'nullable|numeric|min:0.01',
                'items.*.conv_preset.unit_menengah' => 'nullable|string|max:40',
                'items.*.conv_preset.isi_kecil' => 'nullable|numeric|min:0.01',
            ]);
        }

        $data = $request->validate($rules);
        $photos = $media->processUploaderItems($stb->photos ?? [], $request->input('photos', []), 'stb', "STB {$stb->no_stb}", 5);

        $itemPrintMeta = [];
        $updatedPresets = [];

        if ($canEditItems) {
            $productNames = Product::whereIn('id', collect($data['items'])->pluck('product_id'))->pluck('nama', 'id');
            [$finalCatatan, $updatedPresets] = $this->buildFinalCatatanAndPresets($data['catatan'] ?? null, $data['items'], $productNames, $config);
        } else {
            $finalCatatan = $data['catatan'] ?? null;
        }

        DB::transaction(function () use ($stb, $data, $photos, $finalCatatan, $canEditItems, &$itemPrintMeta) {
            $stb->update([
                'no_do' => $data['no_do'] ?? null,
                'no_po' => $data['no_po'] ?? null,
                'tanggal_terima' => $data['tanggal_terima'],
                'supplier_id' => $data['supplier_id'],
                'catatan' => $finalCatatan,
                'photos' => $photos,
            ]);

            if ($canEditItems) {
                $stb->items()->delete();
                $itemPrintMeta = $this->syncStbItems($stb, $data['items']);
            }
        });

        if ($canEditItems) {
            $config->set("stb_item_meta_{$stb->id}", $itemPrintMeta, 'json', 'stb');
            if (count($updatedPresets) > 0) {
                $config->set('stb_last_conversions', $updatedPresets, 'json', 'stb');
            }
        }

        \App\Services\ActivityLogger::log('EDIT_STB', 'STB', "Memperbarui STB {$stb->no_stb}", $request->user(), $request);

        return redirect()->route('stb.index')->with('success', "STB {$stb->no_stb} berhasil diperbarui.");
    }

    public function destroy(Stb $stb, HybridMediaService $media)
    {
        if ($stb->qc_status === 'completed') {
            return back()->with('error', 'STB yang sudah selesai QC tidak dapat dihapus demi integritas stok.');
        }

        foreach ((array) ($stb->photos ?? []) as $photo) {
            if (! is_array($photo)) {
                continue;
            }
            if (! empty($photo['telegram_message_id'])) {
                $media->deleteTelegramMessage($photo['telegram_chat_id'] ?? null, (int) $photo['telegram_message_id']);
            }
            if (! empty($photo['local_path'])) {
                $abs = public_path(ltrim((string) $photo['local_path'], '/'));
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }

        AppSetting::where('key', "stb_item_meta_{$stb->id}")->delete();
        Cache::forget(DynamicConfigService::CACHE_KEY);

        $stb->delete();
        return back()->with('success', 'STB berhasil dihapus.');
    }

    private function extractTopLevelPackaging(?array $rawPreset, string $note, ?Product $product): array
    {
        $posUnit = $product?->unit?->nama ?? 'Unit';
        $baseSpec = trim((string) ($product?->keterangan_kemasan ?: ($product?->ukuran_gas ?: '')));

        if (is_array($rawPreset) && ! empty($rawPreset['unit_besar']) && ! empty($rawPreset['qty_besar']) && (float) $rawPreset['qty_besar'] > 0) {
            $qtyBesar = (float) $rawPreset['qty_besar'];
            $unitBesar = trim((string) $rawPreset['unit_besar']);
            $level = (int) ($rawPreset['level'] ?? 2);
            if ($level === 3 && ! empty($rawPreset['unit_menengah']) && ! empty($rawPreset['isi_menengah']) && ! empty($rawPreset['isi_kecil'])) {
                $ratioSpec = 'Isi ' . rtrim(rtrim(number_format((float) $rawPreset['isi_menengah'], 2, ',', '.'), '0'), ',')
                    . ' ' . trim((string) $rawPreset['unit_menengah'])
                    . ' × ' . rtrim(rtrim(number_format((float) $rawPreset['isi_kecil'], 2, ',', '.'), '0'), ',')
                    . ' ' . $posUnit;
                return [
                    'qty_atas' => $qtyBesar,
                    'satuan_atas' => $unitBesar,
                    'spesifikasi' => $baseSpec !== '' ? "{$baseSpec} ({$ratioSpec})" : $ratioSpec,
                ];
            }
            if (! empty($rawPreset['isi_kecil'])) {
                $ratioSpec = 'Isi ' . rtrim(rtrim(number_format((float) $rawPreset['isi_kecil'], 2, ',', '.'), '0'), ',') . ' ' . $posUnit . '/' . $unitBesar;
                return [
                    'qty_atas' => $qtyBesar,
                    'satuan_atas' => $unitBesar,
                    'spesifikasi' => $baseSpec !== '' ? "{$baseSpec} ({$ratioSpec})" : $ratioSpec,
                ];
            }
        }

        if (preg_match('/Konversi:\s*([\d.,]+)\s+([^\s×]+)\s*×\s*([\d.,]+)\s+([^\s×]+)\s*×\s*([\d.,]+)\s+([^\s=]+)/u', $note, $m)) {
            $ratioSpec = "Isi {$m[3]} {$m[4]} × {$m[5]} {$m[6]}";
            return [
                'qty_atas' => (float) str_replace(['.', ','], ['', '.'], $m[1]),
                'satuan_atas' => $m[2],
                'spesifikasi' => $baseSpec !== '' ? "{$baseSpec} ({$ratioSpec})" : $ratioSpec,
            ];
        }

        if (preg_match('/Konversi:\s*([\d.,]+)\s+([^\s×]+)\s*×\s*([\d.,]+)\s+([^\s=]+)/u', $note, $m)) {
            $ratioSpec = "Isi {$m[3]} {$m[4]}/{$m[2]}";
            return [
                'qty_atas' => (float) str_replace(['.', ','], ['', '.'], $m[1]),
                'satuan_atas' => $m[2],
                'spesifikasi' => $baseSpec !== '' ? "{$baseSpec} ({$ratioSpec})" : $ratioSpec,
            ];
        }

        return [
            'qty_atas' => null,
            'satuan_atas' => null,
            'spesifikasi' => $baseSpec,
        ];
    }

    public function pdf(Stb $stb, DynamicConfigService $configService, QrService $qr)
    {
        $stb->load(['supplier', 'receiver', 'items.product.unit']);

        $photoUrls = [];
        foreach ($stb->photos ?? [] as $p) {
            $path = is_array($p) ? ($p['local_path'] ?? null) : $p;
            if ($path && file_exists(public_path($path))) {
                $photoUrls[] = asset($path);
            }
        }

        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $rawMeta = $configService->get("stb_item_meta_{$stb->id}");
        $itemMetaMap = is_string($rawMeta) ? (json_decode($rawMeta, true) ?: []) : (is_array($rawMeta) ? $rawMeta : []);

        $fmtQty = fn ($val) => rtrim(rtrim(number_format((float) $val, 2, ',', '.'), '0'), ',');

        $formattedItems = $stb->items->map(function (StbItem $item) use ($itemMetaMap, $stb, $fmtQty) {
            $meta = $itemMetaMap[(string) $item->id] ?? null;
            $product = $item->product;
            $posUnit = $product?->unit?->nama ?? '-';

            if (! is_array($meta) && $stb->catatan && $product) {
                foreach (explode("\n", (string) $stb->catatan) as $line) {
                    if (str_contains($line, $product->nama) && str_contains($line, 'Konversi:')) {
                        $parsedTop = $this->extractTopLevelPackaging(null, $line, $product);
                        if ($parsedTop['qty_atas'] !== null) {
                            $meta = [
                                'qty_atas' => $parsedTop['qty_atas'],
                                'satuan_atas' => $parsedTop['satuan_atas'],
                                'spesifikasi' => $parsedTop['spesifikasi'],
                                'kondisi' => $item->kondisi_gas ?: 'Baik',
                                'keterangan' => trim(preg_replace('/^.*Konversi:/u', 'Konversi:', $line)),
                            ];
                            break;
                        }
                    }
                }
            }

            $qtyAtas = ! empty($meta['qty_atas']) && (float) $meta['qty_atas'] > 0
                ? (float) $meta['qty_atas']
                : (float) $item->qty_diterima;
            $satuanAtas = ! empty($meta['satuan_atas'])
                ? (string) $meta['satuan_atas']
                : $posUnit;

            $spesifikasi = trim((string) ($meta['spesifikasi'] ?? ($product?->keterangan_kemasan ?: ($product?->ukuran_gas ?: ''))));
            if ($spesifikasi === '') {
                $spesifikasi = $product?->kategori ?: '-';
            }

            $kondisi = trim((string) ($meta['kondisi'] ?? ''));
            if ($item->kondisi_gas) {
                $kondisi = $item->kondisi_gas;
            } elseif ($item->qc_checked) {
                $kondisi = (float) $item->qty_rusak > 0
                    ? "Baik: {$fmtQty($item->qty_baik)}, Rusak: {$fmtQty($item->qty_rusak)}"
                    : 'Baik (Lolos QC)';
            } elseif ($kondisi === '') {
                $kondisi = 'Baik';
            }

            $ketParts = [];
            if (! empty($meta['keterangan'])) {
                $ketParts[] = $meta['keterangan'];
            } elseif (! empty($meta['qty_atas']) && (float) $meta['qty_atas'] > 0) {
                $ketParts[] = "Total POS: {$fmtQty($item->qty_diterima)} {$posUnit}";
            }
            if ($item->kode_batch) {
                $ketParts[] = "Batch: {$item->kode_batch}";
            }
            if ($item->expired_date) {
                $ketParts[] = 'Exp: '.$item->expired_date->format('d/m/Y');
            }

            return [
                'nama' => $product?->nama ?? '-',
                'sku' => $product?->sku ?? '-',
                'spesifikasi' => $spesifikasi,
                'jumlah' => $fmtQty($qtyAtas),
                'satuan' => $satuanAtas,
                'pos_qty_info' => (! empty($meta['qty_atas']) && (float) $meta['qty_atas'] > 0)
                    ? "{$fmtQty($item->qty_diterima)} {$posUnit}"
                    : null,
                'kondisi' => $kondisi,
                'keterangan' => ! empty($ketParts) ? implode(' • ', $ketParts) : '-',
            ];
        })->values();

        $tanggalStr = format_tanggal_id($stb->tanggal_terima);
        $jamStr = $stb->tanggal_terima
            ? $stb->tanggal_terima->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        return view('stb.pdf', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'stb' => $stb,
            'formattedItems' => $formattedItems,
            'tanggalStr' => $tanggalStr,
            'jamStr' => $jamStr,
            'qrUri' => $qr->toDataUri("STB|{$stb->no_stb}|DO:{$stb->no_do}", 4),
            'photoUrls' => $photoUrls,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    private function generateNextNoStb(): string
    {
        $prefix = kdkmp_setting('prefix_stb', 'STB-');
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $today = now($tz);
        $datePart = $today->format('Ymd');
        $seq = Stb::whereDate('created_at', $today->toDateString())->count() + 1;
        do {
            $candidate = $prefix.$datePart.'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (Stb::where('no_stb', $candidate)->exists());

        return $candidate;
    }

    public function saveShareLink(SaveStbShareRequest $request, Stb $stb, StbPublicReportService $reportService)
    {
        $validated = $request->validated();
        $action = (string) ($validated['action_mode'] ?? 'save');
        $hadToken = $stb->getShareToken('stb') !== null;

        $updated = $reportService->updateShareSettings($stb, 'stb', $validated, $action);

        $logMsg = $action === 'regenerate' || ! $hadToken
            ? "Membuat link publik STB {$updated->no_stb}"
            : "Memperbarui pengaturan link publik STB {$updated->no_stb}";
        \App\Services\ActivityLogger::log('SHARE_STB', 'STB', $logMsg, $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => $action === 'regenerate'
                ? 'Link publik baru berhasil dibuat dan token lama dinonaktifkan.'
                : 'Pengaturan link publik penerimaan STB berhasil disimpan.',
            'share' => $reportService->adminModalPayload($updated, 'stb'),
        ]);
    }

    public function revokeShareLink(Request $request, Stb $stb, StbPublicReportService $reportService)
    {
        $updated = $reportService->revokeShareLink($stb, 'stb');

        \App\Services\ActivityLogger::log('REVOKE_SHARE_STB', 'STB', "Mencabut link publik STB {$updated->no_stb}", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Link publik STB {$updated->no_stb} berhasil dicabut dan langsung dikunci.",
            'share' => $reportService->adminModalPayload($updated, 'stb'),
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\GasCylinderBalance;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPriceHistory;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Umkm;
use App\Models\Unit;
use App\Services\Barcode1DService;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\QrService;
use App\Services\SecurityCryptoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MasterDataController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab', 'produk');
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $units = Unit::orderBy('nama')->get();

        $products = null;
        $unitRows = null;
        $suppliers = null;
        $customers = null;
        $rtOptions = collect();
        $rwOptions = collect();
        $paymentMethods = null;
        $expenseCategories = null;
        $productCategories = collect();
        $activeProductCategories = Product::categoryNames(true);
        $filterProductCategories = Product::categoryNames(false);
        $umkmsForSupplier = collect();
        $suppliersForProduct = collect();

        if ($tab === 'produk') {
            $hasCatTable = Schema::hasTable('product_categories');
            $productCategories = $hasCatTable
                ? ProductCategory::withCount('products')->ordered()->get()
                : collect();
            $suppliersForProduct = Supplier::with('umkm')
                ->where('is_active', true)
                ->orderBy('nama')
                ->get()
                ->map(fn (Supplier $s) => [
                    'code' => (string) $s->id,
                    'name' => $s->nama,
                    'subtitle' => $s->kode.' • '.($s->umkm ? 'UMKM: '.$s->umkm->owner_name : $s->kategori),
                    'kategori' => $s->kategori,
                    'is_umkm' => $s->kategori === 'UMKM' || $s->umkm_id !== null,
                ])
                ->values();

            $withRelations = $hasCatTable
                ? ['unit', 'supplier.umkm', 'category', 'priceHistories.user']
                : ['unit', 'supplier.umkm', 'priceHistories.user'];
            $query = Product::with($withRelations);
            if ($q !== '') {
                $query->where(function ($sub) use ($q) {
                    $sub->where('nama', 'like', "%{$q}%")
                        ->orWhere('sku', 'like', "%{$q}%")
                        ->orWhere('barcode', 'like', "%{$q}%")
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('nama', 'like', "%{$q}%"));
                });
            }
            if ($sumber = $request->query('sumber_barang')) {
                $query->where('sumber_barang', $sumber);
            }
            if ($supId = $request->query('supplier_id')) {
                $query->where('supplier_id', (int) $supId);
            }
            if ($segmenBarang = $request->query('segmen_barang')) {
                $query->filterSegment($segmenBarang);
            }
            if ($kat = $request->query('kategori')) {
                $query->where(function ($sub) use ($kat, $hasCatTable) {
                    $sub->where('kategori', $kat);
                    if ($hasCatTable) {
                        $sub->orWhereHas('category', fn ($cq) => $cq->where('nama', $kat));
                    }
                });
            }
            if ($khusus = $request->query('khusus')) {
                if ($khusus === 'subsidi') {
                    $query->where('is_subsidi', true);
                } elseif ($khusus === 'non_expired') {
                    $query->where('tanpa_kadaluarsa', true);
                } elseif ($khusus === 'gas') {
                    $query->where('is_gas_lpg', true);
                } elseif ($khusus === 'pupuk') {
                    $query->where('is_pupuk_subsidi', true);
                } elseif ($khusus === 'kritis') {
                    $query->whereColumn('stok_jual', '<=', 'stok_kritis');
                }
            }
            $allowedSorts = ['sku', 'nama', 'sumber_barang', 'is_subsidi', 'harga_beli', 'harga_jual', 'stok_jual', 'stok_gudang'];
            if (in_array($sort, $allowedSorts, true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->latest('id');
            }
            $products = $query->paginate($perPage)->withQueryString();
        } elseif ($tab === 'satuan') {
            $query = Unit::query();
            if ($q !== '') {
                $query->where(fn ($sub) => $sub->where('kode', 'like', "%{$q}%")->orWhere('nama', 'like', "%{$q}%"));
            }
            if (in_array($sort, ['kode', 'nama', 'is_active'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->orderBy('nama');
            }
            $unitRows = $query->paginate($perPage)->withQueryString();
        } elseif ($tab === 'penyalur') {
            $umkmsForSupplier = Umkm::query()
                ->where('is_active', true)
                ->orderBy('business_name')
                ->get()
                ->map(fn (Umkm $u) => [
                    'code' => (string) $u->id,
                    'name' => $u->business_name,
                    'subtitle' => implode(' • ', array_filter([$u->owner_name, $u->short_region_label !== '-' ? $u->short_region_label : null])),
                    'owner_name' => $u->owner_name,
                    'whatsapp' => $u->whatsapp ?? '',
                    'alamat' => implode(', ', array_filter([$u->address_detail, $u->full_region_label !== '-' ? $u->full_region_label : null])),
                    'suggested_kode' => 'UMKM-'.str_pad((string) $u->id, 3, '0', STR_PAD_LEFT),
                ])
                ->values();

            $query = Supplier::with('umkm')->withCount('products');
            if ($q !== '') {
                $query->where(fn ($sub) => $sub
                    ->where('nama', 'like', "%{$q}%")
                    ->orWhere('kode', 'like', "%{$q}%")
                    ->orWhere('pic_nama', 'like', "%{$q}%")
                    ->orWhereHas('umkm', fn ($uq) => $uq->where('business_name', 'like', "%{$q}%")->orWhere('owner_name', 'like', "%{$q}%")));
            }
            if ($kat = $request->query('kategori')) {
                $query->where(function ($sub) use ($kat, $hasCatTable) {
                    $sub->where('kategori', $kat);
                    if ($hasCatTable) {
                        $sub->orWhereHas('category', fn ($cq) => $cq->where('nama', $kat));
                    }
                });
            }
            if (in_array($sort, ['kode', 'nama', 'kategori', 'pic_nama'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->orderBy('nama');
            }
            $suppliers = $query->paginate($perPage)->withQueryString();
        } elseif ($tab === 'konsumen') {
            $query = Customer::query();
            if ($q !== '') {
                $hash = app(SecurityCryptoService::class)->hash($q);
                $query->where(function ($sub) use ($q, $hash) {
                    $sub->where('nama_lengkap', 'like', "%{$q}%")
                        ->orWhere('no_whatsapp', 'like', "%{$q}%")
                        ->orWhere('nomor_anggota', 'like', "%{$q}%")
                        ->orWhere('nama_poktan', 'like', "%{$q}%")
                        ->orWhere('alamat_singkat', 'like', "%{$q}%")
                        ->orWhere('rt', 'like', "%{$q}%")
                        ->orWhere('rw', 'like', "%{$q}%")
                        ->orWhere('nik_hash', $hash);
                });
            }
            if ($wilayah = $request->query('asal_wilayah')) {
                $query->where('asal_wilayah', $wilayah);
            }
            if ($rtFilter = Customer::normalizeRtRw((string) $request->query('rt', ''))) {
                $query->where('rt', $rtFilter);
            }
            if ($rwFilter = Customer::normalizeRtRw((string) $request->query('rw', ''))) {
                $query->where('rw', $rwFilter);
            }
            if ($status = $request->query('status_khusus')) {
                if ($status === 'anggota') {
                    $query->where('is_anggota_koperasi', true);
                } elseif ($status === 'petani') {
                    $query->where('is_petani_erdkk', true);
                }
            }
            if (in_array($sort, ['nama_lengkap', 'asal_wilayah', 'rt', 'rw', 'tanggal_bergabung'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->latest('id');
            }
            $customers = $query->paginate($perPage)->withQueryString();
            $rtOptions = Customer::whereNotNull('rt')->where('rt', '!=', '')->distinct()->orderBy('rt')->pluck('rt');
            $rwOptions = Customer::whereNotNull('rw')->where('rw', '!=', '')->distinct()->orderBy('rw')->pluck('rw');
        } elseif ($tab === 'pembayaran') {
            $pmQuery = PaymentMethod::query();
            if ($q !== '') {
                $pmQuery->where('nama', 'like', "%{$q}%");
            }
            $paymentMethods = $pmQuery->orderBy('tipe')->orderBy('nama')->paginate($perPage, ['*'], 'pm_page')->withQueryString();

            $ecQuery = ExpenseCategory::query();
            if ($q !== '') {
                $ecQuery->where('nama', 'like', "%{$q}%");
            }
            $expenseCategories = $ecQuery->orderBy('nama')->paginate($perPage, ['*'], 'ec_page')->withQueryString();

            $productCategories = Schema::hasTable('product_categories')
                ? ProductCategory::withCount('products')
                    ->when($q !== '', fn ($pcQuery) => $pcQuery->where('nama', 'like', "%{$q}%"))
                    ->ordered()
                    ->get()
                : collect();
        }

        return view('master.index', compact(
            'tab',
            'units',
            'products',
            'unitRows',
            'suppliers',
            'customers',
            'rtOptions',
            'rwOptions',
            'paymentMethods',
            'expenseCategories',
            'productCategories',
            'activeProductCategories',
            'filterProductCategories',
            'umkmsForSupplier',
            'suppliersForProduct'
        ));
    }

    // ==================== PRODUK ====================
    public function storeProduct(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'sku' => 'required|string|max:60|unique:products,sku',
            'barcode' => 'nullable|string|max:80',
            'nama' => 'required|string|max:200',
            'sumber_barang' => 'required|in:AGRINAS,UMKM',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'kategori' => 'nullable|string|max:80',
            'is_subsidi' => 'nullable|boolean',
            'tanpa_kadaluarsa' => 'nullable|boolean',
            'unit_id' => 'required|exists:units,id',
            'keterangan_kemasan' => 'nullable|string|max:160',
            'isi_konversi' => 'nullable|numeric|min:0.01',
            'satuan_kecil_info' => 'nullable|string|max:60',
            'is_gas_lpg' => 'nullable|boolean',
            'ukuran_gas' => 'nullable|string|max:30',
            'is_pupuk_subsidi' => 'nullable|boolean',
            'harga_beli' => 'nullable|numeric|min:0',
            'harga_jual' => 'required|numeric|min:0',
            'stok_gudang' => 'nullable|numeric|min:0',
            'stok_jual' => 'nullable|numeric|min:0',
            'stok_kritis' => 'nullable|numeric|min:0',
            'photos' => 'nullable|array|max:1',
        ]);

        // Foto produk: maks 1 foto, maks 500 KB, simpan di hosting lokal saja (tanpa Telegram)
        $photos = $media->processUploaderItems([], $request->input('photos', []), 'produk', "Produk {$data['nama']}", 1, false, 512000);
        $isGas = $request->boolean('is_gas_lpg');
        $ukuranGas = $isGas ? (($data['ukuran_gas'] ?? null) ?: '3 kg') : null;
        $catName = trim((string) ($data['kategori'] ?? '')) ?: 'Sembako';
        $catRecord = Product::resolveCategoryRecord($catName);

        $product = Product::create([
            'sku' => strtoupper(trim($data['sku'])),
            'barcode' => ($data['barcode'] ?? null) ?: null,
            'qr_payload' => 'KDKMP|'.strtoupper(trim($data['sku'])),
            'nama' => $data['nama'],
            'sumber_barang' => $data['sumber_barang'],
            'supplier_id' => ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            'product_category_id' => $catRecord?->id,
            'kategori' => $catRecord?->nama ?: $catName,
            'is_subsidi' => $request->boolean('is_subsidi'),
            'tanpa_kadaluarsa' => $request->boolean('tanpa_kadaluarsa'),
            'unit_id' => $data['unit_id'],
            'keterangan_kemasan' => $data['keterangan_kemasan'] ?? null,
            'isi_konversi' => ($data['isi_konversi'] ?? null) ?: 1,
            'satuan_kecil_info' => $data['satuan_kecil_info'] ?? null,
            'is_gas_lpg' => $isGas,
            'ukuran_gas' => $ukuranGas,
            'is_pupuk_subsidi' => $request->boolean('is_pupuk_subsidi'),
            'harga_beli' => $request->filled('harga_beli') ? $data['harga_beli'] : null,
            'harga_jual' => $data['harga_jual'],
            'stok_gudang' => $data['stok_gudang'] ?? 0,
            'stok_jual' => $data['stok_jual'] ?? 0,
            'stok_kritis' => $data['stok_kritis'] ?? (float) kdkmp_setting('stok_kritis_default', 5),
            'photos' => $photos,
            'is_active' => true,
        ]);

        $initTotal = (float) ($product->stok_gudang ?? 0) + (float) ($product->stok_jual ?? 0);
        if ($initTotal > 0) {
            StockMovement::recordSafe([
                'product_id' => $product->id,
                'movement_type' => 'stok_awal_master',
                'direction' => 'in',
                'location' => 'gudang',
                'qty' => $initTotal,
                'qty_before_gudang' => 0,
                'qty_after_gudang' => (float) ($product->stok_gudang ?? 0),
                'qty_before_jual' => 0,
                'qty_after_jual' => (float) ($product->stok_jual ?? 0),
                'description' => 'Stok awal tercatat saat pembuatan Master Produk',
                'occurred_at' => now(),
                'created_by' => $request->user()?->id,
            ]);
        }

        if ($isGas && $ukuranGas) {
            GasCylinderBalance::firstOrCreate(
                ['ukuran_gas' => $ukuranGas],
                ['product_id' => $product->id, 'isi_layak_jual' => 0, 'kosong_layak_tukar' => 0, 'tabung_rusak' => 0]
            );
        }

        \App\Services\ActivityLogger::log('EDIT_MASTER', 'Master Data', "Menambah Master Produk {$product->nama} (SKU: {$product->sku})", $request->user(), $request);

        return redirect()->route('master.index', ['tab' => 'produk'])
            ->with('success', "Produk {$product->nama} berhasil ditambahkan.");
    }

    public function updateProduct(Request $request, Product $product, HybridMediaService $media)
    {
        $data = $request->validate([
            'sku' => 'required|string|max:60|unique:products,sku,'.$product->id,
            'barcode' => 'nullable|string|max:80',
            'nama' => 'required|string|max:200',
            'sumber_barang' => 'required|in:AGRINAS,UMKM',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'kategori' => 'nullable|string|max:80',
            'is_subsidi' => 'nullable|boolean',
            'tanpa_kadaluarsa' => 'nullable|boolean',
            'unit_id' => 'required|exists:units,id',
            'keterangan_kemasan' => 'nullable|string|max:160',
            'isi_konversi' => 'nullable|numeric|min:0.01',
            'satuan_kecil_info' => 'nullable|string|max:60',
            'is_gas_lpg' => 'nullable|boolean',
            'ukuran_gas' => 'nullable|string|max:30',
            'is_pupuk_subsidi' => 'nullable|boolean',
            'harga_beli' => 'nullable|numeric|min:0',
            'harga_jual' => 'required|numeric|min:0',
            'stok_gudang' => 'nullable|numeric',
            'stok_jual' => 'nullable|numeric',
            'stok_kritis' => 'nullable|numeric|min:0',
            'photos' => 'nullable|array|max:1',
            'alasan_harga' => 'nullable|string|max:200',
            'catatan_stok' => 'nullable|string|max:300',
        ]);

        DB::transaction(function () use ($request, $data, $product, $media) {
            $oldBeli = $product->harga_beli !== null ? (float) $product->harga_beli : null;
            $oldJual = (float) $product->harga_jual;
            $oldGudang = (float) $product->stok_gudang;
            $oldJualStok = (float) $product->stok_jual;
            $newBeli = $request->filled('harga_beli') ? (float) $data['harga_beli'] : null;
            $newJual = (float) $data['harga_jual'];

            if ($oldBeli !== $newBeli || $oldJual !== $newJual) {
                ProductPriceHistory::create([
                    'product_id' => $product->id,
                    'harga_beli_lama' => $oldBeli,
                    'harga_beli_baru' => $newBeli,
                    'harga_jual_lama' => $oldJual,
                    'harga_jual_baru' => $newJual,
                    'changed_by' => $request->user()->id,
                    'catatan' => ($data['alasan_harga'] ?? null) ?: 'Pembaruan harga dari Master Produk',
                    'created_at' => now(),
                ]);
            }

            $photos = $media->processUploaderItems($product->photos ?? [], $request->input('photos', []), 'produk', "Produk {$data['nama']}", 1, false, 512000);
            $isGas = $request->boolean('is_gas_lpg');
            $ukuranGas = $isGas ? (($data['ukuran_gas'] ?? null) ?: '3 kg') : null;
            $catName = trim((string) ($data['kategori'] ?? '')) ?: ($product->kategori ?: 'Sembako');
            $catRecord = Product::resolveCategoryRecord($catName);

            $product->update([
                'sku' => strtoupper(trim($data['sku'])),
                'barcode' => ($data['barcode'] ?? null) ?: null,
                'qr_payload' => 'KDKMP|'.strtoupper(trim($data['sku'])),
                'nama' => $data['nama'],
                'sumber_barang' => $data['sumber_barang'],
                'supplier_id' => ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
                'product_category_id' => $catRecord?->id,
                'kategori' => $catRecord?->nama ?: $catName,
                'is_subsidi' => $request->boolean('is_subsidi'),
                'tanpa_kadaluarsa' => $request->boolean('tanpa_kadaluarsa'),
                'unit_id' => $data['unit_id'],
                'keterangan_kemasan' => $data['keterangan_kemasan'] ?? null,
                'isi_konversi' => ($data['isi_konversi'] ?? null) ?: 1,
                'satuan_kecil_info' => $data['satuan_kecil_info'] ?? null,
                'is_gas_lpg' => $isGas,
                'ukuran_gas' => $ukuranGas,
                'is_pupuk_subsidi' => $request->boolean('is_pupuk_subsidi'),
                'harga_beli' => $newBeli,
                'harga_jual' => $newJual,
                'stok_gudang' => $data['stok_gudang'] ?? $product->stok_gudang,
                'stok_jual' => $data['stok_jual'] ?? $product->stok_jual,
                'stok_kritis' => $data['stok_kritis'] ?? $product->stok_kritis,
                'photos' => $photos,
            ]);

            $newGudang = (float) ($data['stok_gudang'] ?? $oldGudang);
            $newJualStok = (float) ($data['stok_jual'] ?? $oldJualStok);
            $deltaTotal = ($newGudang + $newJualStok) - ($oldGudang + $oldJualStok);
            if (abs($deltaTotal) > 0.0001 || abs($newGudang - $oldGudang) > 0.0001 || abs($newJualStok - $oldJualStok) > 0.0001) {
                $direction = $deltaTotal > 0.0001 ? 'in' : ($deltaTotal < -0.0001 ? 'out' : 'internal');
                $qtyMoved = abs($deltaTotal) > 0.0001 ? abs($deltaTotal) : abs($newJualStok - $oldJualStok);
                StockMovement::recordSafe([
                    'product_id' => $product->id,
                    'movement_type' => 'koreksi_master',
                    'direction' => $direction,
                    'location' => 'gudang_ke_etalase',
                    'qty' => $qtyMoved,
                    'qty_before_gudang' => $oldGudang,
                    'qty_after_gudang' => $newGudang,
                    'qty_before_jual' => $oldJualStok,
                    'qty_after_jual' => $newJualStok,
                    'description' => trim((string) ($data['catatan_stok'] ?? '')) ?: 'Penyesuaian stok langsung dari edit Master Produk',
                    'occurred_at' => now(),
                    'created_by' => $request->user()?->id,
                ]);
            }

            if ($isGas && $ukuranGas) {
                GasCylinderBalance::firstOrCreate(
                    ['ukuran_gas' => $ukuranGas],
                    ['product_id' => $product->id]
                );
            }
        });

        \App\Services\ActivityLogger::log('EDIT_MASTER', 'Master Data', "Memperbarui Master Produk {$product->nama} (SKU: {$product->sku})", $request->user(), $request);

        return redirect()->route('master.index', ['tab' => 'produk'])
            ->with('success', "Produk {$product->nama} berhasil diperbarui.");
    }

    public function adjustProductStock(Request $request, Product $product)
    {
        $data = $request->validate([
            'stok_jual' => 'required|numeric',
            'stok_gudang' => 'nullable|numeric',
            'catatan_koreksi' => 'required|string|max:300',
        ]);

        $oldJual = (float) $product->stok_jual;
        $oldGudang = (float) $product->stok_gudang;
        $newJual = (float) $data['stok_jual'];
        $newGudang = $request->filled('stok_gudang') ? (float) $data['stok_gudang'] : $oldGudang;
        $note = trim((string) $data['catatan_koreksi']);

        DB::transaction(function () use ($request, $product, $oldJual, $oldGudang, $newJual, $newGudang, $note) {
            $product->update([
                'stok_jual' => $newJual,
                'stok_gudang' => $newGudang,
            ]);

            $deltaTotal = ($newGudang + $newJual) - ($oldGudang + $oldJual);
            $direction = $deltaTotal > 0.0001 ? 'in' : ($deltaTotal < -0.0001 ? 'out' : 'internal');
            $qtyMoved = abs($deltaTotal) > 0.0001 ? abs($deltaTotal) : abs($newJual - $oldJual);

            StockMovement::recordSafe([
                'product_id' => $product->id,
                'movement_type' => 'koreksi_master',
                'direction' => $direction,
                'location' => 'koreksi_stok_real',
                'qty' => $qtyMoved,
                'qty_before_gudang' => $oldGudang,
                'qty_after_gudang' => $newGudang,
                'qty_before_jual' => $oldJual,
                'qty_after_jual' => $newJual,
                'description' => $note,
                'occurred_at' => now(),
                'created_by' => $request->user()?->id,
            ]);
        });

        \App\Services\ActivityLogger::log(
            'EDIT_MASTER',
            'Master Data',
            "Koreksi stok {$product->nama} (SKU: {$product->sku}) — Jual: {$oldJual} → {$newJual}, Gudang: {$oldGudang} → {$newGudang} | Catatan: {$note}",
            $request->user(),
            $request
        );

        return redirect()->route('master.index', ['tab' => 'produk'])
            ->with('success', "Koreksi stok {$product->nama} berhasil disimpan dan tercatat di Riwayat Barang.");
    }

    private function checkProductDependencies(Product $product): array
    {
        $relations = [
            'sale_items' => 'Penjualan POS',
            'stb_items' => 'Surat Terima Barang (STB)',
            'returns' => 'Retur Barang',
            'product_batches' => 'Batch & Kedaluwarsa',
            'stock_movements' => 'Mutasi Kartu Stok',
            'rack_items' => 'Rak Gudang',
            'gas_cylinder_balances' => 'Saldo Tabung Gas',
        ];

        $usedIn = [];
        foreach ($relations as $table => $label) {
            if (Schema::hasTable($table) && DB::table($table)->where('product_id', $product->id)->exists()) {
                $usedIn[] = $label;
            }
        }

        return $usedIn;
    }

    private function performSafeProductDelete(Product $product): void
    {
        $photos = is_array($product->photos) ? $product->photos : [];

        DB::transaction(function () use ($product) {
            $product->priceHistories()->delete();
            $product->delete();
        });

        foreach ($photos as $photo) {
            $localPath = is_array($photo)
                ? (string) ($photo['local_path'] ?? '')
                : (is_string($photo) ? $photo : '');
            $normalized = ltrim(str_replace('\\', '/', $localPath), '/');
            if ($normalized !== '' && str_starts_with($normalized, 'uploads/') && ! str_contains($normalized, '..')) {
                $fullPath = public_path($normalized);
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }
        }
    }

    public function destroyProduct(Request $request, Product $product)
    {
        $usedIn = $this->checkProductDependencies($product);
        if (! empty($usedIn)) {
            return back()->with(
                'warning',
                "Produk \"{$product->nama}\" ({$product->sku}) tidak dapat dihapus karena masih terhubung dengan: ".implode(', ', $usedIn).'. Data dibiarkan tetap utuh.'
            );
        }

        $nama = $product->nama;
        $sku = $product->sku;
        $this->performSafeProductDelete($product);

        \App\Services\ActivityLogger::log('HAPUS_MASTER', 'Master Data', "Menghapus produk {$nama} (SKU: {$sku})", $request->user(), $request);

        return back()->with('success', "Produk \"{$nama}\" berhasil dihapus.");
    }

    public function bulkDestroyProducts(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $products = Product::whereIn('id', $ids)->get();

        $deleted = [];
        $skipped = [];

        foreach ($products as $product) {
            $usedIn = $this->checkProductDependencies($product);
            if (! empty($usedIn)) {
                $skipped[] = "{$product->nama} ({$product->sku}) — terhubung dengan: ".implode(', ', $usedIn);
                continue;
            }

            $deleted[] = "{$product->nama} ({$product->sku})";
            $this->performSafeProductDelete($product);
        }

        $deletedCount = count($deleted);
        $skippedCount = count($skipped);

        if ($deletedCount > 0) {
            \App\Services\ActivityLogger::log(
                'HAPUS_MASTER',
                'Master Data',
                "Hapus massal {$deletedCount} produk: ".implode(', ', array_slice($deleted, 0, 5)).($deletedCount > 5 ? ' dll.' : ''),
                $request->user(),
                $request
            );
        }

        session()->flash('bulk_delete_report', [
            'module' => 'produk',
            'deleted_count' => $deletedCount,
            'skipped_count' => $skippedCount,
            'skipped' => $skipped,
        ]);

        if ($deletedCount > 0 && $skippedCount > 0) {
            return back()->with('warning', "{$deletedCount} produk berhasil dihapus, {$skippedCount} produk dilewati karena masih terhubung riwayat operasional/stok.");
        }

        if ($deletedCount === 0) {
            return back()->with('warning', "Tidak ada produk yang dihapus. {$skippedCount} produk dipilih masih terhubung riwayat operasional/stok.");
        }

        return back()->with('success', "{$deletedCount} produk terpilih berhasil dihapus.");
    }

    public function shelfLabels(Request $request, Barcode1DService $barcode1d, DynamicConfigService $configService)
    {
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $kategori = trim((string) $request->query('kategori', ''));
        $sumber = trim((string) $request->query('sumber_barang', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $selectedQuantities = $request->input('qty', []);
        $attrs = $request->input('attrs', ['nama', 'harga', 'satuan', 'kemasan', 'barcode']);
        $showBarcode = in_array('barcode', $attrs, true) || in_array('qr', $attrs, true);

        $buildPayload = function (Product $p) use ($barcode1d): array {
            $code = (string) ($p->barcode ?: ($p->qr_payload ?: $p->sku));

            return [
                'id' => (int) $p->id,
                'nama' => (string) $p->nama,
                'sku' => (string) $p->sku,
                'kategori' => (string) $p->kategori,
                'sumber_barang' => (string) $p->sumber_barang,
                'satuan' => (string) ($p->unit?->nama ?? ''),
                'kemasan' => (string) ($p->keterangan_kemasan ?? ''),
                'harga_jual' => (float) $p->harga_jual,
                'harga_rp' => rupiah($p->harga_jual),
                'barcode_code' => $code,
                'barcode_uri' => $barcode1d->toSvgDataUri($code, 38, true),
            ];
        };

        $selectedIds = collect($selectedQuantities)
            ->filter(fn ($qty) => (int) $qty > 0)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->values();

        $selectedProducts = $selectedIds->isNotEmpty()
            ? Product::with('unit')->where('is_active', true)->whereIn('id', $selectedIds)->orderBy('nama')->get()
            : collect();

        $labels = [];
        foreach ($selectedProducts as $sp) {
            $count = min((int) ($selectedQuantities[$sp->id] ?? 0), 60);
            if ($count <= 0) {
                continue;
            }
            $code = (string) ($sp->barcode ?: ($sp->qr_payload ?: $sp->sku));
            $barcodeUri = $showBarcode ? $barcode1d->toSvgDataUri($code, 40, true) : null;
            for ($i = 0; $i < $count; $i++) {
                $labels[] = [
                    'product' => $sp,
                    'barcode_code' => $code,
                    'barcode_uri' => $barcodeUri,
                ];
            }
        }

        if ($request->boolean('pdf') && ! empty($labels)) {
            $tz = (string) $configService->get('timezone', 'Asia/Jakarta');

            return view('master.label-rak-pdf', array_merge($configService->kopSuratWebData(), [
                'settings' => $configService->all(),
                'labels' => $labels,
                'attrs' => $attrs,
                'showBarcode' => $showBarcode,
                'geraiName' => $configService->get('gerai_name'),
                'printedAt' => format_tanggal_id(now($tz), true),
            ]));
        }

        $prodQuery = Product::with('unit')->where('is_active', true);
        if ($q !== '') {
            $prodQuery->where(function ($sub) use ($q) {
                $sub->where('nama', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%");
            });
        }
        if ($kategori !== '') {
            $prodQuery->where('kategori', $kategori);
        }
        if ($sumber !== '') {
            $prodQuery->where('sumber_barang', $sumber);
        }
        if (in_array($sort, ['nama', 'sku', 'kategori', 'sumber_barang', 'harga_jual'], true)) {
            $prodQuery->orderBy($sort, $dir);
        } else {
            $prodQuery->orderBy('nama');
        }

        $products = $prodQuery->paginate($perPage)->withQueryString();

        $pageProductsData = $products->getCollection()
            ->concat($selectedProducts)
            ->unique('id')
            ->mapWithKeys(fn (Product $p) => [(string) $p->id => $buildPayload($p)])
            ->all();

        $categories = Product::categoryNames(false);

        return view('master.label-rak', compact(
            'products',
            'pageProductsData',
            'selectedQuantities',
            'attrs',
            'showBarcode',
            'labels',
            'categories'
        ));
    }

    // ==================== SATUAN ====================
    public function storeUnit(Request $request)
    {
        $data = $request->validate([
            'kode' => 'required|string|max:30|unique:units,kode',
            'nama' => 'required|string|max:80',
            'keterangan' => 'nullable|string|max:200',
        ]);
        Unit::create(array_merge($data, ['kode' => strtoupper($data['kode']), 'is_active' => true]));
        return redirect()->route('master.index', ['tab' => 'satuan'])->with('success', 'Satuan berhasil ditambahkan.');
    }

    public function updateUnit(Request $request, Unit $unit)
    {
        $data = $request->validate([
            'kode' => 'required|string|max:30|unique:units,kode,'.$unit->id,
            'nama' => 'required|string|max:80',
            'keterangan' => 'nullable|string|max:200',
            'is_active' => 'nullable|boolean',
        ]);
        $unit->update([
            'kode' => strtoupper($data['kode']),
            'nama' => $data['nama'],
            'keterangan' => $data['keterangan'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);
        return redirect()->route('master.index', ['tab' => 'satuan'])->with('success', 'Satuan berhasil diperbarui.');
    }

    public function destroyUnit(Unit $unit)
    {
        try {
            $unit->delete();
            return back()->with('success', 'Satuan dihapus.');
        } catch (\Throwable) {
            return back()->with('error', 'Satuan sedang dipakai oleh produk.');
        }
    }

    // ==================== PENYALUR ====================
    public function storeSupplier(Request $request)
    {
        $data = $request->validate([
            'umkm_id' => 'nullable|exists:umkms,id',
            'kode' => 'required|string|max:40|unique:suppliers,kode',
            'nama' => 'required|string|max:150',
            'kategori' => 'required|in:AGRINAS,PERTAMINA_LPG,UMKM,LAINNYA',
            'pic_nama' => 'nullable|string|max:120',
            'no_whatsapp' => 'nullable|string|max:30',
            'alamat' => 'nullable|string|max:500',
            'catatan' => 'nullable|string|max:500',
        ]);
        Supplier::create(array_merge($data, [
            'umkm_id' => ! empty($data['umkm_id']) ? (int) $data['umkm_id'] : null,
            'kode' => strtoupper($data['kode']),
            'is_active' => true,
        ]));
        return redirect()->route('master.index', ['tab' => 'penyalur'])->with('success', 'Penyalur berhasil ditambahkan.');
    }

    public function updateSupplier(Request $request, Supplier $supplier)
    {
        $data = $request->validate([
            'umkm_id' => 'nullable|exists:umkms,id',
            'kode' => 'required|string|max:40|unique:suppliers,kode,'.$supplier->id,
            'nama' => 'required|string|max:150',
            'kategori' => 'required|in:AGRINAS,PERTAMINA_LPG,UMKM,LAINNYA',
            'pic_nama' => 'nullable|string|max:120',
            'no_whatsapp' => 'nullable|string|max:30',
            'alamat' => 'nullable|string|max:500',
            'catatan' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);
        $supplier->update(array_merge($data, [
            'umkm_id' => ! empty($data['umkm_id']) ? (int) $data['umkm_id'] : null,
            'kode' => strtoupper($data['kode']),
            'is_active' => $request->boolean('is_active', true),
        ]));
        return redirect()->route('master.index', ['tab' => 'penyalur'])->with('success', 'Penyalur berhasil diperbarui.');
    }

    public function destroySupplier(Supplier $supplier)
    {
        try {
            $supplier->delete();
            return back()->with('success', 'Penyalur berhasil dihapus.');
        } catch (\Throwable) {
            return back()->with('error', 'Penyalur memiliki riwayat transaksi.');
        }
    }

    // ==================== KONSUMEN, ANGGOTA & PETANI ====================
    public function storeCustomer(Request $request, SecurityCryptoService $crypto, HybridMediaService $media)
    {
        $user = $request->user();
        abort_unless(
            $user && (kdkmp_can('master', 'can_create') || kdkmp_can('penjualan', 'can_create')),
            403,
            'Anda tidak memiliki izin menambah data konsumen.'
        );

        $data = $this->validateCustomer($request);
        $customer = $this->persistCustomer(new Customer(), $data, $request, $crypto, $media);

        if ($request->header('X-Kdkmp-Modal-Partial') === '1') {
            return response()->json([
                'ok' => true,
                'partial_refresh' => true,
                'level' => 'success',
                'message' => "Data {$customer->nama_lengkap} berhasil disimpan.",
                'customer' => $customer,
            ]);
        }

        if ($request->header('X-Kdkmp-Modal-Ajax') === '1') {
            $redirectUrl = route('master.index', ['tab' => 'konsumen']);
            session()->flash('success', "Data {$customer->nama_lengkap} berhasil disimpan.");

            return response()->json([
                'ok' => true,
                'redirect' => $redirectUrl,
                'customer' => $customer,
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'customer' => $customer]);
        }

        return redirect()->route('master.index', ['tab' => 'konsumen'])->with('success', "Data {$customer->nama_lengkap} berhasil disimpan.");
    }

    public function updateCustomer(Request $request, Customer $customer, SecurityCryptoService $crypto, HybridMediaService $media)
    {
        $data = $this->validateCustomer($request);
        $this->persistCustomer($customer, $data, $request, $crypto, $media);

        \App\Services\ActivityLogger::log('EDIT_MASTER', 'Master Data', "Memperbarui data konsumen/warga {$customer->nama_lengkap}", $request->user(), $request);

        return redirect()->route('master.index', ['tab' => 'konsumen'])->with('success', "Data {$customer->nama_lengkap} berhasil diperbarui.");
    }

    private function checkCustomerDependencies(Customer $customer): array
    {
        $relations = [
            'sales' => 'Riwayat Penjualan',
            'umkms' => 'Data UMKM Desa',
        ];

        $usedIn = [];
        foreach ($relations as $table => $label) {
            if (Schema::hasTable($table) && DB::table($table)->where('customer_id', $customer->id)->exists()) {
                $usedIn[] = $label;
            }
        }

        return $usedIn;
    }

    public function destroyCustomer(Request $request, Customer $customer)
    {
        $usedIn = $this->checkCustomerDependencies($customer);
        if (! empty($usedIn)) {
            return back()->with(
                'warning',
                "Konsumen \"{$customer->nama_lengkap}\" tidak dapat dihapus karena masih terhubung dengan: ".implode(', ', $usedIn).'. Data dibiarkan tetap utuh.'
            );
        }

        $nama = $customer->nama_lengkap;
        $customer->delete();

        \App\Services\ActivityLogger::log('HAPUS_MASTER', 'Master Data', "Menghapus data konsumen/warga {$nama}", $request->user(), $request);

        return back()->with('success', "Data konsumen \"{$nama}\" berhasil dihapus.");
    }

    public function bulkDestroyCustomers(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $customers = Customer::whereIn('id', $ids)->get();

        $deleted = [];
        $skipped = [];

        foreach ($customers as $customer) {
            $usedIn = $this->checkCustomerDependencies($customer);
            if (! empty($usedIn)) {
                $skipped[] = "{$customer->nama_lengkap} — terhubung dengan: ".implode(', ', $usedIn);
                continue;
            }

            $deleted[] = $customer->nama_lengkap;
            $customer->delete();
        }

        $deletedCount = count($deleted);
        $skippedCount = count($skipped);

        if ($deletedCount > 0) {
            \App\Services\ActivityLogger::log(
                'HAPUS_MASTER',
                'Master Data',
                "Hapus massal {$deletedCount} konsumen: ".implode(', ', array_slice($deleted, 0, 5)).($deletedCount > 5 ? ' dll.' : ''),
                $request->user(),
                $request
            );
        }

        session()->flash('bulk_delete_report', [
            'module' => 'konsumen',
            'deleted_count' => $deletedCount,
            'skipped_count' => $skippedCount,
            'skipped' => $skipped,
        ]);

        if ($deletedCount > 0 && $skippedCount > 0) {
            return back()->with('warning', "{$deletedCount} konsumen berhasil dihapus, {$skippedCount} konsumen dilewati karena masih terhubung riwayat penjualan/UMKM.");
        }

        if ($deletedCount === 0) {
            return back()->with('warning', "Tidak ada konsumen yang dihapus. {$skippedCount} konsumen dipilih masih terhubung riwayat penjualan/UMKM.");
        }

        return back()->with('success', "{$deletedCount} konsumen terpilih berhasil dihapus.");
    }

    public function revealCustomerSensitive(Request $request, Customer $customer, SecurityCryptoService $crypto)
    {
        if (! $request->user()->isManager()) {
            abort(403, 'Hanya Manajer yang berwenang membuka data NIK/KK terenkripsi.');
        }

        $nik = $crypto->decrypt($customer->nik_encrypted);
        $kk = $crypto->decrypt($customer->kk_encrypted);
        $crypto->logReveal($request->user(), 'Customer', $customer->id, 'NIK & No. KK', $request);

        return response()->json([
            'ok' => true,
            'nik' => $nik ?: '-',
            'kk' => $kk ?: '-',
        ]);
    }

    public function printCustomersA4(Request $request, DynamicConfigService $configService)
    {
        $q = trim((string) $request->query('q', ''));
        $wilayah = trim((string) $request->query('asal_wilayah', ''));
        $status = trim((string) $request->query('status_khusus', ''));
        $rtFilter = Customer::normalizeRtRw((string) $request->query('rt', ''));
        $rwFilter = Customer::normalizeRtRw((string) $request->query('rw', ''));

        $query = Customer::query();
        if ($q !== '') {
            $hash = app(SecurityCryptoService::class)->hash($q);
            $query->where(function ($sub) use ($q, $hash) {
                $sub->where('nama_lengkap', 'like', "%{$q}%")
                    ->orWhere('no_whatsapp', 'like', "%{$q}%")
                    ->orWhere('nomor_anggota', 'like', "%{$q}%")
                    ->orWhere('nama_poktan', 'like', "%{$q}%")
                    ->orWhere('alamat_singkat', 'like', "%{$q}%")
                    ->orWhere('rt', 'like', "%{$q}%")
                    ->orWhere('rw', 'like', "%{$q}%")
                    ->orWhere('nik_hash', $hash);
            });
        }
        if ($wilayah !== '') {
            $query->where('asal_wilayah', $wilayah);
        }
        if ($rtFilter !== null) {
            $query->where('rt', $rtFilter);
        }
        if ($rwFilter !== null) {
            $query->where('rw', $rwFilter);
        }
        if ($status === 'anggota') {
            $query->where('is_anggota_koperasi', true);
        } elseif ($status === 'petani') {
            $query->where('is_petani_erdkk', true);
        }

        $customers = $query
            ->orderByRaw('CASE WHEN rw IS NULL OR rw = "" THEN 1 ELSE 0 END ASC')
            ->orderBy('rw')
            ->orderByRaw('CASE WHEN rt IS NULL OR rt = "" THEN 1 ELSE 0 END ASC')
            ->orderBy('rt')
            ->orderBy('nama_lengkap')
            ->get();

        $rtRwRecap = $customers
            ->groupBy(fn (Customer $c) => ($c->rw ?: 'ZZZ') . '|' . ($c->rt ?: 'ZZZ'))
            ->sortKeys()
            ->map(function ($group) {
                /** @var Customer $first */
                $first = $group->first();
                $rt = $first->rt;
                $rw = $first->rw;

                return [
                    'rt' => $rt ?: '-',
                    'rw' => $rw ?: '-',
                    'label' => ($rt || $rw) ? Customer::formatRtRwLabel($rt, $rw) : 'Belum Ada RT/RW',
                    'total' => $group->count(),
                    'warga_desa' => $group->where('asal_wilayah', 'Warga Desa')->count(),
                    'luar_desa' => $group->where('asal_wilayah', 'Luar Desa')->count(),
                    'anggota' => $group->where('is_anggota_koperasi', true)->count(),
                    'petani' => $group->where('is_petani_erdkk', true)->count(),
                ];
            })
            ->values();

        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $printedAt = now($tz)->format('d/m/Y H:i') . ' WIB';

        return view('master.konsumen-print', array_merge($configService->kopSuratWebData(), compact(
            'customers',
            'rtRwRecap',
            'q',
            'wilayah',
            'status',
            'rtFilter',
            'rwFilter',
            'printedAt'
        )));
    }

    private function validateCustomer(Request $request): array
    {
        return $request->validate([
            'nama_lengkap' => 'required|string|max:150',
            'asal_wilayah' => 'required|in:Warga Desa,Luar Desa',
            'rt' => ['required_if:asal_wilayah,Warga Desa', 'nullable', 'regex:' . Customer::RT_RW_REGEX],
            'rw' => ['required_if:asal_wilayah,Warga Desa', 'nullable', 'regex:' . Customer::RT_RW_REGEX],
            'no_whatsapp' => 'nullable|string|max:30',
            'nik' => 'nullable|digits:16',
            'kk' => 'nullable|digits:16',
            'alamat_singkat' => 'nullable|string|max:300',
            'is_anggota_koperasi' => 'nullable|boolean',
            'tanggal_bergabung' => 'nullable|date',
            'nomor_anggota' => 'nullable|string|max:60',
            'is_petani_erdkk' => 'nullable|boolean',
            'nama_poktan' => 'nullable|string|max:120',
            'no_reg_erdkk' => 'nullable|string|max:80',
            'luas_lahan_ha' => 'nullable|numeric|min:0',
            'kuota_pupuk_kg' => 'nullable|numeric|min:0',
            'dokumen_petani' => 'nullable|array|max:2',
        ], [
            'rt.required_if' => 'RT wajib diisi untuk Warga Desa (format 3 digit standar KTP/Dukcapil, contoh: 001).',
            'rw.required_if' => 'RW wajib diisi untuk Warga Desa (format 3 digit standar KTP/Dukcapil, contoh: 005).',
            'rt.regex' => 'Format RT wajib 3 digit angka standar KTP/Dukcapil (001–999, contoh: 001).',
            'rw.regex' => 'Format RW wajib 3 digit angka standar KTP/Dukcapil (001–999, contoh: 005).',
        ]);
    }

    private function persistCustomer(Customer $customer, array $data, Request $request, SecurityCryptoService $crypto, HybridMediaService $media): Customer
    {
        $isAnggota = $request->boolean('is_anggota_koperasi');
        $isPetani = $request->boolean('is_petani_erdkk');
        $rt = Customer::normalizeRtRw($data['rt'] ?? null);
        $rw = Customer::normalizeRtRw($data['rw'] ?? null);
        $rawAlamat = trim((string) ($data['alamat_singkat'] ?? ''));
        if ($rt !== null || $rw !== null) {
            [, , $cleanAlamat] = Customer::extractRtRwFromText($rawAlamat);
            $rawAlamat = $cleanAlamat;
        }

        if (! empty($data['nik'])) {
            $customer->nik_encrypted = $crypto->encrypt($data['nik']);
            $customer->nik_hash = $crypto->hash($data['nik']);
            $customer->nik_masked = $crypto->mask($data['nik']);
        }
        if (! empty($data['kk'])) {
            $cleanKk = preg_replace('/\D+/', '', (string) $data['kk']) ?: trim((string) $data['kk']);
            $customer->kk_encrypted = $crypto->encrypt($data['kk']);
            $customer->kk_hash = $crypto->hash($cleanKk);
            $customer->kk_masked = $crypto->mask($data['kk']);
        }

        $docs = $isPetani
            ? $media->processUploaderItems($customer->dokumen_petani ?? [], $request->input('dokumen_petani', []), 'petani', "Dokumen Petani {$data['nama_lengkap']}", 2)
            : ($customer->dokumen_petani ?? []);

        $customer->fill([
            'nama_lengkap' => $data['nama_lengkap'],
            'asal_wilayah' => $data['asal_wilayah'],
            'rt' => $rt,
            'rw' => $rw,
            'no_whatsapp' => $data['no_whatsapp'] ?? null,
            'alamat_singkat' => $rawAlamat !== '' ? $rawAlamat : null,
            'is_anggota_koperasi' => $isAnggota,
            'tanggal_bergabung' => $isAnggota ? ($data['tanggal_bergabung'] ?? null) : null,
            'nomor_anggota' => $isAnggota ? ($data['nomor_anggota'] ?? null) : null,
            'is_petani_erdkk' => $isPetani,
            'nama_poktan' => $isPetani ? ($data['nama_poktan'] ?? null) : null,
            'no_reg_erdkk' => $isPetani ? ($data['no_reg_erdkk'] ?? null) : null,
            'luas_lahan_ha' => $isPetani ? ($data['luas_lahan_ha'] ?? null) : null,
            'kuota_pupuk_kg' => $isPetani ? ($data['kuota_pupuk_kg'] ?? null) : null,
            'dokumen_petani' => $docs,
        ])->save();

        return $customer;
    }

    // ==================== PEMBAYARAN & KATEGORI PENGELUARAN ====================
    public function storePaymentMethod(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:80',
            'nomor_rekening' => 'nullable|string|max:80',
            'atas_nama' => 'nullable|string|max:120',
        ]);
        PaymentMethod::create(array_merge($data, ['tipe' => 'non_tunai', 'is_locked' => false, 'is_active' => true]));
        return redirect()->route('master.index', ['tab' => 'pembayaran'])->with('success', 'Kanal pembayaran non-tunai ditambahkan.');
    }

    public function updatePaymentMethod(Request $request, PaymentMethod $paymentMethod)
    {
        if ($paymentMethod->is_locked) {
            return back()->with('warning', 'Kanal Tunai standar terkunci dan tidak dapat diubah.');
        }
        $data = $request->validate([
            'nama' => 'required|string|max:80',
            'nomor_rekening' => 'nullable|string|max:80',
            'atas_nama' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ]);
        $paymentMethod->update(array_merge($data, ['is_active' => $request->boolean('is_active', true)]));
        return redirect()->route('master.index', ['tab' => 'pembayaran'])->with('success', 'Kanal pembayaran diperbarui.');
    }

    public function destroyPaymentMethod(PaymentMethod $paymentMethod)
    {
        if ($paymentMethod->is_locked) {
            return back()->with('error', 'Kanal Tunai standar tidak dapat dihapus.');
        }
        $paymentMethod->delete();
        return back()->with('success', 'Kanal pembayaran dihapus.');
    }

    public function storeExpenseCategory(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:100',
            'keterangan' => 'nullable|string|max:200',
        ]);
        ExpenseCategory::create(array_merge($data, ['is_active' => true]));
        return redirect()->route('master.index', ['tab' => 'pembayaran'])->with('success', 'Kategori pengeluaran ditambahkan.');
    }

    public function destroyExpenseCategory(ExpenseCategory $expenseCategory)
    {
        try {
            $expenseCategory->delete();
            return back()->with('success', 'Kategori pengeluaran dihapus.');
        } catch (\Throwable) {
            return back()->with('error', 'Kategori sedang digunakan pada catatan pengeluaran.');
        }
    }

    // ==================== KATEGORI PRODUK ====================
    public function storeProductCategory(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:80|unique:product_categories,nama',
            'keterangan' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'nama.unique' => 'Nama kategori produk sudah terdaftar.',
        ]);

        $cat = ProductCategory::create([
            'nama' => trim($data['nama']),
            'slug' => ProductCategory::generateUniqueSlug(trim($data['nama'])),
            'keterangan' => trim((string) ($data['keterangan'] ?? '')) ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? (ProductCategory::count() + 1)),
            'is_active' => $request->boolean('is_active', true),
        ]);

        \App\Services\ActivityLogger::log('TAMBAH_KATEGORI_PRODUK', 'Master Data', "Menambah Kategori Produk \"{$cat->nama}\"", $request->user(), $request);

        $redirectTab = in_array($request->input('redirect_tab'), ['produk', 'pembayaran'], true)
            ? $request->input('redirect_tab') : 'produk';

        return redirect()->route('master.index', ['tab' => $redirectTab])
            ->with('success', "Kategori produk \"{$cat->nama}\" berhasil ditambahkan.");
    }

    public function updateProductCategory(Request $request, ProductCategory $productCategory)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:80|unique:product_categories,nama,'.$productCategory->id,
            'keterangan' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'nama.unique' => 'Nama kategori produk sudah terdaftar.',
        ]);

        $oldNama = $productCategory->nama;
        $newNama = trim($data['nama']);

        DB::transaction(function () use ($request, $productCategory, $data, $oldNama, $newNama) {
            $productCategory->update([
                'nama' => $newNama,
                'slug' => ProductCategory::generateUniqueSlug($newNama, $productCategory->id),
                'keterangan' => trim((string) ($data['keterangan'] ?? '')) ?: null,
                'sort_order' => (int) ($data['sort_order'] ?? $productCategory->sort_order),
                'is_active' => $request->boolean('is_active', true),
            ]);

            Product::query()
                ->where('product_category_id', $productCategory->id)
                ->orWhere('kategori', $oldNama)
                ->update([
                    'product_category_id' => $productCategory->id,
                    'kategori' => $newNama,
                ]);
        });

        \App\Services\ActivityLogger::log('EDIT_KATEGORI_PRODUK', 'Master Data', "Memperbarui Kategori Produk \"{$oldNama}\" → \"{$newNama}\"", $request->user(), $request);

        $redirectTab = in_array($request->input('redirect_tab'), ['produk', 'pembayaran'], true)
            ? $request->input('redirect_tab') : 'produk';

        return redirect()->route('master.index', ['tab' => $redirectTab])
            ->with('success', "Kategori produk \"{$newNama}\" berhasil diperbarui dan disinkronkan ke produk.");
    }

    public function destroyProductCategory(Request $request, ProductCategory $productCategory)
    {
        $usedCount = Product::query()
            ->where('product_category_id', $productCategory->id)
            ->orWhere('kategori', $productCategory->nama)
            ->count();

        if ($usedCount > 0) {
            return back()->with('warning', "Kategori \"{$productCategory->nama}\" sedang digunakan oleh {$usedCount} produk sehingga tidak dapat dihapus. Nonaktifkan saja bila tidak dipakai pada input baru.");
        }

        $nama = $productCategory->nama;
        $productCategory->delete();

        \App\Services\ActivityLogger::log('HAPUS_KATEGORI_PRODUK', 'Master Data', "Menghapus Kategori Produk \"{$nama}\"", $request->user(), $request);

        $redirectTab = in_array($request->input('redirect_tab'), ['produk', 'pembayaran'], true)
            ? $request->input('redirect_tab') : 'produk';

        return redirect()->route('master.index', ['tab' => $redirectTab])
            ->with('success', "Kategori produk \"{$nama}\" berhasil dihapus.");
    }
}

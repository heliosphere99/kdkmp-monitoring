<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Stb;
use App\Models\StbItem;
use App\Models\Supplier;
use App\Models\WaTemplate;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\QrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StbController extends Controller
{
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = Stb::with(['supplier', 'receiver', 'items.product.unit']);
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

        return view('stb.index', compact('stbs', 'suppliers', 'products', 'waTemplates', 'nextNoStb'));
    }

    public function store(Request $request, HybridMediaService $media)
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
        ]);

        $photos = $media->processUploaderItems([], $request->input('photos', []), 'stb', "STB {$data['no_stb']}", 5);

        DB::transaction(function () use ($request, $data, $photos) {
            $stb = Stb::create([
                'no_stb' => strtoupper(trim($data['no_stb'])),
                'no_do' => $data['no_do'] ?? null,
                'no_po' => $data['no_po'] ?? null,
                'tanggal_terima' => $data['tanggal_terima'],
                'supplier_id' => $data['supplier_id'],
                'received_by' => $request->user()->id,
                'catatan' => $data['catatan'] ?? null,
                'photos' => $photos,
                'qc_status' => 'pending',
            ]);

            foreach ($data['items'] as $item) {
                $product = Product::find($item['product_id']);
                StbItem::create([
                    'stb_id' => $stb->id,
                    'product_id' => $item['product_id'],
                    'qty_diterima' => $item['qty_diterima'],
                    'harga_beli_satuan' => (isset($item['harga_beli_satuan']) && $item['harga_beli_satuan'] !== '') ? $item['harga_beli_satuan'] : ($product?->harga_beli ?? null),
                    'expired_date' => ($item['expired_date'] ?? null) ?: null,
                    'kode_batch' => ! empty($item['kode_batch']) ? strtoupper(trim($item['kode_batch'])) : null,
                    'kondisi_gas' => ($product && $product->is_gas_lpg) ? (($item['kondisi_gas'] ?? null) ?: 'Tabung Isi') : null,
                ]);
            }
        });

        return redirect()->route('stb.index')->with('success', 'Penerimaan Barang (STB) berhasil dicatat. Silakan lanjutkan ke QC Droping.');
    }

    public function update(Request $request, Stb $stb, HybridMediaService $media)
    {
        $data = $request->validate([
            'no_do' => 'nullable|string|max:80',
            'no_po' => 'nullable|string|max:80',
            'tanggal_terima' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'catatan' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:5',
        ]);

        $photos = $media->processUploaderItems($stb->photos ?? [], $request->input('photos', []), 'stb', "STB {$stb->no_stb}", 5);
        $stb->update([
            'no_do' => $data['no_do'] ?? null,
            'no_po' => $data['no_po'] ?? null,
            'tanggal_terima' => $data['tanggal_terima'],
            'supplier_id' => $data['supplier_id'],
            'catatan' => $data['catatan'] ?? null,
            'photos' => $photos,
        ]);

        return redirect()->route('stb.index')->with('success', "STB {$stb->no_stb} berhasil diperbarui.");
    }

    public function destroy(Stb $stb)
    {
        if ($stb->qc_status === 'completed') {
            return back()->with('error', 'STB yang sudah selesai QC tidak dapat dihapus demi integritas stok.');
        }
        $stb->delete();
        return back()->with('success', 'STB berhasil dihapus.');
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

        return view('stb.pdf', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'stb' => $stb,
            'qrUri' => $qr->toDataUri("STB|{$stb->no_stb}|DO:{$stb->no_do}", 4),
            'photoUrls' => $photoUrls,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    private function generateNextNoStb(): string
    {
        $prefix = kdkmp_setting('prefix_stb', 'STB-');
        $datePart = now()->format('Ymd');
        $count = Stb::whereDate('created_at', now()->toDateString())->count() + 1;
        return $prefix.$datePart.'-'.str_pad((string) $count, 3, '0', STR_PAD_LEFT);
    }
}

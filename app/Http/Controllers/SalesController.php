<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStbShareRequest;
use App\Models\AgrinasBankAccount;
use App\Models\AgrinasTransfer;
use App\Models\Customer;
use App\Models\GasCirculationLog;
use App\Models\GasCylinderBalance;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\ShiftReconciliation;
use App\Models\Unit;
use App\Models\WaTemplate;
use App\Services\ActivityLogger;
use App\Services\AgrinasReconciliationService;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\QrService;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SalesController extends Controller
{
    public function index(Request $request, SalesAnalyticsService $analytics)
    {
        $tab = $request->query('tab', 'penjualan');
        if ($tab === 'tutup-shift') {
            $tab = 'penjualan';
        }
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $todayStr = now($tz)->toDateString();
        $isAnalyticsTab = in_array($tab, ['riwayat-konsumen', 'penjualan-barang'], true);
        $defaultStart = $isAnalyticsTab ? now($tz)->startOfMonth()->toDateString() : $todayStr;
        $defaultEnd = $isAnalyticsTab ? now($tz)->endOfMonth()->toDateString() : $todayStr;

        $startDate = $request->query('start_date') ?: ($request->query('tanggal') ?: $defaultStart);
        $endDate = $request->query('end_date') ?: ($request->query('tanggal') ?: $defaultEnd);

        $statusKonsumen = (string) $request->query('status_konsumen', '');
        $asalWilayah = (string) $request->query('asal_wilayah', '');
        $sumberBarang = (string) $request->query('sumber_barang', '');
        $rtFilter = Customer::normalizeRtRw((string) $request->query('rt', '')) ?? '';
        $rwFilter = Customer::normalizeRtRw((string) $request->query('rw', '')) ?? '';

        $products = Product::with('unit')->where('is_active', true)->orderBy('nama')->get();
        $customers = Customer::where('is_active', true)->orderBy('nama_lengkap')->get();
        $rtOptions = Customer::whereNotNull('rt')->where('rt', '!=', '')->distinct()->orderBy('rt')->pluck('rt');
        $rwOptions = Customer::whereNotNull('rw')->where('rw', '!=', '')->distinct()->orderBy('rw')->pluck('rw');
        $paymentMethods = PaymentMethod::where('is_active', true)->orderBy('tipe')->orderBy('nama')->get();
        $units = Unit::orderBy('nama')->get();
        $nextNoNota = $this->generateNextNoNota();

        $sales = null;
        $shifts = null;
        $activeOpenShift = null;
        $pendingShiftSummary = null;
        $pendingNonTunaiSales = collect();
        $transfers = null;
        $rekapAgrinas = null;
        $unpaidAgrinasDays = collect();
        $dailyAgrinasForSelect = collect();
        $unpaidAgrinasShifts = collect();
        $closedShiftsForSelect = collect();
        $unclosedAgrinasTotal = 0.0;
        $bankAccounts = collect();
        $activeBankAccounts = collect();
        $defaultBankAccount = null;
        $agrinasSharePayloads = [];
        $phpUploadInfo = [];
        $reconcileChannels = ['tunai'];
        $customerHistoryPaginated = null;
        $customerHistorySummary = null;
        $customerHistoryTrendChart = [];
        $productSalesPaginated = null;
        $productSalesTopChart = collect();
        $productSalesTopCharts = [];
        $productSalesSummary = null;
        $salesStatsRows = collect();
        $salesStatsPaginated = null;
        $salesStatsSummary = null;
        $periodSalesWaPayload = null;
        $pendingShiftWaPayload = null;
        $waSalesTemplates = WaTemplate::where('is_active', true)
            ->whereIn('kategori', ['penjualan', 'umum'])
            ->orderBy('nama')
            ->get();

        if ($tab === 'penjualan') {
            $query = Sale::with(['customer', 'cashier', 'paymentMethod', 'shiftReconciliation', 'items.product.unit'])
                ->whereDate('tanggal_transaksi', '>=', $startDate)
                ->whereDate('tanggal_transaksi', '<=', $endDate);
            if ($q !== '') {
                $query->where(function ($sub) use ($q) {
                    $sub->where('no_nota', 'like', "%{$q}%")
                        ->orWhere('agrina_invoice_number', 'like', "%{$q}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('nama_lengkap', 'like', "%{$q}%"));
                });
            }
            if ($tipe = $request->query('tipe_pembayaran')) {
                $query->where('tipe_pembayaran', $tipe);
            }
            if ($pmId = $request->query('payment_method_id')) {
                $query->where('payment_method_id', (int) $pmId);
            }
            if ($segmenBarang = $request->query('segmen_barang')) {
                $query->whereHas('items.product', fn ($pq) => $pq->filterSegment($segmenBarang));
            }
            if ($request->query('pupuk') === '1') {
                $query->where('has_pupuk_subsidi', true);
            }
            if ($statusKonsumen === 'anggota') {
                $query->whereHas('customer', fn ($c) => $c->where('is_anggota_koperasi', true));
            } elseif ($statusKonsumen === 'petani') {
                $query->whereHas('customer', fn ($c) => $c->where('is_petani_erdkk', true));
            } elseif ($statusKonsumen === 'non_anggota') {
                $query->where(function ($sub) {
                    $sub->whereNull('customer_id')
                        ->orWhereHas('customer', fn ($c) => $c->where('is_anggota_koperasi', false));
                });
            }
            if ($asalWilayah === 'Warga Desa' || $asalWilayah === 'Luar Desa') {
                $query->whereHas('customer', fn ($c) => $c->where('asal_wilayah', $asalWilayah));
            } elseif ($asalWilayah === 'umum') {
                $query->whereNull('customer_id');
            }
            if (in_array($sort, ['no_nota', 'tanggal_transaksi', 'total_grand', 'tipe_pembayaran'], true)) {
                $query->orderBy($sort, $dir);
            } else {
                $query->latest('tanggal_transaksi');
            }
            $allMatchedSales = (clone $query)->get();
            $periodSalesWaPayload = $this->buildSalesReportWaPayload($allMatchedSales, [
                'nama_shift' => 'Rekap Penjualan Periode ' . format_tanggal_id($startDate) . ($startDate !== $endDate ? ' s/d ' . format_tanggal_id($endDate) : ''),
                'periode' => format_tanggal_id($startDate) . ($startDate !== $endDate ? ' s/d ' . format_tanggal_id($endDate) : ''),
                'tanggal' => format_tanggal_id($startDate) . ($startDate !== $endDate ? ' s/d ' . format_tanggal_id($endDate) : ''),
                'jam' => now($tz)->format('H:i') . ' ' . kdkmp_tz_label(),
                'kasir' => $request->user()?->name ?? '-',
                'catatan' => 'Rekap transaksi sesuai filter aktif di menu Penjualan.',
            ]);
            $sales = $query->paginate($perPage)->withQueryString();
        } elseif ($tab === 'riwayat-konsumen') {
            $proofStatus = (string) $request->query('proof_status', '');
            $res = $analytics->buildCustomerPurchaseHistory($startDate, $endDate, $statusKonsumen, $asalWilayah, $q, $proofStatus, $rtFilter, $rwFilter, $sumberBarang);
            $customerHistoryPaginated = $analytics->paginateCollection($res['rows'], $perPage, $request);
            $customerHistorySummary = $res['summary'];
            $customerHistoryTrendChart = $res['trendChart'] ?? [];
        } elseif ($tab === 'penjualan-barang') {
            $kategori = (string) $request->query('kategori', '');
            $sumber = (string) $request->query('sumber_barang', '');
            $segmenBarang = (string) $request->query('segmen_barang', '');
            $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;
            $unitId = $request->filled('unit_id') ? (int) $request->query('unit_id') : null;
            $res = $analytics->buildProductSalesAnalytics(
                $startDate,
                $endDate,
                $kategori,
                $sumber,
                $q,
                $sort ?: 'total_omzet',
                $request->has('sort') ? $dir : 'desc',
                $segmenBarang,
                $pmId,
                $unitId
            );
            $productSalesPaginated = $analytics->paginateCollection($res['rows'], $perPage, $request);
            $productSalesTopChart = $res['topChart'];
            $productSalesTopCharts = $res['topCharts'] ?? [];
            $productSalesSummary = $res['summary'];
        } elseif ($tab === 'statistik') {
            $periode = $request->query('periode', 'bulanan');
            $tahun = (int) ($request->query('tahun') ?: now($tz)->year);
            $bulan = (int) ($request->query('bulan') ?: now($tz)->month);
            $compareTahun = $request->filled('compare_tahun') ? (int) $request->query('compare_tahun') : null;
            $compareBulan = $request->filled('compare_bulan') ? (int) $request->query('compare_bulan') : null;
            $sumber = (string) $request->query('sumber_barang', '');
            $tipe = (string) $request->query('tipe_pembayaran', '');
            $segmenBarang = (string) $request->query('segmen_barang', '');
            $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;

            $res = $analytics->buildSalesStatistics($periode, $tahun, $bulan, $compareTahun, $compareBulan, $sumber, $tipe, $segmenBarang, $pmId);
            $salesStatsRows = $res['rows'];
            $salesStatsPaginated = $analytics->paginateCollection($res['rows'], $perPage, $request);
            $salesStatsSummary = $res['summary'];
        } elseif ($tab === 'setoran-agrinas') {
            $totalOmzetAgrinas = (float) Sale::sum('total_agrinas');
            $totalTunaiAgrinas = (float) Sale::where('tipe_pembayaran', 'tunai')->sum('total_agrinas');
            $totalNonTunaiAgrinas = (float) Sale::where('tipe_pembayaran', 'non_tunai')->sum('total_agrinas');
            $totalSetorAgrinas = (float) AgrinasTransfer::sum('nominal');
            $rekapAgrinas = [
                'total_omzet' => $totalOmzetAgrinas,
                'total_tunai_wajib' => $totalTunaiAgrinas,
                'total_non_tunai' => $totalNonTunaiAgrinas,
                'total_disetor' => $totalSetorAgrinas,
                'belum_disetor' => $totalTunaiAgrinas - $totalSetorAgrinas,
            ];

            $salesByDate = Sale::where('total_agrinas', '>', 0)
                ->orderByDesc('tanggal_transaksi')
                ->get(['id', 'tanggal_transaksi', 'tipe_pembayaran', 'total_agrinas'])
                ->groupBy(fn (Sale $s) => Carbon::parse($s->tanggal_transaksi)->timezone($tz)->toDateString());

            $transfersByDate = AgrinasTransfer::with('shiftReconciliation')
                ->get(['id', 'shift_reconciliation_id', 'tanggal_shift', 'nominal'])
                ->groupBy(function (AgrinasTransfer $t) {
                    return $t->tanggal_shift?->toDateString()
                        ?? $t->shiftReconciliation?->tanggal?->toDateString()
                        ?? '';
                });

            $dailyAgrinasRows = $salesByDate->map(function ($daySales, string $dateStr) use ($transfersByDate) {
                $omzetTotal = (float) $daySales->sum('total_agrinas');
                $wajibTunai = (float) $daySales->where('tipe_pembayaran', 'tunai')->sum('total_agrinas');
                $nonTunaiAuto = (float) $daySales->where('tipe_pembayaran', 'non_tunai')->sum('total_agrinas');
                $disetor = (float) ($transfersByDate->get($dateStr)?->sum('nominal') ?? 0);
                $sisa = max(0.0, $wajibTunai - $disetor);

                return (object) [
                    'tanggal' => Carbon::parse($dateStr),
                    'tanggal_str' => $dateStr,
                    'tanggal_label' => format_tanggal_id($dateStr),
                    'trx_count' => $daySales->count(),
                    'omzet_total' => $omzetTotal,
                    'agrinas_wajib' => $wajibTunai,
                    'agrinas_non_tunai' => $nonTunaiAuto,
                    'agrinas_disetor' => $disetor,
                    'agrinas_sisa' => $sisa,
                ];
            })->sortByDesc('tanggal_str')->values();

            $unpaidAgrinasDays = $dailyAgrinasRows->filter(fn ($d) => $d->agrinas_wajib > 0 && $d->agrinas_sisa > 0)->values();
            $dailyAgrinasForSelect = $dailyAgrinasRows->values();
            $unpaidAgrinasShifts = $unpaidAgrinasDays;
            $closedShiftsForSelect = $dailyAgrinasForSelect;
            $unclosedAgrinasTotal = 0.0;
        $bankAccounts = collect();
        $activeBankAccounts = collect();
        $defaultBankAccount = null;
        $agrinasSharePayloads = [];
        $phpUploadInfo = [];
        $reconcileChannels = ['tunai'];

            $tfQuery = AgrinasTransfer::with(['creator', 'verifier', 'validator', 'shiftReconciliation', 'bankAccount']);
            if ($q !== '') {
                $tfQuery->where(function ($sub) use ($q) {
                    $sub->where('bank_tujuan', 'like', "%{$q}%")
                        ->orWhere('nama_bank_snapshot', 'like', "%{$q}%")
                        ->orWhere('nomor_rekening_snapshot', 'like', "%{$q}%")
                        ->orWhere('nomor_setoran', 'like', "%{$q}%")
                        ->orWhere('nomor_referensi', 'like', "%{$q}%")
                        ->orWhere('catatan', 'like', "%{$q}%");
                });
            }
            if ($status = $request->query('status_verifikasi')) {
                $tfQuery->where('status_verifikasi', $status);
            }
            if ($tglShift = $request->query('tanggal_shift')) {
                $tfQuery->where(function ($sub) use ($tglShift) {
                    $sub->whereDate('tanggal_shift', $tglShift)
                        ->orWhereHas('shiftReconciliation', fn ($sq) => $sq->whereDate('tanggal', $tglShift));
                });
            }
            if (in_array($sort, ['tanggal_transfer', 'tanggal_shift', 'nominal', 'bank_tujuan', 'status_verifikasi'], true)) {
                $tfQuery->orderBy($sort, $dir);
            } else {
                $tfQuery->latest('tanggal_transfer')->latest('id');
            }
            $transfers = $tfQuery->paginate($perPage)->withQueryString();

            $bankAccounts = AgrinasBankAccount::withCount('transfers')
                ->orderByDesc('is_default')
                ->orderByDesc('is_active')
                ->orderBy('nama_bank')
                ->get();
            $activeBankAccounts = $bankAccounts->where('is_active', true)->values();
            $defaultBankAccount = $activeBankAccounts->firstWhere('is_default', true) ?? $activeBankAccounts->first();

            $reconcileSvc = app(AgrinasReconciliationService::class);
            $phpUploadInfo = $reconcileSvc->getPhpUploadLimitsInfo();
            $reconcileChannels = $reconcileSvc->getEnabledChannels();
            foreach ($transfers as $tf) {
                $agrinasSharePayloads[(string) $tf->id] = $reconcileSvc->shareModalPayload($tf);
            }
        }

        $activeShiftModalAwal = 0.0;

        return view('penjualan.index', compact(
            'tab',
            'products',
            'customers',
            'paymentMethods',
            'units',
            'nextNoNota',
            'sales',
            'shifts',
            'activeOpenShift',
            'activeShiftModalAwal',
            'pendingShiftSummary',
            'pendingNonTunaiSales',
            'transfers',
            'rekapAgrinas',
            'unpaidAgrinasDays',
            'dailyAgrinasForSelect',
            'unpaidAgrinasShifts',
            'closedShiftsForSelect',
            'unclosedAgrinasTotal',
            'startDate',
            'endDate',
            'statusKonsumen',
            'asalWilayah',
            'sumberBarang',
            'rtFilter',
            'rwFilter',
            'rtOptions',
            'rwOptions',
            'customerHistoryPaginated',
            'customerHistorySummary',
            'customerHistoryTrendChart',
            'productSalesPaginated',
            'productSalesTopChart',
            'productSalesTopCharts',
            'productSalesSummary',
            'salesStatsRows',
            'salesStatsPaginated',
            'salesStatsSummary',
            'waSalesTemplates',
            'periodSalesWaPayload',
            'pendingShiftWaPayload',
            'bankAccounts',
            'activeBankAccounts',
            'defaultBankAccount',
            'agrinasSharePayloads',
            'phpUploadInfo',
            'reconcileChannels'
        ));
    }

    public function scanReceiptAi(Request $request, \App\Services\GeminiParserService $parser)
    {
        $request->validate([
            'receipt_photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'receipt_photo.required' => 'Pilih foto struk penjualan POS terlebih dahulu.',
            'receipt_photo.mimes' => 'Format foto struk harus JPG, JPEG, PNG, atau WEBP.',
            'receipt_photo.max' => 'Ukuran foto maksimal 10 MB.',
        ]);

        try {
            $parsed = $parser->parsePosReceiptImage($request->file('receipt_photo'), $request->user());

            return response()->json($parsed);
        } catch (\App\Exceptions\GeminiQuotaExhaustedException $e) {
            return response()->json($e->toArray(), 429);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal memindai foto struk dengan AI.'),
            ], 422);
        }
    }

    public function storeSale(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'no_nota' => 'required|string|max:60|unique:sales,no_nota',
            'agrina_invoice_number' => 'nullable|string|max:100',
            'tanggal_transaksi' => 'required|date',
            'customer_id' => 'nullable|exists:customers,id',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'uang_diterima' => 'nullable|numeric|min:0',
            'musim_tanam' => 'nullable|in:MT 1,MT 2,MT 3',
            'status_pengambilan_pupuk' => 'nullable|in:Diambil Langsung,Diwakilkan',
            'nama_pengambil' => 'nullable|string|max:120',
            'catatan' => 'nullable|string|max:500',
            'foto_penyerahan_pupuk' => 'nullable|array|max:5',
            'external_app_source' => 'nullable|string|max:80',
            'external_ref_number' => 'nullable|string|max:120',
            'proof_files' => 'nullable|array|max:5',
            'proof_files.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.harga_satuan' => 'nullable|numeric|min:0',
            'items.*.ai_price_override' => 'nullable|boolean',
        ]);

        $paymentMethod = PaymentMethod::findOrFail($data['payment_method_id']);
        $customer = ! empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;

        $totalAgrinas = 0;
        $totalUmkm = 0;
        $hasPupuk = false;
        $preparedItems = [];

        foreach ($data['items'] as $row) {
            $product = Product::findOrFail($row['product_id']);
            $qty = max(1, (int) $row['qty']);
            // Harga satuan editable di mode manual maupun AI; tidak menimpa harga jual Master Produk
            $harga = (isset($row['harga_satuan']) && $row['harga_satuan'] !== '' && $row['harga_satuan'] !== null)
                ? max(0.0, (float) $row['harga_satuan'])
                : (float) $product->harga_jual;
            $sub = $qty * $harga;

            if ($product->sumber_barang === 'AGRINAS') {
                $totalAgrinas += $sub;
            } else {
                $totalUmkm += $sub;
            }

            if ($product->is_pupuk_subsidi) {
                $hasPupuk = true;
            }

            $preparedItems[] = [
                'product' => $product,
                'qty' => $qty,
                'harga' => $harga,
                'subtotal' => $sub,
            ];
        }

        if ($customer && $customer->is_petani_erdkk) {
            $hasPupuk = $hasPupuk || collect($preparedItems)->contains(fn ($i) => $i['product']->is_pupuk_subsidi);
        }

        $totalGrand = $totalAgrinas + $totalUmkm;
        if ($paymentMethod->tipe === 'tunai' && $request->filled('uang_diterima') && (float) $data['uang_diterima'] < $totalGrand) {
            return back()->withInput()->withErrors([
                'uang_diterima' => 'Uang tunai diterima tidak boleh kurang dari total tagihan ('.rupiah($totalGrand).').',
            ]);
        }
        $uangDiterima = $request->filled('uang_diterima') ? (float) $data['uang_diterima'] : $totalGrand;
        $kembalian = $paymentMethod->tipe === 'tunai' ? max(0, $uangDiterima - $totalGrand) : 0;

        $pupukPhotos = $hasPupuk
            ? $media->processUploaderItems([], $request->input('foto_penyerahan_pupuk', []), 'pupuk', "Penebusan Pupuk {$data['no_nota']}", 5)
            : [];

        $sale = null;
        $minusWarnings = [];
        DB::transaction(function () use ($request, $data, $paymentMethod, $totalAgrinas, $totalUmkm, $totalGrand, $uangDiterima, $kembalian, $hasPupuk, $pupukPhotos, $preparedItems, &$sale, &$minusWarnings) {
            $sale = Sale::create([
                'no_nota' => strtoupper(trim($data['no_nota'])),
                'agrina_invoice_number' => trim((string) ($data['agrina_invoice_number'] ?? '')) ?: null,
                'tanggal_transaksi' => $data['tanggal_transaksi'],
                'customer_id' => ($data['customer_id'] ?? null) ?: null,
                'user_id' => $request->user()->id,
                'payment_method_id' => $paymentMethod->id,
                'tipe_pembayaran' => $paymentMethod->tipe,
                'total_agrinas' => $totalAgrinas,
                'total_umkm' => $totalUmkm,
                'total_grand' => $totalGrand,
                'uang_diterima' => $uangDiterima,
                'kembalian' => $kembalian,
                'has_pupuk_subsidi' => $hasPupuk,
                'musim_tanam' => $hasPupuk ? ($data['musim_tanam'] ?? 'MT 1') : null,
                'status_pengambilan_pupuk' => $hasPupuk ? ($data['status_pengambilan_pupuk'] ?? 'Diambil Langsung') : null,
                'nama_pengambil' => $hasPupuk ? ($data['nama_pengambil'] ?? null) : null,
                'foto_penyerahan_pupuk' => $pupukPhotos,
                'shift_reconciled' => false,
                'shift_reconciliation_id' => null,
                'catatan' => $data['catatan'] ?? null,
                'external_app_source' => trim((string) ($data['external_app_source'] ?? '')) ?: null,
                'external_ref_number' => trim((string) ($data['external_ref_number'] ?? '')) ?: null,
            ]);

            foreach ($preparedItems as $item) {
                /** @var Product $prod */
                $prod = $item['product'];
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $prod->id,
                    'sumber_barang' => $prod->sumber_barang,
                    'qty' => $item['qty'],
                    'harga_satuan' => $item['harga'],
                    'subtotal' => $item['subtotal'],
                ]);

                $this->adjustStockAndGas($prod, (int) $item['qty'], "Penjualan {$sale->no_nota}", $request->user()->id, $data['tanggal_transaksi']);
                $freshProd = $prod->fresh();
                if ($freshProd && (float) $freshProd->stok_jual <= 0) {
                    $stokFmt = rtrim(rtrim(number_format((float) $freshProd->stok_jual, 2, ',', '.'), '0'), ',');
                    $minusWarnings[] = "{$freshProd->nama} (Stok: {$stokFmt})";
                }
            }
        });

        $warnings = [];
        if ($sale && $request->hasFile('proof_files')) {
            $sale->load(['customer', 'items.product']);
            $sourceLabel = $sale->external_app_source ?: 'Aplikasi Luar';
            $caption = $this->buildSaleProofCaption($sale, $sourceLabel);
            try {
                $uploaded = $media->processExternalProofUploads(
                    [],
                    $request->file('proof_files', []),
                    $caption,
                    $request->user()->name,
                    5
                );
                $sale->update([
                    'external_app_source' => $sourceLabel,
                    'proof_files' => $uploaded['files'],
                    'total_proof_size' => $uploaded['total_size'],
                ]);
            } catch (\Throwable $e) {
                $warnings[] = "Transaksi {$sale->no_nota} tersimpan, namun unggah bukti Telegram gagal: ".\App\Services\SecuritySanitizer::friendlyError($e, 'Koneksi Telegram Cloud gagal.');
            }
        }
        if (! empty($minusWarnings)) {
            $warnings[] = 'Info Stok Kosong/Minus: '.implode(', ', array_unique($minusWarnings)).'. Transaksi tetap tersimpan — silakan rapikan lewat STB atau Koreksi Stok di Master Produk.';
        }

        if ($sale) {
            $nominal = number_format((float) $sale->total_grand, 0, ',', '.');
            \App\Services\ActivityLogger::log('TRANSAKSI_POS', 'POS / Penjualan', "Penjualan {$sale->no_nota} senilai Rp {$nominal}", $request->user(), $request);
        }

        $redirect = redirect()->route('penjualan.index', ['tab' => 'penjualan'])
            ->with('success', "Transaksi penjualan {$data['no_nota']} berhasil disimpan.");

        return ! empty($warnings) ? $redirect->with('warning', implode(' ', $warnings)) : $redirect;
    }

    public function uploadProof(Request $request, Sale $sale, HybridMediaService $media)
    {
        $data = $request->validate([
            'external_app_source' => 'required|string|max:80',
            'external_ref_number' => 'nullable|string|max:120',
            'proof_files' => 'nullable|array|max:5',
            'proof_files.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ]);

        $existing = array_values(array_filter((array) ($sale->proof_files ?? []), fn ($f) => is_array($f) && ! empty($f['file_id'])));
        $source = trim((string) $data['external_app_source']);
        $refNum = trim((string) ($data['external_ref_number'] ?? '')) ?: null;

        if (! $request->hasFile('proof_files')) {
            if (empty($existing)) {
                $msg = 'Silakan pilih minimal 1 file bukti (JPG, PNG, WEBP, atau PDF).';
                return $request->expectsJson()
                    ? response()->json(['ok' => false, 'message' => $msg], 422)
                    : back()->with('error', $msg);
            }

            $sale->update([
                'external_app_source' => $source,
                'external_ref_number' => $refNum,
            ]);

            $payload = $this->formatSaleProofPayload($sale->fresh(['customer', 'items.product']));
            return $request->expectsJson()
                ? response()->json(['ok' => true, 'message' => 'Metadata sumber bukti transaksi diperbarui.', 'sale' => $payload])
                : back()->with('success', 'Metadata sumber bukti transaksi diperbarui.');
        }

        $sale->load(['customer', 'items.product']);
        $caption = $this->buildSaleProofCaption($sale, $source);

        try {
            $res = $media->processExternalProofUploads(
                $existing,
                $request->file('proof_files', []),
                $caption,
                $request->user()->name,
                5
            );
        } catch (\Illuminate\Validation\ValidationException $ve) {
            $errMsg = collect($ve->errors())->flatten()->first() ?: $ve->getMessage();
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $errMsg], 422)
                : back()->withErrors($ve->errors());
        } catch (\Throwable $e) {
            $safeErr = \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal mengunggah bukti transaksi ke Telegram Cloud.');
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $safeErr], 502)
                : back()->with('error', $safeErr);
        }

        $sale->update([
            'external_app_source' => $source,
            'external_ref_number' => $refNum,
            'proof_files' => $res['files'],
            'total_proof_size' => $res['total_size'],
        ]);

        $payload = $this->formatSaleProofPayload($sale->fresh(['customer', 'items.product']));
        $okMsg = "{$res['added_count']} file bukti berhasil diunggah ke Telegram Cloud ({$payload['proof_count']}/5).";

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $okMsg, 'sale' => $payload])
            : back()->with('success', $okMsg);
    }

    public function streamProof(Sale $sale, string $proofId, Request $request, HybridMediaService $media)
    {
        $proof = collect((array) ($sale->proof_files ?? []))
            ->first(fn ($p) => is_array($p) && (($p['id'] ?? null) === $proofId || ($p['file_id'] ?? null) === $proofId));

        abort_unless($proof && ! empty($proof['file_id']), 404, 'File bukti transaksi tidak ditemukan.');

        try {
            $stream = $media->streamFileFromTelegram((string) $proof['file_id']);
        } catch (\Throwable $e) {
            abort(502, \App\Services\SecuritySanitizer::friendlyError($e, 'Gagal memuat file bukti dari Telegram Cloud.'));
        }

        $rawName = (string) ($proof['original_name'] ?? 'bukti-transaksi');
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $rawName) ?: 'bukti-transaksi';
        $mime = (string) ($proof['mime_type'] ?? (($proof['type'] ?? '') === 'pdf' ? 'application/pdf' : 'image/jpeg'));
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($stream['body'], 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
            'Content-Length' => (string) $stream['size'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function deleteProof(Request $request, Sale $sale, string $proofId, HybridMediaService $media)
    {
        abort_unless($request->user()->isManager() || kdkmp_can('penjualan', 'can_delete'), 403, 'Tidak memiliki izin menghapus bukti transaksi.');

        $existing = (array) ($sale->proof_files ?? []);
        $target = collect($existing)->first(fn ($p) => is_array($p) && (($p['id'] ?? null) === $proofId || ($p['file_id'] ?? null) === $proofId));
        abort_unless($target, 404, 'File bukti tidak ditemukan.');

        $media->deleteTelegramMessage($target['chat_id'] ?? null, isset($target['message_id']) ? (int) $target['message_id'] : null);

        $remaining = array_values(array_filter($existing, fn ($p) => is_array($p) && (($p['id'] ?? null) !== $proofId && ($p['file_id'] ?? null) !== $proofId)));
        $totalSize = (int) array_sum(array_map(fn ($p) => (int) ($p['file_size'] ?? 0), $remaining));

        $sale->update([
            'proof_files' => $remaining,
            'total_proof_size' => $totalSize,
        ]);

        $payload = $this->formatSaleProofPayload($sale->fresh(['customer', 'items.product']));
        $msg = 'File bukti transaksi berhasil dihapus dari arsip & Telegram.';

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $msg, 'sale' => $payload])
            : back()->with('success', $msg);
    }

    private function buildSaleProofCaption(Sale $sale, string $source): string
    {
        $tz = kdkmp_setting('timezone', 'Asia/Jakarta');
        $waktu = Carbon::parse($sale->tanggal_transaksi)->setTimezone($tz)->format('d/m/Y H:i').' '.kdkmp_tz_label();
        $konsumen = $sale->customer?->nama_lengkap ?: 'Pembeli Umum';
        $itemsSummary = $sale->items->take(4)->map(fn ($i) => ($i->product?->nama ?? 'Barang').' x'.(int) $i->qty)->implode(', ');
        if ($sale->items->count() > 4) {
            $itemsSummary .= ' (+'.($sale->items->count() - 4).' lainnya)';
        }

        return "BUKTI TRANSAKSI • {$sale->no_nota} • {$waktu} • Konsumen: {$konsumen} • Sumber: {$source} • Item: ".($itemsSummary ?: '-');
    }

    private function formatSaleProofPayload(Sale $sale): array
    {
        $proofs = collect((array) ($sale->proof_files ?? []))
            ->filter(fn ($f) => is_array($f) && ! empty($f['file_id']))
            ->map(function (array $p) use ($sale) {
                $pid = (string) ($p['id'] ?? $p['file_id']);
                $bytes = (int) ($p['file_size'] ?? 0);

                return [
                    'id' => $pid,
                    'type' => $p['type'] ?? (($p['mime_type'] ?? '') === 'application/pdf' ? 'pdf' : 'image'),
                    'original_name' => $p['original_name'] ?? 'bukti',
                    'mime_type' => $p['mime_type'] ?? 'image/jpeg',
                    'file_size' => $bytes,
                    'file_size_fmt' => $bytes >= 1048576 ? number_format($bytes / 1048576, 2).' MB' : max(1, (int) round($bytes / 1024)).' KB',
                    'uploaded_by' => $p['uploaded_by'] ?? '-',
                    'uploaded_at' => ! empty($p['uploaded_at']) ? format_tanggal_id($p['uploaded_at'], true) : '-',
                    'stream_url' => route('penjualan.proof.stream', ['sale' => $sale->id, 'proofId' => $pid]),
                    'download_url' => route('penjualan.proof.stream', ['sale' => $sale->id, 'proofId' => $pid, 'download' => 1]),
                ];
            })->values()->all();

        return [
            'id' => $sale->id,
            'no_nota' => $sale->no_nota,
            'tanggal' => format_tanggal_id($sale->tanggal_transaksi, true),
            'konsumen' => $sale->customer?->nama_lengkap ?? 'Pembeli Umum',
            'external_app_source' => $sale->external_app_source ?? '',
            'external_ref_number' => $sale->external_ref_number ?? '',
            'proof_count' => count($proofs),
            'proof_files' => $proofs,
            'upload_url' => route('penjualan.proof.upload', $sale),
            'delete_base_url' => url("/penjualan/{$sale->id}/bukti"),
        ];
    }

    public function updateSale(Request $request, Sale $sale, HybridMediaService $media)
    {
        $data = $request->validate([
            'no_nota' => 'required|string|max:60|unique:sales,no_nota,'.$sale->id,
            'agrina_invoice_number' => 'nullable|string|max:100',
            'tanggal_transaksi' => 'required|date',
            'customer_id' => 'nullable|exists:customers,id',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'uang_diterima' => 'nullable|numeric|min:0',
            'musim_tanam' => 'nullable|in:MT 1,MT 2,MT 3',
            'status_pengambilan_pupuk' => 'nullable|in:Diambil Langsung,Diwakilkan',
            'nama_pengambil' => 'nullable|string|max:120',
            'catatan' => 'nullable|string|max:500',
            'foto_penyerahan_pupuk' => 'nullable|array|max:5',
            'external_app_source' => 'nullable|string|max:80',
            'external_ref_number' => 'nullable|string|max:120',
            'proof_files' => 'nullable|array|max:5',
            'proof_files.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.harga_satuan' => 'required|numeric|min:0',
        ]);

        $paymentMethod = PaymentMethod::findOrFail($data['payment_method_id']);
        $customer = ! empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;

        $totalAgrinas = 0;
        $totalUmkm = 0;
        $hasPupuk = false;
        $preparedItems = [];

        foreach ($data['items'] as $row) {
            $product = Product::findOrFail($row['product_id']);
            $qty = max(1, (int) $row['qty']);
            // Pada mode Edit/Koreksi, harga satuan dapat dikoreksi sesuai catatan rekap
            $harga = max(0.0, (float) $row['harga_satuan']);
            $sub = $qty * $harga;

            if ($product->sumber_barang === 'AGRINAS') {
                $totalAgrinas += $sub;
            } else {
                $totalUmkm += $sub;
            }

            if ($product->is_pupuk_subsidi) {
                $hasPupuk = true;
            }

            $preparedItems[] = [
                'product' => $product,
                'qty' => $qty,
                'harga' => $harga,
                'subtotal' => $sub,
            ];
        }

        if ($customer && $customer->is_petani_erdkk) {
            $hasPupuk = $hasPupuk || collect($preparedItems)->contains(fn ($i) => $i['product']->is_pupuk_subsidi);
        }

        $totalGrand = $totalAgrinas + $totalUmkm;
        if ($paymentMethod->tipe === 'tunai' && $request->filled('uang_diterima') && (float) $data['uang_diterima'] < $totalGrand) {
            return back()->withInput()->withErrors([
                'uang_diterima' => 'Uang tunai diterima tidak boleh kurang dari total tagihan ('.rupiah($totalGrand).').',
            ]);
        }
        $uangDiterima = $request->filled('uang_diterima') ? (float) $data['uang_diterima'] : $totalGrand;
        $kembalian = $paymentMethod->tipe === 'tunai' ? max(0, $uangDiterima - $totalGrand) : 0;

        $pupukPhotos = $hasPupuk
            ? ($request->has('foto_penyerahan_pupuk__submitted')
                ? $media->processUploaderItems($sale->foto_penyerahan_pupuk ?? [], $request->input('foto_penyerahan_pupuk', []), 'pupuk', "Koreksi Pupuk {$data['no_nota']}", 5)
                : ($sale->foto_penyerahan_pupuk ?? []))
            : [];

        $minusWarnings = [];
        DB::transaction(function () use ($request, $sale, $data, $paymentMethod, $totalAgrinas, $totalUmkm, $totalGrand, $uangDiterima, $kembalian, $hasPupuk, $pupukPhotos, $preparedItems, &$minusWarnings) {
            $sale->load('items.product');
            foreach ($sale->items as $oldItem) {
                if ($oldItem->product) {
                    $this->adjustStockAndGas($oldItem->product, -(int) round((float) $oldItem->qty), "Reversal Koreksi {$sale->no_nota}", $request->user()->id, $sale->tanggal_transaksi);
                }
            }
            $sale->items()->delete();

            $sale->update([
                'no_nota' => strtoupper(trim($data['no_nota'])),
                'agrina_invoice_number' => trim((string) ($data['agrina_invoice_number'] ?? '')) ?: null,
                'tanggal_transaksi' => $data['tanggal_transaksi'],
                'customer_id' => ($data['customer_id'] ?? null) ?: null,
                'payment_method_id' => $paymentMethod->id,
                'tipe_pembayaran' => $paymentMethod->tipe,
                'total_agrinas' => $totalAgrinas,
                'total_umkm' => $totalUmkm,
                'total_grand' => $totalGrand,
                'uang_diterima' => $uangDiterima,
                'kembalian' => $kembalian,
                'has_pupuk_subsidi' => $hasPupuk,
                'musim_tanam' => $hasPupuk ? ($data['musim_tanam'] ?? 'MT 1') : null,
                'status_pengambilan_pupuk' => $hasPupuk ? ($data['status_pengambilan_pupuk'] ?? 'Diambil Langsung') : null,
                'nama_pengambil' => $hasPupuk ? ($data['nama_pengambil'] ?? null) : null,
                'foto_penyerahan_pupuk' => $pupukPhotos,
                'catatan' => $data['catatan'] ?? null,
                'external_app_source' => $request->has('external_app_source')
                    ? (trim((string) ($data['external_app_source'] ?? '')) ?: null)
                    : $sale->external_app_source,
                'external_ref_number' => $request->has('external_ref_number')
                    ? (trim((string) ($data['external_ref_number'] ?? '')) ?: null)
                    : $sale->external_ref_number,
            ]);

            foreach ($preparedItems as $item) {
                /** @var Product $prod */
                $prod = $item['product']->fresh();
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $prod->id,
                    'sumber_barang' => $prod->sumber_barang,
                    'qty' => $item['qty'],
                    'harga_satuan' => $item['harga'],
                    'subtotal' => $item['subtotal'],
                ]);

                $this->adjustStockAndGas($prod, (int) $item['qty'], "Koreksi Penjualan {$sale->no_nota}", $request->user()->id, $data['tanggal_transaksi']);
                $freshProd = $prod->fresh();
                if ($freshProd && (float) $freshProd->stok_jual <= 0) {
                    $stokFmt = rtrim(rtrim(number_format((float) $freshProd->stok_jual, 2, ',', '.'), '0'), ',');
                    $minusWarnings[] = "{$freshProd->nama} (Stok: {$stokFmt})";
                }
            }

            $this->recalculateShiftMetricsIfLinked($sale->shift_reconciliation_id);
        });

        $redirect = back()->with('success', "Transaksi penjualan {$sale->no_nota} berhasil dikoreksi / diperbarui.");

        return ! empty($minusWarnings)
            ? $redirect->with('warning', 'Info Stok Kosong/Minus: '.implode(', ', array_unique($minusWarnings)).'. Silakan rapikan lewat STB atau Koreksi Stok di Master Produk.')
            : $redirect;
    }

    public function destroySale(Request $request, Sale $sale)
    {
        $noNota = $sale->no_nota;
        DB::transaction(function () use ($request, $sale) {
            $shiftId = $sale->shift_reconciliation_id;
            $sale->load('items.product');
            foreach ($sale->items as $oldItem) {
                if ($oldItem->product) {
                    $this->adjustStockAndGas($oldItem->product, -(int) round((float) $oldItem->qty), "Hapus Penjualan {$sale->no_nota}", $request->user()->id, $sale->tanggal_transaksi);
                }
            }
            $sale->items()->delete();
            $sale->delete();

            $this->recalculateShiftMetricsIfLinked($shiftId);
        });

        \App\Services\ActivityLogger::log('VOID_POS', 'POS / Penjualan', "Hapus / Void transaksi POS {$noNota}", $request->user(), $request);

        return back()->with('success', "Transaksi penjualan {$noNota} berhasil dihapus dan stok dikembalikan.");
    }

    public function openShift(Request $request)
    {
        $data = $request->validate([
            'tanggal' => 'required|date',
            'modal_awal' => 'nullable|numeric|min:0',
        ]);

        $date = Carbon::parse($data['tanggal']);
        $dateStr = $date->toDateString();
        $modalAwal = (float) ($data['modal_awal'] ?? 0);

        $existingOpen = ShiftReconciliation::where('status', 'open')
            ->whereDate('tanggal', $dateStr)
            ->first();

        if ($existingOpen) {
            return redirect()->route('penjualan.index', ['tab' => 'tutup-shift'])
                ->with('warning', "{$existingOpen->shift_nama} sudah dalam status BUKA.");
        }

        DB::transaction(function () use ($request, $date, $dateStr, $modalAwal) {
            $shift = ShiftReconciliation::create([
                'tanggal' => $dateStr,
                'shift_nama' => $this->formatDailyShiftName($date),
                'user_id' => $request->user()->id,
                'status' => 'open',
                'opened_at' => now(),
                'opened_by' => $request->user()->id,
                'catatan' => $modalAwal > 0 ? ('Modal Awal Kas: Rp ' . number_format($modalAwal, 0, ',', '.')) : null,
            ]);

            Sale::where('shift_reconciled', false)
                ->whereDate('tanggal_transaksi', $dateStr)
                ->whereNull('shift_reconciliation_id')
                ->update(['shift_reconciliation_id' => $shift->id]);
        });

        \App\Services\ActivityLogger::log('OPEN_SHIFT', 'POS / Penjualan', "Membuka {$this->formatDailyShiftName($date)} (Modal Awal Rp " . number_format($modalAwal, 0, ',', '.') . ')', $request->user(), $request);

        return redirect()->route('penjualan.index', ['tab' => 'tutup-shift'])
            ->with('success', $this->formatDailyShiftName($date).' berhasil dibuka.');
    }

    public function closeShift(Request $request)
    {
        $data = $request->validate([
            'tanggal' => 'nullable|date',
            'shift_nama' => 'nullable|string|max:80',
            'tunai_fisik_laci' => 'required|numeric|min:0',
            'catatan' => 'nullable|string|max:500',
        ]);

        $openShift = ShiftReconciliation::where('status', 'open')
            ->when(! empty($data['tanggal']), fn ($q) => $q->whereDate('tanggal', $data['tanggal']))
            ->latest('tanggal')
            ->first();

        $targetDate = ! empty($data['tanggal'])
            ? Carbon::parse($data['tanggal'])
            : ($openShift?->tanggal ? Carbon::parse($openShift->tanggal) : now());

        $openSalesQuery = Sale::with(['paymentMethod', 'items.product'])
            ->where('shift_reconciled', false);

        if ($request->boolean('filter_by_tanggal') && ! empty($data['tanggal'])) {
            $openSalesQuery->whereDate('tanggal_transaksi', $targetDate->toDateString());
        }

        $openSales = $openSalesQuery->get();
        if ($openSales->isEmpty() && ! $openShift) {
            return back()->with('warning', 'Tidak ada transaksi penjualan baru atau shift terbuka yang perlu direkonsiliasi.');
        }

        $metrics = $this->computeShiftMetrics($openSales);
        $modalAwal = $this->parseModalAwalFromCatatan($openShift?->catatan);
        $fisik = (float) $data['tunai_fisik_laci'];
        $shiftName = trim((string) ($data['shift_nama'] ?? '')) ?: ($openShift?->shift_nama ?: $this->formatDailyShiftName($targetDate));
        $closeNote = trim((string) ($data['catatan'] ?? ''));
        $finalNote = $modalAwal > 0
            ? trim('Modal Awal Kas: Rp ' . number_format($modalAwal, 0, ',', '.') . ($closeNote !== '' ? "\n" . $closeNote : ''))
            : ($closeNote !== '' ? $closeNote : null);

        DB::transaction(function () use ($request, $openShift, $targetDate, $shiftName, $metrics, $modalAwal, $fisik, $finalNote, $openSales) {
            $payload = [
                'tanggal' => $targetDate->toDateString(),
                'shift_nama' => $shiftName,
                'user_id' => $request->user()->id,
                'status' => 'closed',
                'total_penjualan_sistem' => $metrics['total'],
                'total_tunai_sistem' => $metrics['tunai'],
                'total_non_tunai_sistem' => $metrics['non_tunai'],
                'total_agrinas' => $metrics['total_agrinas'],
                'total_umkm' => $metrics['total_umkm'],
                'total_hpp' => $metrics['total_hpp'],
                'total_keuntungan' => $metrics['total_keuntungan'],
                'rincian_pembayaran' => $metrics['payment_breakdown'],
                'tunai_fisik_laci' => $fisik,
                'selisih' => $fisik - ($metrics['tunai'] + $modalAwal),
                'catatan' => $finalNote,
                'closed_at' => now(),
            ];

            if ($openShift) {
                $openShift->update($payload);
                $shift = $openShift;
            } else {
                $payload['opened_at'] = $openSales->min('tanggal_transaksi') ?? now();
                $payload['opened_by'] = $request->user()->id;
                $shift = ShiftReconciliation::create($payload);
            }

            if ($openSales->isNotEmpty()) {
                Sale::whereIn('id', $openSales->pluck('id'))
                    ->update([
                        'shift_reconciled' => true,
                        'shift_reconciliation_id' => $shift->id,
                    ]);
            }
        });

        \App\Services\ActivityLogger::log('CLOSE_SHIFT', 'POS / Penjualan', "Menutup {$shiftName} (Omzet Sistem Rp " . number_format((float) $metrics['total'], 0, ',', '.') . ', Fisik Rp ' . number_format($fisik, 0, ',', '.') . ')', $request->user(), $request);

        return redirect()->route('penjualan.index', ['tab' => 'tutup-shift'])
            ->with('success', "Rekonsiliasi {$shiftName} berhasil disimpan.");
    }

    private function parseModalAwalFromCatatan(?string $catatan): float
    {
        if (! $catatan) {
            return 0.0;
        }
        if (preg_match('/Modal Awal Kas:\s*Rp\s*([\d.]+)/i', $catatan, $m)) {
            return (float) str_replace('.', '', $m[1]);
        }

        return 0.0;
    }

    public function shiftSalesPrint(Request $request, ShiftReconciliation $shift, DynamicConfigService $configService)
    {
        $mode = in_array($request->query('mode'), ['barang', 'konsumen'], true)
            ? $request->query('mode')
            : 'barang';

        $shift->load(['user', 'opener', 'sales.customer', 'sales.paymentMethod', 'sales.items.product.unit']);
        $breakdowns = $this->buildShiftBreakdowns($shift);
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');

        return view('penjualan.shift-print', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'shift' => $shift,
            'mode' => $mode,
            'itemsBreakdown' => $breakdowns['items'],
            'customersBreakdown' => $breakdowns['customers'],
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function printCustomerHistory(
        Request $request,
        DynamicConfigService $configService,
        SalesAnalyticsService $analytics
    ) {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();
        $key = (string) $request->query('key', '');
        $statusKonsumen = (string) $request->query('status_konsumen', '');
        $asalWilayah = (string) $request->query('asal_wilayah', '');
        $rtFilter = Customer::normalizeRtRw((string) $request->query('rt', '')) ?? '';
        $rwFilter = Customer::normalizeRtRw((string) $request->query('rw', '')) ?? '';
        $sumberBarang = (string) $request->query('sumber_barang', '');

        $res = $analytics->buildCustomerPurchaseHistory(
            $startDate,
            $endDate,
            $statusKonsumen,
            $asalWilayah,
            '',
            '',
            $rtFilter,
            $rwFilter,
            $sumberBarang
        );
        $customerRow = $res['rows']->firstWhere('key', $key);
        abort_if(! $customerRow, 404, 'Riwayat pembelian customer tidak ditemukan.');

        return view('components.customer-history-print', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'docTitle' => 'RIWAYAT PEMBELIAN CUSTOMER',
            'backUrl' => route('penjualan.index', ['tab' => 'riwayat-konsumen', 'start_date' => $startDate, 'end_date' => $endDate]),
            'customerRow' => $customerRow,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function printProductSales(
        Request $request,
        DynamicConfigService $configService,
        SalesAnalyticsService $analytics
    ) {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();
        $kategori = (string) $request->query('kategori', '');
        $sumber = (string) $request->query('sumber_barang', '');
        $segmenBarang = (string) $request->query('segmen_barang', '');
        $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;
        $unitId = $request->filled('unit_id') ? (int) $request->query('unit_id') : null;
        $sort = (string) $request->query('sort', 'total_omzet');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $q = trim((string) $request->query('q', ''));

        $res = $analytics->buildProductSalesAnalytics($startDate, $endDate, $kategori, $sumber, $q, $sort, $dir, $segmenBarang, $pmId, $unitId);

        return view('penjualan.barang-print', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'rows' => $res['rows'],
            'summary' => $res['summary'],
            'startDate' => $startDate,
            'endDate' => $endDate,
            'kategori' => $kategori,
            'sumber' => $sumber,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function exportProductSalesExcel(Request $request, SalesAnalyticsService $analytics)
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();
        $kategori = (string) $request->query('kategori', '');
        $sumber = (string) $request->query('sumber_barang', '');
        $segmenBarang = (string) $request->query('segmen_barang', '');
        $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;
        $unitId = $request->filled('unit_id') ? (int) $request->query('unit_id') : null;
        $sort = (string) $request->query('sort', 'total_omzet');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $q = trim((string) $request->query('q', ''));

        $res = $analytics->buildProductSalesAnalytics($startDate, $endDate, $kategori, $sumber, $q, $sort, $dir, $segmenBarang, $pmId, $unitId);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Penjualan Barang');

        $headers = ['No', 'SKU', 'Nama Barang', 'Jenis / Kategori', 'Segmen Barang', 'Frekuensi Nota', 'Qty Terjual', 'Satuan', 'Total Omzet (Rp)', 'Estimasi Laba (Rp)', 'Stok Jual Saat Ini'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
        }

        $r = 2;
        foreach ($res['rows'] as $idx => $row) {
            $sheet->setCellValue([1, $r], $idx + 1);
            $sheet->setCellValueExplicit([2, $r], (string) $row['sku'], DataType::TYPE_STRING);
            $sheet->setCellValue([3, $r], $row['nama']);
            $sheet->setCellValue([4, $r], $row['kategori']);
            $sheet->setCellValue([5, $r], $row['segment_label'] ?? $row['sumber']);
            $sheet->setCellValue([6, $r], $row['frekuensi_nota']);
            $sheet->setCellValue([7, $r], (float) $row['qty_terjual']);
            $sheet->setCellValue([8, $r], $row['satuan']);
            $sheet->setCellValue([9, $r], (float) $row['total_omzet']);
            $sheet->setCellValue([10, $r], (float) $row['estimasi_laba']);
            $sheet->setCellValue([11, $r], (float) $row['stok_jual_sekarang']);
            $r++;
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, "Penjualan-Barang-{$startDate}-sd-{$endDate}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function printSalesStatistics(
        Request $request,
        DynamicConfigService $configService,
        SalesAnalyticsService $analytics
    ) {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $periode = $request->query('periode', 'bulanan');
        $tahun = (int) ($request->query('tahun') ?: now($tz)->year);
        $bulan = (int) ($request->query('bulan') ?: now($tz)->month);
        $compareTahun = $request->filled('compare_tahun') ? (int) $request->query('compare_tahun') : null;
        $compareBulan = $request->filled('compare_bulan') ? (int) $request->query('compare_bulan') : null;
        $sumber = (string) $request->query('sumber_barang', '');
        $tipe = (string) $request->query('tipe_pembayaran', '');
        $segmenBarang = (string) $request->query('segmen_barang', '');
        $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;

        $res = $analytics->buildSalesStatistics($periode, $tahun, $bulan, $compareTahun, $compareBulan, $sumber, $tipe, $segmenBarang, $pmId);

        return view('penjualan.statistik-print', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'rows' => $res['rows'],
            'summary' => $res['summary'],
            'sumber' => $sumber,
            'tipePembayaran' => $tipe,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function exportSalesStatisticsExcel(Request $request, SalesAnalyticsService $analytics)
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $periode = $request->query('periode', 'bulanan');
        $tahun = (int) ($request->query('tahun') ?: now($tz)->year);
        $bulan = (int) ($request->query('bulan') ?: now($tz)->month);
        $compareTahun = $request->filled('compare_tahun') ? (int) $request->query('compare_tahun') : null;
        $compareBulan = $request->filled('compare_bulan') ? (int) $request->query('compare_bulan') : null;
        $sumber = (string) $request->query('sumber_barang', '');
        $tipe = (string) $request->query('tipe_pembayaran', '');
        $segmenBarang = (string) $request->query('segmen_barang', '');
        $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;

        $res = $analytics->buildSalesStatistics($periode, $tahun, $bulan, $compareTahun, $compareBulan, $sumber, $tipe, $segmenBarang, $pmId);
        $summary = $res['summary'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Statistik Penjualan');

        $headers = [
            $summary['periode'] === 'bulanan' ? 'Tanggal' : 'Bulan',
            'Nota',
            'Qty Terjual',
            'Tunai (Rp)',
            'Non-Tunai (Rp)',
            'Agrinas Subsidi (Rp)',
            'Agrinas Non-Subsidi (Rp)',
            'UMKM (Rp)',
            'Omzet '.$summary['primary_label'].' (Rp)',
            'Pembanding '.$summary['compare_label'].' (Rp)',
            'Selisih (Rp)',
            'Pertumbuhan (%)',
        ];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
        }

        $r = 2;
        foreach ($res['rows'] as $row) {
            $sheet->setCellValue([1, $r], $row['full_label']);
            $sheet->setCellValue([2, $r], (int) $row['transaksi_count']);
            $sheet->setCellValue([3, $r], (float) $row['qty_terjual']);
            $sheet->setCellValue([4, $r], (float) $row['tunai']);
            $sheet->setCellValue([5, $r], (float) $row['non_tunai']);
            $sheet->setCellValue([6, $r], (float) ($row['agrinas_subsidi'] ?? 0));
            $sheet->setCellValue([7, $r], (float) ($row['agrinas_non_subsidi'] ?? 0));
            $sheet->setCellValue([8, $r], (float) $row['umkm']);
            $sheet->setCellValue([9, $r], (float) $row['omzet']);
            $sheet->setCellValue([10, $r], (float) $row['compare_omzet']);
            $sheet->setCellValue([11, $r], (float) $row['selisih']);
            $sheet->setCellValue([12, $r], $row['growth_pct'] !== null ? number_format((float) $row['growth_pct'], 2, '.', '').'%' : '-');
            $r++;
        }

        $writer = new Xlsx($spreadsheet);
        $slug = $periode === 'bulanan' ? "{$tahun}-".str_pad((string) $bulan, 2, '0', STR_PAD_LEFT) : (string) $tahun;

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, "Statistik-Penjualan-{$periode}-{$slug}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function saleReceipt(Sale $sale, DynamicConfigService $configService, QrService $qr)
    {
        $sale->load(['customer', 'cashier', 'paymentMethod', 'shiftReconciliation', 'items.product.unit']);
        $waText = $this->buildReceiptWhatsAppText($sale, $configService);
        $rawPhone = preg_replace('/\D+/', '', (string) ($sale->customer?->no_whatsapp ?? ''));
        if (str_starts_with($rawPhone, '0')) {
            $rawPhone = '62'.substr($rawPhone, 1);
        }
        $waUrl = $rawPhone !== ''
            ? "https://wa.me/{$rawPhone}?text=".rawurlencode($waText)
            : 'https://wa.me/?text='.rawurlencode($waText);

        return view('penjualan.struk', [
            'sale' => $sale,
            'geraiName' => $configService->get('gerai_name', 'KDKMP Desa Lawatan'),
            'kopHeader' => $configService->get('kop_surat_header'),
            'kopFooter' => $configService->get('kop_surat_footer'),
            'alamat' => kdkmp_alamat_lengkap() ?: $configService->get('alamat_gerai'),
            'telepon' => $configService->get('telepon_wa'),
            'logoUrl' => $configService->assetFromSetting('logo_kop_kiri') ?: $configService->assetFromSetting('logo_utama'),
            'qrUri' => $qr->toDataUri("NOTA|{$sale->no_nota}|{$sale->total_grand}", 4),
            'waText' => $waText,
            'waPhone' => $rawPhone,
            'waUrl' => $waUrl,
        ]);
    }

    public function salePdf(Sale $sale, DynamicConfigService $configService, QrService $qr)
    {
        $sale->load(['customer', 'cashier', 'paymentMethod', 'items.product.unit']);
        $pupukPhotoUrls = [];
        foreach ($sale->foto_penyerahan_pupuk ?? [] as $p) {
            $path = is_array($p) ? ($p['local_path'] ?? null) : $p;
            if ($path && file_exists(public_path($path))) {
                $pupukPhotoUrls[] = asset($path);
            }
        }
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');

        return view('penjualan.nota-pdf', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'sale' => $sale,
            'qrUri' => $qr->toDataUri("NOTA|{$sale->no_nota}|{$sale->total_grand}", 4),
            'pupukPhotoUrls' => $pupukPhotoUrls,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    // ==================== BUKTI TRANSFER KE REKENING AGRINAS ====================
    public function verifyAgrinasAi(Request $request, AgrinasReconciliationService $reconcile)
    {
        $maxMb = AgrinasReconciliationService::MAX_FILE_KB;
        $uploadMax = (string) ini_get('upload_max_filesize');
        $postMax = (string) ini_get('post_max_size');

        $request->validate([
            'struk_close_shift' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxMb}"],
            'bukti_transfer' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxMb}"],
            'tanggal_shift' => ['nullable', 'date'],
        ], [
            'struk_close_shift.required' => 'Unggah dokumen Struk Close Shift terlebih dahulu.',
            'struk_close_shift.uploaded' => "Upload Struk Close Shift gagal. Periksa batas ukuran file server PHP (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
            'struk_close_shift.mimes' => 'Struk Close Shift harus berformat PDF, JPG, JPEG, PNG, atau WEBP.',
            'struk_close_shift.max' => 'Ukuran Struk Close Shift maksimal 15 MB.',
            'bukti_transfer.required' => 'Unggah dokumen SS Bukti Transfer terlebih dahulu.',
            'bukti_transfer.uploaded' => "Upload SS Bukti Transfer gagal. Periksa batas ukuran file server PHP (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
            'bukti_transfer.mimes' => 'SS Bukti Transfer harus berformat PDF, JPG, JPEG, PNG, atau WEBP.',
            'bukti_transfer.max' => 'Ukuran SS Bukti Transfer maksimal 15 MB.',
        ]);

        $result = $reconcile->verifyDocuments(
            $request->file('struk_close_shift'),
            $request->file('bukti_transfer'),
            $request->input('tanggal_shift') ?: null,
            $request->user()
        );

        return response()->json($result, 200);
    }

    public function storeAgrinasTransfer(Request $request, HybridMediaService $media, AgrinasReconciliationService $reconcile)
    {
        $maxKb = AgrinasReconciliationService::MAX_FILE_KB;
        $uploadMax = (string) ini_get('upload_max_filesize');
        $postMax = (string) ini_get('post_max_size');

        $rules = [
            'shift_reconciliation_id' => 'nullable|exists:shift_reconciliations,id',
            'tanggal_shift' => 'nullable|date',
            'tanggal_transfer' => 'required|date',
            'nominal' => 'required|numeric|min:1',
            'agrinas_bank_account_id' => 'nullable|exists:agrinas_bank_accounts,id',
            'bank_tujuan' => 'required_without:agrinas_bank_account_id|nullable|string|max:100',
            'nomor_rekening' => 'nullable|string|max:80',
            'nomor_referensi' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:5',
            'struk_close_shift' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxKb}"],
            'bukti_transfer' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxKb}"],
            'extra_attachments' => 'nullable|array',
            'extra_attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxKb}"],
            'ai_payload_json' => 'nullable|string',
        ];
        if ($request->boolean('require_validation')) {
            $rules['user_validated'] = 'accepted';
        }

        $data = $request->validate($rules, [
            'bank_tujuan.required_without' => 'Pilih rekening tujuan Agrinas atau isi nama bank tujuan.',
            'user_validated.accepted' => 'Anda wajib mencentang pernyataan validasi kesamaan nominal sebelum menyimpan setoran.',
            'struk_close_shift.uploaded' => "Upload Struk Close Shift gagal. Periksa batas ukuran PHP server (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
            'struk_close_shift.max' => 'Ukuran Struk Close Shift maksimal 15 MB.',
            'struk_close_shift.mimes' => 'Struk Close Shift harus berformat PDF, JPG, JPEG, PNG, atau WEBP.',
            'bukti_transfer.uploaded' => "Upload SS Bukti Transfer gagal. Periksa batas ukuran PHP server (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
            'bukti_transfer.max' => 'Ukuran SS Bukti Transfer maksimal 15 MB.',
            'bukti_transfer.mimes' => 'SS Bukti Transfer harus berformat PDF, JPG, JPEG, PNG, atau WEBP.',
            'extra_attachments.*.uploaded' => "Upload lampiran pelengkap gagal. Periksa batas ukuran PHP server (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
            'extra_attachments.*.max' => 'Ukuran setiap lampiran pelengkap maksimal 15 MB.',
            'extra_attachments.*.mimes' => 'Lampiran pelengkap harus berformat PDF, JPG, JPEG, PNG, atau WEBP.',
        ]);

        $shift = ! empty($data['shift_reconciliation_id'])
            ? ShiftReconciliation::find($data['shift_reconciliation_id'])
            : null;
        $tanggalShift = ! empty($data['tanggal_shift'])
            ? $data['tanggal_shift']
            : ($shift?->tanggal?->toDateString() ?: null);

        $bankAccount = ! empty($data['agrinas_bank_account_id'])
            ? AgrinasBankAccount::find($data['agrinas_bank_account_id'])
            : null;

        $namaBank = $bankAccount?->nama_bank ?? trim((string) ($data['bank_tujuan'] ?? ''));
        $noRekening = $bankAccount?->nomor_rekening ?? (trim((string) ($data['nomor_rekening'] ?? '')) ?: null);
        $atasNama = $bankAccount?->atas_nama ?? 'PT. Agrinas Pangan Nusantara';

        $nomorSetoran = $reconcile->generateNextNomorSetoran($tanggalShift ?: Carbon::parse($data['tanggal_transfer'])->toDateString());
        $photos = $media->processUploaderItems([], $request->input('photos', []), 'setoran-agrinas', "Transfer Agrinas {$nomorSetoran} Rp ".number_format($data['nominal'], 0, ',', '.'), 5);

        $strukDoc = $request->hasFile('struk_close_shift')
            ? $reconcile->storeMainDocument($request->file('struk_close_shift'), 'struk_close_shift', "Struk Close Shift {$nomorSetoran}")
            : null;
        $buktiDoc = $request->hasFile('bukti_transfer')
            ? $reconcile->storeMainDocument($request->file('bukti_transfer'), 'bukti_transfer', "Bukti Transfer {$nomorSetoran}")
            : null;
        $extraDocs = $request->hasFile('extra_attachments')
            ? $reconcile->storeExtraAttachments((array) $request->file('extra_attachments'), "Setoran {$nomorSetoran}")
            : [];

        $aiCols = $this->extractAiPersistenceColumns($data['ai_payload_json'] ?? null);
        $isValidated = $request->boolean('user_validated');

        $transfer = AgrinasTransfer::create(array_merge([
            'nomor_setoran' => $nomorSetoran,
            'shift_reconciliation_id' => $shift?->id,
            'tanggal_shift' => $tanggalShift,
            'tanggal_transfer' => $data['tanggal_transfer'],
            'nominal' => $data['nominal'],
            'agrinas_bank_account_id' => $bankAccount?->id,
            'bank_tujuan' => $namaBank,
            'nama_bank_snapshot' => $namaBank,
            'nomor_rekening' => $noRekening,
            'nomor_rekening_snapshot' => $noRekening,
            'atas_nama_snapshot' => $atasNama,
            'nomor_referensi' => $data['nomor_referensi'] ?? null,
            'catatan' => $data['catatan'] ?? null,
            'photos' => $photos,
            'struk_close_shift_doc' => $strukDoc,
            'bukti_transfer_doc' => $buktiDoc,
            'extra_attachments' => $extraDocs,
            'user_validated_at' => $isValidated ? now() : null,
            'user_validated_by' => $isValidated ? $request->user()->id : null,
            'created_by' => $request->user()->id,
            'status_verifikasi' => $request->user()->isManager() ? 'terverifikasi' : 'tercatat',
            'verified_by' => $request->user()->isManager() ? $request->user()->id : null,
        ], $aiCols));

        $reconcile->ensurePublicToken($transfer, 7);

        ActivityLogger::log('TAMBAH_SETORAN_AGRINAS', 'Penjualan', "Mencatat setoran Agrinas {$transfer->nomor_setoran} sebesar ".rupiah($transfer->nominal), $request->user(), $request);

        return redirect()->route('penjualan.index', ['tab' => 'setoran-agrinas'])
            ->with('success', "Bukti transfer setoran {$transfer->nomor_setoran} ke PT. Agrinas Pangan Nusantara berhasil dicatat.");
    }

    public function updateAgrinasTransfer(Request $request, AgrinasTransfer $transfer, HybridMediaService $media, AgrinasReconciliationService $reconcile)
    {
        $maxKb = AgrinasReconciliationService::MAX_FILE_KB;
        $uploadMax = (string) ini_get('upload_max_filesize');
        $postMax = (string) ini_get('post_max_size');

        $rules = [
            'shift_reconciliation_id' => 'nullable|exists:shift_reconciliations,id',
            'tanggal_shift' => 'nullable|date',
            'tanggal_transfer' => 'required|date',
            'nominal' => 'required|numeric|min:1',
            'agrinas_bank_account_id' => 'nullable|exists:agrinas_bank_accounts,id',
            'bank_tujuan' => 'required_without:agrinas_bank_account_id|nullable|string|max:100',
            'nomor_rekening' => 'nullable|string|max:80',
            'nomor_referensi' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:5',
            'struk_close_shift' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxKb}"],
            'bukti_transfer' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxKb}"],
            'extra_attachments' => 'nullable|array',
            'extra_attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', "max:{$maxKb}"],
            'remove_extra_indices' => 'nullable|array',
            'ai_payload_json' => 'nullable|string',
        ];
        if ($request->boolean('require_validation')) {
            $rules['user_validated'] = 'accepted';
        }

        $data = $request->validate($rules, [
            'user_validated.accepted' => 'Anda wajib mencentang pernyataan validasi kesamaan nominal sebelum memperbarui setoran.',
            'struk_close_shift.uploaded' => "Upload Struk Close Shift gagal. Periksa batas ukuran PHP server (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
            'bukti_transfer.uploaded' => "Upload SS Bukti Transfer gagal. Periksa batas ukuran PHP server (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
            'extra_attachments.*.uploaded' => "Upload lampiran pelengkap gagal. Periksa batas ukuran PHP server (upload_max_filesize: {$uploadMax}, post_max_size: {$postMax}).",
        ]);

        $shift = ! empty($data['shift_reconciliation_id'])
            ? ShiftReconciliation::find($data['shift_reconciliation_id'])
            : null;
        $tanggalShift = ! empty($data['tanggal_shift'])
            ? $data['tanggal_shift']
            : ($shift?->tanggal?->toDateString() ?: null);

        $bankAccount = ! empty($data['agrinas_bank_account_id'])
            ? AgrinasBankAccount::find($data['agrinas_bank_account_id'])
            : null;

        $namaBank = $bankAccount?->nama_bank ?? trim((string) ($data['bank_tujuan'] ?? $transfer->displayBankName()));
        $noRekening = $bankAccount?->nomor_rekening ?? (trim((string) ($data['nomor_rekening'] ?? $transfer->displayAccountNumber())) ?: null);
        $atasNama = $bankAccount?->atas_nama ?? $transfer->displayAccountHolder();

        $nomorSetoran = $transfer->displayNomorSetoran();
        $photos = $media->processUploaderItems($transfer->photos ?? [], $request->input('photos', []), 'setoran-agrinas', "Update Transfer Agrinas {$nomorSetoran}", 5);

        $strukDoc = $request->hasFile('struk_close_shift')
            ? $reconcile->storeMainDocument($request->file('struk_close_shift'), 'struk_close_shift', "Struk Close Shift {$nomorSetoran}")
            : $transfer->struk_close_shift_doc;
        $buktiDoc = $request->hasFile('bukti_transfer')
            ? $reconcile->storeMainDocument($request->file('bukti_transfer'), 'bukti_transfer', "Bukti Transfer {$nomorSetoran}")
            : $transfer->bukti_transfer_doc;

        $existingExtras = array_values((array) ($transfer->extra_attachments ?? []));
        $removeIdx = array_map('intval', (array) ($data['remove_extra_indices'] ?? []));
        if ($removeIdx !== []) {
            $existingExtras = array_values(array_filter(
                $existingExtras,
                fn ($_, $k) => ! in_array($k, $removeIdx, true),
                ARRAY_FILTER_USE_BOTH
            ));
        }
        if ($request->hasFile('extra_attachments')) {
            $newExtras = $reconcile->storeExtraAttachments((array) $request->file('extra_attachments'), "Setoran {$nomorSetoran}");
            $existingExtras = array_merge($existingExtras, $newExtras);
        }

        $updatePayload = [
            'nomor_setoran' => $transfer->nomor_setoran ?: $nomorSetoran,
            'shift_reconciliation_id' => $shift?->id,
            'tanggal_shift' => $tanggalShift,
            'tanggal_transfer' => $data['tanggal_transfer'],
            'nominal' => $data['nominal'],
            'agrinas_bank_account_id' => $bankAccount?->id ?? $transfer->agrinas_bank_account_id,
            'bank_tujuan' => $namaBank,
            'nama_bank_snapshot' => $namaBank,
            'nomor_rekening' => $noRekening,
            'nomor_rekening_snapshot' => $noRekening,
            'atas_nama_snapshot' => $atasNama,
            'nomor_referensi' => $data['nomor_referensi'] ?? null,
            'catatan' => $data['catatan'] ?? null,
            'photos' => $photos,
            'struk_close_shift_doc' => $strukDoc,
            'bukti_transfer_doc' => $buktiDoc,
            'extra_attachments' => $existingExtras,
        ];

        if ($request->boolean('user_validated')) {
            $updatePayload['user_validated_at'] = now();
            $updatePayload['user_validated_by'] = $request->user()->id;
        }

        $aiPayloadJson = $data['ai_payload_json'] ?? null;
        if (is_string($aiPayloadJson) && trim($aiPayloadJson) !== '') {
            $updatePayload = array_merge($updatePayload, $this->extractAiPersistenceColumns($aiPayloadJson));
        }

        $transfer->update($updatePayload);
        $reconcile->ensurePublicToken($transfer, 7);

        return redirect()->route('penjualan.index', ['tab' => 'setoran-agrinas'])
            ->with('success', "Data bukti transfer Agrinas {$nomorSetoran} berhasil diperbarui.");
    }

    /**
     * @return array<string, mixed>
     */
    private function extractAiPersistenceColumns(?string $json): array
    {
        if (! is_string($json) || trim($json) === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }
        $status = (string) ($decoded['status'] ?? '');
        if (! in_array($status, ['matched', 'mismatch', 'error'], true)) {
            return [];
        }
        $amounts = is_array($decoded['amounts'] ?? null) ? $decoded['amounts'] : [];

        return [
            'ai_verification_status' => $status,
            'ai_db_amount' => isset($amounts['db_amount']) && is_numeric($amounts['db_amount']) ? (float) $amounts['db_amount'] : null,
            'ai_close_shift_amount' => isset($amounts['close_shift_amount']) && is_numeric($amounts['close_shift_amount']) ? (float) $amounts['close_shift_amount'] : null,
            'ai_transfer_amount' => isset($amounts['transfer_amount']) && is_numeric($amounts['transfer_amount']) ? (float) $amounts['transfer_amount'] : null,
            'ai_raw_result' => $decoded,
            'ai_verified_at' => now(),
        ];
    }

    public function agrinasDepositPdf(AgrinasTransfer $transfer, AgrinasReconciliationService $reconcile)
    {
        $data = $reconcile->buildReport($transfer, null);

        return view('penjualan.agrinas-deposit-pdf', $data);
    }

    public function agrinasDepositFile(Request $request, AgrinasTransfer $transfer, string $docKey, AgrinasReconciliationService $reconcile)
    {
        return $reconcile->streamDocument($transfer, $docKey, $request->boolean('download'));
    }

    public function saveAgrinasShareLink(SaveStbShareRequest $request, AgrinasTransfer $transfer, AgrinasReconciliationService $reconcile)
    {
        $validated = $request->validated();
        $action = (string) ($validated['action_mode'] ?? 'save');
        $hadToken = $transfer->getShareToken() !== null;

        $updated = $reconcile->updateShareSettings($transfer, $validated, $action);

        $logMsg = $action === 'regenerate' || ! $hadToken
            ? "Membuat link publik setoran Agrinas {$updated->displayNomorSetoran()}"
            : "Memperbarui pengaturan link publik setoran Agrinas {$updated->displayNomorSetoran()}";
        ActivityLogger::log('SHARE_SETORAN_AGRINAS', 'Penjualan', $logMsg, $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => $action === 'regenerate'
                ? 'Link publik Setoran Agrinas baru berhasil dibuat dan link lama dinonaktifkan.'
                : 'Pengaturan link publik Setoran Agrinas berhasil disimpan.',
            'share' => $reconcile->shareModalPayload($updated),
        ]);
    }

    public function revokeAgrinasShareLink(Request $request, AgrinasTransfer $transfer, AgrinasReconciliationService $reconcile)
    {
        $updated = $reconcile->revokeShareLink($transfer);
        ActivityLogger::log('REVOKE_SHARE_SETORAN_AGRINAS', 'Penjualan', "Mencabut link publik setoran Agrinas {$updated->displayNomorSetoran()}", $request->user(), $request);

        return response()->json([
            'ok' => true,
            'message' => "Link publik setoran {$updated->displayNomorSetoran()} berhasil dicabut.",
            'share' => $reconcile->shareModalPayload($updated),
        ]);
    }

    public function verifyAgrinasTransfer(Request $request, AgrinasTransfer $transfer)
    {
        if (! $request->user()->isManager()) {
            abort(403);
        }
        $transfer->update([
            'status_verifikasi' => 'terverifikasi',
            'verified_by' => $request->user()->id,
        ]);
        return back()->with('success', 'Setoran transfer Agrinas telah diverifikasi.');
    }

    public function destroyAgrinasTransfer(AgrinasTransfer $transfer)
    {
        $transfer->delete();
        return back()->with('success', 'Catatan setoran transfer dihapus.');
    }

    public function exportAgrinasPdf(DynamicConfigService $configService)
    {
        $transfers = AgrinasTransfer::with(['creator', 'verifier', 'shiftReconciliation'])->latest('tanggal_transfer')->get()
            ->map(function ($t) {
                $urls = [];
                foreach ($t->photos ?? [] as $p) {
                    $path = is_array($p) ? ($p['local_path'] ?? null) : $p;
                    if ($path && file_exists(public_path($path))) {
                        $urls[] = asset($path);
                    }
                }
                $t->photo_urls = $urls;

                return $t;
            });
        $totalOmzetAgrinas = (float) Sale::sum('total_agrinas');
        $totalTunaiAgrinas = (float) Sale::where('tipe_pembayaran', 'tunai')->sum('total_agrinas');
        $totalNonTunaiAgrinas = (float) Sale::where('tipe_pembayaran', 'non_tunai')->sum('total_agrinas');
        $totalDisetor = (float) $transfers->sum('nominal');
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');

        return view('penjualan.agrinas-pdf', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'transfers' => $transfers,
            'totalOmzetAgrinas' => $totalOmzetAgrinas,
            'totalTunaiAgrinas' => $totalTunaiAgrinas,
            'totalNonTunaiAgrinas' => $totalNonTunaiAgrinas,
            'totalDisetor' => $totalDisetor,
            'selisih' => $totalTunaiAgrinas - $totalDisetor,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function exportAgrinasExcel()
    {
        $transfers = AgrinasTransfer::with(['creator', 'verifier', 'shiftReconciliation'])->latest('tanggal_transfer')->get();
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Setoran Agrinas');

        $headers = ['No', 'Tanggal Transfer', 'Untuk Penjualan (Tgl)', 'Bank Tujuan', 'No. Rekening', 'No. Referensi', 'Nominal (Rp)', 'Status', 'Petugas', 'Catatan'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue([$idx + 1, 1], $h);
        }

        $rowNum = 2;
        foreach ($transfers as $i => $t) {
            $shiftLabel = $t->tanggal_shift
                ? format_tanggal_id($t->tanggal_shift)
                : ($t->shiftReconciliation ? format_tanggal_id($t->shiftReconciliation->tanggal) : '-');
            $sheet->setCellValue([1, $rowNum], $i + 1);
            $sheet->setCellValue([2, $rowNum], format_tanggal_id($t->tanggal_transfer, true));
            $sheet->setCellValue([3, $rowNum], $shiftLabel);
            $sheet->setCellValue([4, $rowNum], $t->bank_tujuan);
            $sheet->setCellValueExplicit([5, $rowNum], (string) ($t->nomor_rekening ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit([6, $rowNum], (string) ($t->nomor_referensi ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValue([7, $rowNum], (float) $t->nominal);
            $sheet->setCellValue([8, $rowNum], strtoupper($t->status_verifikasi));
            $sheet->setCellValue([9, $rowNum], $t->creator?->name ?? '-');
            $sheet->setCellValue([10, $rowNum], $t->catatan ?? '-');
            $rowNum++;
        }

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'Rekap-Setoran-Agrinas-'.now()->format('Ymd').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function buildShiftBreakdowns(ShiftReconciliation $shift): array
    {
        $itemBuckets = [];

        foreach ($shift->sales as $sale) {
            $seenInSale = [];
            foreach ($sale->items as $it) {
                $prod = $it->product;
                $pid = (string) ($it->product_id ?? $prod?->id ?? $it->id);
                if (! isset($itemBuckets[$pid])) {
                    $itemBuckets[$pid] = [
                        'product_id' => $it->product_id,
                        'sku' => $prod?->sku ?? '-',
                        'barcode' => $prod?->barcode ?? '',
                        'nama' => $prod?->nama ?? '-',
                        'sumber' => $it->sumber_barang ?: ($prod?->sumber_barang ?? '-'),
                        'satuan' => $prod?->unit?->nama ?? '-',
                        'qty' => 0.0,
                        'total_nilai' => 0.0,
                        'stok_jual_sekarang' => $prod ? rtrim(rtrim(number_format((float) $prod->stok_jual, 2, ',', '.'), '0'), ',') : '-',
                        'stok_gudang_sekarang' => $prod ? rtrim(rtrim(number_format((float) $prod->stok_gudang, 2, ',', '.'), '0'), ',') : '-',
                        'nota_count' => 0,
                    ];
                }
                $itemBuckets[$pid]['qty'] += (float) $it->qty;
                $itemBuckets[$pid]['total_nilai'] += (float) $it->subtotal;
                if (! isset($seenInSale[$pid])) {
                    $itemBuckets[$pid]['nota_count']++;
                    $seenInSale[$pid] = true;
                }
            }
        }

        $itemsBreakdown = collect(array_values($itemBuckets))
            ->map(function (array $row) {
                $row['qty_fmt'] = rtrim(rtrim(number_format($row['qty'], 2, ',', '.'), '0'), ',');
                $row['total_nilai_rp'] = rupiah($row['total_nilai']);

                return $row;
            })
            ->sortByDesc('qty')
            ->values()
            ->all();

        $customersBreakdown = $shift->sales
            ->groupBy(fn (Sale $s) => $s->customer_id ? (string) $s->customer_id : 'umum')
            ->map(function (Collection $grp) {
                /** @var Sale $first */
                $first = $grp->first();
                $cust = $first->customer;
                $prodQtys = [];
                $totalQty = 0.0;

                foreach ($grp as $s) {
                    foreach ($s->items as $it) {
                        $pName = $it->product?->nama ?? '-';
                        $unit = $it->product?->unit?->nama ?? '';
                        $key = $pName.($unit ? " ({$unit})" : '');
                        $prodQtys[$key] = ($prodQtys[$key] ?? 0.0) + (float) $it->qty;
                        $totalQty += (float) $it->qty;
                    }
                }

                $itemsSummary = collect($prodQtys)->map(function ($q, $name) {
                    $qFmt = rtrim(rtrim(number_format($q, 2, ',', '.'), '0'), ',');

                    return "{$name} × {$qFmt}";
                })->implode(', ');

                $totalBelanja = (float) $grp->sum('total_grand');

                return [
                    'customer_id' => $cust?->id,
                    'nama' => $cust?->nama_lengkap ?? 'Pembeli Umum',
                    'wilayah' => $cust?->asal_wilayah ?? '-',
                    'is_anggota' => (bool) ($cust?->is_anggota_koperasi ?? false),
                    'is_petani' => (bool) ($cust?->is_petani_erdkk ?? false),
                    'transaksi_count' => $grp->count(),
                    'no_notas' => $grp->pluck('no_nota')->implode(', '),
                    'metodes' => $grp->map(fn (Sale $s) => $s->paymentMethod?->nama ?? $s->tipe_pembayaran)->unique()->implode(', '),
                    'total_qty' => $totalQty,
                    'total_qty_fmt' => rtrim(rtrim(number_format($totalQty, 2, ',', '.'), '0'), ','),
                    'items_summary' => $itemsSummary ?: '-',
                    'total_belanja' => $totalBelanja,
                    'total_belanja_rp' => rupiah($totalBelanja),
                ];
            })
            ->sortByDesc('total_belanja')
            ->values()
            ->all();

        return [
            'items' => $itemsBreakdown,
            'customers' => $customersBreakdown,
        ];
    }

    private function buildSalesReportWaPayload(Collection $sales, array $overrides = []): array
    {
        $metrics = $this->computeShiftMetrics($sales);

        $itemBuckets = [];
        $totalQty = 0.0;
        foreach ($sales as $sale) {
            foreach ($sale->items as $it) {
                $prod = $it->product;
                $pid = (string) ($it->product_id ?? $prod?->id ?? $it->id);
                if (! isset($itemBuckets[$pid])) {
                    $itemBuckets[$pid] = [
                        'nama' => $prod?->nama ?? '-',
                        'satuan' => $prod?->unit?->nama ?? 'unit',
                        'qty' => 0.0,
                        'subtotal' => 0.0,
                    ];
                }
                $q = (float) $it->qty;
                $itemBuckets[$pid]['qty'] += $q;
                $itemBuckets[$pid]['subtotal'] += (float) $it->subtotal;
                $totalQty += $q;
            }
        }

        $daftarBarangLines = collect(array_values($itemBuckets))
            ->sortByDesc('qty')
            ->map(function (array $row) {
                $qFmt = rtrim(rtrim(number_format($row['qty'], 2, ',', '.'), '0'), ',');

                return "• {$row['nama']} — {$qFmt} {$row['satuan']} = " . rupiah($row['subtotal']);
            })
            ->implode("\n");

        $paymentArray = ! empty($overrides['rincian_pembayaran_array']) && is_array($overrides['rincian_pembayaran_array'])
            ? $overrides['rincian_pembayaran_array']
            : ($metrics['payment_breakdown'] ?? []);

        $rincianPembayaranLines = collect($paymentArray)
            ->map(function (array $pm) {
                $nama = $pm['nama'] ?? 'Tunai';
                $cnt = (int) ($pm['count'] ?? 0);
                $tot = rupiah((float) ($pm['total'] ?? 0));

                return "• {$nama}: {$cnt}x ({$tot})";
            })
            ->implode("\n");

        $totalNominal = array_key_exists('total_nominal', $overrides) ? (float) $overrides['total_nominal'] : $metrics['total'];
        $totalTunai = array_key_exists('total_tunai', $overrides) ? (float) $overrides['total_tunai'] : $metrics['tunai'];
        $totalNonTunai = array_key_exists('total_non_tunai', $overrides) ? (float) $overrides['total_non_tunai'] : $metrics['non_tunai'];
        $totalAgrinas = array_key_exists('total_agrinas', $overrides) ? (float) $overrides['total_agrinas'] : $metrics['total_agrinas'];
        $totalUmkm = array_key_exists('total_umkm', $overrides) ? (float) $overrides['total_umkm'] : $metrics['total_umkm'];
        $totalKeuntungan = array_key_exists('total_keuntungan', $overrides) ? (float) $overrides['total_keuntungan'] : $metrics['total_keuntungan'];
        $tunaiFisik = array_key_exists('tunai_fisik_laci', $overrides) ? (float) $overrides['tunai_fisik_laci'] : $totalTunai;
        $selisih = array_key_exists('selisih_kas', $overrides) ? (float) $overrides['selisih_kas'] : 0.0;

        $totalQtyFmt = rtrim(rtrim(number_format($totalQty, 2, ',', '.'), '0'), ',') . ' unit';

        return [
            'nama_shift' => $overrides['nama_shift'] ?? 'Rekap Penjualan',
            'periode' => $overrides['periode'] ?? ($overrides['tanggal'] ?? '-'),
            'tanggal' => $overrides['tanggal'] ?? '-',
            'jam' => $overrides['jam'] ?? '-',
            'kasir' => $overrides['kasir'] ?? '-',
            'total_transaksi' => (string) $metrics['count'],
            'total_qty_terjual' => $totalQtyFmt,
            'total_nominal' => rupiah($totalNominal),
            'total_tunai' => rupiah($totalTunai),
            'total_non_tunai' => rupiah($totalNonTunai),
            'total_agrinas' => rupiah($totalAgrinas),
            'total_umkm' => rupiah($totalUmkm),
            'total_keuntungan' => rupiah($totalKeuntungan),
            'tunai_fisik_laci' => rupiah($tunaiFisik),
            'selisih_kas' => rupiah($selisih),
            'rincian_pembayaran' => $rincianPembayaranLines !== '' ? $rincianPembayaranLines : '-',
            'daftar_barang' => $daftarBarangLines !== '' ? $daftarBarangLines : 'Belum ada barang terjual.',
            'catatan' => $overrides['catatan'] ?? '-',
        ];
    }

    private function formatDailyShiftName(Carbon $date): string
    {
        return 'Shift Harian — '.$date->copy()->locale('id')->translatedFormat('l, d M Y');
    }

    private function computeShiftMetrics(Collection $sales): array
    {
        $totalHpp = 0.0;
        $totalKeuntungan = 0.0;
        $itemsWithoutHpp = 0;

        $totalAgrinasSubsidi = 0.0;
        $totalAgrinasNonSubsidi = 0.0;

        foreach ($sales as $sale) {
            foreach ($sale->items as $item) {
                $segKey = $item->product?->segment_key ?? ($item->sumber_barang === 'AGRINAS' ? 'agrinas_non_subsidi' : 'umkm');
                if ($segKey === 'agrinas_subsidi') {
                    $totalAgrinasSubsidi += (float) $item->subtotal;
                } elseif ($segKey === 'agrinas_non_subsidi') {
                    $totalAgrinasNonSubsidi += (float) $item->subtotal;
                }

                $hargaBeli = $item->product?->harga_beli;
                if ($hargaBeli !== null && (float) $hargaBeli > 0) {
                    $hpp = (float) $hargaBeli * (float) $item->qty;
                    $totalHpp += $hpp;
                    $totalKeuntungan += ((float) $item->subtotal - $hpp);
                } else {
                    $itemsWithoutHpp++;
                }
            }
        }

        $paymentBreakdown = $sales->groupBy('payment_method_id')->map(function (Collection $group) {
            $first = $group->first();
            return [
                'payment_method_id' => $first->payment_method_id,
                'nama' => $first->paymentMethod?->nama ?? ($first->tipe_pembayaran === 'non_tunai' ? 'Non-Tunai' : 'Tunai'),
                'tipe' => $first->tipe_pembayaran,
                'count' => $group->count(),
                'total' => (float) $group->sum('total_grand'),
            ];
        })->values()->all();

        return [
            'count' => $sales->count(),
            'total' => (float) $sales->sum('total_grand'),
            'tunai' => (float) $sales->where('tipe_pembayaran', 'tunai')->sum('total_grand'),
            'non_tunai' => (float) $sales->where('tipe_pembayaran', 'non_tunai')->sum('total_grand'),
            'total_agrinas' => (float) $sales->sum('total_agrinas'),
            'total_agrinas_subsidi' => $totalAgrinasSubsidi,
            'total_agrinas_non_subsidi' => $totalAgrinasNonSubsidi,
            'total_umkm' => (float) $sales->sum('total_umkm'),
            'total_hpp' => $totalHpp,
            'total_keuntungan' => $totalKeuntungan,
            'items_without_hpp' => $itemsWithoutHpp,
            'payment_breakdown' => $paymentBreakdown,
        ];
    }

    private function adjustStockAndGas(Product $prod, int $qtySoldDelta, string $note, int $userId, mixed $tanggal): void
    {
        if ($qtySoldDelta > 0) {
            $prod->decrement('stok_jual', $qtySoldDelta);
        } elseif ($qtySoldDelta < 0) {
            $prod->increment('stok_jual', abs($qtySoldDelta));
        }

        if ($qtySoldDelta !== 0 && $prod->is_gas_lpg && $prod->ukuran_gas) {
            $balance = GasCylinderBalance::firstOrCreate(
                ['ukuran_gas' => $prod->ukuran_gas],
                ['product_id' => $prod->id]
            );

            if ($qtySoldDelta > 0) {
                $balance->isi_layak_jual -= $qtySoldDelta;
                $balance->kosong_layak_tukar += $qtySoldDelta;
            } else {
                $abs = abs($qtySoldDelta);
                $balance->isi_layak_jual += $abs;
                $balance->kosong_layak_tukar -= $abs;
            }
            $balance->save();

            GasCirculationLog::create([
                'ukuran_gas' => $prod->ukuran_gas,
                'tipe_aktivitas' => $qtySoldDelta > 0 ? 'penjualan_isi_ke_kosong' : 'koreksi_penjualan_gas',
                'qty_isi_delta' => -$qtySoldDelta,
                'qty_kosong_delta' => $qtySoldDelta,
                'qty_rusak_delta' => 0,
                'catatan' => $note,
                'created_by' => $userId,
                'tanggal' => $tanggal,
            ]);
        }
    }

    private function recalculateShiftMetricsIfLinked(?int $shiftId): void
    {
        if (! $shiftId) {
            return;
        }
        $shift = ShiftReconciliation::find($shiftId);
        if (! $shift || $shift->status !== 'closed') {
            return;
        }
        $sales = Sale::with(['paymentMethod', 'items.product'])
            ->where('shift_reconciliation_id', $shift->id)
            ->get();
        $metrics = $this->computeShiftMetrics($sales);
        $modalAwal = $this->parseModalAwalFromCatatan($shift->catatan);

        $shift->update([
            'total_penjualan_sistem' => $metrics['total'],
            'total_tunai_sistem' => $metrics['tunai'],
            'total_non_tunai_sistem' => $metrics['non_tunai'],
            'total_agrinas' => $metrics['total_agrinas'],
            'total_umkm' => $metrics['total_umkm'],
            'total_hpp' => $metrics['total_hpp'],
            'total_keuntungan' => $metrics['total_keuntungan'],
            'rincian_pembayaran' => $metrics['payment_breakdown'],
            'selisih' => (float) $shift->tunai_fisik_laci - ($metrics['tunai'] + $modalAwal),
        ]);
    }

    private function buildReceiptWhatsAppText(Sale $sale, DynamicConfigService $configService): string
    {
        $gerai = $configService->get('gerai_name', 'KDKMP Desa Lawatan');
        $alamat = kdkmp_alamat_lengkap() ?: $configService->get('alamat_gerai');
        $telp = $configService->get('telepon_wa');

        $lines = [
            "*STRUK PENJUALAN - {$gerai}*",
            $alamat,
        ];
        if ($telp) {
            $lines[] = "Telp/WA: {$telp}";
        }
        $lines[] = '--------------------------------';
        $lines[] = "No. Nota : {$sale->no_nota}";
        $lines[] = 'Tanggal  : '.format_tanggal_id($sale->tanggal_transaksi, true);
        $lines[] = 'Kasir    : '.($sale->cashier?->name ?? '-');
        $lines[] = 'Pembeli  : '.($sale->customer?->nama_lengkap ?? 'Pembeli Umum');
        $lines[] = '--------------------------------';
        foreach ($sale->items as $it) {
            $qty = rtrim(rtrim(number_format((float) $it->qty, 2, ',', '.'), '0'), ',');
            $unit = $it->product?->unit?->nama ?? '';
            $lines[] = "• {$it->product?->nama} ({$qty} {$unit} x ".rupiah($it->harga_satuan).') = '.rupiah($it->subtotal);
        }
        $lines[] = '--------------------------------';
        $lines[] = '*TOTAL   : '.rupiah($sale->total_grand).'*';
        $lines[] = 'Bayar    : '.($sale->paymentMethod?->nama ?? $sale->tipe_pembayaran);
        if ($sale->tipe_pembayaran === 'tunai') {
            $lines[] = 'Diterima : '.rupiah($sale->uang_diterima);
            $lines[] = 'Kembali  : '.rupiah($sale->kembalian);
        }
        if ($sale->has_pupuk_subsidi) {
            $lines[] = "Pupuk e-RDKK: {$sale->musim_tanam} ({$sale->status_pengambilan_pupuk})";
        }
        if ($sale->catatan) {
            $lines[] = "Catatan  : {$sale->catatan}";
        }
        $lines[] = '--------------------------------';
        $lines[] = "Terima kasih telah berbelanja di {$gerai}.";

        return implode("\n", $lines);
    }

    private function generateNextNoNota(): string
    {
        $prefix = kdkmp_setting('prefix_penjualan', 'INV-');
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $today = now($tz);
        $datePart = $today->format('Ymd');
        $seq = Sale::whereDate('created_at', $today->toDateString())->count() + 1;
        do {
            $candidate = $prefix.$datePart.'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (Sale::where('no_nota', $candidate)->exists());

        return $candidate;
    }
}

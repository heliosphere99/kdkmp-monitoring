<?php

namespace App\Http\Controllers;

use App\Models\AgrinasTransfer;
use App\Models\Attendance;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\GasCylinderBalance;
use App\Models\OperationalExpense;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\ShiftReconciliation;
use App\Models\StoreSchedule;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\SalesAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab', 'keuangan');
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();

        $data = $this->buildReportData($tab, $startDate, $endDate, $request);

        if ($tab === 'keuangan') {
            $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('per_page', 10) : 10;

            $salesAll = $data['sales']->values();
            $salesPageNum = max(1, (int) $request->query('sales_page', 1));
            $data['salesPage'] = new LengthAwarePaginator(
                $salesAll->forPage($salesPageNum, $perPage)->values(),
                $salesAll->count(),
                $perPage,
                $salesPageNum,
                [
                    'path' => $request->url(),
                    'pageName' => 'sales_page',
                    'query' => $request->query(),
                ]
            );

            $expensesAll = $data['expenses']->values();
            $expPageNum = max(1, (int) $request->query('exp_page', 1));
            $data['expensesPage'] = new LengthAwarePaginator(
                $expensesAll->forPage($expPageNum, $perPage)->values(),
                $expensesAll->count(),
                $perPage,
                $expPageNum,
                [
                    'path' => $request->url(),
                    'pageName' => 'exp_page',
                    'query' => $request->query(),
                ]
            );
            $data['perPage'] = $perPage;
        } elseif ($tab === 'peringkat') {
            $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('per_page', 10) : 10;
            $q = mb_strtolower(trim((string) $request->query('q', '')));

            $rankedAll = $data['rankings']->values()->map(function (array $row, int $idx) {
                $row['rank'] = $idx + 1;

                return $row;
            });

            if ($q !== '') {
                $rankedAll = $rankedAll->filter(function (array $row) use ($q) {
                    $haystack = mb_strtolower(implode(' ', [
                        $row['nama'] ?? '',
                        $row['wilayah'] ?? '',
                        $row['rt_rw'] ?? '',
                        $row['favorit'] ?? '',
                    ]));

                    return str_contains($haystack, $q);
                })->values();
            }

            $data['peringkatSummary'] = [
                'total_konsumen' => $rankedAll->count(),
                'total_frekuensi' => (int) $rankedAll->sum('frekuensi'),
                'total_belanja' => (float) $rankedAll->sum('total_belanja'),
                'anggota_count' => $rankedAll->where('is_anggota', true)->count(),
            ];

            $page = max(1, (int) $request->query('page', 1));
            $data['rankingsPage'] = new LengthAwarePaginator(
                $rankedAll->forPage($page, $perPage)->values(),
                $rankedAll->count(),
                $perPage,
                $page,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
            $data['perPage'] = $perPage;
        } elseif ($tab === 'stok') {
            $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('per_page', 10) : 10;
            $q = mb_strtolower(trim((string) $request->query('q', '')));
            $sumber = trim((string) $request->query('sumber_barang', ''));

            $productsAll = $data['products'];
            if ($sumber !== '' && in_array($sumber, ['AGRINAS', 'UMKM'], true)) {
                $productsAll = $productsAll->where('sumber_barang', $sumber)->values();
            }
            if ($q !== '') {
                $productsAll = $productsAll->filter(function (Product $p) use ($q) {
                    return str_contains(mb_strtolower($p->nama.' '.$p->sku.' '.($p->barcode ?? '')), $q);
                })->values();
            }

            $data['stokSummary'] = [
                'total_sku' => $productsAll->count(),
                'total_stok_gudang' => (float) $productsAll->sum('stok_gudang'),
                'total_stok_jual' => (float) $productsAll->sum('stok_jual'),
                'stok_kritis' => $productsAll->filter(fn (Product $p) => (float) $p->stok_jual <= (float) ($p->stok_kritis ?? 0))->count(),
            ];

            $page = max(1, (int) $request->query('page', 1));
            $data['productsPage'] = new LengthAwarePaginator(
                $productsAll->forPage($page, $perPage)->values(),
                $productsAll->count(),
                $perPage,
                $page,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
            $data['perPage'] = $perPage;
        } elseif ($tab === 'pupuk') {
            $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('per_page', 10) : 10;
            $q = mb_strtolower(trim((string) $request->query('q', '')));
            $poktan = trim((string) $request->query('poktan', ''));

            $pupukAll = $data['pupukSales']->values();
            $data['poktanOptions'] = $pupukAll
                ->map(fn ($s) => $s->customer?->nama_poktan ?: 'Tanpa Poktan')
                ->unique()
                ->sort()
                ->values();

            if ($poktan !== '') {
                $pupukAll = $pupukAll->filter(fn ($s) => ($s->customer?->nama_poktan ?: 'Tanpa Poktan') === $poktan)->values();
            }
            if ($q !== '') {
                $pupukAll = $pupukAll->filter(function ($s) use ($q) {
                    $haystack = mb_strtolower(implode(' ', [
                        $s->customer?->nama_lengkap ?? '',
                        $s->customer?->nik_masked ?? '',
                        $s->customer?->nama_poktan ?? '',
                        $s->musim_tanam ?? '',
                        $s->status_pengambilan_pupuk ?? '',
                    ]));

                    return str_contains($haystack, $q);
                })->values();
            }

            $totalQty = (float) $pupukAll->sum(fn ($s) => $s->items->filter(fn ($i) => $i->product?->is_pupuk_subsidi)->sum('qty'));
            $data['pupukSummary'] = [
                'total_transaksi' => $pupukAll->count(),
                'total_poktan' => $pupukAll->map(fn ($s) => $s->customer?->nama_poktan ?: 'Tanpa Poktan')->unique()->count(),
                'total_qty' => $totalQty,
                'total_rp' => (float) $pupukAll->sum('total_grand'),
            ];

            $page = max(1, (int) $request->query('page', 1));
            $data['pupukSalesPage'] = new LengthAwarePaginator(
                $pupukAll->forPage($page, $perPage)->values(),
                $pupukAll->count(),
                $perPage,
                $page,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
            $data['perPage'] = $perPage;
        } elseif ($tab === 'sdm') {
            $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('per_page', 10) : 10;
            $q = mb_strtolower(trim((string) $request->query('q', '')));

            $recapAll = $data['attendanceRecap']->values();
            if ($q !== '') {
                $recapAll = $recapAll->filter(function (array $rec) use ($q) {
                    $haystack = mb_strtolower(implode(' ', [
                        $rec['nama_lengkap'] ?? '',
                        $rec['no_pegawai'] ?? '',
                        $rec['jabatan'] ?? '',
                    ]));

                    return str_contains($haystack, $q);
                })->values();
            }

            $empCount = $recapAll->count();
            $totalHadir = (int) $recapAll->sum('jumlah_hadir');
            $data['sdmSummary'] = [
                'total_karyawan' => $empCount,
                'total_hadir' => $totalHadir,
                'total_cek_in_only' => (int) $recapAll->sum('cek_in_only'),
                'avg_hadir' => $empCount > 0 ? round($totalHadir / $empCount, 1) : 0.0,
            ];

            $page = max(1, (int) $request->query('page', 1));
            $data['attendanceRecapPage'] = new LengthAwarePaginator(
                $recapAll->forPage($page, $perPage)->values(),
                $recapAll->count(),
                $perPage,
                $page,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
            $data['perPage'] = $perPage;
        }

        return view('laporan.index', array_merge($data, [
            'tab' => $tab,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]));
    }

    public function exportPdf(Request $request, DynamicConfigService $configService, HybridMediaService $media)
    {
        $tab = $request->query('tab', 'keuangan');
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();
        $data = $this->buildReportData($tab, $startDate, $endDate, $request);

        // Laporan kehadiran SDM menggunakan Preview & Cetak Browser A4 berbasis front-end (tanpa DomPDF)
        if ($tab === 'sdm') {
            $empMap = $data['employees']->keyBy('id');
            $data['attendanceRecap'] = $data['attendanceRecap']->map(function (array $rec) use ($empMap) {
                $emp = $empMap->get($rec['id']);
                $localPath = $emp?->pas_foto['local_path'] ?? null;
                $rec['pas_foto_url'] = ($localPath && file_exists(public_path($localPath))) ? asset($localPath) : null;

                return $rec;
            });

            return view('laporan.sdm-recap-print', array_merge($data, $configService->kopSuratWebData(), [
                'settings' => $configService->all(),
                'startDate' => $startDate,
                'endDate' => $endDate,
            ]));
        }

        if ($tab === 'subsidi') {
            return view('laporan.subsidi-print', array_merge($data, $configService->kopSuratWebData(), [
                'settings' => $configService->all(),
                'startDate' => $startDate,
                'endDate' => $endDate,
                'printedAt' => format_tanggal_id(now($tz), true),
            ]));
        }

        return view('laporan.pdf', array_merge($data, $configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'tab' => $tab,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function exportEmployeeAttendancePdf(
        Request $request,
        Employee $employee,
        DynamicConfigService $configService
    ) {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();

        $employee->loadMissing('user');
        $logs = Attendance::with(['employeeDayOff', 'storeSchedule'])
            ->where(function ($q) use ($employee) {
                $q->where('employee_id', $employee->id);
                if ($employee->user_id) {
                    $q->orWhere('user_id', $employee->user_id);
                }
            })
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->orderBy('tanggal')
            ->orderBy('waktu_absen')
            ->get();

        $byDate = $logs->groupBy(fn (Attendance $att) => $att->tanggal->toDateString());
        $rows = [];
        $jumlahHadir = 0;
        $cekInSaja = 0;

        foreach ($byDate as $tgl => $dayLogs) {
            $masuk = $dayLogs->firstWhere('tipe', 'masuk');
            $pulang = $dayLogs->firstWhere('tipe', 'pulang');
            $isHadir = (bool) ($masuk && $pulang);

            if ($isHadir) {
                $jumlahHadir++;
            } elseif ($masuk && ! $pulang) {
                $cekInSaja++;
            }

            $dayCarbon = \Carbon\Carbon::parse($tgl, $tz);

            $rows[] = [
                'raw_tanggal' => $tgl,
                'hari' => StoreSchedule::DAYS[$dayCarbon->dayOfWeekIso] ?? '',
                'tanggal' => format_tanggal_id($tgl),
                'masuk_jam' => $masuk ? $masuk->waktu_absen->timezone($tz)->format('H:i').' '.kdkmp_tz_label() : '-',
                'pulang_jam' => $pulang ? $pulang->waktu_absen->timezone($tz)->format('H:i').' '.kdkmp_tz_label() : '-',
                'masuk_lokasi' => $masuk ? ($masuk->lokasi_absen === 'luar' ? 'Luar Kantor' : 'Di Kantor') : '-',
                'pulang_lokasi' => $pulang ? ($pulang->lokasi_absen === 'luar' ? 'Luar Kantor' : 'Di Kantor') : '-',
                'status_area' => $masuk?->status_area ?? ($pulang?->status_area ?? '-'),
                'status_ketepatan' => $masuk?->status_ketepatan ?? '-',
                'status_jadwal' => $masuk?->status_jadwal ?? ($pulang?->status_jadwal ?? '-'),
                'catatan' => collect([$masuk?->catatan, $pulang?->catatan])->filter()->implode(' | '),
                'selfie_masuk_url' => $masuk?->selfie_url,
                'selfie_pulang_url' => $pulang?->selfie_url,
                'is_hadir' => $isHadir,
                'status_label' => $isHadir ? 'Hadir (Cek In & Cek Out)' : ($masuk ? 'Belum Cek Out' : 'Cek Out Saja'),
            ];
        }

        $pasFotoPath = $employee->pas_foto['local_path'] ?? null;
        $pasFotoUrl = ($pasFotoPath && file_exists(public_path($pasFotoPath))) ? asset($pasFotoPath) : null;

        return view('laporan.sdm-employee-print', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'employee' => $employee,
            'pasFotoUrl' => $pasFotoUrl,
            'rows' => $rows,
            'jumlahHadir' => $jumlahHadir,
            'cekInSaja' => $cekInSaja,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function printSubsidiCustomerHistory(
        Request $request,
        DynamicConfigService $configService,
        SalesAnalyticsService $analytics
    ) {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();
        $productId = $request->filled('product_id') ? (int) $request->query('product_id') : null;
        $key = (string) $request->query('key', '');

        $res = $analytics->buildSubsidiDistribution($startDate, $endDate, $productId);
        $customerRow = $res['rows']->firstWhere('key', $key);
        abort_if(! $customerRow, 404, 'Riwayat konsumen barang subsidi tidak ditemukan.');

        return view('components.customer-history-print', array_merge($configService->kopSuratWebData(), [
            'settings' => $configService->all(),
            'docTitle' => 'RIWAYAT PENERIMAAN BARANG SUBSIDI',
            'backUrl' => route('laporan.index', ['tab' => 'subsidi', 'start_date' => $startDate, 'end_date' => $endDate, 'product_id' => $productId]),
            'customerRow' => $customerRow,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'printedAt' => format_tanggal_id(now($tz), true),
        ]));
    }

    public function exportExcel(Request $request)
    {
        $tab = $request->query('tab', 'keuangan');
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $startDate = $request->query('start_date') ?: now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now($tz)->endOfMonth()->toDateString();
        $data = $this->buildReportData($tab, $startDate, $endDate, $request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(strtoupper($tab));

        if ($tab === 'keuangan') {
            $headers = ['No Nota', 'Tanggal', 'Konsumen', 'Pembayaran', 'Agrinas (Rp)', 'UMKM (Rp)', 'Total (Rp)'];
            foreach ($headers as $i => $h) $sheet->setCellValue([$i + 1, 1], $h);
            $r = 2;
            foreach ($data['sales'] as $s) {
                $sheet->setCellValue([1, $r], $s->no_nota);
                $sheet->setCellValue([2, $r], format_tanggal_id($s->tanggal_transaksi, true));
                $sheet->setCellValue([3, $r], $s->customer?->nama_lengkap ?? 'Umum');
                $sheet->setCellValue([4, $r], $s->paymentMethod?->nama ?? '-');
                $sheet->setCellValue([5, $r], (float) $s->total_agrinas);
                $sheet->setCellValue([6, $r], (float) $s->total_umkm);
                $sheet->setCellValue([7, $r], (float) $s->total_grand);
                $r++;
            }
        } elseif ($tab === 'peringkat') {
            $headers = ['Peringkat', 'Nama Konsumen', 'Asal Wilayah', 'RT', 'RW', 'Anggota', 'Petani', 'Frekuensi', 'Total Qty', 'Total Belanja (Rp)', 'Komoditas Favorit'];
            foreach ($headers as $i => $h) $sheet->setCellValue([$i + 1, 1], $h);
            $r = 2;
            foreach ($data['rankings'] as $idx => $rk) {
                $sheet->setCellValue([1, $r], $idx + 1);
                $sheet->setCellValue([2, $r], $rk['nama']);
                $sheet->setCellValue([3, $r], $rk['wilayah']);
                $sheet->setCellValueExplicit([4, $r], (string) ($rk['rt'] ?: '-'), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit([5, $r], (string) ($rk['rw'] ?: '-'), DataType::TYPE_STRING);
                $sheet->setCellValue([6, $r], $rk['is_anggota'] ? 'Ya' : 'Tidak');
                $sheet->setCellValue([7, $r], $rk['is_petani'] ? 'Ya' : 'Tidak');
                $sheet->setCellValue([8, $r], $rk['frekuensi']);
                $sheet->setCellValue([9, $r], $rk['total_qty']);
                $sheet->setCellValue([10, $r], $rk['total_belanja']);
                $sheet->setCellValue([11, $r], $rk['favorit']);
                $r++;
            }
        } elseif ($tab === 'stok') {
            $headers = ['SKU', 'Nama Produk', 'Sumber', 'Satuan', 'Stok Gudang', 'Stok Jual', 'Harga Jual'];
            foreach ($headers as $i => $h) $sheet->setCellValue([$i + 1, 1], $h);
            $r = 2;
            foreach ($data['products'] as $p) {
                $sheet->setCellValue([1, $r], $p->sku);
                $sheet->setCellValue([2, $r], $p->nama);
                $sheet->setCellValue([3, $r], $p->sumber_barang);
                $sheet->setCellValue([4, $r], $p->unit?->nama ?? '-');
                $sheet->setCellValue([5, $r], (float) $p->stok_gudang);
                $sheet->setCellValue([6, $r], (float) $p->stok_jual);
                $sheet->setCellValue([7, $r], (float) $p->harga_jual);
                $r++;
            }
        } elseif ($tab === 'pupuk') {
            $headers = ['Tanggal', 'No Nota', 'Nama Petani', 'NIK (Tersamar)', 'Poktan', 'Musim Tanam', 'Pengambilan', 'Total (Rp)'];
            foreach ($headers as $i => $h) $sheet->setCellValue([$i + 1, 1], $h);
            $r = 2;
            foreach ($data['pupukSales'] as $ps) {
                $sheet->setCellValue([1, $r], format_tanggal_id($ps->tanggal_transaksi, true));
                $sheet->setCellValue([2, $r], $ps->no_nota);
                $sheet->setCellValue([3, $r], $ps->customer?->nama_lengkap ?? '-');
                $sheet->setCellValueExplicit([4, $r], (string) ($ps->customer?->nik_masked ?? '-'), DataType::TYPE_STRING);
                $sheet->setCellValue([5, $r], $ps->customer?->nama_poktan ?? '-');
                $sheet->setCellValue([6, $r], $ps->musim_tanam ?? '-');
                $sheet->setCellValue([7, $r], $ps->status_pengambilan_pupuk ?? '-');
                $sheet->setCellValue([8, $r], (float) $ps->total_grand);
                $r++;
            }
        } elseif ($tab === 'sdm') {
            $headers = ['No Pegawai', 'Nama Lengkap', 'Jabatan', 'NIK (Tersamar)', 'No WhatsApp', 'Umur', 'Status'];
            foreach ($headers as $i => $h) $sheet->setCellValue([$i + 1, 1], $h);
            $r = 2;
            foreach ($data['employees'] as $e) {
                $sheet->setCellValue([1, $r], $e->no_pegawai);
                $sheet->setCellValue([2, $r], $e->nama_lengkap);
                $sheet->setCellValue([3, $r], $e->jabatan);
                $sheet->setCellValueExplicit([4, $r], (string) ($e->nik_masked ?? '-'), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit([5, $r], (string) ($e->no_whatsapp ?? '-'), DataType::TYPE_STRING);
                $sheet->setCellValue([6, $r], $e->umur_teks ?? '-');
                $sheet->setCellValue([7, $r], $e->is_active ? 'Aktif' : 'Non-Aktif');
                $r++;
            }
        } elseif ($tab === 'subsidi') {
            $headers = ['No', 'Nama Konsumen', 'Asal Wilayah', 'RT', 'RW', 'Anggota', 'Petani e-RDKK', 'Jumlah Transaksi', 'Total Qty Subsidi', 'Total Nilai (Rp)', 'Rincian Barang Diterima'];
            foreach ($headers as $i => $h) $sheet->setCellValue([$i + 1, 1], $h);
            $r = 2;
            foreach ($data['subsidiRows'] as $idx => $row) {
                $sheet->setCellValue([1, $r], $idx + 1);
                $sheet->setCellValue([2, $r], $row['nama']);
                $sheet->setCellValue([3, $r], $row['wilayah']);
                $sheet->setCellValueExplicit([4, $r], (string) (($row['rt'] ?? '') ?: '-'), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit([5, $r], (string) (($row['rw'] ?? '') ?: '-'), DataType::TYPE_STRING);
                $sheet->setCellValue([6, $r], $row['is_anggota'] ? 'Ya' : 'Tidak');
                $sheet->setCellValue([7, $r], $row['is_petani'] ? 'Ya' : 'Tidak');
                $sheet->setCellValue([8, $r], $row['jumlah_transaksi']);
                $sheet->setCellValue([9, $r], (float) $row['total_qty']);
                $sheet->setCellValue([10, $r], (float) $row['total_belanja']);
                $sheet->setCellValue([11, $r], $row['items_summary']);
                $r++;
            }
        }

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(fn () => $writer->save('php://output'), "Laporan-{$tab}-{$startDate}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function buildReportData(string $tab, string $startDate, string $endDate, Request $request): array
    {
        $out = [];

        if ($tab === 'keuangan') {
            $analytics = app(SalesAnalyticsService::class);
            $segmenBarang = (string) $request->query('segmen_barang', '');
            $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;

            $salesQuery = Sale::with(['customer', 'paymentMethod', 'items.product', 'shiftReconciliation'])
                ->whereBetween('tanggal_transaksi', [$startDate.' 00:00:00', $endDate.' 23:59:59']);
            if ($pmId) {
                $salesQuery->where('payment_method_id', $pmId);
            }
            if ($segmenBarang !== '') {
                $salesQuery->whereHas('items.product', fn ($pq) => $pq->filterSegment($segmenBarang));
            }
            $sales = $salesQuery->latest('tanggal_transaksi')->get();

            $transfers = AgrinasTransfer::with('shiftReconciliation')
                ->whereBetween('tanggal_transfer', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
                ->get();
            $expenses = OperationalExpense::with(['category', 'creator'])
                ->whereBetween('tanggal', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
                ->orderByDesc('tanggal')
                ->get();
            $closedShifts = ShiftReconciliation::with('user')
                ->where('status', 'closed')
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->orderByDesc('tanggal')
                ->orderByDesc('closed_at')
                ->get();

            $segBreakdown = $analytics->computeSegmentBreakdown($sales);
            $paymentBreakdown = $analytics->computePaymentMethodBreakdown($sales);
            $nonTunaiSales = $sales->where('tipe_pembayaran', 'non_tunai')->values();
            $nonTunaiByMethod = $paymentBreakdown->where('tipe', 'non_tunai')->where('count', '>', 0)->values();

            $totalHpp = 0.0;
            $totalKeuntungan = 0.0;
            foreach ($sales as $sale) {
                foreach ($sale->items as $item) {
                    $hargaBeli = $item->product?->harga_beli;
                    if ($hargaBeli !== null && (float) $hargaBeli > 0) {
                        $hpp = (float) $hargaBeli * (float) $item->qty;
                        $totalHpp += $hpp;
                        $totalKeuntungan += ((float) $item->subtotal - $hpp);
                    }
                }
            }

            $out['paymentMethods'] = PaymentMethod::where('is_active', true)->orderBy('tipe')->orderBy('nama')->get();
            $out['paymentBreakdown'] = $paymentBreakdown;
            $out['sales'] = $sales;
            $out['nonTunaiSales'] = $nonTunaiSales;
            $out['nonTunaiByMethod'] = $nonTunaiByMethod;
            $out['closedShifts'] = $closedShifts;
            $out['transfers'] = $transfers;
            $out['expenses'] = $expenses;
            $out['expenseMetaById'] = OperationalExpense::buildDisplayMetaMap($expenses);
            $out['summary'] = [
                'omzet_total' => (float) $sales->sum('total_grand'),
                'omzet_agrinas' => (float) $sales->sum('total_agrinas'),
                'omzet_agrinas_subsidi' => $segBreakdown['agrinas_subsidi'],
                'omzet_agrinas_non_subsidi' => $segBreakdown['agrinas_non_subsidi'],
                'omzet_umkm' => $segBreakdown['umkm'],
                'tunai' => (float) $sales->where('tipe_pembayaran', 'tunai')->sum('total_grand'),
                'non_tunai' => (float) $nonTunaiSales->sum('total_grand'),
                'setor_agrinas' => (float) $transfers->sum('nominal'),
                'pengeluaran' => (float) $expenses->whereNotIn('sumber_dana', ['voucher_agrinas', 'voucher_bantuan'])->sum('nominal'),
                'total_hpp' => $totalHpp,
                'total_keuntungan' => $totalKeuntungan,
            ];
        } elseif ($tab === 'peringkat') {
            $custQuery = Customer::query();
            if ($w = $request->query('asal_wilayah')) {
                $custQuery->where('asal_wilayah', $w);
            }
            if ($rtFilter = Customer::normalizeRtRw((string) $request->query('rt', ''))) {
                $custQuery->where('rt', $rtFilter);
            }
            if ($rwFilter = Customer::normalizeRtRw((string) $request->query('rw', ''))) {
                $custQuery->where('rw', $rwFilter);
            }
            if ($request->query('only_anggota') === '1') {
                $custQuery->where('is_anggota_koperasi', true);
            }
            if ($request->query('only_petani') === '1') {
                $custQuery->where('is_petani_erdkk', true);
            }
            $customers = $custQuery->get();

            $rankings = $customers->map(function (Customer $c) use ($startDate, $endDate) {
                $sales = Sale::with('items.product')
                    ->where('customer_id', $c->id)
                    ->whereBetween('tanggal_transaksi', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
                    ->get();

                $qtySum = 0;
                $prodTotals = [];
                foreach ($sales as $s) {
                    foreach ($s->items as $it) {
                        $qtySum += (float) $it->qty;
                        $name = $it->product?->nama ?? '-';
                        $prodTotals[$name] = ($prodTotals[$name] ?? 0) + (float) $it->qty;
                    }
                }
                arsort($prodTotals);

                return [
                    'id' => $c->id,
                    'nama' => $c->nama_lengkap,
                    'wilayah' => $c->asal_wilayah,
                    'rt' => $c->rt ?: '',
                    'rw' => $c->rw ?: '',
                    'rt_rw' => $c->rt_rw_label,
                    'is_anggota' => $c->is_anggota_koperasi,
                    'is_petani' => $c->is_petani_erdkk,
                    'frekuensi' => $sales->count(),
                    'total_qty' => $qtySum,
                    'total_belanja' => (float) $sales->sum('total_grand'),
                    'favorit' => array_key_first($prodTotals) ?? '-',
                ];
            });

            $sortBy = $request->query('rank_by', 'omzet') === 'frekuensi' ? 'frekuensi' : 'total_belanja';
            $out['rankings'] = $rankings->sortByDesc($sortBy)->values();
            $out['rtOptions'] = Customer::whereNotNull('rt')->where('rt', '!=', '')->distinct()->orderBy('rt')->pluck('rt');
            $out['rwOptions'] = Customer::whereNotNull('rw')->where('rw', '!=', '')->distinct()->orderBy('rw')->pluck('rw');
            $out['peringkatRtRwRecap'] = $out['rankings']
                ->groupBy(fn (array $r) => ($r['rw'] ?: 'ZZZ').'|'.($r['rt'] ?: 'ZZZ').'|'.$r['wilayah'])
                ->sortKeys()
                ->map(function ($grp) {
                    $first = $grp->first();
                    $hasRtRw = ($first['rt'] ?? '') !== '' || ($first['rw'] ?? '') !== '';

                    return [
                        'label' => $hasRtRw ? $first['rt_rw'] : ($first['wilayah'] ?: 'Tanpa RT/RW'),
                        'wilayah' => $first['wilayah'],
                        'konsumen' => $grp->count(),
                        'frekuensi' => (int) $grp->sum('frekuensi'),
                        'total_qty' => (float) $grp->sum('total_qty'),
                        'total_belanja' => (float) $grp->sum('total_belanja'),
                    ];
                })->values();
        } elseif ($tab === 'stok') {
            $out['products'] = Product::with('unit')->where('is_active', true)->orderBy('nama')->get();
            $out['batches'] = ProductBatch::with('product')->where('qty_sisa', '>', 0)->orderBy('expired_date')->get();
            $out['returns'] = ReturnItem::with(['supplier', 'product'])->whereBetween('tanggal_retur', [$startDate.' 00:00:00', $endDate.' 23:59:59'])->get();
            $out['gasBalances'] = GasCylinderBalance::orderBy('ukuran_gas')->get();
        } elseif ($tab === 'pupuk') {
            $pupukSales = Sale::with(['customer', 'items.product.unit'])
                ->where('has_pupuk_subsidi', true)
                ->whereBetween('tanggal_transaksi', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
                ->latest('tanggal_transaksi')
                ->get();
            $out['pupukSales'] = $pupukSales;
            $out['byPoktan'] = $pupukSales->groupBy(fn ($s) => $s->customer?->nama_poktan ?: 'Tanpa Poktan')->map(fn ($grp) => [
                'transaksi' => $grp->count(),
                'total_rp' => $grp->sum('total_grand'),
                'total_qty' => $grp->sum(fn ($s) => $s->items->filter(fn ($i) => $i->product?->is_pupuk_subsidi)->sum('qty')),
            ]);
        } elseif ($tab === 'sdm') {
            $employees = Employee::with('user')->orderBy('no_pegawai')->get();
            $attendances = Attendance::with(['user', 'employeeDayOff', 'storeSchedule'])
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->orderBy('tanggal')
                ->orderBy('waktu_absen')
                ->get();

            $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
            $attendanceRecap = $employees->map(function (Employee $emp) use ($attendances, $tz) {
                $empLogs = $attendances->filter(function (Attendance $att) use ($emp) {
                    if ($att->employee_id) {
                        return (int) $att->employee_id === (int) $emp->id;
                    }

                    return $emp->user_id && (int) $att->user_id === (int) $emp->user_id;
                });

                $byDate = $empLogs->groupBy(fn (Attendance $att) => $att->tanggal->toDateString());

                $details = [];
                $jumlahHadir = 0;
                $cekInSaja = 0;

                foreach ($byDate as $tgl => $dayLogs) {
                    $masuk = $dayLogs->firstWhere('tipe', 'masuk');
                    $pulang = $dayLogs->firstWhere('tipe', 'pulang');
                    $isHadir = (bool) ($masuk && $pulang);

                    if ($isHadir) {
                        $jumlahHadir++;
                    } elseif ($masuk && ! $pulang) {
                        $cekInSaja++;
                    }

                    $details[] = [
                        'raw_tanggal' => $tgl,
                        'tanggal' => format_tanggal_id($tgl),
                        'masuk_jam' => $masuk ? $masuk->waktu_absen->timezone($tz)->format('H:i').' '.kdkmp_tz_label() : '-',
                        'pulang_jam' => $pulang ? $pulang->waktu_absen->timezone($tz)->format('H:i').' '.kdkmp_tz_label() : '-',
                        'status_ketepatan' => $masuk?->status_ketepatan ?? '-',
                        'status_area' => $masuk?->status_area ?? ($pulang?->status_area ?? '-'),
                        'status_jadwal' => $masuk?->status_jadwal ?? ($pulang?->status_jadwal ?? '-'),
                        'is_hadir' => $isHadir,
                        'status_label' => $isHadir ? 'Hadir (Cek In & Cek Out)' : ($masuk ? 'Belum Cek Out' : 'Belum Cek In'),
                    ];
                }

                usort($details, fn ($a, $b) => strcmp($b['raw_tanggal'], $a['raw_tanggal']));

                return [
                    'id' => $emp->id,
                    'no_pegawai' => $emp->no_pegawai,
                    'nama_lengkap' => $emp->nama_lengkap,
                    'jabatan' => $emp->jabatan,
                    'is_active' => (bool) $emp->is_active,
                    'jumlah_hadir' => $jumlahHadir,
                    'cek_in_only' => $cekInSaja,
                    'details' => $details,
                ];
            })->values();

            $out['employees'] = $employees;
            $out['attendances'] = $attendances;
            $out['attendanceRecap'] = $attendanceRecap;
        } elseif ($tab === 'subsidi') {
            $analytics = app(SalesAnalyticsService::class);
            $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
                ? (int) $request->query('per_page', 10) : 10;
            $productId = $request->filled('product_id') ? (int) $request->query('product_id') : null;
            $segmen = (string) $request->query('status_konsumen', '');
            $wilayah = (string) $request->query('asal_wilayah', '');
            $pmId = $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null;
            $rtFilter = Customer::normalizeRtRw((string) $request->query('rt', '')) ?? '';
            $rwFilter = Customer::normalizeRtRw((string) $request->query('rw', '')) ?? '';
            $q = trim((string) $request->query('q', ''));

            $res = $analytics->buildSubsidiDistribution($startDate, $endDate, $productId, $segmen, $wilayah, $q, $pmId, '', $rtFilter, $rwFilter);
            $out['paymentMethods'] = PaymentMethod::where('is_active', true)->orderBy('tipe')->orderBy('nama')->get();
            $out['rtOptions'] = Customer::whereNotNull('rt')->where('rt', '!=', '')->distinct()->orderBy('rt')->pluck('rt');
            $out['rwOptions'] = Customer::whereNotNull('rw')->where('rw', '!=', '')->distinct()->orderBy('rw')->pluck('rw');
            $out['subsidiProducts'] = $res['subsidiProducts'];
            $out['subsidiRows'] = $res['rows'];
            $out['subsidiRtRwRecap'] = $res['rtRwRecap'];
            $out['subsidiTrendChart'] = $res['trendChart'];
            $out['subsidiPaginated'] = $analytics->paginateCollection($res['rows'], $perPage, $request);
            $out['subsidiProductChart'] = $res['productChart'];
            $out['subsidiWilayahChart'] = $res['wilayahChart'];
            $out['subsidiSummary'] = $res['summary'];
        }

        return $out;
    }
}

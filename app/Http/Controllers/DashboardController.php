<?php

namespace App\Http\Controllers;

use App\Models\AgrinasTransfer;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\GalleryPhoto;
use App\Models\GasCylinderBalance;
use App\Models\GuestBook;
use App\Models\OperationalAgenda;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\ShiftReconciliation;
use App\Models\Stb;
use App\Services\SalesAnalyticsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index(SalesAnalyticsService $analytics)
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $threshold = max(1, (int) kdkmp_setting('expired_threshold_days', 30));
        $nowTz = now($tz);
        $today = $nowTz->toDateString();
        $yesterday = $nowTz->copy()->subDay()->toDateString();
        $cutoff = $nowTz->copy()->addDays($threshold)->toDateString();

        $salesToday = Sale::with(['items.product', 'paymentMethod'])->whereDate('tanggal_transaksi', $today)->get();
        $salesYesterdayOmzet = (float) Sale::whereDate('tanggal_transaksi', $yesterday)->sum('total_grand');
        $salesMonth = Sale::with(['items.product', 'paymentMethod'])
            ->whereMonth('tanggal_transaksi', $nowTz->month)
            ->whereYear('tanggal_transaksi', $nowTz->year)
            ->get();

        $todaySeg = $analytics->computeSegmentBreakdown($salesToday);
        $monthSeg = $analytics->computeSegmentBreakdown($salesMonth);
        $todayPayments = $analytics->computePaymentMethodBreakdown($salesToday);
        $monthPayments = $analytics->computePaymentMethodBreakdown($salesMonth);
        $agrAllSeg = $analytics->computeSegmentBreakdown(
            Sale::with('items.product')->where('total_agrinas', '>', 0)->get()
        );

        $omzetToday = (float) $salesToday->sum('total_grand');
        $growthPct = $salesYesterdayOmzet > 0
            ? round((($omzetToday - $salesYesterdayOmzet) / $salesYesterdayOmzet) * 100, 1)
            : ($omzetToday > 0 ? 100.0 : 0.0);

        $kpi = [
            'omzet_today' => $omzetToday,
            'omzet_yesterday' => $salesYesterdayOmzet,
            'omzet_growth_pct' => $growthPct,
            'omzet_agrinas_today' => (float) $salesToday->sum('total_agrinas'),
            'omzet_agrinas_subsidi_today' => $todaySeg['agrinas_subsidi'],
            'omzet_agrinas_non_subsidi_today' => $todaySeg['agrinas_non_subsidi'],
            'omzet_umkm_today' => $todaySeg['umkm'],
            'tunai_today' => (float) $salesToday->where('tipe_pembayaran', 'tunai')->sum('total_grand'),
            'non_tunai_today' => (float) $salesToday->where('tipe_pembayaran', 'non_tunai')->sum('total_grand'),
            'omzet_month' => (float) $salesMonth->sum('total_grand'),
            'omzet_agrinas_subsidi_month' => $monthSeg['agrinas_subsidi'],
            'omzet_agrinas_non_subsidi_month' => $monthSeg['agrinas_non_subsidi'],
            'omzet_umkm_month' => $monthSeg['umkm'],
            'tunai_month' => (float) $salesMonth->where('tipe_pembayaran', 'tunai')->sum('total_grand'),
            'non_tunai_month' => (float) $salesMonth->where('tipe_pembayaran', 'non_tunai')->sum('total_grand'),
            'transaksi_month' => $salesMonth->count(),
            'transaksi_count' => $salesToday->count(),
            'stok_kritis_count' => Product::where('is_active', true)->whereColumn('stok_jual', '<=', 'stok_kritis')->count(),
            'expired_soon_count' => ProductBatch::where('qty_sisa', '>', 0)->whereNotNull('expired_date')
                ->whereDate('expired_date', '>=', $today)
                ->whereDate('expired_date', '<=', $cutoff)
                ->count(),
            'expired_already_count' => ProductBatch::where('qty_sisa', '>', 0)->whereNotNull('expired_date')
                ->whereDate('expired_date', '<', $today)
                ->count(),
            'expired_threshold' => $threshold,
            'agrinas_total_omzet' => (float) Sale::sum('total_agrinas'),
            'agrinas_subsidi_omzet' => $agrAllSeg['agrinas_subsidi'],
            'agrinas_non_subsidi_omzet' => $agrAllSeg['agrinas_non_subsidi'],
            'agrinas_tunai_omzet' => (float) Sale::where('tipe_pembayaran', 'tunai')->sum('total_agrinas'),
            'agrinas_non_tunai_omzet' => (float) Sale::where('tipe_pembayaran', 'non_tunai')->sum('total_agrinas'),
            'agrinas_total_setor' => (float) AgrinasTransfer::sum('nominal'),
        ];
        $kpi['agrinas_belum_disetor'] = $kpi['agrinas_tunai_omzet'] - $kpi['agrinas_total_setor'];

        // Grafik tren harian 14 hari terakhir (7 hari & 14 hari switcher di UI)
        $trendStart = $nowTz->copy()->subDays(13)->startOfDay();
        $recent14Sales = Sale::where('tanggal_transaksi', '>=', $trendStart->toDateTimeString())
            ->orderBy('tanggal_transaksi')
            ->get(['id', 'tanggal_transaksi', 'total_grand', 'total_agrinas', 'total_umkm']);

        $salesByDay = $recent14Sales->groupBy(fn (Sale $s) => Carbon::parse($s->tanggal_transaksi)->timezone($tz)->toDateString());
        $dayShortMap = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $trend14Days = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = $nowTz->copy()->subDays($i);
            $dStr = $d->toDateString();
            $dayGroup = $salesByDay->get($dStr, collect());
            $omz = (float) $dayGroup->sum('total_grand');
            $agr = (float) $dayGroup->sum('total_agrinas');
            $umk = (float) $dayGroup->sum('total_umkm');
            $trend14Days[] = [
                'date' => $dStr,
                'short' => ($dayShortMap[$d->dayOfWeek] ?? '') . ' ' . $d->format('d'),
                'full_date' => format_tanggal_id($dStr),
                'omzet' => $omz,
                'omzet_rp' => rupiah($omz),
                'agrinas' => $agr,
                'agrinas_rp' => rupiah($agr),
                'umkm' => $umk,
                'umkm_rp' => rupiah($umk),
                'trx_count' => $dayGroup->count(),
                'is_today' => $dStr === $today,
            ];
        }

        // Shift aktif saat ini
        $activeShift = ShiftReconciliation::with('opener')
            ->where('status', 'open')
            ->latest('tanggal')
            ->first();

        // Ringkasan Presensi Hari Ini
        $totalActiveEmployees = Employee::where('is_active', true)->count();
        $todayAttendances = Attendance::with('user')
            ->whereDate('tanggal', $today)
            ->orderBy('waktu_absen')
            ->get();
        $presentUsersToday = $todayAttendances
            ->where('tipe', 'masuk')
            ->unique('user_id')
            ->values();
        $pulangCountToday = $todayAttendances
            ->where('tipe', 'pulang')
            ->unique('user_id')
            ->count();

        $attendanceSummary = [
            'total_employees' => $totalActiveEmployees,
            'hadir_count' => $presentUsersToday->count(),
            'pulang_count' => $pulangCountToday,
            'names' => $presentUsersToday->take(5)->map(fn ($a) => $a->user?->name ?? 'Pegawai')->values(),
        ];

        // Ringkasan Master Produk & Konsumen/Warga
        $masterSummary = [
            'products_active' => Product::where('is_active', true)->count(),
            'customers_total' => Customer::where('is_active', true)->count(),
            'warga_desa' => Customer::where('is_active', true)->where('asal_wilayah', 'Warga Desa')->count(),
            'anggota' => Customer::where('is_active', true)->where('is_anggota_koperasi', true)->count(),
            'petani' => Customer::where('is_active', true)->where('is_petani_erdkk', true)->count(),
        ];

        // Buku Tamu Hari Ini & Agenda Terdekat (7 hari ke depan)
        $guestTodayCount = Schema::hasTable('guest_books')
            ? GuestBook::whereDate('visit_date', $today)->count()
            : 0;
        $upcomingAgendas = Schema::hasTable('operational_agendas')
            ? OperationalAgenda::whereDate('start_date', '>=', $today)
                ->whereDate('start_date', '<=', $nowTz->copy()->addDays(7)->toDateString())
                ->orderBy('start_date')
                ->orderBy('start_time')
                ->take(4)
                ->get()
            : collect();

        $gasBalances = GasCylinderBalance::orderBy('ukuran_gas')->get();
        $stokKritisList = Product::with('unit')->where('is_active', true)->whereColumn('stok_jual', '<=', 'stok_kritis')->take(5)->get();
        $expiredBatches = ProductBatch::with(['product.unit', 'supplier'])
            ->where('qty_sisa', '>', 0)
            ->whereNotNull('expired_date')
            ->whereDate('expired_date', '<=', $cutoff)
            ->orderBy('expired_date')
            ->take(6)
            ->get();

        $topCustomers = Customer::select(
            'customers.id',
            'customers.nama_lengkap',
            'customers.asal_wilayah',
            'customers.rt',
            'customers.rw',
            'customers.is_anggota_koperasi'
        )
            ->join('sales', 'sales.customer_id', '=', 'customers.id')
            ->whereMonth('sales.tanggal_transaksi', $nowTz->month)
            ->whereYear('sales.tanggal_transaksi', $nowTz->year)
            ->groupBy(
                'customers.id',
                'customers.nama_lengkap',
                'customers.asal_wilayah',
                'customers.rt',
                'customers.rw',
                'customers.is_anggota_koperasi'
            )
            ->selectRaw('COUNT(sales.id) as trx_count, SUM(sales.total_grand) as total_belanja')
            ->orderByDesc('total_belanja')
            ->take(5)
            ->get();

        $recentSales = Sale::with(['customer', 'cashier'])->latest('tanggal_transaksi')->take(6)->get();
        $recentStbs = Stb::with(['supplier', 'receiver'])->latest('tanggal_terima')->take(6)->get();
        $recentAudits = AuditLog::with('user')->latest('created_at')->take(5)->get();
        $recentPresences = Attendance::with('user')->latest('waktu_absen')->take(5)->get();
        $recentGuestBooks = Schema::hasTable('guest_books')
            ? GuestBook::latest('visit_date')->latest('visit_time')->take(5)->get()
            : collect();

        $galleryPhotos = GalleryPhoto::where('is_active', true)->orderBy('urutan')->orderByDesc('id')->get();

        $socials = array_filter([
            'Instagram' => kdkmp_setting('social_instagram'),
            'TikTok' => kdkmp_setting('social_tiktok'),
            'Facebook' => kdkmp_setting('social_facebook'),
            'YouTube' => kdkmp_setting('social_youtube'),
            'WhatsApp' => kdkmp_setting('social_whatsapp'),
            'Website' => kdkmp_setting('social_website'),
        ]);

        return view('dashboard.index', compact(
            'kpi',
            'todayPayments',
            'monthPayments',
            'trend14Days',
            'activeShift',
            'attendanceSummary',
            'masterSummary',
            'guestTodayCount',
            'upcomingAgendas',
            'gasBalances',
            'stokKritisList',
            'expiredBatches',
            'topCustomers',
            'recentSales',
            'recentStbs',
            'recentAudits',
            'recentPresences',
            'recentGuestBooks',
            'galleryPhotos',
            'socials'
        ));
    }
}

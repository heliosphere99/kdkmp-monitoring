<?php

namespace App\Http\Controllers;

use App\Models\AgrinasTransfer;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\GalleryPhoto;
use App\Models\GasCylinderBalance;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\Stb;
use App\Services\SalesAnalyticsService;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(SalesAnalyticsService $analytics)
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $threshold = max(1, (int) kdkmp_setting('expired_threshold_days', 30));
        $nowTz = now($tz);
        $today = $nowTz->toDateString();
        $cutoff = $nowTz->copy()->addDays($threshold)->toDateString();

        $salesToday = Sale::with(['items.product', 'paymentMethod'])->whereDate('tanggal_transaksi', $today)->get();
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

        $kpi = [
            'omzet_today' => (float) $salesToday->sum('total_grand'),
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

        $gasBalances = GasCylinderBalance::orderBy('ukuran_gas')->get();
        $stokKritisList = Product::with('unit')->where('is_active', true)->whereColumn('stok_jual', '<=', 'stok_kritis')->take(5)->get();
        $expiredBatches = ProductBatch::with(['product.unit', 'supplier'])
            ->where('qty_sisa', '>', 0)
            ->whereNotNull('expired_date')
            ->whereDate('expired_date', '<=', $cutoff)
            ->orderBy('expired_date')
            ->take(6)
            ->get();

        $topCustomers = Customer::select('customers.id', 'customers.nama_lengkap', 'customers.asal_wilayah', 'customers.is_anggota_koperasi')
            ->join('sales', 'sales.customer_id', '=', 'customers.id')
            ->whereMonth('sales.tanggal_transaksi', now()->month)
            ->whereYear('sales.tanggal_transaksi', now()->year)
            ->groupBy('customers.id', 'customers.nama_lengkap', 'customers.asal_wilayah', 'customers.is_anggota_koperasi')
            ->selectRaw('COUNT(sales.id) as trx_count, SUM(sales.total_grand) as total_belanja')
            ->orderByDesc('total_belanja')
            ->take(5)
            ->get();

        $recentSales = Sale::with(['customer', 'cashier'])->latest('tanggal_transaksi')->take(5)->get();
        $recentStbs = Stb::with(['supplier', 'receiver'])->latest('tanggal_terima')->take(5)->get();
        $recentAudits = AuditLog::with('user')->latest('created_at')->take(5)->get();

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
            'gasBalances',
            'stokKritisList',
            'expiredBatches',
            'topCustomers',
            'recentSales',
            'recentStbs',
            'recentAudits',
            'galleryPhotos',
            'socials'
        ));
    }
}

<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Attendance;
use App\Models\CoopDocument;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\ExternalReport;
use App\Models\GalleryPhoto;
use App\Models\GasCirculationLog;
use App\Models\GasCylinderBalance;
use App\Models\GuestBook;
use App\Models\Letter;
use App\Models\NoteAccount;
use App\Models\OperationalAgenda;
use App\Models\OperationalExpense;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\Sale;
use App\Models\SarprasAsset;
use App\Models\SarprasCategory;
use App\Models\SarprasFuelLog;
use App\Models\SarprasIncident;
use App\Models\ShiftReconciliation;
use App\Models\Stb;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\TiktokContent;
use App\Models\Umkm;
use App\Models\UmkmChallenge;
use App\Models\UmkmClassification;
use App\Models\UmkmPartnershipType;
use App\Models\User;
use App\Models\UtilityAccount;
use App\Models\UtilityLog;
use App\Models\VisitLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DataResetService
{
    public const PRODUCTION_ACTIVE_THRESHOLD = 10;

    public const CONFIRM_FRESH = 'KOPERASI BARU';

    public const CONFIRM_TRANSACTIONS = 'NOLKAN TRANSAKSI';

    public const CONFIRM_SETTINGS = 'HAPUS SETTING';

    /**
     * Tabel yang dikosongkan total untuk instalasi koperasi baru.
     * Mempertahankan: users, employees, units, payment_methods, expense_categories, product_categories,
     * module_permissions, wa_templates, store_schedules, app_settings,
     * database_backups, app_updates, user_sessions, user_activity_logs,
     * umkm_classifications, umkm_partnership_types, umkm_challenges, sarpras_categories.
     */
    private const FRESH_TRUNCATE_TABLES = [
        'sale_items',
        'sales',
        'shift_reconciliations',
        'agrinas_transfers',
        'agrinas_bank_accounts',
        'stb_items',
        'qc_inspections',
        'qc_retur_to_sale_logs',
        'returns',
        'product_batches',
        'stbs',
        'gas_circulation_logs',
        'gas_cylinder_balances',
        'stock_movements',
        'rack_items',
        'racks',
        'product_price_histories',
        'products',
        'suppliers',
        'customers',
        'umkms',
        'sarpras_fuel_logs',
        'utility_logs',
        'sarpras_handover_items',
        'sarpras_handovers',
        'sarpras_incidents',
        'sarpras_assets',
        'utility_accounts',
        'operational_expenses',
        'visit_logs',
        'guest_books',
        'attendances',
        'operational_agendas',
        'gallery_photos',
        'tiktok_contents',
        'coop_documents',
        'letters',
        'external_reports',
        'notes_accounts',
        'portal_banners',
        'portal_articles',
        'portal_infographics',
        'portal_downloads',
        'portal_testimonials',
        'portal_structures',
        'portal_faqs',
        'portal_feedbacks',
        'store_holidays',
        'employee_day_offs',
        'audit_logs',
    ];

    /**
     * Tabel transaksi & operasional yang dihapus saat hanya mereset transaksi uji coba.
     * Mempertahankan: products (katalog), suppliers, customers, racks, units,
     * users, employees, dan app_settings.
     */
    private const TRANSACTIONS_TRUNCATE_TABLES = [
        'sale_items',
        'sales',
        'shift_reconciliations',
        'agrinas_transfers',
        'stb_items',
        'qc_inspections',
        'qc_retur_to_sale_logs',
        'returns',
        'product_batches',
        'stbs',
        'gas_circulation_logs',
        'stock_movements',
        'sarpras_fuel_logs',
        'utility_logs',
        'sarpras_handover_items',
        'sarpras_handovers',
        'sarpras_incidents',
        'operational_expenses',
        'visit_logs',
        'guest_books',
        'attendances',
        'operational_agendas',
        'audit_logs',
    ];

    public function __construct(private DynamicConfigService $configService)
    {
    }

    /**
     * Hitung statistik volume data operasional aktif & rincian per kartu reset.
     *
     * @return array<string, mixed>
     */
    public function getOverviewMetrics(): array
    {
        $totalSales = Schema::hasTable('sales') ? Sale::count() : 0;
        $totalStb = Schema::hasTable('stbs') ? Stb::count() : 0;
        $totalGas = Schema::hasTable('gas_circulation_logs') ? GasCirculationLog::count() : 0;
        $totalOperationalRecords = $totalSales + $totalStb + $totalGas;
        $isProductionActive = $totalOperationalRecords >= self::PRODUCTION_ACTIVE_THRESHOLD;

        $productsCount = Schema::hasTable('products') ? Product::count() : 0;
        $suppliersCount = Schema::hasTable('suppliers') ? Supplier::count() : 0;
        $customersCount = Schema::hasTable('customers') ? Customer::count() : 0;
        $umkmsCount = Schema::hasTable('umkms') ? Umkm::count() : 0;
        $racksCount = Schema::hasTable('racks') ? Rack::count() : 0;
        $batchesCount = Schema::hasTable('product_batches') ? ProductBatch::count() : 0;
        $movementsCount = Schema::hasTable('stock_movements') ? StockMovement::count() : 0;
        $shiftsCount = Schema::hasTable('shift_reconciliations') ? ShiftReconciliation::count() : 0;
        $expensesCount = Schema::hasTable('operational_expenses') ? OperationalExpense::count() : 0;
        $visitsCount = Schema::hasTable('visit_logs') ? VisitLog::count() : 0;
        $guestBooksCount = Schema::hasTable('guest_books') ? GuestBook::count() : 0;
        $attendancesCount = Schema::hasTable('attendances') ? Attendance::count() : 0;
        $agendasCount = Schema::hasTable('operational_agendas') ? OperationalAgenda::count() : 0;
        $portalCount = (Schema::hasTable('gallery_photos') ? GalleryPhoto::count() : 0)
            + (Schema::hasTable('tiktok_contents') ? TiktokContent::count() : 0)
            + (Schema::hasTable('coop_documents') ? CoopDocument::count() : 0)
            + (Schema::hasTable('letters') ? Letter::count() : 0)
            + (Schema::hasTable('external_reports') ? ExternalReport::count() : 0)
            + (Schema::hasTable('portal_banners') ? DB::table('portal_banners')->count() : 0)
            + (Schema::hasTable('portal_articles') ? DB::table('portal_articles')->count() : 0)
            + (Schema::hasTable('portal_infographics') ? DB::table('portal_infographics')->count() : 0)
            + (Schema::hasTable('portal_downloads') ? DB::table('portal_downloads')->count() : 0)
            + (Schema::hasTable('portal_testimonials') ? DB::table('portal_testimonials')->count() : 0)
            + (Schema::hasTable('portal_structures') ? DB::table('portal_structures')->count() : 0)
            + (Schema::hasTable('portal_faqs') ? DB::table('portal_faqs')->count() : 0)
            + (Schema::hasTable('portal_feedbacks') ? DB::table('portal_feedbacks')->count() : 0);
        $notesAccountsCount = Schema::hasTable('notes_accounts') ? NoteAccount::count() : 0;
        $sarprasCategoriesCount = Schema::hasTable('sarpras_categories') ? SarprasCategory::count() : 0;
        $sarprasAssetsCount = Schema::hasTable('sarpras_assets') ? SarprasAsset::count() : 0;
        $utilityAccountsCount = Schema::hasTable('utility_accounts') ? UtilityAccount::count() : 0;
        $sarprasIncidentsCount = Schema::hasTable('sarpras_incidents') ? SarprasIncident::count() : 0;
        $sarprasHandoversCount = Schema::hasTable('sarpras_handovers') ? DB::table('sarpras_handovers')->count() : 0;
        $utilityLogsCount = Schema::hasTable('utility_logs') ? UtilityLog::count() : 0;
        $sarprasFuelLogsCount = Schema::hasTable('sarpras_fuel_logs') ? SarprasFuelLog::count() : 0;
        $sarprasLogsCount = $sarprasIncidentsCount + $sarprasHandoversCount + $utilityLogsCount + $sarprasFuelLogsCount;

        $trxCardTotal = $totalSales + $totalStb + $totalGas + $shiftsCount + $batchesCount
            + $movementsCount + $expensesCount + $visitsCount + $guestBooksCount
            + $attendancesCount + $agendasCount + $sarprasLogsCount;

        $freshCardTotal = $trxCardTotal + $productsCount + $suppliersCount + $customersCount + $umkmsCount
            + $racksCount + $portalCount + $notesAccountsCount + $sarprasAssetsCount + $utilityAccountsCount;

        $settings = $this->configService->all();
        $configuredIdentityCount = collect([
            'gerai_name',
            'badan_hukum',
            'alamat_gerai',
            'telepon_wa',
            'kop_surat_header',
            'telegram_bot_token',
            'telegram_chat_id',
        ])->filter(fn (string $k) => trim((string) ($settings[$k] ?? '')) !== '')->count();

        $usersCount = Schema::hasTable('users') ? User::count() : 0;
        $employeesCount = Schema::hasTable('employees') ? Employee::count() : 0;
        $categoriesCount = Schema::hasTable('product_categories')
            ? ProductCategory::count()
            : count(Product::CATEGORIES);
        $umkmRefCount = (Schema::hasTable('umkm_classifications') ? UmkmClassification::count() : 0)
            + (Schema::hasTable('umkm_partnership_types') ? UmkmPartnershipType::count() : 0)
            + (Schema::hasTable('umkm_challenges') ? UmkmChallenge::count() : 0);

        return [
            'total_sales' => $totalSales,
            'total_stb' => $totalStb,
            'total_gas_circulations' => $totalGas,
            'total_operational_records' => $totalOperationalRecords,
            'is_production_active' => $isProductionActive,
            'threshold' => self::PRODUCTION_ACTIVE_THRESHOLD,
            'counts' => [
                'fresh_total' => $freshCardTotal,
                'trx_total' => $trxCardTotal,
                'products' => $productsCount,
                'suppliers' => $suppliersCount,
                'customers' => $customersCount,
                'umkms' => $umkmsCount,
                'racks' => $racksCount,
                'movements' => $movementsCount,
                'guest_books' => $guestBooksCount,
                'attendances' => $attendancesCount,
                'agendas' => $agendasCount,
                'portal' => $portalCount,
                'notes_accounts' => $notesAccountsCount,
                'sarpras_categories' => $sarprasCategoriesCount,
                'sarpras_assets' => $sarprasAssetsCount,
                'utility_accounts' => $utilityAccountsCount,
                'sarpras_logs' => $sarprasLogsCount,
                'sarpras_incidents' => $sarprasIncidentsCount,
                'utility_logs' => $utilityLogsCount,
                'sarpras_fuel_logs' => $sarprasFuelLogsCount,
                'settings_filled' => $configuredIdentityCount,
                'users' => $usersCount,
                'employees' => $employeesCount,
                'categories' => $categoriesCount,
                'umkm_references' => $umkmRefCount,
            ],
            'settings_preview' => [
                'gerai_name' => trim((string) ($settings['gerai_name'] ?? '')) ?: '(Kosong)',
                'telegram_configured' => trim((string) ($settings['telegram_bot_token'] ?? '')) !== ''
                    && trim((string) ($settings['telegram_chat_id'] ?? '')) !== '',
            ],
        ];
    }

    /**
     * Kartu 1: Bersihkan total data produk/transaksi/mitra/warga/konten untuk koperasi baru.
     *
     * @return array{cleared_tables: int, deleted_rows: int}
     */
    public function resetForFreshCooperative(User $actor): array
    {
        $summary = $this->truncateTablesSafely(self::FRESH_TRUNCATE_TABLES);

        // Hapus file fisik banner portal di public/uploads/banners/
        $bannerDir = public_path('uploads/banners');
        if (is_dir($bannerDir)) {
            foreach (scandir($bannerDir) ?: [] as $entry) {
                if (in_array($entry, ['.', '..', '.htaccess', '.gitignore'], true)) {
                    continue;
                }
                $abs = $bannerDir.DIRECTORY_SEPARATOR.$entry;
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }

        // Kembalikan saklar Portal Publik ke OFF dan bersihkan konten profil koperasi lama
        $this->configService->setMany([
            'enable_public_portal' => '0',
            'portal_show_public_stock' => '1',
            'portal_history_html' => '',
            'portal_vision' => '',
            'portal_mission' => '',
        ], 'portal');
        $this->configService->applyRuntimeConfig();

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'show_on_public_portal')) {
            $empReset = ['show_on_public_portal' => false];
            if (Schema::hasColumn('employees', 'public_portal_sort_order')) {
                $empReset['public_portal_sort_order'] = 0;
            }
            DB::table('employees')->update($empReset);
        }

        ActivityLogger::log(
            'RESET_DATA',
            'Pengaturan',
            "Menjalankan Reset Total Koperasi Baru ({$summary['deleted_rows']} baris dibersihkan dari {$summary['cleared_tables']} tabel termasuk Data UMKM Desa & seluruh konten Portal Publik; SDM, Kategori Barang, Referensi UMKM & Pengaturan dasar dipertahankan)",
            $actor
        );

        return $summary;
    }

    /**
     * Kartu 2: Hapus riwayat transaksi & operasional serta nolkan seluruh stok barang & tabung gas.
     *
     * @return array{cleared_tables: int, deleted_rows: int, zeroed_products: int}
     */
    public function resetTransactionsAndZeroStocks(User $actor): array
    {
        $summary = $this->truncateTablesSafely(self::TRANSACTIONS_TRUNCATE_TABLES);

        $zeroedProducts = 0;
        if (Schema::hasTable('products')) {
            $zeroedProducts = DB::table('products')->update([
                'stok_gudang' => 0,
                'stok_jual' => 0,
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('gas_cylinder_balances')) {
            DB::table('gas_cylinder_balances')->update([
                'isi_layak_jual' => 0,
                'kosong_layak_tukar' => 0,
                'tabung_rusak' => 0,
                'updated_at' => now(),
            ]);
        }

        ActivityLogger::log(
            'RESET_DATA',
            'Pengaturan',
            "Menjalankan Reset Transaksi & Nolkan Stok ({$summary['deleted_rows']} baris transaksi dibersihkan, {$zeroedProducts} produk di-nol-kan)",
            $actor
        );

        return [
            'cleared_tables' => $summary['cleared_tables'],
            'deleted_rows' => $summary['deleted_rows'],
            'zeroed_products' => $zeroedProducts,
        ];
    }

    /**
     * Kartu 3: Reset pengaturan identitas koperasi, kop surat/struk, dan koneksi Telegram ke nilai kosong.
     */
    public function resetIdentityAndTelegramSettings(User $actor): int
    {
        $keysToClear = [
            'gerai_name' => '',
            'badan_hukum' => '',
            'alamat_gerai' => '',
            'gerai_provinsi_kode' => '',
            'gerai_provinsi_nama' => '',
            'gerai_kabupaten_kode' => '',
            'gerai_kabupaten_nama' => '',
            'gerai_kecamatan_kode' => '',
            'gerai_kecamatan_nama' => '',
            'gerai_kelurahan_kode' => '',
            'gerai_kelurahan_nama' => '',
            'telepon_wa' => '',
            'kop_surat_header' => '',
            'kop_surat_footer' => '',
            'social_instagram' => '',
            'social_tiktok' => '',
            'social_facebook' => '',
            'social_youtube' => '',
            'social_whatsapp' => '',
            'social_website' => '',
            'logo_utama' => '',
            'logo_kop_kiri' => '',
            'logo_kop_kanan' => '',
            'agrinas_account_number' => '',
            'telegram_bot_token' => '',
            'telegram_chat_id' => '',
            'smtp_host' => '',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_email' => '',
            'smtp_from_name' => '',
            'gemini_api_key' => '',
            'gemini_model' => 'gemini-2.5-flash',
            'ai_enabled' => '0',
            'ai_quota_exhausted_until' => '',
            'ai_daily_request_count' => '0',
            'ai_daily_request_date' => '',
            'gemini_models_cache' => '[]',
            'ai_usage_logs' => '{}',
        ];

        $this->configService->setMany($keysToClear, 'reset');
        Cache::forget(DynamicConfigService::CACHE_KEY);

        ActivityLogger::log(
            'RESET_DATA',
            'Pengaturan',
            'Mereset pengaturan identitas koperasi, kop surat, dan Token/Chat ID Telegram ke nilai kosong',
            $actor
        );

        return count($keysToClear);
    }

    /**
     * Kosongkan tabel secara aman lintas MySQL/MariaDB & SQLite.
     * Tidak memanggil API Telegram deleteMessage sehingga arsip foto lama aman di Telegram Cloud.
     *
     * @param  array<int, string>  $tables
     * @return array{cleared_tables: int, deleted_rows: int}
     */
    private function truncateTablesSafely(array $tables): array
    {
        $driver = strtolower((string) DB::getDriverName());
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);
        $clearedTables = 0;
        $deletedRows = 0;

        if ($isMysql) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        }
        Schema::disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $count = (int) DB::table($table)->count();
                DB::table($table)->truncate();
                $deletedRows += $count;
                $clearedTables++;
            }
        } finally {
            Schema::enableForeignKeyConstraints();
            if ($isMysql) {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        }

        return [
            'cleared_tables' => $clearedTables,
            'deleted_rows' => $deletedRows,
        ];
    }
}

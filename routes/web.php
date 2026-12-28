<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgrinasBankAccountController;
use App\Http\Controllers\AiIdentityScanController;
use App\Http\Controllers\AppUpdateController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExternalReportController;
use App\Http\Controllers\GeminiSettingsController;
use App\Http\Controllers\GuestBookController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\KopSuratController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\MasterAiProductController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\MasterImportExportController;
use App\Http\Controllers\MasterKtpKkScanController;
use App\Http\Controllers\NoteAccountController;
use App\Http\Controllers\OperasionalController;
use App\Http\Controllers\PortalAdminController;
use App\Http\Controllers\PortalArticleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicAgrinasDepositController;
use App\Http\Controllers\PublicPortalController;
use App\Http\Controllers\PublicSarprasHandoverController;
use App\Http\Controllers\PublicSarprasIncidentController;
use App\Http\Controllers\PublicStbShareController;
use App\Http\Controllers\PublicUmkmRegistrationController;
use App\Http\Controllers\QcGudangController;
use App\Http\Controllers\RackController;
use App\Http\Controllers\RackDisplayController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResetDataController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SarprasController;
use App\Http\Controllers\SdmController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StorageTelegramController;
use App\Http\Controllers\StbController;
use App\Http\Controllers\StbImportExportController;
use App\Http\Controllers\StockHistoryController;
use App\Http\Controllers\SubsidyCheckController;
use App\Http\Controllers\TelegramProxyController;
use App\Http\Controllers\TiktokAnalyticsController;
use App\Http\Controllers\UmkmController;
use App\Http\Controllers\WilayahController;
use Illuminate\Support\Facades\Route;

// Web Auto-Installer (otomatis terkunci mati setelah installed.lock dibuat)
Route::prefix('install')->middleware('installed.redirect')->group(function () {
    Route::get('/', [InstallController::class, 'index'])->name('install.index');
    Route::post('/database', [InstallController::class, 'saveDatabase'])->name('install.database');
    Route::post('/manager', [InstallController::class, 'createManager'])->name('install.manager');
});

// Halaman Home & Buku Tamu (Status-Aware Portal OFF vs ON; tetap dicegat EnsureInstalled bila belum terinstal)
Route::get('/', [GuestBookController::class, 'home'])->name('home');
Route::get('/buku-tamu/foto/{fileId}', [GuestBookController::class, 'photo'])->name('buku-tamu.foto');

// Rute Portal Publik (Aktif hanya jika Saklar enable_public_portal = ON; jika OFF otomatis redirect ke /login atau /dashboard)
Route::middleware('portal.active')->group(function () {
    Route::get('/tentang', [PublicPortalController::class, 'about'])->name('portal.public.about');
    Route::get('/stok', [PublicPortalController::class, 'stock'])->name('portal.public.stock');
    Route::get('/artikel', [PublicPortalController::class, 'articles'])->name('portal.public.articles');
    Route::get('/artikel/{slug}', [PublicPortalController::class, 'showArticle'])->name('portal.public.article.show');
    Route::get('/infografis', [PublicPortalController::class, 'infographics'])->name('portal.public.infographics');
    Route::get('/unduhan', [PublicPortalController::class, 'downloads'])->name('portal.public.downloads');
    Route::get('/buku-tamu', [GuestBookController::class, 'publicPage'])->middleware('auth')->name('buku-tamu.index');
    Route::post('/kritik-saran', [PublicPortalController::class, 'storeFeedback'])->name('portal.public.feedback.store');
});

// Proxy Media & Unduhan Portal Publik (Telegram Cloud — Published untuk umum / Draft untuk admin login)
Route::get('/portal/media/karyawan/{employee}', [PublicPortalController::class, 'employeePhoto'])
    ->name('portal.media.employee');
Route::get('/portal/media/{fileId}', [PublicPortalController::class, 'media'])
    ->where('fileId', '[A-Za-z0-9_-]+')
    ->name('portal.media');
Route::get('/download/telegram/{fileId}', [PublicPortalController::class, 'downloadDocument'])
    ->where('fileId', '[A-Za-z0-9_-]+')
    ->name('portal.download.telegram');

// Link Publik Aman Berbasis Token UUID untuk Laporan Penerimaan STB & Hasil QC Droping
// Formulir Pendaftaran Mandiri UMKM Bertoken (tanpa Turnstile: token + masa aktif + throttle terpisah + honeypot)
Route::get('/daftar-umkm/{token}', [PublicUmkmRegistrationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1,umkm-public-view')
    ->name('umkm.public.form');
Route::post('/daftar-umkm/{token}', [PublicUmkmRegistrationController::class, 'store'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:6,1,umkm-public-submit')
    ->name('umkm.public.store');

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/bukti-stb/{token}', [PublicStbShareController::class, 'showStb'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.stb.show');
    Route::get('/bukti-stb/{token}/pdf', [PublicStbShareController::class, 'stbPdf'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.stb.pdf');
    Route::get('/bukti-stb/{token}/foto/{photo}', [PublicStbShareController::class, 'stbPhoto'])
        ->where(['token' => '[A-Za-z0-9-]+', 'photo' => '[0-9]+'])
        ->name('public.stb.photo');

    Route::get('/bukti-qc/{token}', [PublicStbShareController::class, 'showQc'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.qc.show');
    Route::get('/bukti-qc/{token}/pdf', [PublicStbShareController::class, 'qcPdf'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.qc.pdf');
    Route::get('/bukti-qc/{token}/foto/{photo}', [PublicStbShareController::class, 'qcPhoto'])
        ->where(['token' => '[A-Za-z0-9-]+', 'photo' => '[0-9]+'])
        ->name('public.qc.photo');

    Route::get('/bukti-kejadian/{token}', [PublicSarprasIncidentController::class, 'show'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.incident.show');
    Route::get('/bukti-kejadian/{token}/pdf', [PublicSarprasIncidentController::class, 'pdf'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.incident.pdf');
    Route::get('/bukti-kejadian/{token}/foto/{photo}', [PublicSarprasIncidentController::class, 'photo'])
        ->where(['token' => '[A-Za-z0-9-]+', 'photo' => '[A-Za-z0-9_-]+'])
        ->name('public.incident.photo');

    Route::get('/bukti-penerimaan-sarpras/{token}', [PublicSarprasHandoverController::class, 'show'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.sarpras-handover.show');
    Route::get('/bukti-penerimaan-sarpras/{token}/pdf', [PublicSarprasHandoverController::class, 'pdf'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.sarpras-handover.pdf');
    Route::get('/bukti-penerimaan-sarpras/{token}/foto/{photo}', [PublicSarprasHandoverController::class, 'photo'])
        ->where(['token' => '[A-Za-z0-9-]+', 'photo' => '[0-9]+'])
        ->name('public.sarpras-handover.photo');

    Route::get('/bukti-setoran-agrinas/{token}', [PublicAgrinasDepositController::class, 'show'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.agrinas-deposit.show');
    Route::get('/bukti-setoran-agrinas/{token}/pdf', [PublicAgrinasDepositController::class, 'pdf'])
        ->where('token', '[A-Za-z0-9-]+')
        ->name('public.agrinas-deposit.pdf');
    Route::get('/bukti-setoran-agrinas/{token}/file/{docKey}', [PublicAgrinasDepositController::class, 'file'])
        ->where(['token' => '[A-Za-z0-9-]+', 'docKey' => '[A-Za-z0-9_-]+'])
        ->name('public.agrinas-deposit.file');
});

// Maintenance Bypass
Route::get('/maintenance-bypass/{token}', [AuthController::class, 'maintenanceBypass'])->name('maintenance.bypass');

// Autentikasi (Tanpa /register publik)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // Rate limiter berlapis custom (Username+IP & IP) dikelola dinamis di AuthController::login()
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    // Rate limiter berlapis custom (Email+IP & IP) + Turnstile dikelola dinamis di AuthController::sendResetLink()
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Profil Akun Pengguna (Avatar lokal aman tanpa storage:link, data kepegawaian read-only)
    Route::prefix('profil')->group(function () {
        Route::get('/', [ProfileController::class, 'index'])->name('profil.index');
        Route::put('/', [ProfileController::class, 'update'])->name('profil.update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('profil.password.update');
        Route::delete('/avatar', [ProfileController::class, 'deleteAvatar'])->name('profil.avatar.destroy');
        Route::get('/avatar/{filename}', [ProfileController::class, 'showAvatar'])->name('profil.avatar.show');
    });
    Route::post('/ai/scan-ktp-kk', [AiIdentityScanController::class, 'scan'])->middleware('throttle:30,1')->name('ai.scan-ktp-kk');
    Route::post('/session/heartbeat', [AuthController::class, 'heartbeat'])->name('session.heartbeat');
    Route::post('/session/{userSession}/force-logout', [AuthController::class, 'forceLogoutSession'])->name('session.force-logout');
    // Quick Customer dari modul Penjualan atau Master Konsumen (guard gabungan di controller)
    Route::post('/master/konsumen', [MasterDataController::class, 'storeCustomer'])->name('master.konsumen.store');

    // Eksklusif Manajer: Log Aktivitas & Audit Sesi User + Cetak PDF
    Route::middleware('manager')->prefix('log-aktivitas')->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])->name('log-aktivitas.index');
        Route::post('/sync', [ActivityLogController::class, 'syncHistory'])->name('log-aktivitas.sync');
        Route::get('/cetak-pdf', [ActivityLogController::class, 'exportPdf'])->name('log-aktivitas.pdf');
    });

    // Buku Tamu: Pengisian & Pengelolaan Khusus Pengguna Login (Tambah, Edit, Hapus & Cetak A4)
    Route::post('/buku-tamu', [GuestBookController::class, 'store'])->middleware('throttle:10,1')->name('buku-tamu.store');
    Route::put('/buku-tamu/{guestBook}', [GuestBookController::class, 'update'])->name('buku-tamu.update');
    Route::delete('/buku-tamu/{guestBook}', [GuestBookController::class, 'destroy'])->name('buku-tamu.destroy');
    Route::get('/buku-tamu/cetak', [GuestBookController::class, 'printA4'])->name('buku-tamu.print');

    // API Wilayah Indonesia (proxy & cache api.kodewilayah.web.id)
    Route::prefix('wilayah')->group(function () {
        Route::get('/provinces', [WilayahController::class, 'provinces'])->name('wilayah.provinces');
        Route::get('/regencies-all', [WilayahController::class, 'allRegencies'])->name('wilayah.regencies-all');
        Route::get('/regencies/{provinceCode}', [WilayahController::class, 'regencies'])->name('wilayah.regencies');
        Route::get('/districts/{regencyCode}', [WilayahController::class, 'districts'])->name('wilayah.districts');
        Route::get('/villages/{districtCode}', [WilayahController::class, 'villages'])->name('wilayah.villages');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('module:dashboard,can_view')->name('dashboard');

    // Cek Kuota Komoditas Subsidi (Murni Read-Only — RBAC dicek di controller)
    Route::prefix('cek-subsidi')->group(function () {
        Route::get('/', [SubsidyCheckController::class, 'index'])->name('cek-subsidi.index');
        Route::get('/cari-warga', [SubsidyCheckController::class, 'searchCustomers'])->name('cek-subsidi.search');
        Route::get('/riwayat/{rule}/{customer}', [SubsidyCheckController::class, 'history'])->name('cek-subsidi.history');
        Route::get('/aturan', [SubsidyCheckController::class, 'rules'])->name('cek-subsidi.rules');
        Route::post('/aturan', [SubsidyCheckController::class, 'storeRule'])->name('cek-subsidi.rules.store');
        Route::put('/aturan/{rule}', [SubsidyCheckController::class, 'updateRule'])->name('cek-subsidi.rules.update');
        Route::post('/aturan/{rule}/toggle', [SubsidyCheckController::class, 'toggleRule'])->name('cek-subsidi.rules.toggle');
        Route::delete('/aturan/{rule}', [SubsidyCheckController::class, 'destroyRule'])->name('cek-subsidi.rules.destroy');
    });

    // Panduan & SOP Penggunaan Aplikasi (tersedia untuk seluruh pengguna login + Cetak PDF A4 Kop Surat)
    Route::prefix('panduan')->group(function () {
        Route::get('/', [GuideController::class, 'index'])->name('panduan.index');
        Route::get('/cetak-pdf', [GuideController::class, 'exportPdf'])->name('panduan.pdf');
        Route::get('/gemini-ai', [GuideController::class, 'geminiGuide'])
            ->middleware('manager')
            ->name('panduan.gemini');
    });

    // Absensi GPS & Papan Kehadiran
    Route::get('/absensi', [AttendanceController::class, 'index'])->middleware('module:absensi,can_view')->name('absensi.index');
    Route::post('/absensi', [AttendanceController::class, 'store'])->middleware('module:absensi,can_create')->name('absensi.store');
    Route::get('/absensi/media/{fileId}', [AttendanceController::class, 'media'])->name('absensi.media');
    Route::get('/papan-kehadiran', [AttendanceController::class, 'board'])->middleware('module:absensi,can_view')->name('absensi.board');

    // Kepegawaian / SDM
    Route::prefix('sdm')->middleware('module:sdm,can_view')->group(function () {
        Route::get('/', [SdmController::class, 'index'])->name('sdm.index');
        Route::post('/', [SdmController::class, 'store'])->middleware('module:sdm,can_create')->name('sdm.store');
        Route::put('/{employee}', [SdmController::class, 'update'])->middleware('module:sdm,can_edit')->name('sdm.update');
        Route::delete('/{employee}', [SdmController::class, 'destroy'])->middleware('module:sdm,can_delete')->name('sdm.destroy');
        Route::post('/{employee}/reveal', [SdmController::class, 'revealNik'])->name('sdm.reveal');
        Route::get('/wilayah-proxy', [SdmController::class, 'proxyWilayah'])->name('sdm.wilayah');
    });

    // Master Data
    Route::prefix('master')->middleware('module:master,can_view')->group(function () {
        Route::get('/', [MasterDataController::class, 'index'])->name('master.index');
        Route::match(['get', 'post'], '/produk/label-rak', [MasterDataController::class, 'shelfLabels'])->name('master.produk.label-rak');
        Route::post('/produk/scan-ai', [MasterAiProductController::class, 'scan'])->middleware(['module:master,can_create', 'throttle:30,1'])->name('master.produk.scan-ai');
        Route::post('/produk/scan-ai/commit', [MasterAiProductController::class, 'commit'])->middleware(['module:master,can_create', 'throttle:30,1'])->name('master.produk.scan-ai.commit');
        Route::post('/produk', [MasterDataController::class, 'storeProduct'])->middleware('module:master,can_create')->name('master.produk.store');
        Route::post('/produk/bulk-destroy', [MasterDataController::class, 'bulkDestroyProducts'])->middleware('module:master,can_delete')->name('master.produk.bulk-destroy');
        Route::put('/produk/{product}', [MasterDataController::class, 'updateProduct'])->middleware('module:master,can_edit')->name('master.produk.update');
        Route::post('/produk/{product}/koreksi-stok', [MasterDataController::class, 'adjustProductStock'])->middleware('module:master,can_edit')->name('master.produk.koreksi-stok');
        Route::delete('/produk/{product}', [MasterDataController::class, 'destroyProduct'])->middleware('module:master,can_delete')->name('master.produk.destroy');

        Route::post('/satuan', [MasterDataController::class, 'storeUnit'])->middleware('module:master,can_create')->name('master.satuan.store');
        Route::put('/satuan/{unit}', [MasterDataController::class, 'updateUnit'])->middleware('module:master,can_edit')->name('master.satuan.update');
        Route::delete('/satuan/{unit}', [MasterDataController::class, 'destroyUnit'])->middleware('module:master,can_delete')->name('master.satuan.destroy');

        Route::post('/penyalur', [MasterDataController::class, 'storeSupplier'])->middleware('module:master,can_create')->name('master.penyalur.store');
        Route::put('/penyalur/{supplier}', [MasterDataController::class, 'updateSupplier'])->middleware('module:master,can_edit')->name('master.penyalur.update');
        Route::delete('/penyalur/{supplier}', [MasterDataController::class, 'destroySupplier'])->middleware('module:master,can_delete')->name('master.penyalur.destroy');

        Route::get('/konsumen/cetak', [MasterDataController::class, 'printCustomersA4'])->middleware('module:master,can_export')->name('master.konsumen.print');
        Route::post('/konsumen/scan-parse', [MasterKtpKkScanController::class, 'parseAndMatch'])->middleware(['module:master,can_create', 'throttle:30,1'])->name('master.konsumen.scan.parse');
        Route::post('/konsumen/scan-match', [MasterKtpKkScanController::class, 'matchSingle'])->middleware(['module:master,can_create', 'throttle:60,1'])->name('master.konsumen.scan.match');
        Route::post('/konsumen/scan-save', [MasterKtpKkScanController::class, 'saveSingle'])->middleware('module:master,can_create')->name('master.konsumen.scan.save');
        Route::post('/konsumen/bulk-destroy', [MasterDataController::class, 'bulkDestroyCustomers'])->middleware('module:master,can_delete')->name('master.konsumen.bulk-destroy');
        Route::put('/konsumen/{customer}', [MasterDataController::class, 'updateCustomer'])->middleware('module:master,can_edit')->name('master.konsumen.update');
        Route::delete('/konsumen/{customer}', [MasterDataController::class, 'destroyCustomer'])->middleware('module:master,can_delete')->name('master.konsumen.destroy');
        Route::post('/konsumen/{customer}/reveal', [MasterDataController::class, 'revealCustomerSensitive'])->middleware('throttle:30,1')->name('master.konsumen.reveal');

        Route::post('/pembayaran', [MasterDataController::class, 'storePaymentMethod'])->middleware('module:master,can_create')->name('master.pembayaran.store');
        Route::put('/pembayaran/{paymentMethod}', [MasterDataController::class, 'updatePaymentMethod'])->middleware('module:master,can_edit')->name('master.pembayaran.update');
        Route::delete('/pembayaran/{paymentMethod}', [MasterDataController::class, 'destroyPaymentMethod'])->middleware('module:master,can_delete')->name('master.pembayaran.destroy');

        // Export, Template & 2-Stage Import Excel (.xlsx) untuk Master Barang & Warga
        Route::get('/export/{type}', [MasterImportExportController::class, 'export'])->middleware('module:master,can_export')->name('master.export');
        Route::get('/template/{type}', [MasterImportExportController::class, 'template'])->name('master.template');
        Route::post('/import/{type}/preview', [MasterImportExportController::class, 'preview'])->middleware('module:master,can_create')->name('master.import.preview');
        Route::post('/import/{type}/commit', [MasterImportExportController::class, 'commit'])->middleware('module:master,can_create')->name('master.import.commit');
        Route::get('/import/log/{filename}', [MasterImportExportController::class, 'downloadLog'])->name('master.import.log');

        Route::post('/kategori-pengeluaran', [MasterDataController::class, 'storeExpenseCategory'])->middleware('module:master,can_create')->name('master.kategori-pengeluaran.store');
        Route::delete('/kategori-pengeluaran/{expenseCategory}', [MasterDataController::class, 'destroyExpenseCategory'])->middleware('module:master,can_delete')->name('master.kategori-pengeluaran.destroy');

        Route::post('/kategori-produk', [MasterDataController::class, 'storeProductCategory'])->middleware('module:master,can_create')->name('master.kategori-produk.store');
        Route::put('/kategori-produk/{productCategory}', [MasterDataController::class, 'updateProductCategory'])->middleware('module:master,can_edit')->name('master.kategori-produk.update');
        Route::delete('/kategori-produk/{productCategory}', [MasterDataController::class, 'destroyProductCategory'])->middleware('module:master,can_delete')->name('master.kategori-produk.destroy');
    });

    // Manajemen Rak & Susunan Barang Display (Stock Opname Helper)
    Route::prefix('rak')->middleware('module:rak,can_view')->group(function () {
        Route::get('/', [RackController::class, 'index'])->name('rak.index');
        Route::post('/', [RackController::class, 'store'])->middleware('module:rak,can_create')->name('rak.store');
        Route::put('/{rack}', [RackController::class, 'update'])->middleware('module:rak,can_edit')->name('rak.update');
        Route::delete('/{rack}', [RackController::class, 'destroy'])->middleware('module:rak,can_delete')->name('rak.destroy');

        Route::get('/display', [RackDisplayController::class, 'index'])->name('rak.display.index');
        Route::post('/display', [RackDisplayController::class, 'store'])->middleware('module:rak,can_create')->name('rak.display.store');
        Route::put('/display/{rackItem}', [RackDisplayController::class, 'update'])->middleware('module:rak,can_edit')->name('rak.display.update');
        Route::delete('/display/{rackItem}', [RackDisplayController::class, 'destroy'])->middleware('module:rak,can_delete')->name('rak.display.destroy');
        Route::get('/display/cetak', [RackDisplayController::class, 'printA4'])->middleware('module:rak,can_export')->name('rak.display.print');
        Route::get('/display/excel', [RackDisplayController::class, 'exportExcel'])->middleware('module:rak,can_export')->name('rak.display.excel');
        Route::post('/display/stock-opname/{product}', [RackDisplayController::class, 'saveStockOpname'])->middleware('module:rak,can_edit')->name('rak.display.opname.store');
        Route::get('/display/stock-opname/cetak', [RackDisplayController::class, 'printStockOpnameA4'])->middleware('module:rak,can_export')->name('rak.display.opname.print');
        Route::get('/display/stock-opname/excel', [RackDisplayController::class, 'exportStockOpnameExcel'])->middleware('module:rak,can_export')->name('rak.display.opname.excel');
    });

    // Penerimaan Barang / STB
    Route::prefix('stb')->middleware('module:stb,can_view')->group(function () {
        Route::get('/', [StbController::class, 'index'])->name('stb.index');
        Route::get('/create', [StbController::class, 'create'])->middleware('module:stb,can_create')->name('stb.create');
        Route::get('/export', [StbImportExportController::class, 'export'])->middleware('module:stb,can_export')->name('stb.export');
        Route::get('/template', [StbImportExportController::class, 'template'])->name('stb.template');
        Route::post('/import/preview', [StbImportExportController::class, 'preview'])->middleware('module:stb,can_create')->name('stb.import.preview');
        Route::post('/import/commit', [StbImportExportController::class, 'commit'])->middleware('module:stb,can_create')->name('stb.import.commit');
        Route::get('/import/log/{filename}', [StbImportExportController::class, 'downloadLog'])->name('stb.import.log');
        Route::post('/', [StbController::class, 'store'])->middleware('module:stb,can_create')->name('stb.store');
        Route::get('/{stb}/edit', [StbController::class, 'edit'])->middleware('module:stb,can_edit')->name('stb.edit');
        Route::put('/{stb}', [StbController::class, 'update'])->middleware('module:stb,can_edit')->name('stb.update');
        Route::delete('/{stb}', [StbController::class, 'destroy'])->middleware('module:stb,can_delete')->name('stb.destroy');
        Route::get('/{stb}/pdf', [StbController::class, 'pdf'])->name('stb.pdf');
        Route::post('/{stb}/share', [StbController::class, 'saveShareLink'])->middleware('module:stb,can_edit')->name('stb.share.save');
        Route::delete('/{stb}/share', [StbController::class, 'revokeShareLink'])->middleware('module:stb,can_edit')->name('stb.share.revoke');
    });

    // QC Droping, Stok, Retur & Gas
    Route::prefix('qc-gudang')->middleware('module:qc_gudang,can_view')->group(function () {
        Route::get('/', [QcGudangController::class, 'index'])->name('qc.index');
        Route::post('/qc/{stb}', [QcGudangController::class, 'submitQc'])->middleware('module:qc_gudang,can_create')->name('qc.submit');
        Route::get('/qc/{stb}/pdf', [QcGudangController::class, 'qcReportPdf'])->name('qc.report.pdf');
        Route::get('/qc/{stb}/foto/{photo}', [QcGudangController::class, 'qcReportPhoto'])->where('photo', '[0-9]+')->name('qc.report.photo');
        Route::post('/qc/{stb}/share', [QcGudangController::class, 'saveQcShareLink'])->middleware('module:qc_gudang,can_edit')->name('qc.share.save');
        Route::delete('/qc/{stb}/share', [QcGudangController::class, 'revokeQcShareLink'])->middleware('module:qc_gudang,can_edit')->name('qc.share.revoke');
        Route::post('/transfer-display/{product}', [QcGudangController::class, 'transferDisplayStock'])->middleware('module:qc_gudang,can_edit')->name('qc.transfer-display');
        Route::post('/batches', [QcGudangController::class, 'storeBatch'])->middleware('module:qc_gudang,can_create')->name('qc.batches.store');
        Route::put('/batches/{batch}', [QcGudangController::class, 'updateBatch'])->middleware('module:qc_gudang,can_edit')->name('qc.batches.update');
        Route::delete('/batches/{batch}', [QcGudangController::class, 'destroyBatch'])->middleware('module:qc_gudang,can_delete')->name('qc.batches.destroy');
        Route::post('/batches/{batch}/retur', [QcGudangController::class, 'quickReturnFromBatch'])->middleware('module:qc_gudang,can_create')->name('qc.batches.retur');
        Route::get('/kadaluwarsa/export', [QcGudangController::class, 'exportExpiredBatches'])->middleware('module:qc_gudang,can_export')->name('qc.batches.export');
        Route::post('/retur', [QcGudangController::class, 'storeReturn'])->middleware('module:qc_gudang,can_create')->name('qc.retur.store');
        Route::post('/retur/{returnItem}/alihkan-jual', [QcGudangController::class, 'reallocateReturnToSale'])->middleware('module:qc_gudang,can_edit')->name('qc.retur.reallocate');
        Route::post('/retur/log-alih/{log}/batal', [QcGudangController::class, 'cancelReallocateReturn'])->middleware('module:qc_gudang,can_edit')->name('qc.retur.reallocate.cancel');
        Route::post('/retur/{returnItem}/resolve', [QcGudangController::class, 'resolveReturn'])->middleware('module:qc_gudang,can_edit')->name('qc.retur.resolve');
        Route::get('/retur/{returnItem}/pdf', [QcGudangController::class, 'returnPdf'])->name('qc.retur.pdf');
        Route::post('/gas-opname', [QcGudangController::class, 'submitGasOpname'])->middleware('module:qc_gudang,can_create')->name('qc.gas.opname');
    });

    // Riwayat Keluar Masuk Barang
    Route::prefix('riwayat-barang')->middleware('module:riwayat_barang,can_view')->group(function () {
        Route::get('/', [StockHistoryController::class, 'index'])->name('riwayat-barang.index');
        Route::get('/export', [StockHistoryController::class, 'export'])->middleware('module:riwayat_barang,can_export')->name('riwayat-barang.export');
        Route::get('/{product}/history', [StockHistoryController::class, 'history'])->name('riwayat-barang.history');
    });

    // Penjualan, Tutup Shift & Setoran Agrinas
    Route::prefix('penjualan')->middleware('module:penjualan,can_view')->group(function () {
        Route::get('/', [SalesController::class, 'index'])->name('penjualan.index');
        Route::post('/scan-struk-ai', [SalesController::class, 'scanReceiptAi'])->middleware(['module:penjualan,can_create', 'throttle:30,1'])->name('penjualan.scan-struk-ai');
        Route::post('/', [SalesController::class, 'storeSale'])->middleware('module:penjualan,can_create')->name('penjualan.store');
        Route::put('/{sale}', [SalesController::class, 'updateSale'])->middleware('module:penjualan,can_edit')->name('penjualan.update');
        Route::delete('/{sale}', [SalesController::class, 'destroySale'])->middleware('module:penjualan,can_delete')->name('penjualan.destroy');
        Route::post('/buka-shift', [SalesController::class, 'openShift'])->middleware('module:penjualan,can_create')->name('penjualan.shift.open');
        Route::post('/tutup-shift', [SalesController::class, 'closeShift'])->middleware('module:penjualan,can_create')->name('penjualan.shift.close');
        Route::get('/shift/{shift}/cetak', [SalesController::class, 'shiftSalesPrint'])->name('penjualan.shift.print');
        Route::get('/riwayat-konsumen/cetak', [SalesController::class, 'printCustomerHistory'])->name('penjualan.konsumen.print');
        Route::get('/penjualan-barang/cetak', [SalesController::class, 'printProductSales'])->name('penjualan.barang.print');
        Route::get('/penjualan-barang/excel', [SalesController::class, 'exportProductSalesExcel'])->name('penjualan.barang.excel');
        Route::get('/statistik/cetak', [SalesController::class, 'printSalesStatistics'])->name('penjualan.statistik.print');
        Route::get('/statistik/excel', [SalesController::class, 'exportSalesStatisticsExcel'])->name('penjualan.statistik.excel');
        Route::get('/{sale}/struk', [SalesController::class, 'saleReceipt'])->name('penjualan.struk');
        Route::get('/{sale}/nota-pdf', [SalesController::class, 'salePdf'])->name('penjualan.nota-pdf');
        Route::post('/{sale}/bukti', [SalesController::class, 'uploadProof'])->middleware('module:penjualan,can_create')->name('penjualan.proof.upload');
        Route::get('/{sale}/bukti/{proofId}', [SalesController::class, 'streamProof'])->name('penjualan.proof.stream');
        Route::delete('/{sale}/bukti/{proofId}', [SalesController::class, 'deleteProof'])->middleware('module:penjualan,can_delete')->name('penjualan.proof.delete');

        Route::post('/agrinas-transfer/verify-ai', [SalesController::class, 'verifyAgrinasAi'])->middleware(['module:penjualan,can_create', 'throttle:30,1'])->name('penjualan.agrinas.verify-ai');
        Route::post('/setoran-agrinas/verify-ai', [SalesController::class, 'verifyAgrinasAi'])->middleware(['module:penjualan,can_create', 'throttle:30,1'])->name('penjualan.setoran-agrinas.verify-ai');
        Route::get('/setoran-agrinas/{transfer}/pdf', [SalesController::class, 'agrinasDepositPdf'])->name('penjualan.agrinas.deposit.pdf');
        Route::get('/setoran-agrinas/{transfer}/file/{docKey}', [SalesController::class, 'agrinasDepositFile'])
            ->where('docKey', '[A-Za-z0-9_-]+')
            ->name('penjualan.agrinas.file');
        Route::post('/agrinas-transfer/{transfer}/share', [SalesController::class, 'saveAgrinasShareLink'])->middleware('module:penjualan,can_edit')->name('penjualan.agrinas.share.save');
        Route::delete('/agrinas-transfer/{transfer}/share', [SalesController::class, 'revokeAgrinasShareLink'])->middleware('module:penjualan,can_edit')->name('penjualan.agrinas.share.revoke');

        // Master Rekening Tujuan Agrinas (AJAX CRUD)
        Route::prefix('rekening-agrinas')->name('penjualan.rekening-agrinas.')->group(function () {
            Route::get('/', [AgrinasBankAccountController::class, 'index'])->name('index');
            Route::post('/', [AgrinasBankAccountController::class, 'store'])->middleware('module:penjualan,can_create')->name('store');
            Route::put('/{account}', [AgrinasBankAccountController::class, 'update'])->middleware('module:penjualan,can_edit')->name('update');
            Route::post('/{account}/toggle', [AgrinasBankAccountController::class, 'toggleActive'])->middleware('module:penjualan,can_edit')->name('toggle');
            Route::post('/{account}/default', [AgrinasBankAccountController::class, 'setDefault'])->middleware('module:penjualan,can_edit')->name('default');
            Route::delete('/{account}', [AgrinasBankAccountController::class, 'destroy'])->middleware('module:penjualan,can_delete')->name('destroy');
        });

        Route::post('/agrinas-transfer', [SalesController::class, 'storeAgrinasTransfer'])->middleware('module:penjualan,can_create')->name('penjualan.agrinas.store');
        Route::put('/agrinas-transfer/{transfer}', [SalesController::class, 'updateAgrinasTransfer'])->middleware('module:penjualan,can_edit')->name('penjualan.agrinas.update');
        Route::post('/agrinas-transfer/{transfer}/verify', [SalesController::class, 'verifyAgrinasTransfer'])->name('penjualan.agrinas.verify');
        Route::delete('/agrinas-transfer/{transfer}', [SalesController::class, 'destroyAgrinasTransfer'])->middleware('module:penjualan,can_delete')->name('penjualan.agrinas.destroy');
        Route::get('/agrinas-transfer/pdf', [SalesController::class, 'exportAgrinasPdf'])->name('penjualan.agrinas.pdf');
        Route::get('/agrinas-transfer/excel', [SalesController::class, 'exportAgrinasExcel'])->name('penjualan.agrinas.excel');
    });

    // Operasional & Kemitraan
    Route::prefix('operasional')->middleware('module:operasional,can_view')->group(function () {
        Route::get('/', [OperasionalController::class, 'index'])->name('operasional.index');
        Route::post('/pengeluaran', [OperasionalController::class, 'storeExpense'])->middleware('module:operasional,can_create')->name('operasional.pengeluaran.store');
        Route::get('/pengeluaran/{expense}/pdf', [OperasionalController::class, 'expensePdf'])->name('operasional.pengeluaran.pdf');
        Route::get('/pengeluaran/{expense}/foto/{type}/{photo}', [OperasionalController::class, 'expensePhoto'])
            ->whereIn('type', ['nota', 'reimburse'])
            ->where('photo', '[0-9]+')
            ->name('operasional.pengeluaran.foto');
        Route::put('/pengeluaran/{expense}', [OperasionalController::class, 'updateExpense'])->middleware('module:operasional,can_edit')->name('operasional.pengeluaran.update');
        Route::delete('/pengeluaran/{expense}', [OperasionalController::class, 'destroyExpense'])->middleware('module:operasional,can_delete')->name('operasional.pengeluaran.destroy');
        Route::post('/kunjungan', [OperasionalController::class, 'storeVisit'])->middleware('module:operasional,can_create')->name('operasional.kunjungan.store');
        Route::put('/kunjungan/{visit}', [OperasionalController::class, 'updateVisit'])->middleware('module:operasional,can_edit')->name('operasional.kunjungan.update');
        Route::delete('/kunjungan/{visit}', [OperasionalController::class, 'destroyVisit'])->middleware('module:operasional,can_delete')->name('operasional.kunjungan.destroy');
    });

    // SARPRAS & Utilitas (4 Tab: Aset + Kategori, Kejadian/Kerusakan/Bencana, Listrik/Wi-Fi/Air, BBM Kendaraan)
    Route::prefix('sarpras')->middleware('module:sarpras,can_view')->name('sarpras.')->group(function () {
        Route::get('/', [SarprasController::class, 'index'])->name('index');

        Route::post('/kategori', [SarprasController::class, 'storeCategory'])->middleware('module:sarpras,can_create')->name('kategori.store');
        Route::put('/kategori/{category}', [SarprasController::class, 'updateCategory'])->middleware('module:sarpras,can_edit')->name('kategori.update');
        Route::delete('/kategori/{category}', [SarprasController::class, 'destroyCategory'])->middleware('module:sarpras,can_delete')->name('kategori.destroy');

        Route::get('/aset/export', [SarprasController::class, 'exportAssets'])->middleware('module:sarpras,can_export')->name('aset.export');
        Route::get('/aset/template', [SarprasController::class, 'downloadAssetTemplate'])->middleware('module:sarpras,can_create')->name('aset.template');
        Route::get('/aset/template-kemenkop', [SarprasController::class, 'downloadKemenkopTemplate'])->middleware('module:sarpras,can_create')->name('aset.template-kemenkop');
        Route::post('/aset/import/preview', [SarprasController::class, 'previewAssetImport'])->middleware('module:sarpras,can_create')->name('aset.import.preview');
        Route::post('/aset/import/commit', [SarprasController::class, 'commitAssetImport'])->middleware('module:sarpras,can_create')->name('aset.import.commit');
        Route::get('/aset/import/log/{filename}', [SarprasController::class, 'downloadImportLog'])->name('aset.import.log');
        Route::post('/aset/bulk-destroy', [SarprasController::class, 'bulkDestroyAssets'])->middleware('module:sarpras,can_delete')->name('aset.bulk-destroy');

        Route::post('/aset', [SarprasController::class, 'storeAsset'])->middleware('module:sarpras,can_create')->name('aset.store');
        Route::put('/aset/{asset}', [SarprasController::class, 'updateAsset'])->middleware('module:sarpras,can_edit')->name('aset.update');
        Route::delete('/aset/{asset}', [SarprasController::class, 'destroyAsset'])->middleware('module:sarpras,can_delete')->name('aset.destroy');

        Route::post('/kejadian', [SarprasController::class, 'storeIncident'])->middleware('module:sarpras,can_create')->name('kejadian.store');
        Route::put('/kejadian/{incident}', [SarprasController::class, 'updateIncident'])->middleware('module:sarpras,can_edit')->name('kejadian.update');
        Route::delete('/kejadian/{incident}', [SarprasController::class, 'destroyIncident'])->middleware('module:sarpras,can_delete')->name('kejadian.destroy');
        Route::get('/kejadian/{incident}/pdf', [SarprasController::class, 'incidentPdf'])->name('kejadian.pdf');
        Route::get('/kejadian/{incident}/foto/{photo}', [SarprasController::class, 'incidentPhoto'])
            ->where('photo', '[A-Za-z0-9_-]+')
            ->name('kejadian.photo');
        Route::post('/kejadian/{incident}/share', [SarprasController::class, 'saveIncidentShareLink'])->middleware('module:sarpras,can_edit')->name('kejadian.share.save');
        Route::delete('/kejadian/{incident}/share', [SarprasController::class, 'revokeIncidentShareLink'])->middleware('module:sarpras,can_edit')->name('kejadian.share.revoke');

        Route::post('/utilitas/akun', [SarprasController::class, 'storeUtilityAccount'])->middleware('module:sarpras,can_create')->name('utilitas.akun.store');
        Route::put('/utilitas/akun/{account}', [SarprasController::class, 'updateUtilityAccount'])->middleware('module:sarpras,can_edit')->name('utilitas.akun.update');
        Route::delete('/utilitas/akun/{account}', [SarprasController::class, 'destroyUtilityAccount'])->middleware('module:sarpras,can_delete')->name('utilitas.akun.destroy');

        Route::post('/utilitas/log', [SarprasController::class, 'storeUtilityLog'])->middleware('module:sarpras,can_create')->name('utilitas.log.store');
        Route::put('/utilitas/log/{utilityLog}', [SarprasController::class, 'updateUtilityLog'])->middleware('module:sarpras,can_edit')->name('utilitas.log.update');
        Route::delete('/utilitas/log/{utilityLog}', [SarprasController::class, 'destroyUtilityLog'])->middleware('module:sarpras,can_delete')->name('utilitas.log.destroy');

        Route::post('/bbm', [SarprasController::class, 'storeFuelLog'])->middleware('module:sarpras,can_create')->name('bbm.store');
        Route::put('/bbm/{fuelLog}', [SarprasController::class, 'updateFuelLog'])->middleware('module:sarpras,can_edit')->name('bbm.update');
        Route::delete('/bbm/{fuelLog}', [SarprasController::class, 'destroyFuelLog'])->middleware('module:sarpras,can_delete')->name('bbm.destroy');

        Route::post('/penerimaan', [SarprasController::class, 'storeHandover'])->middleware('module:sarpras,can_create')->name('penerimaan.store');
        Route::put('/penerimaan/{handover}', [SarprasController::class, 'updateHandover'])->middleware('module:sarpras,can_edit')->name('penerimaan.update');
        Route::delete('/penerimaan/{handover}', [SarprasController::class, 'destroyHandover'])->middleware('module:sarpras,can_delete')->name('penerimaan.destroy');
        Route::get('/penerimaan/{handover}/pdf', [SarprasController::class, 'handoverPdf'])->name('penerimaan.pdf');
        Route::get('/penerimaan/{handover}/foto/{photo}', [SarprasController::class, 'handoverPhoto'])
            ->where('photo', '[0-9]+')
            ->name('penerimaan.photo');
        Route::post('/penerimaan/{handover}/share', [SarprasController::class, 'saveHandoverShareLink'])->middleware('module:sarpras,can_edit')->name('penerimaan.share.save');
        Route::delete('/penerimaan/{handover}/share', [SarprasController::class, 'revokeHandoverShareLink'])->middleware('module:sarpras,can_edit')->name('penerimaan.share.revoke');
    });

    // Pendataan & Kemitraan UMKM Desa
    Route::prefix('umkm')->middleware('module:umkm,can_view')->name('umkm.')->group(function () {
        Route::get('/', [UmkmController::class, 'index'])->name('index');
        Route::get('/foto/{fileId}', [UmkmController::class, 'photo'])->name('foto');
        Route::get('/export', [UmkmController::class, 'exportExcel'])->middleware('module:umkm,can_export')->name('export');
        Route::get('/template', [UmkmController::class, 'templateExcel'])->name('template');
        Route::get('/pdf', [UmkmController::class, 'exportPdf'])->middleware('module:umkm,can_export')->name('pdf');
        Route::get('/blangko-pdf', [UmkmController::class, 'blangkoPdf'])->name('blangko.pdf');
        Route::post('/invite-links', [UmkmController::class, 'storeInviteLink'])->middleware('module:umkm,can_create')->name('invite.store');
        Route::post('/invite-links/{link}/revoke', [UmkmController::class, 'revokeInviteLink'])->middleware('module:umkm,can_edit')->name('invite.revoke');
        Route::post('/import/preview', [UmkmController::class, 'previewImport'])->middleware('module:umkm,can_create')->name('import.preview');
        Route::post('/import/commit', [UmkmController::class, 'commitImport'])->middleware('module:umkm,can_create')->name('import.commit');
        Route::get('/import/log/{filename}', [UmkmController::class, 'downloadImportLog'])->name('import.log');

        Route::post('/referensi/{type}', [UmkmController::class, 'storeReference'])->middleware('module:umkm,can_create')->name('referensi.store');
        Route::put('/referensi/{type}/{id}', [UmkmController::class, 'updateReference'])->middleware('module:umkm,can_edit')->name('referensi.update');
        Route::delete('/referensi/{type}/{id}', [UmkmController::class, 'destroyReference'])->middleware('module:umkm,can_delete')->name('referensi.destroy');

        Route::post('/', [UmkmController::class, 'store'])->middleware('module:umkm,can_create')->name('store');
        Route::post('/{umkm}/sync-supplier', [UmkmController::class, 'syncToSupplier'])->middleware('module:umkm,can_create')->name('sync-supplier');
        Route::get('/{umkm}/cetak-pdf', [UmkmController::class, 'cetakPdf'])->name('cetak.pdf');
        Route::post('/{umkm}/verify', [UmkmController::class, 'verifySubmission'])->middleware('module:umkm,can_edit')->name('verify');
        Route::put('/{umkm}', [UmkmController::class, 'update'])->middleware('module:umkm,can_edit')->name('update');
        Route::delete('/{umkm}/foto/{photoId}', [UmkmController::class, 'destroyPhoto'])->middleware('module:umkm,can_edit')->name('foto.destroy');
        Route::delete('/{umkm}', [UmkmController::class, 'destroy'])->middleware('module:umkm,can_delete')->name('destroy');
    });

    // Kalender Operasional & Agenda Terpadu
    Route::prefix('kalender')->middleware('module:kalender,can_view')->group(function () {
        Route::get('/', [CalendarController::class, 'index'])->name('kalender.index');
        Route::get('/events', [CalendarController::class, 'events'])->name('kalender.events');
        Route::post('/', [CalendarController::class, 'store'])->middleware('module:kalender,can_create')->name('kalender.store');
        Route::put('/{agenda}', [CalendarController::class, 'update'])->middleware('module:kalender,can_edit')->name('kalender.update');
        Route::delete('/{agenda}', [CalendarController::class, 'destroy'])->middleware('module:kalender,can_delete')->name('kalender.destroy');
    });

    // Arsip Dokumen Penting Koperasi
    Route::prefix('dokumen')->middleware('module:dokumen,can_view')->group(function () {
        Route::get('/', [DocumentController::class, 'index'])->name('dokumen.index');
        Route::post('/', [DocumentController::class, 'store'])->middleware('module:dokumen,can_create')->name('dokumen.store');
        Route::get('/{document}/download', [DocumentController::class, 'download'])->name('dokumen.download');
        Route::delete('/{document}', [DocumentController::class, 'destroy'])->middleware('module:dokumen,can_delete')->name('dokumen.destroy');
    });

    // Proxy Media Telegram Umum (Lampiran Gambar Catatan CKEditor)
    Route::get('/media/telegram/{fileId}', [NoteAccountController::class, 'media'])
        ->where('fileId', '[A-Za-z0-9_-]+')
        ->middleware('module:catatan_akun,can_view')
        ->name('media.telegram');

    // Catatan & Akun Portal Koperasi (CKEditor 5 + KaTeX LaTeX + Password Terenkripsi + Telegram Media + Cetak A4)
    Route::prefix('catatan-akun')->middleware('module:catatan_akun,can_view')->name('catatan-akun.')->group(function () {
        Route::get('/', [NoteAccountController::class, 'index'])->name('index');
        Route::get('/tambah', [NoteAccountController::class, 'create'])->middleware('module:catatan_akun,can_create')->name('create');
        Route::post('/upload-image', [NoteAccountController::class, 'uploadImage'])->name('upload-image');
        Route::post('/delete-image', [NoteAccountController::class, 'deleteImage'])->name('delete-image');
        Route::get('/{noteAccount}/edit', [NoteAccountController::class, 'edit'])->middleware('module:catatan_akun,can_edit')->name('edit');
        Route::get('/{noteAccount}/cetak', [NoteAccountController::class, 'print'])->name('print');
        Route::get('/{noteAccount}/detail', [NoteAccountController::class, 'detail'])->name('detail');
        Route::post('/{noteAccount}/reveal', [NoteAccountController::class, 'revealPassword'])->name('reveal');
        Route::post('/', [NoteAccountController::class, 'store'])->middleware('module:catatan_akun,can_create')->name('store');
        Route::put('/{noteAccount}', [NoteAccountController::class, 'update'])->middleware('module:catatan_akun,can_edit')->name('update');
        Route::delete('/{noteAccount}', [NoteAccountController::class, 'destroy'])->middleware('module:catatan_akun,can_delete')->name('destroy');
    });

    // Manajemen Portal & Beranda Publik (8 Sub-Menu di Sidebar Dropdown)
    Route::prefix('portal')->middleware('module:portal,can_view')->name('portal.')->group(function () {
        Route::post('/toggle-stok-publik', [PortalAdminController::class, 'togglePublicStock'])
            ->middleware('module:portal,can_edit')
            ->name('toggle-stock');

        // 1. Banner Beranda
        Route::get('/banner', [PortalAdminController::class, 'banners'])->name('banners.index');
        Route::post('/banner', [PortalAdminController::class, 'storeBanner'])->middleware('module:portal,can_create')->name('banners.store');
        Route::put('/banner/{banner}', [PortalAdminController::class, 'updateBanner'])->middleware('module:portal,can_edit')->name('banners.update');
        Route::post('/banner/{banner}/toggle', [PortalAdminController::class, 'toggleBannerStatus'])->middleware('module:portal,can_edit')->name('banners.toggle');
        Route::delete('/banner/{banner}', [PortalAdminController::class, 'destroyBanner'])->middleware('module:portal,can_delete')->name('banners.destroy');

        // 2. Artikel Publik
        Route::get('/artikel', [PortalArticleController::class, 'index'])->name('articles.index');
        Route::get('/artikel/tambah', [PortalArticleController::class, 'create'])->middleware('module:portal,can_create')->name('articles.create');
        Route::post('/artikel/upload-image', [PortalArticleController::class, 'uploadImage'])->name('articles.upload-image');
        Route::post('/artikel/delete-image', [PortalArticleController::class, 'deleteImage'])->name('articles.delete-image');
        Route::get('/artikel/{article}/edit', [PortalArticleController::class, 'edit'])->middleware('module:portal,can_edit')->name('articles.edit');
        Route::post('/artikel', [PortalArticleController::class, 'store'])->middleware('module:portal,can_create')->name('articles.store');
        Route::put('/artikel/{article}', [PortalArticleController::class, 'update'])->middleware('module:portal,can_edit')->name('articles.update');
        Route::post('/artikel/{article}/toggle', [PortalArticleController::class, 'toggleStatus'])->middleware('module:portal,can_edit')->name('articles.toggle');
        Route::delete('/artikel/{article}', [PortalArticleController::class, 'destroy'])->middleware('module:portal,can_delete')->name('articles.destroy');

        // 3. Infografis & Promo
        Route::get('/infografis', [PortalAdminController::class, 'infographics'])->name('infographics.index');
        Route::post('/infografis', [PortalAdminController::class, 'storeInfographic'])->middleware('module:portal,can_create')->name('infographics.store');
        Route::put('/infografis/{infographic}', [PortalAdminController::class, 'updateInfographic'])->middleware('module:portal,can_edit')->name('infographics.update');
        Route::post('/infografis/{infographic}/toggle', [PortalAdminController::class, 'toggleInfographicStatus'])->middleware('module:portal,can_edit')->name('infographics.toggle');
        Route::delete('/infografis/{infographic}', [PortalAdminController::class, 'destroyInfographic'])->middleware('module:portal,can_delete')->name('infographics.destroy');

        // 4. Pusat Unduhan
        Route::get('/unduhan', [PortalAdminController::class, 'downloads'])->name('downloads.index');
        Route::post('/unduhan', [PortalAdminController::class, 'storeDownload'])->middleware('module:portal,can_create')->name('downloads.store');
        Route::put('/unduhan/{download}', [PortalAdminController::class, 'updateDownload'])->middleware('module:portal,can_edit')->name('downloads.update');
        Route::post('/unduhan/{download}/toggle', [PortalAdminController::class, 'toggleDownloadStatus'])->middleware('module:portal,can_edit')->name('downloads.toggle');
        Route::delete('/unduhan/{download}', [PortalAdminController::class, 'destroyDownload'])->middleware('module:portal,can_delete')->name('downloads.destroy');

        // 5. Testimoni Warga & Mitra
        Route::get('/testimoni', [PortalAdminController::class, 'testimonials'])->name('testimonials.index');
        Route::post('/testimoni', [PortalAdminController::class, 'storeTestimonial'])->middleware('module:portal,can_create')->name('testimonials.store');
        Route::put('/testimoni/{testimonial}', [PortalAdminController::class, 'updateTestimonial'])->middleware('module:portal,can_edit')->name('testimonials.update');
        Route::post('/testimoni/{testimonial}/toggle', [PortalAdminController::class, 'toggleTestimonialStatus'])->middleware('module:portal,can_edit')->name('testimonials.toggle');
        Route::delete('/testimoni/{testimonial}', [PortalAdminController::class, 'destroyTestimonial'])->middleware('module:portal,can_delete')->name('testimonials.destroy');

        // 6. Profil, Tentang & Struktur
        Route::get('/tentang-struktur', [PortalAdminController::class, 'aboutAndStructure'])->name('about.index');
        Route::post('/tentang-struktur/profil', [PortalAdminController::class, 'saveAboutProfile'])->middleware('module:portal,can_edit')->name('about.profile.save');
        Route::post('/tentang-struktur/pegawai/{employee}/toggle', [PortalAdminController::class, 'toggleEmployeePortalVisibility'])->middleware('module:portal,can_edit')->name('about.employee-toggle');
        Route::post('/tentang-struktur/pegawai-urutan', [PortalAdminController::class, 'saveEmployeePortalOrder'])->middleware('module:portal,can_edit')->name('about.employee-order');
        Route::post('/tentang-struktur/struktur', [PortalAdminController::class, 'storeStructure'])->middleware('module:portal,can_create')->name('about.structure.store');
        Route::put('/tentang-struktur/struktur/{structure}', [PortalAdminController::class, 'updateStructure'])->middleware('module:portal,can_edit')->name('about.structure.update');
        Route::delete('/tentang-struktur/struktur/{structure}', [PortalAdminController::class, 'destroyStructure'])->middleware('module:portal,can_delete')->name('about.structure.destroy');

        // 7. Kelola FAQ
        Route::get('/faq', [PortalAdminController::class, 'faqs'])->name('faqs.index');
        Route::post('/faq', [PortalAdminController::class, 'storeFaq'])->middleware('module:portal,can_create')->name('faqs.store');
        Route::put('/faq/{faq}', [PortalAdminController::class, 'updateFaq'])->middleware('module:portal,can_edit')->name('faqs.update');
        Route::post('/faq/{faq}/toggle', [PortalAdminController::class, 'toggleFaqStatus'])->middleware('module:portal,can_edit')->name('faqs.toggle');
        Route::delete('/faq/{faq}', [PortalAdminController::class, 'destroyFaq'])->middleware('module:portal,can_delete')->name('faqs.destroy');

        // 8. Kritik & Saran Masuk
        Route::get('/kritik-saran', [PortalAdminController::class, 'feedbacks'])->name('feedbacks.index');
        Route::post('/kritik-saran/{feedback}/read', [PortalAdminController::class, 'markFeedbackRead'])->middleware('module:portal,can_edit')->name('feedbacks.read');
        Route::delete('/kritik-saran/{feedback}', [PortalAdminController::class, 'destroyFeedback'])->middleware('module:portal,can_delete')->name('feedbacks.destroy');
    });

    // Arsip Surat Masuk & Surat Keluar (Telegram Cloud Storage + Proxy Viewer)
    Route::prefix('surat')->middleware('module:surat,can_view')->group(function () {
        Route::get('/', [LetterController::class, 'index'])->name('surat.index');
        Route::post('/', [LetterController::class, 'store'])->middleware('module:surat,can_create')->name('surat.store');
        Route::put('/{letter}', [LetterController::class, 'update'])->middleware('module:surat,can_edit')->name('surat.update');
        Route::delete('/{letter}', [LetterController::class, 'destroy'])->middleware('module:surat,can_delete')->name('surat.destroy');
        Route::get('/cetak', [LetterController::class, 'printA4'])->middleware('module:surat,can_export')->name('surat.print');
        Route::get('/excel', [LetterController::class, 'exportExcel'])->middleware('module:surat,can_export')->name('surat.excel');

        Route::get('/media/{fileId}/view', [TelegramProxyController::class, 'view'])->name('surat.media.view');
        Route::get('/media/{fileId}/download', [TelegramProxyController::class, 'download'])->name('surat.media.download');
    });

    // Kop Surat Otomatis
    Route::prefix('kop-surat')->middleware('module:kop_surat,can_view')->group(function () {
        Route::get('/', [KopSuratController::class, 'index'])->name('kop-surat.index');
        Route::post('/settings', [KopSuratController::class, 'saveSettings'])->middleware('module:kop_surat,can_edit')->name('kop-surat.settings.save');
        Route::match(['get', 'post'], '/pdf', [KopSuratController::class, 'previewPdf'])->name('kop-surat.pdf');
    });

    // Laporan Terpadu & SHU
    Route::prefix('laporan')->middleware('module:laporan,can_view')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('laporan.index');
        Route::get('/pdf', [ReportController::class, 'exportPdf'])->name('laporan.pdf');
        Route::get('/subsidi/riwayat-cetak', [ReportController::class, 'printSubsidiCustomerHistory'])->name('laporan.subsidi.customer-print');
        Route::get('/sdm/{employee}/pdf', [ReportController::class, 'exportEmployeeAttendancePdf'])->name('laporan.sdm.employee.pdf');
        Route::get('/excel', [ReportController::class, 'exportExcel'])->name('laporan.excel');
    });

    // Laporan Eksternal (Portal Resmi & Spreadsheet Agrinas / Kodim / Pertamina / iPubers)
    Route::prefix('laporan-eksternal')->middleware('module:laporan_eksternal,can_view')->group(function () {
        Route::get('/', [ExternalReportController::class, 'index'])->name('laporan-eksternal.index');
        Route::post('/', [ExternalReportController::class, 'store'])->middleware('module:laporan_eksternal,can_create')->name('laporan-eksternal.store');
        Route::put('/{externalReport}', [ExternalReportController::class, 'update'])->middleware('module:laporan_eksternal,can_edit')->name('laporan-eksternal.update');
        Route::delete('/{externalReport}', [ExternalReportController::class, 'destroy'])->middleware('module:laporan_eksternal,can_delete')->name('laporan-eksternal.destroy');
    });

    // Analisis Konten TikTok (TikWM API + Statistik Engagement)
    Route::prefix('analisis-tiktok')->middleware('module:analisis_tiktok,can_view')->group(function () {
        Route::get('/', [TiktokAnalyticsController::class, 'index'])->name('analisis-tiktok.index');
        Route::post('/', [TiktokAnalyticsController::class, 'store'])->middleware('module:analisis_tiktok,can_create')->name('analisis-tiktok.store');
        Route::post('/manual', [TiktokAnalyticsController::class, 'storeManual'])->middleware('module:analisis_tiktok,can_create')->name('analisis-tiktok.store-manual');
        Route::post('/{tiktokContent}/refresh', [TiktokAnalyticsController::class, 'refreshSingle'])->middleware('module:analisis_tiktok,can_edit')->name('analisis-tiktok.refresh');
        Route::get('/{tiktokContent}/stream', [TiktokAnalyticsController::class, 'streamVideo'])->name('tiktok.stream');
        Route::delete('/{tiktokContent}', [TiktokAnalyticsController::class, 'destroy'])->middleware('module:analisis_tiktok,can_delete')->name('analisis-tiktok.destroy');
        Route::get('/cetak', [TiktokAnalyticsController::class, 'printA4'])->middleware('module:analisis_tiktok,can_export')->name('analisis-tiktok.print');
        Route::get('/excel', [TiktokAnalyticsController::class, 'exportExcel'])->middleware('module:analisis_tiktok,can_export')->name('analisis-tiktok.excel');
    });

    // Master Pengaturan Lengkap
    Route::prefix('pengaturan')->middleware('module:pengaturan,can_view')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('pengaturan.index');
        Route::post('/general', [SettingsController::class, 'saveGeneral'])->middleware('module:pengaturan,can_edit')->name('pengaturan.general');
        Route::post('/jadwal-gerai', [SettingsController::class, 'saveStoreSchedules'])->middleware('module:pengaturan,can_edit')->name('pengaturan.jadwal.save');
        Route::post('/libur-resmi', [SettingsController::class, 'storeHoliday'])->middleware('module:pengaturan,can_create')->name('pengaturan.libur.store');
        Route::delete('/libur-resmi/{holiday}', [SettingsController::class, 'destroyHoliday'])->middleware('module:pengaturan,can_delete')->name('pengaturan.libur.destroy');
        Route::post('/off-karyawan', [SettingsController::class, 'storeEmployeeOff'])->middleware('module:pengaturan,can_create')->name('pengaturan.off.store');
        Route::delete('/off-karyawan/{dayOff}', [SettingsController::class, 'destroyEmployeeOff'])->middleware('module:pengaturan,can_delete')->name('pengaturan.off.destroy');
        Route::post('/parse-polygon', [SettingsController::class, 'parsePolygon'])->middleware('module:pengaturan,can_edit')->name('pengaturan.parse-polygon');
        Route::post('/logo-galeri', [SettingsController::class, 'saveLogosAndGallery'])->middleware('module:pengaturan,can_edit')->name('pengaturan.logo-galeri');
        Route::delete('/logo/{slot}', [SettingsController::class, 'destroyLogo'])->middleware('module:pengaturan,can_delete')->name('pengaturan.logo.destroy');
        Route::delete('/galeri/{galleryPhoto}', [SettingsController::class, 'destroyGallery'])->middleware('module:pengaturan,can_delete')->name('pengaturan.galeri.destroy');
        Route::post('/wa-template', [SettingsController::class, 'storeWaTemplate'])->middleware('module:pengaturan,can_create')->name('pengaturan.wa.store');
        Route::put('/wa-template/{waTemplate}', [SettingsController::class, 'updateWaTemplate'])->middleware('module:pengaturan,can_edit')->name('pengaturan.wa.update');
        Route::delete('/wa-template/{waTemplate}', [SettingsController::class, 'destroyWaTemplate'])->middleware('module:pengaturan,can_delete')->name('pengaturan.wa.destroy');
            Route::post('/permissions', [SettingsController::class, 'savePermissions'])->middleware('manager')->name('pengaturan.permissions');
            Route::post('/turnstile', [SettingsController::class, 'saveTurnstile'])->middleware('manager')->name('pengaturan.turnstile.save');
            Route::post('/turnstile/test', [SettingsController::class, 'testTurnstile'])->middleware('manager')->name('pengaturan.turnstile.test');
        Route::post('/test-telegram', [SettingsController::class, 'testTelegram'])->middleware('module:pengaturan,can_edit')->name('pengaturan.test-telegram');
        Route::post('/test-email', [SettingsController::class, 'testEmail'])->middleware('module:pengaturan,can_edit')->name('pengaturan.test-email');
        Route::get('/backup-json', [SettingsController::class, 'downloadBackupJson'])->middleware('manager')->name('pengaturan.backup.json');
        Route::post('/restore-json', [SettingsController::class, 'restoreBackupJson'])->middleware('manager')->name('pengaturan.restore.json');
        Route::get('/backup-zip', [SettingsController::class, 'downloadUploadsZip'])->middleware('manager')->name('pengaturan.backup.zip');
        Route::post('/resync-telegram', [SettingsController::class, 'resyncFromTelegram'])->middleware('manager')->name('pengaturan.resync-telegram');

        // Eksklusif Manajer: Pembaruan Aplikasi via Paket ZIP & Cek Storage/Telegram
        Route::middleware('manager')->group(function () {
            Route::prefix('gemini-ai')->name('pengaturan.gemini-ai.')->group(function () {
                Route::get('/', [GeminiSettingsController::class, 'index'])->name('index');
                Route::post('/', [GeminiSettingsController::class, 'save'])->name('save');
                Route::post('/reveal', [GeminiSettingsController::class, 'revealKey'])->middleware('throttle:15,1')->name('reveal');
                Route::delete('/key', [GeminiSettingsController::class, 'deleteKey'])->name('delete-key');
                Route::post('/models', [GeminiSettingsController::class, 'syncModels'])->middleware('throttle:15,1')->name('models');
                Route::post('/test', [GeminiSettingsController::class, 'testConnection'])->middleware('throttle:15,1')->name('test');
                Route::post('/reactivate', [GeminiSettingsController::class, 'reactivate'])->name('reactivate');
            });

            Route::get('/update-app', [AppUpdateController::class, 'index'])->name('pengaturan.update-app.index');
            Route::post('/update-app', [AppUpdateController::class, 'store'])->name('pengaturan.update-app.store');
            Route::post('/update-app/init', [AppUpdateController::class, 'init'])->name('pengaturan.update-app.init');
            Route::post('/update-app/step', [AppUpdateController::class, 'step'])->name('pengaturan.update-app.step');
            Route::get('/update-app/log/{filename}/download', [AppUpdateController::class, 'downloadLog'])
                ->where('filename', '[A-Za-z0-9._-]+')
                ->name('pengaturan.update-app.log.download');

            Route::get('/storage-telegram', [StorageTelegramController::class, 'index'])->name('pengaturan.storage-telegram.index');
            Route::post('/storage-telegram/quota', [StorageTelegramController::class, 'saveQuota'])->name('pengaturan.storage-telegram.quota');
            Route::post('/storage-telegram/clear-cache', [StorageTelegramController::class, 'clearCache'])->name('pengaturan.storage-telegram.clear-cache');
            Route::post('/storage-telegram/clean-logs', [StorageTelegramController::class, 'cleanLogsAndTemp'])->name('pengaturan.storage-telegram.clean-logs');
            Route::post('/storage-telegram/test-message', [StorageTelegramController::class, 'testTelegramMessage'])->name('pengaturan.storage-telegram.test-message');
            Route::post('/storage-telegram/test-sql-backup', [StorageTelegramController::class, 'testSqlBackup'])->name('pengaturan.storage-telegram.test-sql-backup');
            Route::get('/storage-telegram/backup/{databaseBackup}/download', [StorageTelegramController::class, 'downloadBackup'])->name('pengaturan.storage-telegram.backup.download');
            Route::delete('/storage-telegram/backup/{databaseBackup}', [StorageTelegramController::class, 'destroyBackup'])->name('pengaturan.storage-telegram.backup.destroy');

            Route::prefix('reset-data')->name('pengaturan.reset-data.')->group(function () {
                Route::get('/', [ResetDataController::class, 'index'])->name('index');
                Route::get('/backup-download', [ResetDataController::class, 'downloadSqlBackup'])->name('backup-download');
                Route::post('/backup-telegram', [ResetDataController::class, 'sendSqlBackupTelegram'])->name('backup-telegram');
                Route::post('/fresh-cooperative', [ResetDataController::class, 'resetFreshCooperative'])->name('fresh');
                Route::post('/transactions-only', [ResetDataController::class, 'resetTransactionsOnly'])->name('transactions');
                Route::post('/settings', [ResetDataController::class, 'resetSettings'])->name('settings');
            });
        });
    });
});

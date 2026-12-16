<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DynamicConfigService;
use Illuminate\Http\Request;

class GuideController extends Controller
{
    public function index(DynamicConfigService $configService)
    {
        $settings = $configService->all();
        $geraiName = $settings['gerai_name'] ?: 'KDKMP Monitoring';
        $kabupatenKota = trim((string) ($settings['gerai_kabupaten_nama'] ?? ''))
            ?: (trim((string) ($settings['gerai_kecamatan_nama'] ?? '')) ?: 'Indonesia');

        return view('panduan.index', [
            'geraiName' => $geraiName,
            'kabupatenKota' => $kabupatenKota,
            'sections' => $this->guideSections($geraiName),
            'rolePlaybooks' => $this->rolePlaybooks(),
            'dailyChecklist' => $this->dailyAntiDiscrepancyChecklist(),
            'troubleshooting' => $this->troubleshootingItems(),
            'photoSpecs' => $this->portalPhotoSpecs(),
        ]);
    }

    public function exportPdf(Request $request, DynamicConfigService $configService)
    {
        $kopData = $configService->kopSuratWebData();
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $geraiName = $kopData['identitas']['gerai_name'] ?: 'KDKMP Monitoring';
        $kabupatenKota = $kopData['identitas']['kabupaten_kota'] ?? 'Indonesia';
        $managerName = User::where('role_jabatan', 'Manajer')->where('is_active', true)->orderBy('id')->value('name') ?: 'Manajer KDKMP';

        return view('panduan.pdf', array_merge($kopData, [
            'geraiName' => $geraiName,
            'kabupatenKota' => $kabupatenKota,
            'managerName' => $managerName,
            'printedAt' => format_tanggal_id($nowTz, true),
            'printedDateOnly' => format_tanggal_id_lengkap($nowTz),
            'printedBy' => $request->user()?->name ?? '-',
            'sections' => $this->guideSections($geraiName),
            'rolePlaybooks' => $this->rolePlaybooks(),
            'dailyChecklist' => $this->dailyAntiDiscrepancyChecklist(),
            'troubleshooting' => $this->troubleshootingItems(),
            'photoSpecs' => $this->portalPhotoSpecs(),
        ]));
    }

    public function geminiGuide(DynamicConfigService $configService)
    {
        $settings = $configService->all();
        $geraiName = $settings['gerai_name'] ?: 'KDKMP Monitoring';

        return view('panduan.gemini-ai', [
            'geraiName' => $geraiName,
            'aiEnabled' => (string) ($settings['ai_enabled'] ?? '0') === '1',
            'aiModel' => (string) ($settings['gemini_model'] ?? \App\Services\GeminiAiService::DEFAULT_MODEL),
            'hasApiKey' => app(\App\Services\GeminiAiService::class)->hasApiKey(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function guideSections(string $geraiName): array
    {
        return [
            [
                'id' => 'prinsip-pos',
                'no' => '1',
                'title' => 'Prinsip Utama & Aturan Emas Anti-Selisih POS',
                'badge' => 'WAJIB DIPATUHI',
                'badge_color' => 'rose',
                'summary' => "{$geraiName} memakai aplikasi ini sebagai pendamping pelaporan & audit agar seluruh omzet, stok, setoran Agrinas, subsidi, UMKM, dan SHU terdokumentasi rapi tanpa selisih.",
                'route_name' => 'penjualan.index',
                'route_label' => 'Buka Menu Penjualan',
                'steps' => [
                    [
                        'judul' => 'Harga Jual & Harga Beli HARUS Sama Persis dengan Aplikasi POS Utama pada Hari Itu',
                        'detail' => 'Sebelum mencatat transaksi penjualan, cek harga yang berlaku di aplikasi POS kasir utama / aplikasi eksternal (iPubers, Merchant Apps Pertamina, dll.) pada hari tersebut. Jika harga hari itu berubah, perbarui harga di Master Produk (/master?tab=produk) TERLEBIH DAHULU sebelum menginput nota POS baru.',
                    ],
                    [
                        'judul' => 'Qty, Tanggal & Jam Transaksi, serta Kanal Bayar HARUS Sama dengan Nota POS Hari Itu',
                        'detail' => 'Form Penjualan terbuka langsung (tanpa wajib Buka/Tutup Shift) dan mendukung pencatatan tanggal lampau (backdate). Jangan menggabungkan penjualan lintas tanggal ke dalam 1 nota, dan sesuaikan field Tanggal & Jam Transaksi ke waktu asli struk POS utama agar rekap omzet harian & setoran Agrinas per tanggal penjualan (DATE) akurat.',
                    ],
                    [
                        'judul' => 'Cara Koreksi Bila Harga/Qty Sudah Terlanjur Selisih',
                        'detail' => 'Buka Penjualan -> tab Penjualan & Penyaluran Pupuk -> atur Periode Transaksi sesuai tanggal nota -> klik tombol ikon pensil (Edit / Koreksi Penjualan). Pada mode Edit, petugas dapat mengoreksi harga satuan, qty, No. Invoice Agrinas, metode bayar, dan konsumen; sistem otomatis membalikkan stok lama (matematis murni, boleh minus sementara) dan menghitung ulang rekap harian.',
                    ],
                    [
                        'judul' => 'Satu Acuan Satuan Terkecil POS',
                        'detail' => 'Seluruh stok gudang, stok etalase/jual, STB, rak, dan transaksi POS memakai 1 satuan jual terkecil yang sama dengan POS kasir (misal: Pcs, Sachet, Kg, Sak 5 Kg, Tabung 3 Kg). Gunakan kalkulator konversi bertingkat saat input STB bila faktur distributor masih memakai Dus/Bal/Karton.',
                    ],
                    [
                        'judul' => 'Perubahan Harga Antar-Hari (Contoh: Rp 45.000 -> Rp 47.000) & Historical Price Snapshot',
                        'detail' => 'Saat nota disimpan, harga jual pada hari itu dikunci permanen di rincian transaksi (sale_items). Contoh: nota kemarin tersimpan Rp 45.000, lalu hari ini harga Master Produk naik ke Rp 47.000 — maka omzet, struk, riwayat konsumen, dan setoran Agrinas kemarin TETAP Rp 45.000. Untuk input susulan (backdate) maupun koreksi, kolom Harga Satuan selalu dapat diedit langsung (atau diisi via Scan Struk AI) tanpa menimpa harga di Master Produk, disertai penanda kuning bila berbeda dari master saat ini.',
                    ],
                ],
            ],
            [
                'id' => 'master-data',
                'no' => '2',
                'title' => 'Persiapan & Pembaruan Master Data (/master)',
                'badge' => 'FONDASI DATA',
                'badge_color' => 'teal',
                'summary' => 'Semua transaksi POS dan STB bersumber dari Master Data agar penamaan, harga harian, kategori, penyalur, dan identitas warga seragam.',
                'route_name' => 'master.index',
                'route_label' => 'Buka Master Data',
                'steps' => [
                    [
                        'judul' => 'Master Produk, Kategori CRUD, Pembaruan Harga & Scan POS (AI)',
                        'detail' => 'Kelola SKU, Barcode, Kategori Produk (CRUD via tombol Kelola Kategori), Sumber (AGRINAS atau UMKM), Penyalur, Satuan POS, & Harga Beli/Jual. Tersedia Scan Foto Daftar Barang POS (AI) untuk impor massal tanpa stok awal dari foto layar tablet Agrinas, Import/Export Excel (.xlsx) 2 tahap, Cetak Label Rak A4, dan Hapus Massal Aman.',
                    ],
                    [
                        'judul' => 'Master Penyalur & Relasi UMKM Desa',
                        'detail' => 'Daftarkan PT. Agrinas Pangan Nusantara, Agen Pertamina LPG, maupun mitra UMKM lokal di tab Penyalur. UMKM yang sudah didata di menu Data UMKM Desa dapat langsung ditautkan menggunakan Select2 atau tombol Sync ke Penyalur.',
                    ],
                    [
                        'judul' => 'Master Warga, Scan KTP/KK Wilayah Otomatis & Orphan-Safe Bulk Delete',
                        'detail' => 'Warga Desa wajib memiliki RT & RW format 3 digit standar KTP/Dukcapil (contoh: 001 / 005). NIK & No. KK terenkripsi AES-256 (hanya Manajer yang dapat membuka via audit log). Scan KTP/KK otomatis mengecek silang wilayah Desa/Kecamatan Pengaturan (Warga Desa vs Luar Desa). Checkbox Hapus Terpilih pada Produk & Konsumen melindungi otomatis item yang masih terhubung Penjualan, STB, Retur, Batch, Mutasi, Rak, Gas, atau UMKM.',
                    ],
                    [
                        'judul' => 'Master Satuan & Kanal Pembayaran',
                        'detail' => 'Pastikan seluruh satuan POS (Pcs, Kg, Sak, Tabung, Botol, dll.) dan kanal non-tunai (QRIS, Transfer BRI/Mandiri, dll.) aktif sebelum mencatat transaksi penjualan.',
                    ],
                ],
            ],
            [
                'id' => 'stb-qc-stok',
                'no' => '3',
                'title' => 'Alur Barang Masuk: STB -> QC Droping -> Etalase POS -> Rak',
                'badge' => 'ALUR STOK',
                'badge_color' => 'emerald',
                'summary' => 'Barang masuk dari distributor/UMKM dicatat di STB, diverifikasi di QC Droping untuk masuk Stok Gudang, lalu dipindah ke Stok Etalase sebelum dijual di POS.',
                'route_name' => 'stb.index',
                'route_label' => 'Buka Penerimaan / STB',
                'steps' => [
                    [
                        'judul' => 'Langkah 1: Input Surat Terima Barang (/stb)',
                        'detail' => 'Pilih Penyalur, No. DO/PO, tanggal terima, dan produk. Jika faktur memakai Dus/Bal/Renceng, aktifkan Kalkulator Konversi 2 atau 3 Tingkat agar sistem menghitung otomatis ke Satuan POS (serta menampilkan qty kemasan besar di cetakan STB resmi). Tersedia juga Import Excel STB.',
                    ],
                    [
                        'judul' => 'Langkah 2: Pemeriksaan QC Droping (/qc-gudang?tab=qc)',
                        'detail' => 'Periksa kondisi fisik barang datang. Isi Qty Baik (otomatis menambah Stok Gudang dan membuat Batch Kedaluwarsa bila punya tanggal ED) dan Qty Rusak (otomatis membuat antrean Retur ke penyalur).',
                    ],
                    [
                        'judul' => 'Langkah 3: Transfer Stok Gudang -> Stok Jual / Etalase & Stok Matematis Murni',
                        'detail' => 'Pada tab Stok di QC & Gudang, lakukan Transfer ke Etalase POS agar saldo Stok Jual bertambah sesuai barang yang dipajang. Pengurangan stok saat penjualan kini bersifat matematis murni (boleh minus sementara bila nota backdate diinput sebelum STB) agar saldo akhir tetap akurat setelah STB masuk, disertai notifikasi info ringan serta tombol Koreksi Stok (ikon timbangan).',
                    ],
                    [
                        'judul' => 'Langkah 4: Batch Kedaluwarsa (Manual), Rak Display & Riwayat Barang',
                        'detail' => 'Penyesuaian sisa stok batch kedaluwarsa (qty_sisa) dilakukan secara manual di tab Kedaluwarsa karena penentuan barang dengan tanggal ED mana yang terjual di kasir hanya diketahui secara fisik di rak. Susunan rak dipantau di Manajemen Rak & Display, sedangkan seluruh jejak masuk/keluar tercatat di /riwayat-barang.',
                    ],
                ],
            ],
            [
                'id' => 'penjualan-agrinas',
                'no' => '4',
                'title' => 'Alur Penjualan Harian: Input / Scan Struk AI -> Arsip Bukti -> Setoran Agrinas Harian',
                'badge' => 'ANTI SELISIH KAS',
                'badge_color' => 'amber',
                'summary' => 'Pencatatan penjualan langsung terhubung ke Rekap Penjualan harian tanpa wajib Buka/Tutup Shift, mendukung nota backdate, Scan Struk AI, & rekonsiliasi Setoran Agrinas per tanggal transaksi.',
                'route_name' => 'penjualan.index',
                'route_label' => 'Buka Penjualan & Agrinas',
                'steps' => [
                    [
                        'judul' => '1. Pencatatan Langsung ke Rekap Penjualan & Invoice Terpisah (Tanpa Shift)',
                        'detail' => 'Begitu menu Penjualan dibuka, petugas langsung dapat mencatat transaksi (baik hari berjalan maupun susulan/backdate dengan mengedit Tanggal & Jam Transaksi). Penomoran internal webapp (INV-YYYYMMDD-XXX) dipisahkan dari kolom opsional No. Invoice Agrinas (mis. CO-131226-...) agar cocok saat rekonsiliasi.',
                    ],
                    [
                        'judul' => '2. Isi Otomatis dari Foto Struk (AI) atau Input Manual (Harga Editable)',
                        'detail' => 'Jika Gemini AI aktif, klik "🧾 Isi Otomatis dari Foto Struk (AI)" untuk membaca No. Invoice Agrinas (sekaligus cek duplikat), tanggal struk, barang, qty, & harga satuan ke form manual. Petugas tetap wajib mengecek & bisa mengedit harga satuan secara bebas tanpa menimpa harga Master Produk. Untuk pupuk bersubsidi isi MT 1/2/3 & foto penyerahan.',
                    ],
                    [
                        'judul' => '3. Arsip Bukti Aplikasi Luar ke Telegram Cloud (iPubers / Pertamina / QRIS)',
                        'detail' => 'Lampirkan hingga 5 file (Foto otomatis dikompres <= 2 MB atau PDF maks. 5 MB) saat input nota POS atau susulan lewat tab Riwayat Konsumen (ikon klip/plus/mata). Gunakan filter "Belum Ada Bukti" untuk memastikan seluruh transaksi subsidi punya bukti sah.',
                    ],
                    [
                        'judul' => '4. Grafik Analisis Penjualan & Koreksi Nota Bila Ada Selisih',
                        'detail' => 'Di tab Riwayat Konsumen tersedia 3 mode grafik tren omzet (Agrinas vs UMKM, Warga Desa vs Luar Desa, dan Subsidi vs Non-Subsidi+UMKM). Di tab Penjualan Barang tersedia Top 7 berdasarkan Omzet, Qty, dan Frekuensi Nota. Bila ditemukan selisih input, koreksi nota lewat tombol Edit / Koreksi Penjualan (ikon pensil) atau hapus nota bila ganda.',
                    ],
                    [
                        'judul' => '5. Setoran Transfer ke Rekening PT. Agrinas Per Tanggal Penjualan & Laporan WA',
                        'detail' => 'Buka tab Bukti Transfer Rekening Agrinas dan pilih Tanggal Penjualan (DATE(tanggal_transaksi)) langsung dari data penjualan (tidak lagi bergantung pada Tutup Shift). Sistem menghitung otomatis Omzet Agrinas Tunai (Wajib Setor), Non-Tunai, Sudah Disetor, & Kurang Setor hari itu, lalu kirim laporan lengkap via tombol Kirim Laporan WA.',
                    ],
                ],
            ],
            [
                'id' => 'umkm-arsip-kalender',
                'no' => '5',
                'title' => 'UMKM Desa, Catatan & Akun, Operasional, Buku Tamu & Surat Menyurat',
                'badge' => 'KEMITRAAN & ARSIP',
                'badge_color' => 'sky',
                'summary' => 'Mendukung pendataan mitra desa, brankas catatan rumus KaTeX & akun portal, jadwal kegiatan gerai, kas operasional, dan tata naskah ber-Kop Surat.',
                'route_name' => 'umkm.index',
                'route_label' => 'Buka Data UMKM',
                'steps' => [
                    [
                        'judul' => 'Pendataan & Kemitraan UMKM Desa (/umkm)',
                        'detail' => 'Kelola profil UMKM binaan dengan pilihan ambil cepat dari Master Warga, alamat wilayah API Indonesia (Select2), legalitas (NIB/Halal/PIRT/NPWP), hingga 5 foto ke Telegram Cloud, Import/Export Excel, Cetak A4 Landscape, serta sinkronisasi 1 klik ke Master Penyalur.',
                    ],
                    [
                        'judul' => 'Catatan & Akun (/catatan-akun) — CKEditor 5, KaTeX & Brankas Password',
                        'detail' => 'Simpan catatan SOP & rumus matematika dengan editor lengkap (pembatas inline $...$ dan blok $$...$$), upload gambar langsung ke Telegram Cloud (kompres <= 1 MB), brankas kredensial akun portal koperasi terenkripsi + generator password kuat, serta Cetak A4 ber-Kop KDKMP.',
                    ],
                    [
                        'judul' => 'Kalender Agenda (/kalender), Operasional (/operasional), Surat & Kop Surat',
                        'detail' => 'Seluruh jadwal libur, dropping, rapat, STB, penjualan, expired, tamu, dan presensi terangkum di Kalender Agenda. Catat pengeluaran kas gerai/reimburse di Operasional, arsipkan surat di Telegram Cloud, dan atur desain Kop Surat Otomatis (termasuk Kabupaten/Kota tanggal cetak standar "{Kabupaten/Kota}, {d Bulan YYYY}").',
                    ],
                ],
            ],
            [
                'id' => 'sdm-laporan-manajer',
                'no' => '6',
                'title' => 'SDM, Absensi GPS, Laporan SHU & Keamanan Khusus Manajer',
                'badge' => 'MANAJEMEN & AUDIT',
                'badge_color' => 'indigo',
                'summary' => 'Pemantauan kehadiran pegawai, pelaporan terpadu bulanan, serta pengamanan data & hardening sistem khusus Manajer.',
                'route_name' => 'laporan.index',
                'route_label' => 'Buka Laporan & SHU',
                'steps' => [
                    [
                        'judul' => 'Absensi GPS Pegawai (/absensi) & Papan Kehadiran (/papan-kehadiran)',
                        'detail' => 'Pegawai wajib selfie langsung dari kamera saat masuk/pulang. Foto otomatis distempel permanen (watermark waktu server WIB, koordinat GPS, nama/role, dan kode hash #VERIF) sebelum diarsipkan ke Telegram Cloud.',
                    ],
                    [
                        'judul' => 'Laporan Terpadu & SHU (/laporan) + Analisis TikTok (/analisis-tiktok)',
                        'detail' => 'Menyajikan laporan Keuangan & SHU, Peringkat Konsumen, Sebaran Barang Subsidi (termasuk grafik harian/bulanan & verifikasi Warga Desa per RT/RW), Pupuk e-RDKK, Stok & Expired, serta Rekap SDM, lengkap dengan Preview Cetak A4 dan Export Excel.',
                    ],
                    [
                        'judul' => 'Kontrol Keamanan, Audit Log, Backup SQL & Reset Data Manajer',
                        'detail' => 'Manajer mengatur Matriks Hak Akses (dengan centang/hapus per kolom), memantau Log Aktivitas & status Online/IP/ISP seluruh user + cetak PDF, rotasi 10 Backup SQL ke Telegram, Update App via ZIP, serta Reset Data Safety Lock. Seluruh pesan error sistem disanitasi oleh SecuritySanitizer (API key/token/SQL disembunyikan), input rahasia Pengaturan termasker, dan rute sensitif dilindungi rate limiter (throttle) & aturan public/.htaccess.',
                    ],
                ],
            ],
            [
                'id' => 'portal-publik',
                'no' => '7',
                'title' => 'Portal Publik & Halaman Depan (Menu Portal & Beranda)',
                'badge' => 'PUBLIK & TRANSPARANSI',
                'badge_color' => 'teal',
                'summary' => 'Kelola informasi publik koperasi melalui 8 sub-menu di bawah induk Portal & Beranda lengkap dengan Saklar Master On/Off dan perlindungan Anti-DDoS 5 lapis.',
                'route_name' => 'portal.banners.index',
                'route_label' => 'Kelola Portal & Beranda',
                'steps' => [
                    [
                        'judul' => 'Saklar Master On/Off Portal Publik (/pengaturan?tab=integrasi)',
                        'detail' => 'Secara bawaan instalasi baru, Portal Publik bernilai OFF (URL / masuk ke halaman Jam WIB & Buku Tamu internal, sedangkan /tentang, /stok, /artikel, /infografis, /unduhan otomatis dialihkan ke Login/Dashboard). Admin tetap bisa menyusun konten Draft sebelum mengubah saklar ke ON agar Beranda Publik & menu navbar tampil ke masyarakat.',
                    ],
                    [
                        'judul' => 'Status Cepat Draft vs Published & Standar Ukuran Foto',
                        'detail' => 'Banner Beranda (1440x480 px, rasio 3:1) disimpan di public/uploads/banners/; Sampul Artikel (1280x720 px, 16:9), Infografis/Promo (1200x900 px / 4:3, mendukung zoom modal), Foto Testimoni & Struktur (400x400 px / 1:1), serta Pusat Unduhan (maks. 10 MB) disimpan di Telegram Cloud. Gunakan tombol Draft/Published untuk menerbitkan atau menarik konten seketika.',
                    ],
                    [
                        'judul' => 'Katalog Stok Publik (/stok), Tag Subsidi, Saklar On/Off & Urutan SDM (/tentang)',
                        'detail' => 'Halaman /stok menampilkan foto barang (bila ada), harga jual, tag Subsidi / Non-Subsidi, dan badge ketersediaan saja (Tersedia, Stok Menipis, Habis dari gabungan stok jual + gudang) tanpa angka stok eksak; menu /stok dapat dimatikan sewaktu-waktu lewat saklar di /master maupun Portal & Beranda. Halaman /tentang membaca polygon GeoJSON, menjaga kerahasiaan NIB/NPWP, dan menampilkan Pengawas, Pengurus, serta Karyawan SDM sesuai urutan tampil yang diatur di /portal/tentang-struktur.',
                    ],
                    [
                        'judul' => 'Buku Tamu (Login) & Kritik Saran Anti-DDoS 5 Lapis',
                        'detail' => 'Saat Portal Publik ON, menu Buku Tamu (/buku-tamu) hanya muncul setelah pengguna login. Form Kritik & Saran untuk masyarakat di Beranda dilindungi Rate Limiter (maks. 2/10 menit & 5/hari per IP), Honeypot, Time-Trap >= 3 detik, Captcha Matematika Session, serta sanitasi input; pesan baru tampil di sub-menu Kritik & Saran Masuk lengkap dengan badge belum dibaca.',
                    ],
                ],
            ],
            [
                'id' => 'kecerdasan-buatan-ai',
                'no' => '8',
                'title' => 'Integrasi Google Gemini AI (Free Tier) & Pemindaian Foto Cerdas',
                'badge' => 'AI SMART PARSER',
                'badge_color' => 'indigo',
                'summary' => 'Mempercepat input Master Produk dari foto layar POS Agrinas, isi otomatis struk Penjualan, serta Scan KTP/KK dengan Auto-Cross Check Wilayah desa secara aman (Human-in-the-Loop).',
                'route_name' => 'master.index',
                'route_label' => 'Coba Scan AI di Master',
                'steps' => [
                    [
                        'judul' => 'Konfigurasi Terpusat & Keamanan Kuota Khusus Manajer (/pengaturan/gemini-ai)',
                        'detail' => 'API Key Google AI Studio disimpan terenkripsi dan dikirim melalui HTTP Header x-goog-api-key (IPv4 cURL timeout aman). Manajer dapat menyinkronkan daftar model resmi, menguji baca konteks database KDKMP & user aktif, memantau statistik token 28 hari (siklus reset pukul 15.00 WIB / 00:00 Pasifik), serta mengandalkan Auto-Shutoff otomatis saat HTTP 429 kuota harian habis.',
                    ],
                    [
                        'judul' => 'Impor Master Produk dari Foto Layar POS Agrinas (Tanpa Mengisi Stok Awal)',
                        'detail' => 'Pada /master?tab=produk, klik "📸 Scan Foto Daftar Barang POS (AI)" untuk mengunggah 1 atau beberapa foto tablet POS Agrinas. AI memetakan ID Inventory -> SKU / Kode Produk, Nomor SKU -> Barcode Pabrik, Nama, Satuan, Harga Jual, serta menebak Kategori/Subsidi/Pajak dengan tabel pratinjau wajib konfirmasi sebelum masuk database.',
                    ],
                    [
                        'judul' => 'Scan Foto Struk Penjualan & Scan KTP/KK + Auto-Cross Check Wilayah Desa',
                        'detail' => 'Pada form Penjualan tersedia tombol "🧾 Isi Otomatis dari Foto Struk (AI)", dan pada Konsumen, Quick Customer POS, Antrean Scan, UMKM, serta SDM tersedia Scan KTP/KK AI yang membandingkan otomatis kelurahan/desa & kecamatan KTP terhadap identitas gerai di Pengaturan untuk memilih status Warga Desa vs Luar Desa. Seluruh foto sementara (temp_ai) otomatis dihapus permanen dari disk server setelah dibaca AI.',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function portalPhotoSpecs(): array
    {
        return [
            [
                'slot' => 'Banner Beranda',
                'menu' => '/portal/banner',
                'ukuran' => '1440 × 480 px',
                'rasio' => '3:1 (Landscape Lebar)',
                'lokasi' => 'Hosting (public/uploads/banners/) • Maks. 1 MB',
                'tips' => 'Taruh objek/teks utama di bagian tengah-atas agar tidak tertutup overlay judul di sisi bawah.',
            ],
            [
                'slot' => 'Thumbnail / Sampul Artikel',
                'menu' => '/portal/artikel',
                'ukuran' => '1280 × 720 px',
                'rasio' => '16:9 (Landscape)',
                'lokasi' => 'Telegram Cloud • Kompres <= 1 MB',
                'tips' => 'Gunakan foto horizontal terang; kartu berita publik memotong rapi dalam rasio 16:9.',
            ],
            [
                'slot' => 'Gambar Inline Isi Artikel (CKEditor)',
                'menu' => '/portal/artikel',
                'ukuran' => 'Lebar 800 – 1200 px',
                'rasio' => '16:9 atau 4:3 (Fleksibel)',
                'lokasi' => 'Telegram Cloud • Kompres <= 1 MB',
                'tips' => 'Cocok untuk foto kegiatan atau bagan; server otomatis menyesuaikan lebar maks. 1280 px.',
            ],
            [
                'slot' => 'Poster Infografis & Promo',
                'menu' => '/portal/infografis',
                'ukuran' => '1200 × 900 px (atau 1080 × 1080 px)',
                'rasio' => '4:3 (atau 1:1 Persegi)',
                'lokasi' => 'Telegram Cloud • Kompres <= 1 MB',
                'tips' => 'Gunakan huruf besar & jelas; pratinjau kartu memakai rasio 4:3 dan zoom penuh saat diklik.',
            ],
            [
                'slot' => 'Foto Barang / Katalog Stok Publik',
                'menu' => '/master?tab=produk (/stok)',
                'ukuran' => '800 × 600 px (atau 800 × 800 px)',
                'rasio' => '4:3 (atau 1:1 Persegi)',
                'lokasi' => 'Hosting (public/uploads/produk/) • Maks. 500 KB',
                'tips' => 'Foto kemasan produk di latar rapi/bersih. Jika belum ada foto, kartu stok tetap tampil rapi tanpa kotak kosong.',
            ],
            [
                'slot' => 'Foto Pengawas, Pengurus, Karyawan & Testimoni',
                'menu' => '/portal/tentang-struktur & /sdm & /portal/testimoni',
                'ukuran' => '400 × 400 px',
                'rasio' => '1:1 (Persegi)',
                'lokasi' => 'Telegram Cloud (Pas Foto) • Kompres <= 1 MB',
                'tips' => 'Posisikan wajah tepat di tengah frame karena foto ditampilkan dalam bingkai bulat (avatar lingkaran).',
            ],
            [
                'slot' => 'Logo Utama & Logo Kop Surat',
                'menu' => '/pengaturan?tab=logo',
                'ukuran' => '512 × 512 px',
                'rasio' => '1:1 (PNG Transparan)',
                'lokasi' => 'Hosting (public/uploads/logos/) • Maks. 500 KB',
                'tips' => 'PNG latar transparan agar menyatu rapi di navbar portal putih, header dashboard, maupun Kop Surat A4.',
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rolePlaybooks(): array
    {
        return [
            [
                'role' => 'Kasir',
                'fokus' => 'Akurasi transaksi harian, kesesuaian harga POS utama, Scan Struk AI, & laporan omzet tanpa selisih',
                'tugas' => [
                    'Cocokkan harga jual produk di Master Produk dengan aplikasi POS utama sebelum mencatat transaksi penjualan.',
                    'Catat transaksi langsung di menu Penjualan (manual atau via "Isi Otomatis dari Foto Struk (AI)"), isi No. Invoice Agrinas (jika ada), konsumen, & metode bayar. Untuk struk lama (backdate), sesuaikan Tanggal & Jam Transaksi serta edit Harga Satuan bila berbeda dari harga master hari ini.',
                    'Lampirkan bukti iPubers / Pertamina / QRIS, koreksi selisih lewat Edit / Koreksi Penjualan, & kirim laporan harian via tombol Kirim Laporan WA.',
                ],
            ],
            [
                'role' => 'Pramuniaga / Gudang',
                'fokus' => 'Kesesuaian fisik stok gudang, rak display, konversi satuan POS, koreksi stok minus & tanggal ED',
                'tugas' => [
                    'Input STB barang datang menggunakan Kalkulator Konversi ke Satuan Terkecil POS.',
                    'Lakukan QC Droping (pisahkan barang baik vs rusak ke antrean Retur).',
                    'Catat Transfer Stok Gudang -> Etalase setiap mengisi rak toko, dan rapikan stok yang sempat minus sementara (akibat nota backdate) via STB atau tombol Koreksi Stok (ikon timbangan).',
                    'Sesuaikan manual sisa batch kedaluwarsa (qty_sisa) & cek susunan Rak Display secara berkala.',
                ],
            ],
            [
                'role' => 'Asisten Manajer / Admin',
                'fokus' => 'Kelengkapan dokumen pelaporan, Scan KTP/KK wilayah, UMKM, Catatan & Akun, & verifikasi awal',
                'tugas' => [
                    'Kelola Master Warga (RT/RW 3 digit & Scan KTP/KK Auto-Cross Check Warga Desa/Luar Desa), Data UMKM Desa, Catatan & Akun (rumus KaTeX & arsip akun), & Operasional/Reimburse.',
                    'Lakukan audit transaksi POS bila ada selisih harga/qty melalui fitur Edit / Koreksi Penjualan, serta kelola kategori produk & konten Draft Portal Publik.',
                    'Siapkan laporan Terpadu/SHU, Sebaran Subsidi, & Rekap Konsumen untuk rapat pengurus.',
                ],
            ],
            [
                'role' => 'Manajer',
                'fokus' => 'Pengawasan menyeluruh, verifikasi setoran Agrinas harian, Gemini AI, keamanan & backup data',
                'tugas' => [
                    'Jaga sinkronisasi harga Master Produk, verifikasi Setoran Transfer Agrinas per tanggal penjualan (DATE), & pantau Grafik Bauran Retail vs Subsidi.',
                    'Kelola konfigurasi & kuota Gemini AI (/pengaturan/gemini-ai), Matriks Hak Akses (centang/hapus per kolom), serta pemakaian Hapus Massal Aman (Orphan-Safe Bulk Delete).',
                    'Pantau Log Aktivitas & Audit Sesi User (status online, IP, ISP, & cetak PDF ber-Kop), serta pastikan Telegram Cloud aktif untuk arsip foto & rotasi 10 Backup SQL.',
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function dailyAntiDiscrepancyChecklist(): array
    {
        return [
            [
                'waktu' => 'Pagi (Sebelum Buka)',
                'cek' => 'Bandingkan daftar harga hari ini di POS utama / peraturan harga subsidi dengan Master Produk. Jika ada harga berubah, update di Master Produk dulu.',
                'target' => '0 selisih harga satuan',
            ],
            [
                'waktu' => 'Saat Barang Datang',
                'cek' => 'Input STB pakai konversi ke Satuan POS -> jalankan QC Droping -> transfer stok ke Etalase POS bila dipajang (menutup stok minus bila sebelumnya ada nota backdate).',
                'target' => 'Stok gudang & etalase sinkron',
            ],
            [
                'waktu' => 'Setiap Transaksi POS (Manual / AI)',
                'cek' => 'Samakan Tanggal & Jam Transaksi, No. Invoice Agrinas, item, qty, harga satuan (Historical Price Snapshot), pembeli (Warga/Petani), kanal bayar (Tunai/Non-Tunai), & lampiran bukti aplikasi luar.',
                'target' => 'Omzet & bukti 100% cocok',
            ],
            [
                'waktu' => 'Sore / Akhir Hari Penjualan',
                'cek' => 'Cocokkan total nota & nominal pada tanggal tersebut dengan POS utama. Bila ada salah input nota atau selisih harga, koreksi lewat Edit / Koreksi Penjualan lalu kirim Laporan Harian WA.',
                'target' => 'Rekap harian = POS utama',
            ],
            [
                'waktu' => 'Setoran Agrinas Harian',
                'cek' => 'Buka tab Bukti Transfer Rekening Agrinas, pilih Tanggal Penjualan (DATE) terkait, cek saldo Omzet Tunai Agrinas wajib setor vs Sudah Disetor, lalu unggah bukti transfer bank.',
                'target' => 'Saldo wajib setor klop',
            ],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function troubleshootingItems(): array
    {
        return [
            [
                'masalah' => 'Total nota di aplikasi ini berbeda dengan struk di aplikasi POS utama pada hari itu',
                'solusi' => 'Periksa harga jual produk di Master Produk (/master?tab=produk) dan perbarui agar sesuai harga POS hari itu. Untuk nota yang sudah tersimpan, buka Penjualan -> filter tanggal nota -> klik ikon pensil (Edit / Koreksi Penjualan) dan sesuaikan harga satuan / qty-nya.',
            ],
            [
                'masalah' => 'Nota kemarin masih memakai harga lama (mis. Rp 45.000), namun baru sempat diinput hari ini saat Master Produk sudah naik (Rp 47.000)',
                'solusi' => 'Form Penjualan terbuka langsung tanpa Shift. Isi Tanggal Transaksi sesuai waktu nota kemarin, ubah langsung kolom Harga Satuan di form input (atau via Scan Struk AI) dari 47.000 ke 45.000 lalu simpan (atau sesuaikan melalui Edit / Koreksi Penjualan). Nota kemarin tetap Rp 45.000 dan harga Master Produk hari ini tidak berubah.',
            ],
            [
                'masalah' => 'Stok produk atau saldo gas menjadi minus setelah mencatat transaksi backdate',
                'solusi' => 'Pengurangan stok bersifat matematis murni (tidak memblokir pencatatan) agar saldo tetap simetris saat nota lampau diinput lebih dahulu. Begitu STB & QC Droping atau Koreksi Stok (ikon timbangan di Master Produk) diinput, saldo otomatis kembali akurat.',
            ],
            [
                'masalah' => 'Produk atau Konsumen tidak ikut terhapus saat klik Hapus / Hapus Terpilih (Bulk Delete)',
                'solusi' => 'Aplikasi menerapkan Orphan-Safe Dependency Guard yang melindungi produk terkait Penjualan POS, STB, Retur, Batch, Mutasi Stok, Rak, atau Tabung Gas serta konsumen terkait Penjualan atau UMKM. Item terlindungi dibiarkan utuh dan ditampilkan alasannya di ringkasan hasil.',
            ],
            [
                'masalah' => 'Nota hari kemarin tidak muncul di daftar Penjualan atau Setoran Agrinas',
                'solusi' => 'Secara default tab Penjualan menampilkan filter Hari Ini agar kasir fokus pada transaksi berjalan. Ubah DateRangePicker Periode Transaksi ke tanggal nota tersebut; pada tab Bukti Transfer Rekening Agrinas, pilih Tanggal Penjualan (DATE) sesuai tanggal nota.',
            ],
            [
                'masalah' => 'Qty STB di faktur tertulis Dus/Bal/Renceng, sementara di POS dijual eceran (Pcs/Sachet)',
                'solusi' => 'Aktifkan toggle "Konversi Satuan" pada baris barang di form Input STB (pilih Mode 2 Tingkat atau 3 Tingkat). Sistem mengisi total satuan POS untuk stok sekaligus menyimpan info satuan kemasan atas untuk cetakan STB.',
            ],
            [
                'masalah' => 'Tombol Scan AI tidak aktif atau muncul peringatan kuota harian Gemini habis',
                'solusi' => 'Jika kuota gratis harian Google AI Studio tercapai (HTTP 429), Auto-Shutoff mematikan tombol AI sementara hingga reset pukul 15.00 WIB (ditampilkan hitung mundur di /pengaturan/gemini-ai). Selama AI jeda, seluruh form Produk, Penjualan, dan KTP/KK tetap berjalan normal 100% secara manual.',
            ],
        ];
    }
}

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
            'turnstileGuide' => $this->cloudflareTurnstileGuide(),
            'moduleRelations' => $this->moduleRelations(),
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
            'turnstileGuide' => $this->cloudflareTurnstileGuide(),
            'moduleRelations' => $this->moduleRelations(),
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
                        'judul' => 'Master Produk, Kategori CRUD, Kolom Subsidi, Pembaruan Harga & Scan POS (AI)',
                        'detail' => 'Kelola SKU, Barcode, Kategori Produk (CRUD via tombol Kelola Kategori), Sumber Pengadaan (AGRINAS/UMKM — ditampilkan di bawah nama produk sementara kolom Sumber menegaskan Subsidi / Non Subsidi), Penyalur, Satuan POS, & Harga Beli/Jual. Tersedia modal AJAX tanpa reload posisi halaman/filter, Scan Foto Daftar Barang POS (AI) dengan pencocokan satuan aktif DB tanpa satuan duplikat, Import/Export Excel (.xlsx) 2 tahap, Cetak Label Rak A4, dan Hapus Massal Aman.',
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
                        'judul' => 'Langkah 1: Input Surat Terima Barang (/stb/create & /stb/{id}/edit Halaman Penuh)',
                        'detail' => 'Form Input & Edit STB berjalan di halaman penuh agar leluasa memilih Penyalur, No. DO/PO, tanggal terima, dan daftar barang (saat status completed, hanya header & foto yang bisa diedit). Jika faktur memakai Dus/Bal/Renceng, aktifkan Kalkulator Konversi 2 atau 3 Tingkat agar sistem menghitung otomatis ke Satuan POS sekaligus menyimpan qty kemasan besar untuk cetakan STB & Link Publik /bukti-stb/{token}.',
                    ],
                    [
                        'judul' => 'Langkah 2: Pemeriksaan QC Droping (/qc-gudang) & Link Publik (/bukti-qc/{token})',
                        'detail' => 'Antrean Menunggu QC tampil sebagai tabel ringkas berpaginasi terpisah (qc_page) dengan tombol modal "QC Sekarang". Isi Qty Baik atau Qty Rusak — keduanya saling menghitung otomatis dua arah terhadap Qty STB (terbatas 0 s/d Qty STB tanpa NaN). Barang baik otomatis menambah Stok Gudang & Batch Kedaluwarsa (bila punya ED), sedangkan barang rusak otomatis masuk antrean Retur. Dari Riwayat STB maupun Riwayat QC Selesai, klik Bagikan Link untuk membuat tautan publik UUID (opsi tampil/sembunyi catatan, pilih Logo Kiri/Logo Kanan/Kedua Logo, Download PDF A4, unduh foto bukti satu per satu, masa berlaku, & hitung jumlah pelihat).',
                    ],
                    [
                        'judul' => 'Langkah 3: Transfer Stok Gudang -> Stok Jual / Etalase & Stok Matematis Murni',
                        'detail' => 'Pada tab Stok di QC & Gudang, lakukan Transfer ke Etalase POS agar saldo Stok Jual bertambah sesuai barang yang dipajang. Pengurangan stok saat penjualan kini bersifat matematis murni (boleh minus sementara bila nota backdate diinput sebelum STB) agar saldo akhir tetap akurat setelah STB masuk, disertai notifikasi info ringan serta tombol Koreksi Stok (ikon timbangan).',
                    ],
                    [
                        'judul' => 'Langkah 4: Batch Kedaluwarsa (Manual), Rak Display & Stock Opname (/rak/display 2 Tab)',
                        'detail' => 'Penyesuaian sisa stok batch kedaluwarsa (qty_sisa) dilakukan secara manual di tab Kedaluwarsa. Halaman /rak/display kini memiliki 2 tab: (1) Display (?tab=display) untuk menata susunan barang di rak, denah, multi-lokasi, serta Export PDF A4/XLSX kertas kerja rak; dan (2) Stock Opname (?tab=stock-opname) yang menampilkan SELURUH produk aktif (termasuk barang berlabel "Belum disusun di rak") dengan acuan Stok Sistem = stok_jual (disertai info Gudang), input Stok Fisik + Selisih otomatis, simpan langsung ke products.stok_jual & log permanen stock_movements (tampil di /riwayat-barang), serta Export PDF A4 & XLSX berformula otomatis.',
                    ],
                    [
                        'judul' => 'Langkah 5: Pengalihan Retur ke Stok Jual (/qc-gudang?tab=retur) & Batal Alih',
                        'detail' => 'Untuk barang retur yang diminta pembeli (mis. kondisi diskon), klik tombol "↗️ Alihkan" pada baris retur berstatus Menunggu / Dialihkan Sebagian. Qty Retur Awal tetap utuh (non-destruktif) sementara sistem mencatat Qty Dialihkan, menampilkan Sisa Klaim supplier, membuat batch baru Ex-Retur QC (EXR-YYYYMMDD-NNN) dengan HPP snapshot dari STB/batch asal (bukan Rp 0), serta menambah Stok Jual POS (harga jual tetap mengikuti Master Barang). Saat seluruh sisa = 0, status otomatis berubah menjadi "Dialihkan ke Stok Jual / Selesai". Tombol "Riwayat (n)" menyediakan "↩ Batal Alih" yang hanya diizinkan bila stok Ex-Retur belum terjual di POS (validasi batch, stok jual, & penjualan). Pada modal Cetak PDF maupun Share WA Retur tersedia checkbox opsional "Tampilkan catatan barang yang telah dialihkan ke stok jual".',
                    ],
                ],
            ],
            [
                'id' => 'penjualan-agrinas',
                'no' => '4',
                'title' => 'Alur Penjualan Harian & Setoran Agrinas (Rekonsiliasi AI 3-Arah)',
                'badge' => 'ANTI SELISIH KAS',
                'badge_color' => 'amber',
                'summary' => 'Pencatatan penjualan langsung tanpa wajib Shift, didukung Scan Struk AI, Master Rekening Agrinas (snapshot), upload 2 dokumen utama (maks. 15 MB) + lampiran bebas, AI Rekonsiliasi 3-arah (1 shift = 1 struk), Link Publik, PDF A4, & Template WA.',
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
                        'detail' => 'Lampirkan hingga 5 file pada transaksi penjualan (Foto otomatis dikompres <= 2 MB atau PDF maks. 5 MB) saat input nota POS atau susulan lewat menu aksi ⋮ -> Bukti Aplikasi Luar. Gunakan filter "Belum Ada Bukti" untuk memastikan seluruh transaksi subsidi punya bukti sah.',
                    ],
                    [
                        'judul' => '4. Grafik Analisis Penjualan & Koreksi Nota Bila Ada Selisih',
                        'detail' => 'Di tab Riwayat Konsumen tersedia 3 mode grafik tren omzet (Agrinas vs UMKM, Warga Desa vs Luar Desa, dan Subsidi vs Non-Subsidi+UMKM). Di tab Penjualan Barang tersedia Top 7 berdasarkan Omzet, Qty, dan Frekuensi Nota. Bila ditemukan selisih input, koreksi nota lewat tombol Edit / Koreksi Penjualan (ikon pensil) atau hapus nota bila ganda (via menu ⋮).',
                    ],
                    [
                        'judul' => '5. Master Rekening Agrinas & Upload 2 Dokumen Utama (Maks. 15 MB) + Lampiran Bebas',
                        'detail' => 'Di /penjualan?tab=setoran-agrinas, kelola rekening tujuan resmi lewat tombol "🏦 Kelola Rekening" (CRUD AJAX tabel agrinas_bank_accounts dengan fitur Default & Aktif/Nonaktif). Saat mencatat setoran, sistem menyimpan snapshot bank, nomor rekening (teks murni agar angka 0 di depan terjaga), dan atas nama ke transaksi agrinas_transfers. Unggah 2 dokumen utama terpisah (1. struk_close_shift & 2. bukti_transfer — PDF/JPG/PNG/WEBP maks. 15 MB/file via multipart/form-data) serta lampiran pelengkap bebas (extra_attachments[], tanpa batas 5 foto, maks. 15 MB/file).',
                    ],
                    [
                        'judul' => '6. AI Rekonsiliasi 3-Arah (1 Shift = 1 Struk), Validasi Wajib, Link Publik, PDF A4 & WA',
                        'detail' => 'Klik tombol Analisis AI untuk membandingkan 3 arah (Struk Close Shift vs SS Bukti Transfer vs Penjualan DB). Aturan wajib: 1 shift = 1 struk, target kanal modular default "tunai" (agrinas_reconcile_channels), dan DILARANG memakai "Total Kas" (karena sudah termasuk Saldo awal). Jika terdeteksi Selisih != 0 muncul peringatan keras (hard warning). Petugas wajib mencentang checkbox validasi user sebelum menyimpan. Setelah tersimpan, akses PDF A4 Bukti Setoran, Link Publik UUID (/bukti-setoran-agrinas/{token}), dan Kirim WA (template kategori setoran_agrinas di /pengaturan?tab=wa) dari tombol aksi & menu ⋮.',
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
                        'judul' => 'Pendataan & Kemitraan UMKM Desa (/umkm), Blangko PDF, Cetak Profil A4 & Link Publik Bertoken',
                        'detail' => 'Kelola profil UMKM binaan dengan pilihan ambil cepat dari Master Warga, alamat wilayah API Indonesia (Select2), legalitas (NIB/Halal/PIRT/NPWP), hingga 5 foto ke Telegram Cloud (kompres <= 1 MB, data DB tetap aman bila koneksi Telegram gagal), Import/Export Excel, Cetak Rekap A4 Landscape, serta sinkronisasi 1 klik ke Master Penyalur. Tersedia pula Cetak Blangko Pendaftaran PDF A4 Portrait 1 halaman (/umkm/blangko-pdf), Cetak Profil & Lampiran Foto per UMKM (/umkm/{umkm}/cetak-pdf via ikon printer di kolom Aksi), serta Link Publik Pengisian Mandiri bertoken (/daftar-umkm/{token}, masa aktif 3/7/14 hari, kuota opsional, throttle terpisah & honeypot tanpa Turnstile; data kiriman warga berstatus Menunggu Verifikasi / pending hingga disetujui).',
                    ],
                    [
                        'judul' => 'Catatan & Akun (/catatan-akun) — CKEditor 5, KaTeX & Brankas Password',
                        'detail' => 'Simpan catatan SOP & rumus matematika dengan editor lengkap (pembatas inline $...$ dan blok $$...$$), upload gambar langsung ke Telegram Cloud (kompres <= 1 MB), brankas kredensial akun portal koperasi terenkripsi + generator password kuat, serta Cetak A4 ber-Kop KDKMP.',
                    ],
                    [
                        'judul' => 'Kalender Agenda (/kalender), Operasional (/operasional), Surat & Kop Surat',
                        'detail' => 'Seluruh jadwal libur, dropping, rapat, STB, penjualan, expired, tamu, dan presensi terangkum di Kalender Agenda. Catat pengeluaran kas gerai/reimburse di Operasional (termasuk entri otomatis "Auto: Utilitas", "Auto: BBM", dan badge "Voucher / Bantuan Rp 0" dari modul SARPRAS yang dikunci agar diedit dari sumbernya), arsipkan surat di Telegram Cloud (/surat), dan atur Template WhatsApp (/pengaturan?tab=wa) dengan panduan lipat, filter kategori, kelompok chip Kejadian/SARPRAS, serta tabel variabel berpaginasi.',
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
                        'judul' => 'Kontrol Keamanan, Audit Log, Backup SQL/JSON, Storage Diagnostic & Reset Data Manajer',
                        'detail' => 'Manajer mengatur Matriks Hak Akses (dengan centang/hapus per kolom, termasuk modul SARPRAS & Utilitas), memantau Log Aktivitas & status Online/IP/ISP seluruh user + cetak PDF, rotasi 10 Backup SQL ke Telegram, Backup/Restore JSON (JsonBackupRestoreService mencakup agrinas_bank_accounts, agrinas_transfers, & subsidy_rules), Storage Diagnostic (memindai struk_close_shift_doc, bukti_transfer_doc, & extra_attachments), serta Reset Data Safety Lock (Kartu 1 Fresh menghapus transaksi & master termasuk agrinas_bank_accounts, aset & akun utilitas sambil mempertahankan kategori SARPRAS; Kartu 2 Reset Transaksi hanya menghapus transaksi/log termasuk agrinas_transfers tanpa menghapus master rekening Agrinas, aset, & akun utilitas). Seluruh pesan error disanitasi oleh SecuritySanitizer, input rahasia termasker, dan rute sensitif dilindungi rate limiter & public/.htaccess.',
                    ],
                    [
                        'judul' => 'In-App Updater 6-Tahap AJAX, Progress Bar 0%–100% & Download Log (.txt)',
                        'detail' => 'Pada /pengaturan/update-app, pembaruan paket ZIP dijalankan bertahap dalam 6 request AJAX terpisah agar aman di shared hosting cPanel (bebas buffering SSE/WebSocket & minim risiko 504): (1) Upload & Validasi Paket, (2) Ekstrak & Cek Versi (hotfix >= diizinkan, downgrade < ditolak), (3) Backup DB ke Telegram (lanjut dengan status Peringatan kuning jika belum aktif/gagal), (4) Terapkan File (artisan down/up singkat dibungkus finally agar situs tidak pernah terkunci 503), (5) Migrasi DB & Clear Cache, dan (6) Verifikasi & Simpan Log. Dilengkapi progress bar dinamis 0%–100%, checklist status, pengaman beforeunload, mini log expandable berstempel waktu WIB, tombol Coba Lagi bila gagal, serta tombol Download Log (.txt) ter-sanitasi (tanpa token/API key/password, rotasi otomatis 20 file terbaru di storage/app/update_logs/, tersedia di panel progres maupun tabel Riwayat Pembaruan).',
                    ],
                    [
                        'judul' => 'Indikator Koneksi & Jam Real-Time Zona Waktu Dinamis (/login)',
                        'detail' => 'Halaman login menampilkan jam real-time yang disinkronkan dari server mengikuti setting zona waktu aplikasi (Asia/Jakarta -> WIB, Asia/Makassar -> WITA, Asia/Jayapura -> WIT, atau fallback nama timezone ID) serta badge kualitas koneksi ke endpoint ringan stateless GET/HEAD /ping (204 No Content tanpa query DB/session, cek tiap 7 detik saat tab aktif, timeout 3000 ms): Hijau Cepat (< 300 ms), Kuning Lambat (300–1000 ms), Oranye Sangat Lambat (> 1000 ms), dan Merah Terputus (gagal/timeout/offline).',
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
                        'judul' => 'Katalog Stok Publik (/stok), Filter Barang Tersedia, Tag Subsidi & Urutan SDM (/tentang)',
                        'detail' => 'Halaman /stok, dropdown kategori, serta pratinjau stok di Beranda Portal (/) HANYA menampilkan barang aktif yang masih tersedia (stok_jual > 0 OR stok_gudang > 0); produk kosong (0/minus/NULL) otomatis disembunyikan tanpa memengaruhi tampilan inventaris internal admin. Badge ketersediaan (Tersedia / Stok Menipis) dihitung aman menggunakan max(stok_jual, 0) + max(stok_gudang, 0) sehingga barang dengan stok_jual minus tetapi stok_gudang > 0 tidak keliru berlabel Habis, tanpa membocorkan angka stok eksak. Menu /stok dapat dimatikan lewat saklar di /master maupun Portal & Beranda. Halaman /tentang membaca polygon GeoJSON, menjaga kerahasiaan NIB/NPWP, dan menampilkan Pengawas, Pengurus, serta Karyawan SDM sesuai urutan di /portal/tentang-struktur.',
                    ],
                    [
                        'judul' => 'Buku Tamu Wajib Login (Public ON & OFF) & Kritik Saran Anti-DDoS 5 Lapis',
                        'detail' => 'Pengisian & submit Buku Tamu (POST /buku-tamu) WAJIB LOGIN (middleware auth + throttle:10,1) baik ketika Portal Publik ON maupun OFF. Saat Public OFF, riwayat kunjungan di / tetap dapat dilihat umum namun tombol "+ Isi Buku Tamu" dan modal form diganti tautan "Login untuk Isi Buku Tamu". Saat Public ON, menu & halaman /buku-tamu hanya tampil setelah login. Form Kritik & Saran di Beranda dilindungi Rate Limiter (maks. 2/10 menit & 5/hari per IP), Honeypot, Time-Trap >= 3 detik, Captcha Matematika Session, serta sanitasi input; pesan masuk tampil di sub-menu Kritik & Saran Masuk.',
                    ],
                    [
                        'judul' => 'Standar UI/UX Portal Publik Seragam & Cache Disk Lokal Media/Dokumen Telegram',
                        'detail' => 'Seluruh halaman portal publik memakai satu layout seragam (container max-w-6xl, fokus keyboard focus-visible, navigasi & tombol mobile minimal 44px). Gambar artikel/infografis serta unduhan dokumen besar (> 2 MB via streaming sink Guzzle) dari Telegram Cloud di-cache secara atomik selama 7 hari di storage/app/portal_media_cache/ (tanpa memerlukan storage:link), dengan validasi status 200/ukuran > 0 dan fallback direktori temp bila izin folder cache terbatas agar beban server tetap ringan.',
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
                    [
                        'judul' => 'AI Rekonsiliasi 3-Arah Setoran Agrinas (PDF / Gambar Maks. 15 MB)',
                        'detail' => 'GeminiAiService kini mendukung dokumen application/pdf (inlineData) maupun gambar terkompresi untuk membaca Struk Close Shift & SS Bukti Transfer di /penjualan?tab=setoran-agrinas. Aturan inti: 1 shift = 1 struk, target kanal modular default "tunai" (bukan Total Kas karena sudah termasuk Saldo awal), dan menampilkan peringatan keras bila terjadi selisih nominal atau rekening sebelum petugas mencentang validasi.',
                    ],
                ],
            ],
            [
                'id' => 'sarpras-utilitas',
                'no' => '9',
                'title' => 'SARPRAS, Utilitas, BBM Kendaraan & Verval Kemenkop (/sarpras)',
                'badge' => 'ASET & UTILITAS',
                'badge_color' => 'emerald',
                'summary' => 'Manajemen terpadu aset fisik (5 tab), Template Verval Kemenkop 70 Sub-Item, laporan kejadian & Link Publik UUID, listrik/Wi-Fi/PDAM, BBM kendaraan (plat per unit), Berita Acara Penerimaan/Pengambilan (BAST SARPRAS), serta sinkronisasi dua arah ke kas Operasional.',
                'route_name' => 'sarpras.index',
                'route_label' => 'Buka SARPRAS & Utilitas',
                'steps' => [
                    [
                        'judul' => 'Tab 1 (?tab=aset): Buku Induk Aset, Template Verval 70 Sub-Item & Orphan-Safe Bulk Delete',
                        'detail' => 'Kelola kategori aset (flag Kendaraan/is_vehicle menentukan pilihan Tab BBM & plat nomor per unit sesuai qty), daftar aset tipe unit/massal (kode SRP-YYYY-XXX, maks. 5 foto). Unduh Export XLSX, Template Kosong XLSX, atau Template Resmi Verval Kemenkop 70 Sub-Item XLSX, lalu unggah lewat Import XLSX 2 tahap (pratinjau validasi, update massal tanpa menghapus foto/riwayat kejadian, serta unduh otomatis log .txt bila ada baris ditolak). Gunakan centang pilih banyak & Hapus Terpilih (Orphan-Safe: aset dengan riwayat kejadian atau log BBM otomatis dilindungi).',
                    ],
                    [
                        'judul' => 'Tab 2 (?tab=kejadian): Laporan Kejadian, Select2 Aset & Link Publik (/bukti-kejadian/{token})',
                        'detail' => 'Pilih aset terdampak dengan Select2 (mendukung filter kode/merk/plat), isi Identitas/Sub-Unit opsional (mis. "Rak Lorong 2" untuk aset massal), foto sebelum/sesudah, dan ubah status kondisi aset. Cetak PDF A4 atau buat Link Publik UUID (/bukti-kejadian/{token}) — nilai estimasi kerugian & biaya perbaikan otomatis disembunyikan dari halaman/PDF publik, lengkap dengan penghitung pelihat & masa berlaku.',
                    ],
                    [
                        'judul' => 'Tab 3 & 4 (?tab=utilitas & ?tab=bbm): PLN/Wi-Fi/PDAM, BBM & Auto-Sync Operasional',
                        'detail' => 'Daftarkan akun utilitas (token listrik/PLN tersamar XXXX-XXXX-••••-XXXX, catatan Pompa Sumur bisa ditautkan ke meter PLN), dan catat log BBM khusus kendaraan (dengan peringatan odometer mundur & hitung Rp/liter). Pilih sumber dana Kas Sendiri agar sistem membuat/memperbarui baris "Auto: Utilitas" atau "Auto: BBM" di /operasional secara otomatis, atau pilih Voucher / Bantuan (Rp 0) agar tercatat transparan tanpa mengurangi saldo kas.',
                    ],
                    [
                        'judul' => 'Tab 5 (?tab=penerimaan): Berita Acara Penerimaan / Pengambilan SARPRAS (BAST-SRP)',
                        'detail' => 'Arsip serah terima fisik multi-barang khusus aset yang sudah terdaftar di Tab 1 — tidak mengubah qty maupun kondisi di Buku Induk Aset. Filter tanggal default menampilkan bulan berjalan (pilih Semua Waktu bila ingin seluruh riwayat). Fitur utama: info gerai read-only, hari otomatis dari tanggal + jam WIB, pilihan Penerimaan (Droping Masuk) / Pengambilan, nomor WA kurir & penerima tersimpan sebagai teks murni (angka 0 di depan terjaga), pemilihan barang via Select2 dengan anti-duplikat (kendaraan multi-plat dibedakan per plat), upload maks. 5 foto ke Telegram Cloud, serta status QC "Belum di-QC" yang dapat diperbarui ke "Sudah di-QC" langsung lewat tombol "Update QC" pada form Edit yang sama (wajib menentukan kondisi akhir tiap barang + tanggal/jam WIB & pemeriksa). Tersedia cetak PDF A4, Link Publik UUID (/bukti-penerimaan-sarpras/{token}), dan Share WA dengan template kategori BAST SARPRAS (termasuk variabel {STATUS_QC}, {NO_BAST}, {DAFTAR_BARANG}, {LINK_PUBLIK}).',
                    ],
                    [
                        'judul' => 'Standar UI/UX Tabel Modern: DateRangePicker, Live Search, AJAX & Menu Aksi Ringkas (⋮)',
                        'detail' => 'Seluruh tab /sarpras, /surat, /log-aktivitas, /analisis-tiktok, dan /pengaturan?tab=wa memakai DateRangePicker seragam (Hari Ini, 7 Hari Terakhir, Bulan Ini, Bulan Lalu, Semua Waktu), Live Search debounce dengan overlay indikator "Memuat data...", serta modal AJAX tanpa me-reset nomor halaman atau filter aktif. Selain itu, seluruh tabel dengan lebih dari 3 aksi kini diseragamkan menampilkan maksimal 3 tombol utama dan menempatkan aksi sekunder (Link Publik, WA, Bukti Luar, Riwayat, Hapus, dll.) di dalam menu 3 titik (⋮) agar kolom aksi tetap rapi di Desktop & Mobile.',
                    ],
                ],
            ],
            [
                'id' => 'cek-subsidi',
                'no' => '10',
                'title' => 'Cek Kuota Komoditas Subsidi (/cek-subsidi & /cek-subsidi/aturan)',
                'badge' => 'READ-ONLY & KUOTA',
                'badge_color' => 'emerald',
                'summary' => 'Pengecekan cepat kelayakan beli komoditas subsidi (non-pupuk) secara murni read-only langsung dari histori transaksi penjualan (sales & sale_items), tanpa tombol Catat Beli, tanpa tabel log baru, dan tanpa upload foto KK.',
                'route_name' => 'cek-subsidi.index',
                'route_label' => 'Buka Cek Kuota Subsidi',
                'steps' => [
                    [
                        'judul' => 'Pencarian Live Search Warga (Nama, 16 Digit NIK, atau 16 Digit No. KK)',
                        'detail' => 'Buka /cek-subsidi (tersedia untuk seluruh user dengan izin penjualan atau master). Ketik Nama, 16 digit NIK, atau 16 digit No. KK pada 1 kotak pencarian — hasil muncul otomatis (live search debounce ~300ms, tombol clear ×, sinkron URL ?q= saat refresh) dalam format NIK/KK tersamar (masked). Jika dicari lewat No. KK dan terdapat lebih dari 1 anggota keluarga terdaftar (berdasarkan kk_hash), daftar anggota se-KK langsung dapat diklik untuk memeriksa kuota masing-masing.',
                    ],
                    [
                        'judul' => 'Kartu Status Kelayakan & Modal Riwayat Berpaginasi',
                        'detail' => 'Setiap komoditas aktif tampil dengan status tegas Hijau ("Boleh Beli") atau Merah ("Tidak Bisa / Batas Tercapai"), sisa kuota tiap lapis periode (Harian / Mingguan Senin–Minggu / Bulanan dalam zona waktu WIB), info pemakaian anggota KK lain, waktu transaksi terakhir, serta pengingat eksternal (mis. web MAP/MyPertamina). Klik "Riwayat" untuk membuka modal riwayat transaksi berpaginasi (AJAX) langsung dari sales & sale_items.',
                    ],
                    [
                        'judul' => 'Pengaturan Aturan Kuota Non-Pupuk (/cek-subsidi/aturan)',
                        'detail' => 'Khusus Manajer & Asisten Manajer. Pemilihan produk memakai dropdown Select2 yang difilter hanya menampilkan barang aktif berstatus Subsidi dan non-pupuk (validasi backend ikut menolak produk non-subsidi maupun pupuk bersubsidi). Mendukung mode acuan Per NIK, Per KK, atau Kombinasi (NIK + KK), batas 1 atau 2 lapis, serta kolom Aksi ikon saja (Edit, Aktif/Nonaktif, Hapus) yang seragam dengan Master Barang. Jika suatu barang diubah menjadi Non-Subsidi/Nonaktif di Master Produk, aturan otomatis disembunyikan dari /cek-subsidi dan diberi badge peringatan di /cek-subsidi/aturan.',
                    ],
                    [
                        'judul' => 'Contoh Seed Awal & Cakupan Non-Pupuk',
                        'detail' => 'Migrasi awal mengisi 2 aturan contoh idempoten (non-pupuk): (1) Gas LPG 3 Kg Bersubsidi (AGR-LPG-3KG) — acuan Per KK, batas 1 tabung/minggu & 4 tabung/bulan, disertai pengingat cek MAP/MyPertamina; dan (2) Beras SPHP Bulog 5 Kg (AGR-SPHP-5KG) — acuan Per NIK, batas 2 pcs/hari. Komoditas subsidi lainnya (mis. Minyakita) dapat ditambahkan kapan saja melalui /cek-subsidi/aturan.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Panduan langkah demi langkah akun Cloudflare & Turnstile (masing-masing manajer).
     *
     * @return array<string, mixed>
     */
    private function cloudflareTurnstileGuide(): array
    {
        return [
            'id' => 'cloudflare-turnstile',
            'title' => 'Cara Daftar Akun, Dapatkan API Key & Setting Cloudflare Turnstile',
            'badge' => 'KEAMANAN & ANTI-BOT',
            'summary' => 'Panduan langkah demi langkah bagi masing-masing Manajer untuk membuat akun Cloudflare gratis sendiri, mengambil Site Key & Secret Key, lalu mengaktifkan perlindungan login Cloudflare Turnstile di aplikasi.',
            'groups' => [
                [
                    'no' => '1',
                    'judul' => 'Persiapan Akun (Masing-masing Manajer)',
                    'tipe' => 'steps',
                    'items' => [
                        [
                            'label' => 'Daftar Akun Gratis',
                            'text' => 'Buka halaman pendaftaran resmi Cloudflare dan daftar akun gratis menggunakan email masing-masing manajer (tidak perlu membeli domain baru atau memindahkan DNS/hosting ke Cloudflare).',
                            'link_url' => 'https://dash.cloudflare.com/sign-up',
                            'link_label' => 'https://dash.cloudflare.com/sign-up',
                        ],
                        [
                            'label' => 'Verifikasi & Login',
                            'text' => 'Verifikasi email yang dikirim Cloudflare, lalu login ke dashboard Cloudflare.',
                        ],
                    ],
                ],
                [
                    'no' => '2',
                    'judul' => 'Membuat Widget & Mendapatkan API Key (Site Key & Secret Key)',
                    'tipe' => 'steps',
                    'items' => [
                        [
                            'label' => 'Menu Turnstile',
                            'text' => 'Di menu samping kiri dashboard Cloudflare, pilih Turnstile -> klik Add widget / Add site.',
                        ],
                        [
                            'label' => 'Widget Name',
                            'text' => 'Isi Widget name sesuai identitas gerai (mis. Login KDKMP - Nama Gerai).',
                        ],
                        [
                            'label' => 'Hostname Management / Domains',
                            'text' => 'Tambahkan domain aplikasi (mis. ny-slawi.my.id — tambahkan localhost jika ingin mencoba di komputer lokal).',
                        ],
                        [
                            'label' => 'Widget Mode: Managed',
                            'text' => 'Pilih Managed (direkomendasikan: otomatis lolos "Success!" untuk browser normal dan hanya memunculkan centang manual bila trafik mencurigakan).',
                        ],
                        [
                            'label' => 'Salin Dua Kunci',
                            'text' => 'Klik Create, lalu salin dua kunci yang muncul: Site Key (publik) dan Secret Key (rahasia).',
                        ],
                    ],
                ],
                [
                    'no' => '3',
                    'judul' => 'Memasang & Mengaktifkan di Aplikasi (/pengaturan?tab=keamanan)',
                    'tipe' => 'steps',
                    'items' => [
                        [
                            'label' => 'Buka Tab Keamanan',
                            'text' => 'Login ke aplikasi sebagai Manajer, buka menu Pengaturan -> tab Keamanan & Anti-Bot (/pengaturan?tab=keamanan).',
                        ],
                        [
                            'label' => 'Tempel Kunci API',
                            'text' => 'Tempel Site Key dan Secret Key (disimpan terenkripsi; jika dikosongkan saat edit berikutnya, key lama tetap dipertahankan).',
                        ],
                        [
                            'label' => 'Pilih Theme Widget',
                            'text' => 'Pilih tampilan widget sesuai kebutuhan: Auto / Light / Dark.',
                        ],
                        [
                            'label' => 'Rate Limiter Kustom',
                            'text' => 'Sesuaikan Rate Limiter kustom bila diperlukan (default: 5 kali per Username + IP, 20 kali per IP, reset 1 menit).',
                        ],
                        [
                            'label' => 'Tes Koneksi',
                            'text' => 'Klik Tes Koneksi untuk memastikan server hosting dapat terhubung ke endpoint siteverify Cloudflare.',
                        ],
                        [
                            'label' => 'Aktifkan & Simpan',
                            'text' => 'Aktifkan toggle "Aktifkan Cloudflare Turnstile di Halaman Login" (ON) -> klik Simpan.',
                        ],
                    ],
                ],
                [
                    'no' => '4',
                    'judul' => 'Catatan Penting & Troubleshooting',
                    'tipe' => 'notes',
                    'items' => [
                        [
                            'label' => 'Toggle OFF (default)',
                            'text' => 'Login berjalan normal seperti biasa tanpa memanggil API Cloudflare; wizard /install dan .env tidak perlu diubah.',
                        ],
                        [
                            'label' => 'Kenapa langsung Success! tanpa klik centang?',
                            'text' => 'Normal pada mode Managed untuk browser tepercaya; centang manual baru muncul pada trafik mencurigakan (VPN/proxy/Incognito).',
                        ],
                        [
                            'label' => 'Hubungan dengan "Ingat saya di perangkat ini"',
                            'text' => 'Selama user mencentang Ingat saya dan tidak logout, browser otomatis login kembali tanpa perlu melewati Turnstile berulang kali.',
                        ],
                        [
                            'label' => 'Jika toggle ON tetapi key kosong',
                            'text' => 'Sistem otomatis auto-bypass agar manajer tidak terkunci.',
                        ],
                        [
                            'label' => 'Jalur darurat saat server timeout ke Cloudflare',
                            'text' => 'Ubah nilai turnstile_enabled menjadi \'0\' pada tabel app_settings (lalu bersihkan cache bila perlu).',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Peta alur relasi antar-modul agar pengguna memahami keterkaitan data & aturan terbaru.
     *
     * @return array<int, array<string, string>>
     */
    private function moduleRelations(): array
    {
        return [
            [
                'alur' => 'Penjualan -> Setoran Agrinas -> Rekonsiliasi AI -> Link Publik / WA / PDF A4',
                'komponen' => '/penjualan?tab=setoran-agrinas, agrinas_bank_accounts, agrinas_transfers, GeminiAiService, /pengaturan?tab=wa',
                'keterangan' => 'Rekening tujuan diambil dari CRUD Rekening Agrinas (snapshot disimpan di transaksi). 2 dokumen utama (struk_close_shift & bukti_transfer, maks. 15 MB) + lampiran bebas dianalisis AI 3-arah (1 shift = 1 struk, default tunai, tanpa Total Kas). Setelah validasi user, terbit PDF A4, Link Publik /bukti-setoran-agrinas/{token}, & pesan WA kategori setoran_agrinas.',
            ],
            [
                'alur' => 'Backup, Reset Data & Diagnostik Penyimpanan Setoran Agrinas',
                'komponen' => 'DataResetService, JsonBackupRestoreService, StorageDiagnosticService',
                'keterangan' => 'Reset Fresh menghapus agrinas_bank_accounts & agrinas_transfers; Reset Transaksi hanya menghapus agrinas_transfers (master rekening tetap aman). Backup/Restore JSON & Storage Diagnostic ikut mencakup dokumen struk_close_shift_doc, bukti_transfer_doc, dan extra_attachments.',
            ],
            [
                'alur' => 'Produk / Stok -> Portal Publik (/stok & Beranda /)',
                'komponen' => 'products (stok_jual, stok_gudang), PublicPortalController, /stok',
                'keterangan' => 'Halaman /stok, dropdown kategori, dan pratinjau stok di Beranda Portal hanya menampilkan barang aktif yang masih tersedia (stok_jual > 0 OR stok_gudang > 0). Badge status memakai max(stok_jual, 0) + max(stok_gudang, 0) tanpa angka stok eksak. Inventaris internal admin tidak berubah.',
            ],
            [
                'alur' => 'Autentikasi (auth) -> Buku Tamu (Public ON & Public OFF)',
                'komponen' => 'routes/web.php, GET /, GET /buku-tamu, POST /buku-tamu',
                'keterangan' => 'Pengisian & pengiriman Buku Tamu (POST /buku-tamu) selalu wajib login baik saat Public ON maupun OFF (dilengkapi throttle:10,1). Saat Public OFF riwayat kunjungan di / tetap terlihat umum namun tombol & modal isi diganti tautan login; saat Public ON halaman /buku-tamu hanya dibuka setelah login.',
            ],
            [
                'alur' => 'STB -> QC Droping -> Stok Gudang / Etalase -> Retur & Ex-Retur QC',
                'komponen' => '/stb, /qc-gudang, /bukti-stb/{token}, /bukti-qc/{token}',
                'keterangan' => 'Barang baik dari QC menambah Stok Gudang & Batch Kedaluwarsa; barang rusak masuk antrean Retur. Barang retur yang dialihkan ke stok jual membuat batch Ex-Retur QC dengan HPP snapshot (non-destruktif) dan bisa Batal Alih selama belum terjual di POS.',
            ],
            [
                'alur' => 'SARPRAS & Utilitas <-> Operasional & Laporan Keuangan',
                'komponen' => '/sarpras (5 Tab), /operasional, /laporan, /bukti-kejadian/{token}, /bukti-penerimaan-sarpras/{token}',
                'keterangan' => 'Log Utilitas & BBM berdana Kas Sendiri otomatis membuat/memperbarui baris terkunci "Auto: Utilitas" / "Auto: BBM" di /operasional; Voucher / Bantuan dicatat Rp 0 tanpa memotong saldo kas. BAST SARPRAS (Tab 5) murni arsip tanpa mengubah qty aset.',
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
                'slot' => 'Profil / Avatar Akun',
                'menu' => '/profil',
                'maks' => '1 foto',
                'batas' => '≤ 2 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '512 × 512 px',
                'rasio' => '1:1 (Persegi)',
                'lokasi' => 'Hosting (storage/app/public/avatars/)',
                'tips' => 'Posisikan wajah di tengah bingkai agar rapi saat dipotong bulat di navbar/sidebar.',
            ],
            [
                'slot' => 'Banner Beranda Portal',
                'menu' => '/portal/banner',
                'maks' => '1 foto / banner',
                'batas' => '≤ 1 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '1440 × 480 px',
                'rasio' => '3:1 (Landscape Lebar)',
                'lokasi' => 'Hosting (public/uploads/banners/)',
                'tips' => 'Taruh objek/teks utama di bagian tengah-atas agar tidak tertutup judul overlay di bawah.',
            ],
            [
                'slot' => 'Thumbnail / Sampul Artikel',
                'menu' => '/portal/artikel',
                'maks' => '1 foto / artikel',
                'batas' => 'Kompres ≤ 1 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '1280 × 720 px',
                'rasio' => '16:9 (Landscape)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Gunakan foto horizontal terang; kartu berita publik memotong rapi dalam rasio 16:9.',
            ],
            [
                'slot' => 'Gambar Inline Artikel & Catatan',
                'menu' => '/portal/artikel & /catatan-akun',
                'maks' => 'Sesuai isi',
                'batas' => 'Kompres ≤ 1 MB (upload ≤ 15 MB di Catatan)',
                'format' => 'JPG/JPEG, PNG, WEBP, GIF',
                'ukuran' => 'Lebar 800–1200 px',
                'rasio' => '16:9 atau 4:3',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Server otomatis menyesuaikan lebar maks. 1280 px agar ringan & tajam di web maupun cetak A4.',
            ],
            [
                'slot' => 'Poster Infografis & Promo',
                'menu' => '/portal/infografis',
                'maks' => '1 foto / item',
                'batas' => 'Kompres ≤ 1 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '1200 × 900 px / 1080 × 1080 px',
                'rasio' => '4:3 (atau 1:1)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Gunakan huruf besar & jelas; kartu memakai rasio 4:3 dan zoom penuh saat diklik.',
            ],
            [
                'slot' => 'Foto Barang / Katalog Stok',
                'menu' => '/master?tab=produk (/stok)',
                'maks' => '1 foto / produk',
                'batas' => '≤ 500 KB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '800 × 600 px / 800 × 800 px',
                'rasio' => '4:3 (atau 1:1)',
                'lokasi' => 'Hosting (public/uploads/produk/)',
                'tips' => 'Foto kemasan produk di latar bersih; tetap rapi bila belum ada foto.',
            ],
            [
                'slot' => 'Logo Utama & Logo Kop Surat',
                'menu' => '/pengaturan?tab=logo',
                'maks' => '1 foto / slot',
                'batas' => '≤ 500 KB',
                'format' => 'PNG (disarankan transparan)',
                'ukuran' => '512 × 512 px',
                'rasio' => '1:1 (Persegi)',
                'lokasi' => 'Hosting (public/uploads/logos/)',
                'tips' => 'Latar transparan menyatu rapi di navbar putih, dashboard, maupun Kop Surat PDF A4.',
            ],
            [
                'slot' => 'Pas Foto SDM & Testimoni',
                'menu' => '/sdm, /portal/tentang-struktur, /portal/testimoni',
                'maks' => '1 foto / orang',
                'batas' => 'Kompres ≤ 1 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '400 × 400 px',
                'rasio' => '1:1 (Persegi)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Posisikan wajah di tengah frame karena ditampilkan bulat (lingkaran).',
            ],
            [
                'slot' => 'Foto KTP SDM',
                'menu' => '/sdm',
                'maks' => '1 foto / pegawai',
                'batas' => 'Kompres ≤ 2 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '1280 × 800 px',
                'rasio' => '16:10 (Landscape)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Pastikan NIK & tulisan pada KTP terbaca jelas tanpa pantulan cahaya.',
            ],
            [
                'slot' => 'Lampiran Foto UMKM (Internal)',
                'menu' => '/umkm',
                'maks' => 'Maks. 5 foto',
                'batas' => 'Pra-kompresi ≤ 10 MB → kompres ≤ 1 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '1280 × 960 px',
                'rasio' => '4:3 (Landscape)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Data UMKM tetap tersimpan ke DB bila unggah foto ke Telegram mengalami kendala.',
            ],
            [
                'slot' => 'Lampiran Foto Pendaftaran Mandiri UMKM',
                'menu' => '/daftar-umkm/{token}',
                'maks' => 'Maks. 5 foto',
                'batas' => '≤ 1 MB / foto',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '1280 × 960 px',
                'rasio' => '4:3 (Landscape)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Lampirkan foto produk atau tempat usaha terang; tampil rapi di grid 2 kolom PDF A4.',
            ],
            [
                'slot' => 'Dokumen Petani e-RDKK',
                'menu' => '/master?tab=konsumen',
                'maks' => 'Maks. 2 file',
                'batas' => 'Kompres ≤ 2 MB (PDF ≤ 5 MB)',
                'format' => 'JPG/JPEG, PNG, WEBP, PDF',
                'ukuran' => '1280 × 960 px',
                'rasio' => '4:3 / A4',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Foto penuh dokumen tanpa bagian tepi terpotong.',
            ],
            [
                'slot' => 'Selfie Absensi GPS',
                'menu' => '/absensi',
                'maks' => '1 foto / presensi',
                'batas' => 'Kompres ≤ 2 MB',
                'format' => 'JPG/JPEG',
                'ukuran' => '720 × 960 px',
                'rasio' => '3:4 (Kamera Langsung)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Otomatis dibubuhi watermark waktu server, GPS & hash #VERIF.',
            ],
            [
                'slot' => 'STB, QC Droping, Retur & Sirkulasi Gas',
                'menu' => '/stb & /qc-gudang',
                'maks' => 'Maks. 5 foto',
                'batas' => 'Kompres ≤ 2 MB (PDF ≤ 5 MB)',
                'format' => 'JPG/JPEG, PNG, WEBP, PDF',
                'ukuran' => '1280 × 960 px',
                'rasio' => '4:3 (Landscape)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Sertakan label batch/expired & kondisi fisik barang dengan fokus tajam.',
            ],
            [
                'slot' => 'Bukti Aplikasi Luar & Penyerahan Pupuk',
                'menu' => '/penjualan',
                'maks' => 'Maks. 5 foto (pupuk)',
                'batas' => '≤ 10 MB (pra-kompresi / PDF)',
                'format' => 'JPG/JPEG, PNG, WEBP, PDF',
                'ukuran' => '1280 × 960 px',
                'rasio' => '4:3 / Screenshot Jelas',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Hindari screenshot buram agar nomor nota & nominal mudah diaudit.',
            ],
            [
                'slot' => 'Struk Close Shift & Bukti Transfer Agrinas',
                'menu' => '/penjualan?tab=setoran-agrinas',
                'maks' => '2 utama + lampiran bebas',
                'batas' => '≤ 15 MB / file',
                'format' => 'PDF, JPG/JPEG, PNG, WEBP',
                'ukuran' => 'Lebar ≥ 1024 px',
                'rasio' => 'Portrait / PDF A4',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Pastikan nominal, tanggal & rekening terlihat utuh agar akurat dibaca AI 3-arah.',
            ],
            [
                'slot' => 'Aset & Kejadian SARPRAS (Sebelum/Sesudah)',
                'menu' => '/sarpras',
                'maks' => 'Maks. 5 foto / blok',
                'batas' => 'Kompres ≤ 2 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '1280 × 960 px',
                'rasio' => '4:3 (Landscape)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Ambil foto dari sudut yang sama untuk perbandingan sebelum vs sesudah.',
            ],
            [
                'slot' => 'Struk Utilitas & BBM Kendaraan',
                'menu' => '/sarpras?tab=utilitas & ?tab=bbm',
                'maks' => 'Maks. 2 foto',
                'batas' => 'Kompres ≤ 2 MB',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => '960 × 1280 px',
                'rasio' => '3:4 (Portrait)',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Fokuskan foto pada nominal, liter, dan angka odometer/meter listrik.',
            ],
            [
                'slot' => 'Operasional, Kunjungan, Buku Tamu & Arsip Surat',
                'menu' => '/operasional, /buku-tamu, /surat',
                'maks' => 'Maks. 5 foto (PDF surat ≤ 10 MB)',
                'batas' => 'Kompres ≤ 2 MB',
                'format' => 'JPG/JPEG, PNG, WEBP, PDF',
                'ukuran' => '1280 × 960 px',
                'rasio' => '4:3 / A4',
                'lokasi' => 'Telegram Cloud',
                'tips' => 'Gunakan pencahayaan cukup supaya tanda tangan & nominal nota terbaca saat cetak A4.',
            ],
            [
                'slot' => 'Scan Foto AI (Struk POS & KTP/KK)',
                'menu' => '/penjualan & /master',
                'maks' => 'Sementara (dihapus otomatis)',
                'batas' => '≤ 10 MB / foto',
                'format' => 'JPG/JPEG, PNG, WEBP',
                'ukuran' => 'Lebar ≥ 1024 px',
                'rasio' => 'Sesuai Objek',
                'lokasi' => 'Temp Server (Auto-Delete)',
                'tips' => 'Foto tegak lurus tanpa silau meningkatkan akurasi pembacaan AI; dihapus setelah selesai.',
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
                    'Lampirkan bukti iPubers / Pertamina / QRIS lewat menu ⋮ -> Bukti Aplikasi Luar, koreksi selisih lewat Edit / Koreksi Penjualan, & kirim laporan harian via tombol Kirim Laporan WA.',
                ],
            ],
            [
                'role' => 'Pramuniaga / Gudang',
                'fokus' => 'Kesesuaian fisik stok gudang, rak display, konversi satuan POS, QC Droping & pemeriksaan aset SARPRAS',
                'tugas' => [
                    'Input STB di halaman penuh menggunakan Kalkulator Konversi ke Satuan Terkecil POS.',
                    'Lakukan QC Droping via modal "QC Sekarang" (Baik <-> Rusak otomatis terhitung dua arah; pisahkan barang baik vs rusak ke Retur), kelola Pengalihan Retur ke Stok Jual bila diminta pembeli, & bagikan Link Publik STB/QC.',
                    'Catat Transfer Stok Gudang -> Etalase setiap mengisi rak toko, rapikan stok minus sementara via STB atau Koreksi Stok (ikon timbangan), serta buat/update Berita Acara Penerimaan/Pengambilan SARPRAS (/sarpras?tab=penerimaan) beserta status QC fisiknya.',
                    'Sesuaikan manual sisa batch kedaluwarsa (qty_sisa) & cek susunan Rak Display secara berkala.',
                ],
            ],
            [
                'role' => 'Supir',
                'fokus' => 'Pemakaian BBM kendaraan operasional, pencatatan odometer & pelaporan insiden armada di SARPRAS',
                'tugas' => [
                    'Catat setiap pengisian BBM kendaraan pada /sarpras?tab=bbm (pilih kendaraan, isi kilometer odometer terkini, jumlah liter, nominal / Voucher Bantuan, dan foto struk SPBU).',
                    'Pastikan angka odometer sesuai panel kendaraan (sistem memberi peringatan apabila odometer lebih kecil dari catatan sebelumnya).',
                    'Segera buat Laporan Kejadian di /sarpras?tab=kejadian jika terjadi kendala/kerusakan armada beserta foto kondisi awal.',
                ],
            ],
            [
                'role' => 'Asisten Manajer / Admin',
                'fokus' => 'Kelengkapan dokumen pelaporan, Scan KTP/KK wilayah, UMKM, SARPRAS, Catatan & Akun, & verifikasi awal',
                'tugas' => [
                    'Kelola Master Warga (RT/RW 3 digit & Scan KTP/KK Auto-Cross Check Warga Desa/Luar Desa), Data UMKM Desa, Catatan & Akun (rumus KaTeX & arsip akun), SARPRAS & Utilitas (tagihan PLN/Wi-Fi/PDAM & insiden), & Operasional/Reimburse.',
                    'Lakukan audit transaksi POS bila ada selisih harga/qty melalui fitur Edit / Koreksi Penjualan, serta kelola kategori produk & konten Draft Portal Publik.',
                    'Siapkan laporan Terpadu/SHU, Sebaran Subsidi, & Rekap Konsumen untuk rapat pengurus.',
                ],
            ],
            [
                'role' => 'Manajer',
                'fokus' => 'Pengawasan menyeluruh, verifikasi setoran Agrinas harian, Gemini AI, SARPRAS Verval, keamanan & backup data',
                'tugas' => [
                    'Jaga sinkronisasi harga Master Produk, kelola Rekening Agrinas (snapshot), verifikasi Setoran Agrinas 3-arah (1 shift = 1 struk, 2 dokumen maks. 15 MB + lampiran bebas, validasi wajib user) beserta Link Publik /bukti-setoran-agrinas/{token}, & pantau Grafik Bauran Retail vs Subsidi.',
                    'Kelola Template Verval Kemenkop 70 Sub-Item di /sarpras?tab=aset, konfigurasi & kuota Gemini AI (/pengaturan/gemini-ai), Template Pesan WA (/pengaturan?tab=wa), Matriks Hak Akses, serta Hapus Massal Aman (Orphan-Safe Bulk Delete).',
                    'Pantau Log Aktivitas & Audit Sesi User (status online, IP, ISP, & cetak PDF ber-Kop), serta pastikan Telegram Cloud aktif untuk arsip foto, link publik STB/QC/Kejadian, & rotasi 10 Backup SQL.',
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
                'cek' => 'Buka /penjualan?tab=setoran-agrinas, pastikan Rekening Agrinas aktif, unggah 2 dokumen utama (struk_close_shift & bukti_transfer maks. 15 MB) + lampiran pelengkap bebas, jalankan Analisis AI 3-arah (1 shift = 1 struk, default tunai, bukan Total Kas), centang validasi wajib user, simpan, lalu bagikan Link Publik / PDF A4 / WA.',
                'target' => 'Selisih Rp 0 & tervalidasi',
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
                'masalah' => 'Pengeluaran "Auto: Utilitas" atau "Auto: BBM" tidak bisa diedit atau dihapus langsung di menu /operasional',
                'solusi' => 'Entri tersebut disinkronkan dua arah secara otomatis dari modul SARPRAS & Utilitas (/sarpras?tab=utilitas atau ?tab=bbm). Silakan ubah atau hapus catatan langsung di modul SARPRAS agar kas Operasional dan riwayat aset/voucher tetap konsisten.',
            ],
            [
                'masalah' => 'Aset SARPRAS ditolak saat Hapus Terpilih (Bulk Delete) atau Import XLSX gagal di sebagian baris',
                'solusi' => 'Aset yang masih memiliki riwayat Laporan Kejadian atau Log BBM dilindungi oleh Orphan-Safe Guard dan otomatis dilewati tanpa menghapus riwayatnya. Pada Import XLSX, sistem otomatis mengunduh file log .txt berisi nomor baris dan alasan penolakan (misal kategori tidak cocok atau qty tidak valid) agar mudah diperbaiki sebelum di-import ulang.',
            ],
            [
                'masalah' => 'Tombol "Batal Alih" pada Pengalihan Retur ke Stok Jual ditolak oleh sistem',
                'solusi' => 'Batal Alih hanya diizinkan selama stok batch Ex-Retur QC belum berkurang dan belum ada penjualan POS atas produk tersebut sejak waktu pengalihan. Apabila sebagian/seluruh stok sudah terjual di kasir, sistem otomatis menolak pembatalan agar saldo stok dan laporan penjualan tetap konsisten.',
            ],
            [
                'masalah' => 'Status Berita Acara SARPRAS (?tab=penerimaan) gagal diubah menjadi "Sudah di-QC"',
                'solusi' => 'Pastikan seluruh baris barang pada Berita Acara sudah diubah kondisi akhirnya (tidak boleh tersisa "Belum di-QC") serta Tanggal/Jam QC dan Nama Pemeriksa QC telah terisi.',
            ],
            [
                'masalah' => 'Tombol Simpan Setoran Agrinas tidak aktif atau muncul peringatan keras (hard warning)',
                'solusi' => 'Pastikan Rekening Agrinas sudah dipilih, analisis AI tidak sedang berjalan, tidak ada selisih nominal yang belum diselesaikan (Selisih != 0), dan checkbox validasi wajib user sudah dicentang. Ingat aturan 1 shift = 1 struk dan sistem tidak pernah memakai "Total Kas" (sudah termasuk Saldo awal).',
            ],
            [
                'masalah' => 'Barang kosong tidak muncul di /stok atau pengunjung belum login tidak bisa mengisi Buku Tamu',
                'solusi' => 'Kedua hal tersebut adalah aturan keamanan & tampilan terbaru: halaman publik /stok, dropdown kategori, dan pratinjau Beranda Portal hanya menampilkan barang aktif dengan stok_jual > 0 atau stok_gudang > 0 (inventaris internal admin tetap lengkap). Sementara itu, pengisian Buku Tamu (POST /buku-tamu) wajib login baik saat Public ON maupun Public OFF.',
            ],
            [
                'masalah' => 'Tombol Scan AI tidak aktif atau muncul peringatan kuota harian Gemini habis',
                'solusi' => 'Jika kuota gratis harian Google AI Studio tercapai (HTTP 429), Auto-Shutoff mematikan tombol AI sementara hingga reset pukul 15.00 WIB (ditampilkan hitung mundur di /pengaturan/gemini-ai). Selama AI jeda, seluruh form Produk, Penjualan, dan KTP/KK tetap berjalan normal 100% secara manual.',
            ],
        ];
    }
}

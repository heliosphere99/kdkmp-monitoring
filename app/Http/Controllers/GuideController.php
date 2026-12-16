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
                        'judul' => 'Qty, Tanggal Transaksi & Kanal Bayar HARUS Sama dengan Nota POS Hari Itu',
                        'detail' => 'Jangan menggabungkan penjualan lintas tanggal ke dalam 1 nota dan jangan menunda pencatatan ke hari berikutnya tanpa menyesuaikan field Tanggal Transaksi ke tanggal & jam terjadinya nota di POS utama. Kesamaan tanggal dan metode pembayaran (Tunai vs QRIS/Transfer) menentukan akurasi setoran Agrinas dan selisih kasir saat Close Shift.',
                    ],
                    [
                        'judul' => 'Cara Koreksi Bila Harga/Qty Sudah Terlanjur Selisih',
                        'detail' => 'Buka Penjualan -> tab Penjualan & Penyaluran Pupuk -> atur Periode Transaksi sesuai tanggal nota -> klik tombol ikon pensil (Edit / Koreksi Penjualan). Pada mode Edit, Kasir/Manajer dapat mengoreksi harga satuan, qty, metode bayar, dan konsumen; sistem otomatis membalikkan stok lama, menerapkan stok baru, serta menghitung ulang rekap shift.',
                    ],
                    [
                        'judul' => 'Satu Acuan Satuan Terkecil POS',
                        'detail' => 'Seluruh stok gudang, stok etalase/jual, STB, rak, dan transaksi POS memakai 1 satuan jual terkecil yang sama dengan POS kasir (misal: Pcs, Sachet, Kg, Sak 5 Kg, Tabung 3 Kg). Gunakan kalkulator konversi bertingkat saat input STB bila faktur distributor masih memakai Dus/Bal/Karton.',
                    ],
                    [
                        'judul' => 'Perubahan Harga Antar-Hari (Contoh: Hari Ini Rp 45.000 -> Besok Rp 47.000) & Catatan HPP',
                        'detail' => 'Saat nota disimpan, harga jual pada hari itu dikunci permanen di rincian transaksi (sale_items). Contoh: nota hari ini tersimpan Rp 45.000, lalu besok harga di Master Produk diubah ke Rp 47.000 — maka omzet, struk, riwayat konsumen, dan setoran Agrinas hari ini TETAP Rp 45.000 (tidak ikut berubah), sedangkan penjualan besok memakai Rp 47.000. Catatan khusus: estimasi laba/HPP dihitung memakai harga_beli aktif di Master Produk, dan untuk input susulan nota kemarin saat harga hari ini sudah naik, simpan nota bertanggal kemarin lalu ubah harga satuannya ke Rp 45.000 lewat tombol Edit / Koreksi Penjualan.',
                    ],
                ],
            ],
            [
                'id' => 'master-data',
                'no' => '2',
                'title' => 'Persiapan & Pembaruan Master Data (/master)',
                'badge' => 'FONDASI DATA',
                'badge_color' => 'teal',
                'summary' => 'Semua transaksi POS dan STB bersumber dari Master Data agar penamaan, harga harian, penyalur, dan identitas warga seragam.',
                'route_name' => 'master.index',
                'route_label' => 'Buka Master Data',
                'steps' => [
                    [
                        'judul' => 'Master Produk & Pembaruan Harga Harian',
                        'detail' => 'Isi SKU, Barcode, Nama Produk, Sumber (AGRINAS atau UMKM), Penyalur, Satuan POS, dan Harga Beli/Harga Jual sesuai harga POS hari itu. Setiap perubahan harga otomatis tercatat pada Riwayat Perubahan Harga. Tersedia Import/Export Excel (.xlsx) 2 tahap dengan preview & Cetak Label Rak A4.',
                    ],
                    [
                        'judul' => 'Master Penyalur & Relasi UMKM Desa',
                        'detail' => 'Daftarkan PT. Agrinas Pangan Nusantara, Agen Pertamina LPG, maupun mitra UMKM lokal di tab Penyalur. UMKM yang sudah didata di menu Data UMKM Desa dapat langsung ditautkan menggunakan Select2 atau tombol Sync ke Penyalur.',
                    ],
                    [
                        'judul' => 'Master Warga, Anggota Koperasi & Petani e-RDKK',
                        'detail' => 'Warga Desa wajib memiliki RT & RW format 3 digit standar KTP/Dukcapil (contoh: 001 / 005) agar rekap distribusi subsidi per RT/RW akurat. NIK & No. KK terenkripsi AES-256 (hanya Manajer yang dapat membuka melalui audit log). Tersedia fitur Scan KTP/KK 1-per-1 dengan pencocokan DB serta Import/Export Excel.',
                    ],
                    [
                        'judul' => 'Master Satuan & Kanal Pembayaran',
                        'detail' => 'Pastikan seluruh satuan POS (Pcs, Kg, Sak, Tabung, Botol, dll.) dan kanal non-tunai (QRIS, Transfer BRI/Mandiri, dll.) aktif sebelum kasir membuka shift.',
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
                        'judul' => 'Langkah 3: Transfer Stok Gudang -> Stok Jual / Etalase',
                        'detail' => 'Pada tab Stok di QC & Gudang, lakukan Transfer ke Etalase POS agar saldo Stok Jual bertambah sesuai barang yang dipajang di toko.',
                    ],
                    [
                        'judul' => 'Langkah 4: Batch Kedaluwarsa (Manual), Rak Display & Riwayat Barang',
                        'detail' => 'Penyesuaian sisa stok batch kedaluwarsa (qty_sisa) dilakukan secara manual di tab Kedaluwarsa karena penentuan barang dengan tanggal ED mana yang terjual di kasir hanya diketahui secara fisik di rak. Susunan rak dipantau di Manajemen Rak & Display, sedangkan seluruh jejak masuk/keluar tercatat di /riwayat-barang.',
                    ],
                ],
            ],
            [
                'id' => 'penjualan-shift-agrinas',
                'no' => '4',
                'title' => 'Alur Kasir Harian: Open Shift -> POS -> Bukti -> Close Shift -> Setoran Agrinas',
                'badge' => 'ANTI SELISIH KAS',
                'badge_color' => 'amber',
                'summary' => 'Siklus transaksi harian dirancang mengikuti 1 hari operasional kasir agar selaras dengan rekap POS utama dan kewajiban setor harian PT. Agrinas.',
                'route_name' => 'penjualan.index',
                'route_label' => 'Buka Penjualan & Shift',
                'steps' => [
                    [
                        'judul' => '1. Wajib Open Shift Harian (Konfirmasi SweetAlert2)',
                        'detail' => 'Di awal hari/sesi kasir, masukkan Modal Awal Kas (Rp) sesuai uang tunai di laci kasir lalu konfirmasi dialog Open Shift. Transaksi penjualan terkunci sebelum Open Shift dilakukan.',
                    ],
                    [
                        'judul' => '2. Input Penjualan POS (Samakan dengan POS & Harga Hari Itu)',
                        'detail' => 'Pilih Konsumen (bisa tambah cepat via + Baru), pilih barang & qty sesuai POS utama, pastikan total tagihan cocok dengan harga hari itu, pilih metode pembayaran (jika Tunai isi nominal diterima atau biarkan kosong untuk Uang Pas). Untuk pupuk bersubsidi isi MT 1/2/3 & foto penyerahan.',
                    ],
                    [
                        'judul' => '3. Arsip Bukti Aplikasi Luar ke Telegram Cloud (iPubers / Pertamina / QRIS)',
                        'detail' => 'Lampirkan hingga 5 file (Foto otomatis dikompres <= 2 MB atau PDF maks. 5 MB) saat input nota POS atau susulan lewat tab Riwayat Konsumen (ikon klip/plus/mata). Gunakan filter "Belum Ada Bukti" untuk memastikan seluruh transaksi subsidi punya bukti sah.',
                    ],
                    [
                        'judul' => '4. Cek Grafik & Koreksi Nota Bila Ada Selisih',
                        'detail' => 'Di tab Riwayat Konsumen tersedia 3 mode grafik tren omzet (Agrinas vs UMKM, Warga Desa vs Luar Desa, dan Subsidi vs Non-Subsidi+UMKM). Di tab Penjualan Barang tersedia Top 7 berdasarkan Omzet, Qty, dan Frekuensi Nota. Bila ditemukan selisih input, koreksi nota lewat tombol Edit di tab Penjualan sebelum Close Shift.',
                    ],
                    [
                        'judul' => '5. Proses Close Shift & Kirim Laporan WhatsApp',
                        'detail' => 'Di akhir hari, buka tab Rekonsiliasi Tutup Shift, hitung uang fisik tunai di laci kasir, masukkan ke Tunai Fisik Laci, lalu periksa dialog konfirmasi SweetAlert2 (Modal Awal + Tunai Sistem vs Uang Fisik = Selisih). Setelah ditutup, kirim laporan lengkap (jumlah nota, nominal, rincian pembayaran, list barang) via tombol Kirim Laporan WA.',
                    ],
                    [
                        'judul' => '6. Setoran Transfer ke Rekening PT. Agrinas',
                        'detail' => 'Buka tab Bukti Transfer Rekening Agrinas, pilih Shift Harian yang sudah ditutup (sistem otomatis memisahkan omzet tunai wajib setor vs non-tunai), input nominal & referensi transfer, lalu unggah bukti transfer untuk diverifikasi Manajer.',
                    ],
                ],
            ],
            [
                'id' => 'umkm-arsip-kalender',
                'no' => '5',
                'title' => 'UMKM Desa, Operasional, Buku Tamu, Kalender & Surat Menyurat',
                'badge' => 'KEMITRAAN & ARSIP',
                'badge_color' => 'sky',
                'summary' => 'Mendukung pendataan mitra desa, jadwal kegiatan gerai, pengeluaran kas operasional, dan tata naskah resmi ber-Kop Surat.',
                'route_name' => 'umkm.index',
                'route_label' => 'Buka Data UMKM',
                'steps' => [
                    [
                        'judul' => 'Pendataan & Kemitraan UMKM Desa (/umkm)',
                        'detail' => 'Kelola profil UMKM binaan dengan pilihan ambil cepat dari Master Warga, alamat wilayah API Indonesia (Select2), legalitas (NIB/Halal/PIRT/NPWP), hingga 5 foto ke Telegram Cloud, Import/Export Excel, Cetak A4 Landscape, serta sinkronisasi 1 klik ke Master Penyalur.',
                    ],
                    [
                        'judul' => 'Buku Tamu Publik (/) & Kalender Agenda (/kalender)',
                        'detail' => 'Tamu eksternal (Kodim, Agrinas, Bulog, Pertamina, Dinas) dapat mengisi Buku Tamu di halaman depan (/) tanpa login. Seluruh jadwal libur, rencana dropping, rapat, STB, penjualan, expired, tamu, dan presensi terangkum otomatis di Kalender Agenda.',
                    ],
                    [
                        'judul' => 'Pengeluaran Operasional (/operasional), Surat (/surat) & Kop Surat (/kop-surat)',
                        'detail' => 'Catat pengeluaran kas gerai/voucher Agrinas/dana pribadi (plus status reimburse), arsipkan surat masuk/keluar ke Telegram Cloud, dan atur desain Kop Surat Otomatis (logo kiri/kanan, font, warna aksen, kabupaten/kota tanda tangan) yang dipakai seluruh cetakan A4.',
                    ],
                ],
            ],
            [
                'id' => 'sdm-laporan-manajer',
                'no' => '6',
                'title' => 'SDM, Absensi GPS, Laporan SHU & Administrasi Khusus Manajer',
                'badge' => 'MANAJEMEN & AUDIT',
                'badge_color' => 'indigo',
                'summary' => 'Pemantauan kehadiran pegawai, pelaporan terpadu bulanan, serta pengamanan data sistem khusus Manajer.',
                'route_name' => 'laporan.index',
                'route_label' => 'Buka Laporan & SHU',
                'steps' => [
                    [
                        'judul' => 'Absensi GPS Pegawai (/absensi) & Papan Kehadiran (/papan-kehadiran)',
                        'detail' => 'Pegawai wajib selfie langsung dari kamera saat masuk/pulang. Foto otomatis distempel permanen (watermark waktu server WIB, koordinat GPS, nama/role, dan kode hash #VERIF) sebelum diarsipkan ke Telegram Cloud.',
                    ],
                    [
                        'judul' => 'Laporan Terpadu & SHU (/laporan) + Analisis TikTok (/analisis-tiktok)',
                        'detail' => 'Menyajikan laporan Keuangan & SHU, Peringkat Konsumen, Sebaran Barang Subsidi (termasuk grafik harian/bulanan & verifikasi Warga Desa), Pupuk e-RDKK, Stok & Expired, serta Rekap SDM, lengkap dengan Preview Cetak A4 dan Export Excel.',
                    ],
                    [
                        'judul' => 'Kontrol Khusus Manajer (/pengaturan, /log-aktivitas, /pengaturan/storage-telegram)',
                        'detail' => 'Manajer dapat mengatur Matriks Hak Akses per role/pegawai, memantau Log Aktivitas & status Online/IP/ISP seluruh user, melakukan tes & rotasi 10 Backup SQL otomatis ke Telegram Cloud, memperbarui aplikasi via ZIP (/pengaturan/update-app), serta Reset Data untuk instalasi koperasi baru.',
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
                        'detail' => 'Secara bawaan instalasi baru, Portal Publik bernilai OFF (URL / masuk ke halaman Jam WIB & Buku Tamu internal, sedangkan /tentang, /stok, /artikel, /infografis, /unduhan otomatis dialihkan ke Login/Dashboard). Admin tetap bisa menyusun konten Draft sebelum mengubah saklar ke ON agar Beranda Publik & menu navbar Buku Tamu tampil ke masyarakat.',
                    ],
                    [
                        'judul' => 'Status Cepat Draft vs Published & Standar Ukuran Foto',
                        'detail' => 'Banner Beranda (1440x480 px, rasio 3:1) disimpan di public/uploads/banners/; Sampul Artikel (1280x720 px, 16:9), Infografis/Promo (1200x900 px / 4:3), Foto Testimoni & Struktur (400x400 px / 1:1), serta Pusat Unduhan (maks. 10 MB) disimpan di Telegram Cloud. Gunakan tombol Draft/Published untuk menerbitkan atau menarik konten seketika.',
                    ],
                    [
                        'judul' => 'Katalog Stok Publik (/stok), Saklar On/Off Stok, Tentang & Peta (/tentang)',
                        'detail' => 'Halaman /stok menampilkan foto barang (bila ada), harga jual, dan badge ketersediaan saja (Tersedia, Stok Menipis, Habis dari gabungan stok jual + gudang) tanpa angka stok eksak; tampilan menu /stok & cuplikannya di Beranda dapat dimatikan sewaktu-waktu langsung dari /master maupun menu Portal & Beranda bila pencatatan stok sedang berlangsung atau ada isu sensitif. Halaman /tentang membaca polygon GeoJSON dari Pengaturan (Leaflet OSM/Satelit), tidak pernah menampilkan NIB/NPWP, dan menampilkan Pengawas, Pengurus, serta Karyawan SDM yang dicentang show_on_public_portal via proxy foto aman.',
                    ],
                    [
                        'judul' => 'Buku Tamu (Login) & Kritik Saran Anti-DDoS 5 Lapis',
                        'detail' => 'Saat Portal Publik ON, menu Buku Tamu (/buku-tamu) hanya muncul setelah pengguna login. Form Kritik & Saran untuk masyarakat di Beranda dilindungi Rate Limiter (maks. 2/10 menit & 5/hari per IP), Honeypot, Time-Trap >= 3 detik, Captcha Matematika Session, serta sanitasi input; pesan baru tampil di sub-menu Kritik & Saran Masuk lengkap dengan badge belum dibaca.',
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
                'fokus' => 'Akurasi transaksi harian, kesesuaian harga POS utama, & tutup shift nol selisih',
                'tugas' => [
                    'Lakukan Open Shift harian di awal jam buka gerai sesuai uang modal awal di laci.',
                    'Cocokkan harga jual produk di Master Produk dengan aplikasi POS utama sebelum mulai mencatat.',
                    'Catat transaksi penjualan di hari yang sama lengkap dengan pembeli, metode bayar, & bukti iPubers/Pertamina.',
                    'Proses Close Shift di akhir hari, cocokkan Tunai Fisik Laci, & kirim laporan WA.',
                ],
            ],
            [
                'role' => 'Pramuniaga / Gudang',
                'fokus' => 'Kesesuaian fisik stok gudang, rak display, konversi satuan POS & tanggal ED',
                'tugas' => [
                    'Input STB barang datang menggunakan Kalkulator Konversi ke Satuan Terkecil POS.',
                    'Lakukan QC Droping (pisahkan barang baik vs rusak ke antrean Retur).',
                    'Catat Transfer Stok Gudang -> Etalase setiap kali mengisi rak toko.',
                    'Sesuaikan manual sisa batch kedaluwarsa (qty_sisa) & cek susunan Rak Display secara berkala.',
                ],
            ],
            [
                'role' => 'Asisten Manajer / Admin',
                'fokus' => 'Kelengkapan dokumen pelaporan, UMKM, surat menyurat, & verifikasi awal',
                'tugas' => [
                    'Kelola Master Warga (RT/RW 3 digit & petani e-RDKK), Data UMKM Desa, & Operasional/Reimburse.',
                    'Lakukan audit transaksi POS bila ada selisih harga/qty melalui fitur Edit Penjualan.',
                    'Siapkan laporan Terpadu/SHU, Sebaran Subsidi, & Rekap Konsumen untuk rapat pengurus.',
                ],
            ],
            [
                'role' => 'Manajer',
                'fokus' => 'Pengawasan menyeluruh, verifikasi setoran Agrinas, keamanan data & backup',
                'tugas' => [
                    'Jaga sinkronisasi harga Master Produk, verifikasi bukti Transfer Setoran Agrinas, & pantau Grafik Bauran Retail vs Subsidi.',
                    'Pantau Log Aktivitas & Audit Sesi User (status online, IP, provider ISP, dan perubahan sensitif).',
                    'Pastikan koneksi Telegram Cloud aktif untuk arsip foto & rotasi otomatis 10 Backup SQL.',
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
                'waktu' => 'Pagi (Mulai Kasir)',
                'cek' => 'Hitung uang modal laci kasir lalu klik Open Shift Harian.',
                'target' => 'Modal awal tercatat resmi',
            ],
            [
                'waktu' => 'Saat Barang Datang',
                'cek' => 'Input STB pakai konversi ke Satuan POS -> jalankan QC Droping -> transfer stok ke Etalase POS bila dipajang.',
                'target' => 'Stok gudang & etalase sinkron',
            ],
            [
                'waktu' => 'Setiap Transaksi POS',
                'cek' => 'Samakan tanggal transaksi, item, qty, harga, pembeli (Warga/Petani), metode bayar (Tunai/Non-Tunai) dengan POS utama + lampirkan bukti aplikasi luar.',
                'target' => 'Omzet & bukti 100% cocok',
            ],
            [
                'waktu' => 'Sore / Tutup Gerai',
                'cek' => 'Cocokkan total transaksi & nominal dengan POS utama sebelum Close Shift. Bila ada salah input nota, koreksi lewat Edit Penjualan, lalu proses Tutup Shift + Kirim Laporan WA.',
                'target' => 'Selisih Kas = Rp 0',
            ],
            [
                'waktu' => 'Setelah Close Shift',
                'cek' => 'Input Setoran Transfer Agrinas (untuk porsi Tunai Agrinas yang wajib disetor) + unggah bukti transfer bank.',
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
                'solusi' => 'Simpan transaksi dengan mengisi Tanggal Transaksi sesuai waktu nota kemarin, lalu segera klik tombol Edit / Koreksi Penjualan (ikon pensil) pada nota tersebut dan ubah harga satuan dari 47.000 kembali ke 45.000. Nota hari kemarin tetap tercatat Rp 45.000 dan Master Produk hari ini tetap Rp 47.000.',
            ],
            [
                'masalah' => 'Tombol "+ Catat Transaksi Penjualan" terkunci / tidak bisa diklik',
                'solusi' => 'Kasir wajib menekan "Open Shift Hari Ini" terlebih dahulu di banner merah atas tab Penjualan atau di tab Rekonsiliasi Tutup Shift.',
            ],
            [
                'masalah' => 'Nota hari kemarin tidak muncul di daftar Penjualan',
                'solusi' => 'Secara default tab Penjualan menampilkan filter Hari Ini agar kasir fokus pada shift berjalan. Ubah DateRangePicker Periode Transaksi ke tanggal nota yang dicari.',
            ],
            [
                'masalah' => 'Qty STB di faktur tertulis Dus/Bal/Renceng, sementara di POS dijual eceran (Pcs/Sachet)',
                'solusi' => 'Aktifkan toggle "Konversi Satuan" pada baris barang di form Input STB (pilih Mode 2 Tingkat atau 3 Tingkat). Sistem mengisi total satuan POS untuk stok sekaligus menyimpan info satuan kemasan atas untuk cetakan STB.',
            ],
            [
                'masalah' => 'Selisih kas muncul saat Tutup Shift padahal uang laci sudah benar',
                'solusi' => 'Cek 3 hal: (1) Apakah ada transaksi QRIS/Transfer yang salah terinput sebagai Tunai, (2) Apakah Modal Awal saat Open Shift terisi sesuai uang modal laci, dan (3) Pastikan semua nota pada tanggal tersebut sudah terinput lengkap sesuai POS utama.',
            ],
        ];
    }
}

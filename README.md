# KDKMP Monitoring — Sistem Operasional Gerai Koperasi

Aplikasi manajemen dan monitoring operasional terpadu untuk **Koperasi Desa/Kelurahan Merah Putih (KDKMP)** berbasis **Laravel 12, Blade, Tailwind CSS, dan Alpine.js**. Dirancang ringan agar berjalan mulus di **Shared Hosting cPanel** tanpa terminal SSH, lengkap dengan wizard instalasi web (`/install`), penyimpanan dokumen/foto ke **Telegram Cloud Storage**, serta pembaruan aplikasi otomatis melalui paket `.zip`.
<img width="2256" height="1288" alt="screenshot-2026-12-07-12-58-24" src="https://github.com/user-attachments/assets/76c28227-9470-4821-9095-79debc97e6e6" />

---

## Fitur Utama

1. **Master Data, RT/RW 3 Digit Dukcapil, Excel Import/Export & Scan KTP/KK (`/master`):** Katalog barang (Agrinas Subsidi/Non-Subsidi & UMKM), relasi penyalur UMKM, riwayat perubahan harga, satuan, penyalur, data konsumen terenkripsi (AES-256 + Audit Log) dengan **kolom RT & RW terpisah standar Dukcapil (`001/005`)**, **Export/Template/Import `.xlsx` dengan preview validasi + `log.txt`**, **Scan KTP/KK + pencocokan database 1-per-1**, serta cetak label rak & barcode/QR ringkas.
2. **Rak Display & Stock Opname:** Pemetaan produk di banyak lokasi rak, perhitungan akumulasi stok display, pencatatan selisih stok opname, serta saklar opsional modul rak oleh Manajer.
3. **Penerimaan Barang (STB), Konversi Bertingkat, QC & Kedaluwarsa (`/stb`, `/qc-gudang`):** Pencatatan STB dengan kalkulator **konversi kemasan bertingkat (2 & 3 tingkat)**, cetak **SURAT TERIMA BARANG** kemasan tingkat atas sementara DB mencatat satuan POS, **Export/Template/Import STB `.xlsx`**, pemeriksaan kualitas (QC Droping), pemantauan batch kedaluwarsa, pengelolaan retur, dan sirkulasi tabung Gas LPG.
4. **Riwayat Keluar Masuk Barang (`/riwayat-barang`):** Telusuri seluruh pergerakan masuk (STB/QC, Retur Pengganti, Batch Manual, Stok Awal Master) dan keluar (Penjualan POS lengkap dengan identitas pembeli, Retur ke Penyalur, Pengambilan Gas Agen, Transfer Gudang → POS) dengan **Filter Barang (Select2)**, **DateRangePicker**, filter subsidi/segmen/kategori, **modal riwayat berpaginasi**, dan **Export `.xlsx`**.
5. **Penjualan Kasir, Konfirmasi Shift, Bukti Aplikasi Luar & Setoran Agrinas (`/penjualan`):** Transaksi harian tunai/non-tunai, **konfirmasi wajib SweetAlert2 Open/Close Shift**, unggah **arsip bukti aplikasi luar (`iPubers`, `Subsidi Tepat Pertamina`, dll.) ke Telegram Cloud**, kirim **Laporan Penjualan & Shift lengkap (jumlah transaksi, nominal, rincian bayar & list barang) via WhatsApp**, verifikasi transfer PT Agrinas, cetak struk & laporan Excel/PDF.
6. **Kalender Operasional & Agenda Terpadu (`/kalender`):** Antarmuka **Split View** (Grid 7 kolom + Panel Detail Harian) yang menggabungkan **6 sumber aktivitas** secara otomatis (Agenda Manual & Hari Libur `Tutup Operasional`, Penerimaan STB, Penjualan POS, Kedaluwarsa Batch, Buku Tamu, dan Presensi Pegawai), lengkap dengan widget **"Agenda & Jadwal 7 Hari ke Depan"** di halaman Home (`/`).
7. **Arsip Surat Masuk & Keluar (`/surat`):** Penyimpanan dokumen scan PDF langsung ke **Telegram Cloud Storage** tanpa membebani disk hosting, lengkap dengan *proxy viewer* PDF.
8. **Analisis Konten TikTok (`/analisis-tiktok`):** Penarikan metrik konten otomatis via TikWM API, pemutar video HTML5, perhitungan otomatis **Engagement Rate (ER)** beserta 4 kategori performa, filter, dan ekspor laporan.
9. **Kepegawaian / SDM & Absensi GPS (`/absensi`):** Absensi dengan validasi radius/polygon lokasi gerai, live overlay waktu WIB & GPS di kamera, **stempel watermark permanen (PHP GD) + kode hash validasi (`#VERIF-...`)** sebelum dikirim ke Telegram Cloud, serta manajemen jadwal buka & hari off karyawan.
10. **Buku Tamu Publik di Halaman Home (`/`):** Pencatatan kunjungan mitra/tamu langsung lewat modal **"+ Isi Buku Tamu"** di halaman Home tanpa login (dilindungi *rate limit* & *honeypot*), kompresi foto otomatis (`<= 1 MB`) ke Telegram Cloud, ikon mata galeri, serta edit/hapus/cetak A4 khusus petugas yang login.
11. **Diagnostik Storage & Telegram Cloud (`/pengaturan/storage-telegram`):** Khusus Manajer — memantau kuota disk hosting & ukuran database MySQL, bersihkan cache & log lama, cek koneksi Bot (`getMe`, `getChat`, latency), serta **rotasi otomatis maksimal 10 backup database `.sql` terakhir** di Telegram.
12. **Master Pengaturan & Pembaruan Aplikasi via Paket ZIP (`/pengaturan/update-app`):** Pengaturan multi-template **WhatsApp (`tab=wa`)** lengkap dengan panduan variabel & live bubble preview, layout responsif **HP/Tablet/Desktop** dengan **sidebar dapat disembunyikan** dan strip tab terkunci pada tab aktif, serta pembaruan aplikasi via file `.zip`.
13. **Log Aktivitas & Audit Sesi User (`/log-aktivitas`):** Khusus Manajer — status **Online Sekarang / Last Online / Last Login / Last Logout** seluruh akun, **deteksi alamat IP & nama provider/ISP** (Telkomsel, IndiHome, XL, dll. + badge Seluler/Wi-Fi), tab **Riwayat Login/Logout** & **Riwayat Operasional** (POS, Shift, STB, Presensi, Master, Buku Tamu, Kalender, Update App), sinkronisasi log historis, filter lengkap, serta **Cetak PDF A4 ber-kop KDKMP**. Notifikasi toast & dropdown *User Online* kini rapi di layar HP.
14. **Manajemen & Reset Data Siap Pakai Koperasi Baru (`/pengaturan/reset-data`):** Khusus Manajer — dilengkapi **deteksi volume data aktif** (`>= 10` transaksi otomatis memunculkan banner peringatan keras & mengunci tombol reset dengan *Safety Lock*), **konfirmasi berlapis SweetAlert2** (kata kunci + password Manajer), tombol **Download / Kirim Backup SQL** (disertai peringatan backup **phpMyAdmin**), serta **3 mode reset terpisah** (*Bersihkan Total Koperasi Baru*, *Reset Transaksi & Nol-kan Stok*, dan *Reset Identitas & Telegram*) sambil selalu menjaga akun SDM (`users`, `employees`), kategori barang, dan referensi UMKM.
15. **Pendataan & Kemitraan UMKM Desa (`/umkm`):** Pendataan internal UMKM mitra/pelanggan KDKMP lengkap dengan CRUD referensi dinamis (*Klasifikasi Usaha*, *Jenis Kemitraan*, *Kendala Pembinaan*), **API Wilayah Indonesia bertingkat (`api.kodewilayah.web.id`) + Select2**, **sinkronisasi ke Master Penyalur**, **maks. 5 foto (kompres ≤ 1 MB) ke Telegram Cloud**, serta **Import/Export Excel & Cetak A4 Ber-Kop Resmi**.
16. **Dashboard Modern, Grafik Tren Subsidi/Omzet & Top 7 Barang Terlaris (`/dashboard`, `/laporan`, `/penjualan`):** Dashboard interaktif responsif, grafik tren harian/bulanan **Barang Subsidi**, **Omzet Riwayat Konsumen** (Total, Agrinas, UMKM, Warga/Luar Desa, Subsidi/Non-Subsidi), dan **Top 7 Produk Paling Laku** berdasarkan Omzet/Qty/Frekuensi + cetak browser.
17. **Catatan & Akun Portal (`/catatan-akun`) & Panduan Penggunaan (`/panduan`):** Brankas **Akun Portal Koperasi** terenkripsi dengan tombol intip/salin password sekali klik, **Editor Catatan halaman penuh (CKEditor 5 Community Superbuild + KaTeX LaTeX)** dengan **upload gambar inline otomatis terkompres ≤ 1 MB ke Telegram Cloud** & hapus real-time, **Cetak A4 Ber-Kop Resmi KDKMP (Catatan & Akun dengan opsi password tersensor/terlihat)**, matriks **Hak Akses (`/pengaturan?tab=akses`)** dengan centang/hapus per kolom, serta **Buku Panduan SOP, Ukuran Media Portal & Aturan Anti-Selisih POS (`/panduan`)**.
18. **Portal Publik Terintegrasi, CRUD Kategori Produk & UX Modal/Sidebar (`/` / `/portal/*`):** Saklar Master On/Off Portal Publik di Pengaturan, **8 sub-modul manajemen konten (`Portal & Beranda`)** dengan status cepat `Draft`/`Published`, katalog stok publik (`/stok`) dengan **saklar On/Off stok sensitif** & tag **Subsidi / Non-Subsidi**, **CRUD Master Kategori Produk** tersinkron ke seluruh modul & publik, **Misi Koperasi** bernomor rapi, **urutan tampil karyawan publik**, **Lightbox Zoom**, serta **Global Modal AJAX** (modal & isian tetap terjaga saat error validasi) + **Sidebar Scroll Persistence**.

---

## Persyaratan Server (cPanel / Shared Hosting)

### 1. Lingkungan Utama
- **PHP:** `8.2` atau `8.3` *(pada cPanel + CloudLinux, atur **MultiPHP Manager** ke **`inherit`** agar mengikuti **Select PHP Version**).*
- **Database:** MySQL `8.0+` atau MariaDB `10.4+` (dengan hak akses penuh ke database aplikasi).
- **Web Server:** Apache / LiteSpeed dengan `mod_rewrite` aktif (untuk routing Laravel via `.htaccess`).
- **SSL/HTTPS:** Aktif (AutoSSL / Let's Encrypt) agar cookie sesi & CSRF aman, serta fitur GPS Absensi dan kamera bekerja penuh di browser.

### 2. Ekstensi PHP Wajib
Aktifkan melalui cPanel → **Select PHP Version** → tab **Extensions**:

| Ekstensi | Fungsi di `kdkmp-monitoring` |
|---|---|
| `fileinfo` | **Wajib** — deteksi MIME type & upload file (`Storage::disk('public')`, foto profil, dokumen) |
| `zip` (`ZipArchive`) | **Wajib** — ekstraksi paket pada **In-App Updater** (`/pengaturan/update-app`) |
| `pdo_mysql` | **Wajib** — koneksi MySQL & dump backup DB pure PHP PDO |
| `curl` | **Wajib** — integrasi **Telegram Bot API** (proxy media, unduhan dokumen, backup DB) & API eksternal |
| `openssl` | **Wajib** — enkripsi AES-256-CBC (`nik_encrypted`, `kk_encrypted`, `APP_KEY`) & koneksi HTTPS |
| `mbstring` | **Wajib** — pengolahan string UTF-8 di Laravel |
| `bcmath` | **Wajib** — kalkulasi desimal akurat (harga, kuota, transaksi) |
| `ctype`, `json`, `tokenizer`, `xml`, `dom` | **Wajib** — kebutuhan inti framework Laravel 11/12 & ekspor PDF/Excel |
| `gd` *(disarankan)* | Pemrosesan gambar/avatar & rendering grafik/PDF |

### 3. Pengaturan `php.ini` (Tab **Options** di Select PHP Version)
- `upload_max_filesize`: minimal `64M` *(paket In-App Updater maks. `50M`)*
- `post_max_size`: minimal `64M` *(wajib ≥ `upload_max_filesize`)*
- `memory_limit`: minimal `256M` *(disarankan `512M` saat ekstrak update atau ekspor PDF/Excel)*
- `max_execution_time`: minimal `120`
- `max_input_time`: minimal `120`

### 4. Izin Folder (CHMOD `755` / Writable)
Pastikan user PHP/web server memiliki izin tulis pada folder berikut:
- `storage/` (termasuk `storage/logs/`, `storage/framework/`, `storage/app/portal_media_cache/`, `storage/app/update_logs/`, dan `storage/app/temp_update/`)
- `bootstrap/cache/`
- `public/uploads/` *(jika menggunakan upload langsung)*

### Troubleshooting: Error 500 `Class "finfo" not found` saat Upload Foto/File
- **Gejala:** Upload foto profil atau file gagal dengan error `500` dan di `storage/logs/laravel.log` muncul `Class "finfo" not found` (`FinfoMimeTypeDetector.php`).
- **Penyebab:** Pada cPanel dengan CloudLinux, domain di **MultiPHP Manager** terkunci ke **`ea-php82`** (EasyApache), sehingga ekstensi `fileinfo` yang sudah dicentang di **Select PHP Version** (`alt-php`) tidak terbaca oleh website.
- **Solusi:**
  1. Buka cPanel → **MultiPHP Manager**.
  2. Centang domain (contoh: `ny-slawi.my.id`), ubah **PHP Version** dari `ea-php82` menjadi **`inherit`**, lalu klik **Apply**.
  3. Buka **Select PHP Version** → tab **Extensions**, pastikan **`fileinfo`** (dan ekstensi wajib di atas) tercentang pada versi PHP yang sama (`8.2`).
  4. Refresh aplikasi dan uji ulang upload file.
- **Catatan:** Selama posisi di `inherit`, pengaturan ekstensi PHP dan batas `upload_max_filesize` / `memory_limit` cukup diatur dari menu **Select PHP Version**.

---

## Panduan Instalasi di cPanel Shared Hosting (Tanpa SSH)

1. **Unduh Paket Rilis Lengkap:**
   - Buka tab **Releases** di repositori GitHub ini dan unduh **`kdkmp-monitoring-v1.7.1-full.zip`** (atau versi terbaru) yang sudah menyertakan `vendor/`, aset hasil build `public/build/`, dan `.htaccess` root.
2. **Ekstrak ke `public_html/`:**
   - Masuk ke **cPanel → File Manager**, buka direktori `public_html/` (atau subdirektori domain Anda).
   - Klik **Upload**, unggah file ZIP rilis penuh, lalu klik **Extract**.
   - Pastikan **Show Hidden Files** di File Manager aktif agar file `.htaccess` dan `.env.example` ikut terlihat.
   - *(Opsional jika ingin pra-konfigurasi awal)* Salin `.env.example` menjadi `.env`, namun Wizard `/install` juga akan membuatnya secara otomatis.
3. **Pastikan Izin Tulis Direktori:**
   - Pastikan folder `storage/`, `bootstrap/cache/`, dan `public/uploads/` memiliki permission `755` (atau `775`).
4. **Siapkan Database MySQL & Bot Telegram:**
   - Di cPanel **MySQL® Databases**, buat 1 database baru (misal: `kdkmp_db`), 1 user database, dan hubungkan user ke database dengan hak **ALL PRIVILEGES**.
   - Untuk Telegram Cloud Storage: buat bot via `@BotFather`, masukkan bot ke grup/channel arsip Anda, dan **jadikan Bot tersebut sebagai Admin grup/channel** agar dapat mengirim dokumen serta menghapus backup lama otomatis. Gunakan Chat ID supergroup yang diawali **`-100...`**.
5. **Jalankan Web Auto-Installer (`/install`):**
   - Buka `https://domain-anda.com/` (otomatis diarahkan ke `/install`).
   - **Langkah 1:** Periksa seluruh ekstensi PHP & izin folder berstatus `OK / Writable`.
   - **Langkah 2:** Masukkan kredensial database MySQL (serta Token Bot & Chat ID Telegram jika sudah siap), lalu klik **Simpan, Migrasi & Seed**.
   - **Langkah 3:** Buat akun **Manajer Utama**. Setelah selesai, file kunci `installed.lock` otomatis dibuat dan halaman `/install` akan terkunci permanen.

---

## Panduan Menerapkan Paket Pembaruan (`update_vX.X.X.zip`)

Untuk memperbarui sistem yang sudah berjalan di cPanel tanpa terminal SSH:

1. Unduh file **`update_vX.X.X.zip`** dari tab **Releases** GitHub.
2. Login sebagai akun **Manajer**, lalu buka menu **Master Pengaturan → Update App (.zip)** (`/pengaturan/update-app`).
3. Pilih file `update_vX.X.X.zip`, masukkan **Password Konfirmasi Manajer**, dan klik **Mulai Pembaruan Aplikasi**.
4. Sistem secara otomatis akan mencadangkan database `.sql` ke Telegram, mengekstrak pembaruan (file `.env`, `.htaccess`, `storage/`, `public/uploads/`, dan `installed.lock` tetap dilindungi dari penimpaan), menjalankan `migrate --force`, dan membersihkan cache aplikasi.

Panduan Lengkap: https://docs.google.com/document/d/1LcOkbTzOzpGNlFQNMdE2jItnri8cMP0egS_sBJkRPK4/edit?usp=sharing
---

## Keamanan & Hak Cipta

- Root `.htaccess` memblokir akses HTTP langsung (`403 Forbidden`) ke `.env`, `composer.json`, `artisan`, `storage/`, `app/`, `config/`, dan folder inti lainnya sambil mengarahkan request secara transparan ke `public/`.
- `public/uploads/.htaccess` menonaktifkan eksekusi script PHP/CGI pada folder unggahan.
- Fitur sensitif (**Update App**, **Cek Storage & Telegram**, dan **Matriks Hak Akses**) dikunci eksklusif untuk role **Manajer**.

Lisensi: [MIT](https://opensource.org/licenses/MIT).

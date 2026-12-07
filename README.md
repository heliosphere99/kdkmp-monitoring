# KDKMP Monitoring — Sistem Operasional Gerai Koperasi

Aplikasi manajemen dan monitoring operasional terpadu untuk **Koperasi Desa/Kelurahan Merah Putih (KDKMP)** berbasis **Laravel 12, Blade, Tailwind CSS, dan Alpine.js**. Dirancang ringan agar berjalan mulus di **Shared Hosting cPanel** tanpa terminal SSH, lengkap dengan wizard instalasi web (`/install`), penyimpanan dokumen/foto ke **Telegram Cloud Storage**, serta pembaruan aplikasi otomatis melalui paket `.zip`.
<img width="2256" height="1288" alt="screenshot-2026-12-07-12-56-35" src="https://github.com/user-attachments/assets/2d3c28e8-e3b6-40f2-9073-9c6065d7e63b" />


---

## Fitur Utama

1. **Master Data & Manajemen Produk:** Katalog barang (Agrinas Subsidi/Non-Subsidi & UMKM), riwayat perubahan harga, satuan, penyalur, data konsumen terenkripsi (AES-256 + Audit Log), serta cetak label rak & barcode/QR.
<img width="2256" height="1288" alt="screenshot-2026-12-07-12-52-42" src="https://github.com/user-attachments/assets/4c658138-48cc-475a-8d1f-7b82ec1f2370" />
2. **Rak Display & Stock Opname:** Pemetaan produk di banyak lokasi rak, perhitungan akumulasi stok display, pencatatan selisih stok opname, serta saklar opsional modul rak oleh Manajer.
3. **Penerimaan Barang (STB), QC & Kedaluwarsa:** Pencatatan Surat Terima Barang, pemeriksaan kualitas (QC), pemantauan batch tanggal kedaluwarsa, pengelolaan retur, dan sirkulasi tabung Gas LPG.
<img width="2256" height="1288" alt="screenshot-2026-12-07-12-54-20" src="https://github.com/user-attachments/assets/cd7deb6a-2c9e-49a3-b098-aa93de06914f" />
4. **Penjualan Kasir, Tutup Shift & Setoran Agrinas:** Transaksi harian tunai/non-tunai, rekap harian terhadap periode pembanding, verifikasi bukti transfer PT Agrinas Pangan Nusantara, cetak struk & laporan Excel/PDF.
<img width="2256" height="1288" alt="screenshot-2026-12-07-12-54-58" src="https://github.com/user-attachments/assets/e3d9473f-37c7-4ae8-9be0-37c851e2db52" />
5. **Arsip Surat Masuk & Keluar (`/surat`):** Penyimpanan dokumen scan PDF langsung ke **Telegram Cloud Storage** tanpa membebani disk hosting, lengkap dengan *proxy viewer* PDF.
6. **Analisis Konten TikTok (`/analisis-tiktok`):** Penarikan metrik konten otomatis via TikWM API, pemutar video HTML5, perhitungan otomatis **Engagement Rate (ER)** beserta 4 kategori performa, filter, dan ekspor laporan.
<img width="2256" height="1288" alt="screenshot-2026-12-07-12-56-35" src="https://github.com/user-attachments/assets/ac92450a-f30d-4728-86b0-7520543fb435" />
7. **Kepegawaian / SDM & Absensi GPS (`/absensi`):** Absensi dengan validasi radius/polygon lokasi gerai, live overlay waktu WIB & GPS di kamera, **stempel watermark permanen (PHP GD) + kode hash validasi (`#VERIF-...`)** sebelum dikirim ke Telegram Cloud, serta manajemen jadwal buka & hari off karyawan.
8. **Buku Tamu Publik di Halaman Home (`/`):** Pencatatan kunjungan mitra/tamu langsung lewat modal **"+ Isi Buku Tamu"** di halaman Home tanpa login (dilindungi *rate limit* & *honeypot*), kompresi foto otomatis (`<= 1 MB`) ke Telegram Cloud, ikon mata galeri, serta edit/hapus/cetak A4 khusus petugas yang login.
9. **Diagnostik Storage & Telegram Cloud (`/pengaturan/storage-telegram`):** Khusus Manajer — memantau kuota disk hosting & ukuran database MySQL, bersihkan cache & log lama, cek koneksi Bot (`getMe`, `getChat`, latency), serta **rotasi otomatis maksimal 10 backup database `.sql` terakhir** di Telegram.
10. **Pembaruan Aplikasi via Paket ZIP (`/pengaturan/update-app`):** Khusus Manajer — memperbarui aplikasi dari file `.zip` dengan backup DB otomatis ke Telegram, *maintenance mode* sementara, proteksi file sensitif (`.env`, `.htaccess`, `storage/`, `public/uploads/`), migrasi otomatis, dan riwayat changelog (modal ikon mata).
<img width="2256" height="1288" alt="screenshot-2026-12-07-12-55-53" src="https://github.com/user-attachments/assets/3e7f9cb2-ea23-42c1-a5ea-a95d61bece80" />

---

## Persyaratan Server

- **PHP 8.2+**
- **Ekstensi PHP Wajib:** `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `gd`, `zip`
- **Database:** MySQL 5.7+ / MariaDB 10.3+ (atau SQLite untuk uji lokal)
- **Web Server:** Apache / LiteSpeed (`mod_rewrite` aktif)
- **SSL (HTTPS):** Direkomendasikan agar fitur GPS Absensi dan kamera bekerja penuh di browser

---

## Panduan Instalasi di cPanel Shared Hosting (Tanpa SSH)

1. **Unduh Paket Rilis Lengkap:**
   - Buka tab **Releases** di repositori GitHub ini dan unduh **`kdkmp-monitoring-v1.2.0-full.zip`** (atau versi terbaru) yang sudah menyertakan `vendor/`, aset hasil build `public/build/`, dan `.htaccess` root.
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

---

## Keamanan & Hak Cipta

- Root `.htaccess` memblokir akses HTTP langsung (`403 Forbidden`) ke `.env`, `composer.json`, `artisan`, `storage/`, `app/`, `config/`, dan folder inti lainnya sambil mengarahkan request secara transparan ke `public/`.
- `public/uploads/.htaccess` menonaktifkan eksekusi script PHP/CGI pada folder unggahan.
- Fitur sensitif (**Update App**, **Cek Storage & Telegram**, dan **Matriks Hak Akses**) dikunci eksklusif untuk role **Manajer**.

Lisensi: [MIT](https://opensource.org/licenses/MIT).

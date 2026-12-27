<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\ExpenseCategory;
use App\Models\GasCylinderBalance;
use App\Models\ModulePermission;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SarprasCategory;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\WaTemplate;
use App\Services\AccessControlService;
use App\Services\DynamicConfigService;
use Illuminate\Database\Seeder;

class InitialDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Default App Settings
        foreach (DynamicConfigService::defaults() as $key => $value) {
            AppSetting::firstOrCreate(
                ['key' => $key],
                ['value' => (string) $value, 'type' => 'text', 'group' => 'default']
            );
        }

        // 2. Role Permissions Matrix
        $matrix = AccessControlService::defaultRoleMatrix();
        foreach ($matrix as $role => $modules) {
            foreach ($modules as $moduleKey => $flags) {
                ModulePermission::firstOrCreate(
                    [
                        'scope_type' => 'role',
                        'scope_value' => $role,
                        'module_key' => $moduleKey,
                    ],
                    [
                        'can_view' => $flags[0],
                        'can_create' => $flags[1],
                        'can_edit' => $flags[2],
                        'can_delete' => $flags[3],
                        'can_export' => $flags[4],
                    ]
                );
            }
        }

        // 3. Master Satuan
        $units = [
            ['kode' => 'SAK', 'nama' => 'Sak', 'keterangan' => 'Kemasan karung / sak'],
            ['kode' => 'TBG', 'nama' => 'Tabung', 'keterangan' => 'Tabung Gas LPG'],
            ['kode' => 'PCS', 'nama' => 'Pcs', 'keterangan' => 'Satuan eceran / buah'],
            ['kode' => 'BTL', 'nama' => 'Botol', 'keterangan' => 'Kemasan botol'],
            ['kode' => 'DUS', 'nama' => 'Dus', 'keterangan' => 'Kemasan dus / karton'],
            ['kode' => 'KG', 'nama' => 'Kg', 'keterangan' => 'Kilogram'],
            ['kode' => 'LTR', 'nama' => 'Liter', 'keterangan' => 'Liter'],
            ['kode' => 'PCK', 'nama' => 'Pack', 'keterangan' => 'Kemasan pak / bungkus'],
        ];
        foreach ($units as $u) {
            Unit::firstOrCreate(['kode' => $u['kode']], array_merge($u, ['is_active' => true]));
        }

        // 4. Master Penyalur / Agen
        $suppliers = [
            [
                'kode' => 'SUP-AGRINAS',
                'nama' => 'PT. Agrinas Pangan Nusantara',
                'kategori' => 'AGRINAS',
                'pic_nama' => 'Admin Distribusi Agrinas',
                'no_whatsapp' => '628110000001',
                'alamat' => 'Kantor Wilayah Distribusi Pangan & Pupuk',
            ],
            [
                'kode' => 'SUP-LPG',
                'nama' => 'Agen Resmi Gas LPG Pertamina',
                'kategori' => 'PERTAMINA_LPG',
                'pic_nama' => 'Koordinator Agen LPG',
                'no_whatsapp' => '628110000002',
                'alamat' => 'Pangkalan & Agen LPG Kab. Tegal',
            ],
            [
                'kode' => 'SUP-UMKM',
                'nama' => 'UMKM Mitra Desa Lawatan',
                'kategori' => 'UMKM',
                'pic_nama' => 'Ketua Paguyuban UMKM Lawatan',
                'no_whatsapp' => '628110000003',
                'alamat' => 'Desa Lawatan, Kec. Dukuhturi',
            ],
        ];
        foreach ($suppliers as $s) {
            Supplier::firstOrCreate(['kode' => $s['kode']], array_merge($s, ['is_active' => true]));
        }

        // 5. Master Jenis Pembayaran
        PaymentMethod::firstOrCreate(
            ['nama' => 'Tunai'],
            ['tipe' => 'tunai', 'is_locked' => true, 'is_active' => true]
        );
        PaymentMethod::firstOrCreate(
            ['nama' => 'QRIS Statis'],
            ['tipe' => 'non_tunai', 'is_locked' => false, 'is_active' => true]
        );
        PaymentMethod::firstOrCreate(
            ['nama' => 'Transfer Bank'],
            ['tipe' => 'non_tunai', 'is_locked' => false, 'nomor_rekening' => '0000-01-000000-50-0', 'atas_nama' => 'KDKMP Desa Lawatan', 'is_active' => true]
        );
        PaymentMethod::firstOrCreate(
            ['nama' => 'EDC'],
            ['tipe' => 'non_tunai', 'is_locked' => false, 'is_active' => true]
        );

        // 6. Master Kategori Pengeluaran
        foreach ([
            'Listrik, Air & Internet',
            'ATK & Perlengkapan Gerai',
            'Transportasi & BBM',
            'Pemeliharaan & Kebersihan',
            'Konsumsi & Tamu Kemitraan',
            'Biaya Operasional Lainnya',
        ] as $cat) {
            ExpenseCategory::firstOrCreate(['nama' => $cat], ['is_active' => true]);
        }

        // 6b. Master Kategori Produk
        foreach (Product::CATEGORIES as $idx => $prodCat) {
            ProductCategory::firstOrCreate(
                ['nama' => $prodCat],
                ['is_active' => true, 'sort_order' => $idx + 1]
            );
        }

        // 6c. Master Kategori SARPRAS Bawaan (6 kategori, idempotent)
        foreach ([
            ['nama' => 'Kendaraan', 'is_vehicle' => true],
            ['nama' => 'Elektronik/IT', 'is_vehicle' => false],
            ['nama' => 'Pendingin', 'is_vehicle' => false],
            ['nama' => 'Furnitur', 'is_vehicle' => false],
            ['nama' => 'Bangunan/Instalasi', 'is_vehicle' => false],
            ['nama' => 'Lainnya', 'is_vehicle' => false],
        ] as $sarprasCat) {
            SarprasCategory::firstOrCreate(
                ['nama' => $sarprasCat['nama']],
                ['is_vehicle' => $sarprasCat['is_vehicle'], 'is_active' => true]
            );
        }

        // 7. Default WhatsApp Templates
        WaTemplate::firstOrCreate(
            ['kode' => 'stb-grup'],
            [
                'nama' => 'Laporan Penerimaan Barang (Grup Gerai)',
                'kategori' => 'stb',
                'isi_template' => "*LAPORAN PENERIMAAN BARANG (STB)*\nGerai: {NAMA_KDKMP}\nNo. STB: {NO_STB}\nTanggal: {TANGGAL} ({JAM_WIB})\nPenyalur: {PENYALUR}\nNo. DO: {NO_DO}\nNo. PO: {NO_PO}\nPenerima: {PENERIMA}\n\n*Daftar Barang:*\n{DAFTAR_BARANG}\n\nBukti Foto: {JUMLAH_FOTO} lampiran\nCatatan: {CATATAN}\n\n*Tautan Dokumen Resmi & PDF A4:*\n{LINK_PUBLIK}\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'stb-link-publik'],
            [
                'nama' => 'Bagikan Link Publik Penerimaan STB',
                'kategori' => 'stb',
                'isi_template' => "*Laporan Penerimaan Barang (STB)*\n{NAMA_KDKMP}\n\nNo. STB: *{NO_STB}*\nTanggal Terima: {TANGGAL}, {JAM_WIB}\nPenyalur: {PENYALUR}\n\nSilakan buka & unduh PDF A4 / foto bukti melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'qc-link-publik'],
            [
                'nama' => 'Bagikan Link Publik Hasil QC Droping',
                'kategori' => 'qc',
                'isi_template' => "*Laporan Hasil QC Droping*\n{NAMA_KDKMP}\n\nNo. STB: *{NO_STB}*\nTanggal Terima: {TANGGAL}, {JAM_WIB}\nPenyalur: {PENYALUR}\nTanggal QC: {TANGGAL_QC}\nPetugas QC: {PETUGAS_QC}\nRingkasan: Baik {TOTAL_BAIK} | Rusak {TOTAL_RUSAK}\n\nSilakan buka & unduh PDF A4 / foto bukti QC melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'kejadian-link-publik'],
            [
                'nama' => 'Bagikan Link Publik Berita Acara Kejadian SARPRAS',
                'kategori' => 'kejadian',
                'isi_template' => "*BERITA ACARA KEJADIAN / KERUSAKAN SARPRAS*\n{NAMA_KDKMP}\n\nNo. Laporan: *{NO_LAPORAN}*\nWaktu Kejadian: {TANGGAL} ({JAM_WIB})\nObjek / Lokasi: {OBJEK_KEJADIAN}\nJenis & Prioritas: {JENIS_KEJADIAN} ({PRIORITAS})\nStatus: {STATUS_KEJADIAN}\n\nSilakan buka Berita Acara & unduh PDF A4 / foto bukti melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'penerimaan-sarpras-link-publik'],
            [
                'nama' => 'Bagikan Berita Acara Penerimaan / Pengambilan SARPRAS',
                'kategori' => 'penerimaan_sarpras',
                'isi_template' => "*BERITA ACARA SERAH TERIMA SARPRAS*\n{NAMA_KDKMP}\n\nNo. Dokumen: *{NO_BAST}*\nJenis Aktivitas: {JENIS_AKTIVITAS}\nStatus QC: {STATUS_QC}\nTanggal / Jam: {TANGGAL} ({JAM_WIB})\nPengirim / Vendor: {PERUSAHAAN_PENGIRIM}\nKurir: {NAMA_KURIR}\nPenerima: {NAMA_PENERIMA}\n\n*Daftar Barang:*\n{DAFTAR_BARANG}\n\nLampiran Foto: {JUMLAH_FOTO} foto\nSilakan buka Berita Acara & unduh PDF A4 melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'setoran-agrinas-link-publik'],
            [
                'nama' => 'Bagikan Link Publik Bukti Setoran Agrinas',
                'kategori' => 'setoran_agrinas',
                'isi_template' => "*BUKTI SETORAN PENJUALAN AGRINAS*\n{NAMA_KDKMP}\n\nNo. Setoran: *{NOMOR_SETORAN}*\nTanggal Setoran: {TANGGAL_SETORAN}\nAcuan Shift / Hari: {SHIFT_INFO}\nRekening Tujuan: {BANK_TUJUAN}\nNominal Penjualan: *{NOMINAL_PENJUALAN}*\nStatus Rekonsiliasi AI: {STATUS_REKONSILIASI_AI}\nLampiran Dokumen: {JUMLAH_LAMPIRAN}\n\nSilakan buka bukti lengkap (Struk Close Shift, SS Transfer & PDF A4) melalui tautan resmi berikut:\n{LINK_PUBLIK}\n\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'stb-babinsa'],
            [
                'nama' => 'Laporan Droping ke Babinsa / Pendamping',
                'kategori' => 'stb',
                'isi_template' => "Yth. Bapak Babinsa / Pendamping,\nKami laporkan barang masuk di *{NAMA_KDKMP}* pada {TANGGAL} pukul {JAM_WIB}.\nSumber: {PENYALUR} (DO: {NO_DO})\nRincian:\n{DAFTAR_BARANG}\nPetugas Penerima: {PENERIMA}.\n\nDokumen & Foto Resmi:\n{LINK_PUBLIK}\n({MASA_BERLAKU_LINK})\n— {APLIKASI_BRANDING}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'retur-penyalur'],
            [
                'nama' => 'Klaim Retur Barang Rusak ke Penyalur',
                'kategori' => 'retur',
                'isi_template' => "*KLAIM RETUR BARANG - {NAMA_KDKMP}*\nNo. Retur: {NO_RETUR}\nTanggal: {TANGGAL}\nKepada Yth: {PENYALUR}\nNo. DO Terkait: {NO_DO}\n\n*Rincian Barang Retur:*\n{DAFTAR_BARANG}\n\nAlasan Kerusakan: {ALASAN_RETUR}\nBukti Foto: {JUMLAH_FOTO} foto terlampir.\nMohon tindak lanjut penggantian / potong tagihan.",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'penjualan-shift-lengkap'],
            [
                'nama' => 'Laporan Penjualan & Tutup Shift Lengkap',
                'kategori' => 'penjualan',
                'isi_template' => "*LAPORAN PENJUALAN & REKAP SHIFT*\nGerai: {NAMA_KDKMP}\nAlamat: {ALAMAT_KDKMP}\nShift / Periode: {NAMA_SHIFT}\nTanggal: {TANGGAL} ({JAM_WIB})\nKasir / Petugas: {KASIR}\n\n*Ringkasan Transaksi & Nominal:*\n• Total Jumlah Transaksi: {TOTAL_TRANSAKSI} Nota\n• Total Item Terjual: {TOTAL_QTY_TERJUAL}\n• Total Nominal Penjualan: {TOTAL_NOMINAL}\n• Tunai: {TOTAL_TUNAI}\n• Non-Tunai: {TOTAL_NON_TUNAI}\n• Agrinas: {TOTAL_AGRINAS} | UMKM: {TOTAL_UMKM}\n• Estimasi Keuntungan: {TOTAL_KEUNTUNGAN}\n• Tunai Fisik Laci: {TUNAI_FISIK_LACI} (Selisih: {SELISIH_KAS})\n\n*Rincian Metode Pembayaran:*\n{RINCIAN_PEMBAYARAN}\n\n*List Barang Terjual:*\n{DAFTAR_BARANG}\n\nCatatan: {CATATAN}",
                'is_active' => true,
            ]
        );
        WaTemplate::firstOrCreate(
            ['kode' => 'penjualan-harian-ringkas'],
            [
                'nama' => 'Laporan Ringkas Penjualan Harian (Transaksi, Nominal & Barang)',
                'kategori' => 'penjualan',
                'isi_template' => "*REKAP PENJUALAN HARIAN - {NAMA_KDKMP}*\nTanggal: {TANGGAL} ({JAM_WIB})\nPetugas: {KASIR}\n\n• Total Transaksi: *{TOTAL_TRANSAKSI} Transaksi*\n• Total Item: *{TOTAL_QTY_TERJUAL}*\n• Total Nominal: *{TOTAL_NOMINAL}*\n• Tunai: {TOTAL_TUNAI} | Non-Tunai: {TOTAL_NON_TUNAI}\n\n*List Barang Terjual:*\n{DAFTAR_BARANG}\n\nCatatan: {CATATAN}",
                'is_active' => true,
            ]
        );

        // 8. Saldo Awal Tabung Gas Multi-Ukuran
        foreach (['3 kg', '5,5 kg', '12 kg'] as $ukuran) {
            GasCylinderBalance::firstOrCreate(
                ['ukuran_gas' => $ukuran],
                ['isi_layak_jual' => 0, 'kosong_layak_tukar' => 0, 'tabung_rusak' => 0]
            );
        }

        // 9. Sample Initial Products (if empty)
        if (Product::count() === 0) {
            $sak = Unit::where('kode', 'SAK')->first();
            $tbg = Unit::where('kode', 'TBG')->first();
            $ltr = Unit::where('kode', 'LTR')->first();

            if ($sak) {
                Product::create([
                    'sku' => 'AGR-SPHP-5KG',
                    'qr_payload' => 'KDKMP|AGR-SPHP-5KG',
                    'nama' => 'Beras SPHP Bulog 5 Kg',
                    'sumber_barang' => 'AGRINAS',
                    'kategori' => 'Sembako',
                    'is_subsidi' => true,
                    'unit_id' => $sak->id,
                    'keterangan_kemasan' => '1 Sak = 5 Kg',
                    'isi_konversi' => 5,
                    'satuan_kecil_info' => 'Kg',
                    'harga_beli' => 58000,
                    'harga_jual' => 62500,
                    'stok_gudang' => 40,
                    'stok_jual' => 40,
                    'stok_kritis' => 10,
                ]);
                Product::create([
                    'sku' => 'AGR-UREA-50KG',
                    'qr_payload' => 'KDKMP|AGR-UREA-50KG',
                    'nama' => 'Pupuk Urea Bersubsidi 50 Kg',
                    'sumber_barang' => 'AGRINAS',
                    'kategori' => 'Pupuk',
                    'unit_id' => $sak->id,
                    'keterangan_kemasan' => '1 Sak = 50 Kg',
                    'isi_konversi' => 50,
                    'satuan_kecil_info' => 'Kg',
                    'is_subsidi' => true,
                    'is_pupuk_subsidi' => true,
                    'harga_beli' => 105000,
                    'harga_jual' => 112500,
                    'stok_gudang' => 25,
                    'stok_jual' => 25,
                    'stok_kritis' => 5,
                ]);
            }

            if ($tbg) {
                $gas = Product::create([
                    'sku' => 'AGR-LPG-3KG',
                    'qr_payload' => 'KDKMP|AGR-LPG-3KG',
                    'nama' => 'Gas LPG 3 Kg Bersubsidi',
                    'sumber_barang' => 'AGRINAS',
                    'kategori' => 'Gas LPG',
                    'unit_id' => $tbg->id,
                    'keterangan_kemasan' => '1 Tabung = 3 Kg',
                    'isi_konversi' => 3,
                    'satuan_kecil_info' => 'Kg',
                    'is_subsidi' => true,
                    'tanpa_kadaluarsa' => true,
                    'is_gas_lpg' => true,
                    'ukuran_gas' => '3 kg',
                    'harga_beli' => 16000,
                    'harga_jual' => 18500,
                    'stok_gudang' => 30,
                    'stok_jual' => 30,
                    'stok_kritis' => 10,
                ]);
                GasCylinderBalance::where('ukuran_gas', '3 kg')->update([
                    'product_id' => $gas->id,
                    'isi_layak_jual' => 30,
                    'kosong_layak_tukar' => 10,
                ]);
            }

            if ($ltr) {
                Product::create([
                    'sku' => 'UMKM-MKITA-1L',
                    'qr_payload' => 'KDKMP|UMKM-MKITA-1L',
                    'nama' => 'Minyakita Pouch 1 Liter',
                    'sumber_barang' => 'AGRINAS',
                    'kategori' => 'Sembako',
                    'unit_id' => $ltr->id,
                    'keterangan_kemasan' => '1 Pouch = 1 Liter',
                    'isi_konversi' => 1,
                    'satuan_kecil_info' => 'Liter',
                    'harga_beli' => 14500,
                    'harga_jual' => 15700,
                    'stok_gudang' => 50,
                    'stok_jual' => 50,
                    'stok_kritis' => 12,
                ]);
            }
        }
    }
}

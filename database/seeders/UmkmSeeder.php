<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UmkmSeeder extends Seeder
{
    public const DEFAULT_CLASSIFICATIONS = [
        ['name' => 'Kuliner & Makanan Olahan', 'description' => 'Produk makanan ringan, katering, jajanan pasar, kue kering, atau pangan olahan UMKM.'],
        ['name' => 'Minuman & Herbal', 'description' => 'Minuman kemasan, jamu tradisional, wedang rempah, kopi lokal, dan produk herbal.'],
        ['name' => 'Pertanian, Perkebunan & Peternakan', 'description' => 'Hasil tani, palawija, hortikultura, telur, unggas, ternak, dan perikanan darat.'],
        ['name' => 'Kerajinan / Kriya & Konveksi', 'description' => 'Anyaman, tenun, batik, souvenir, jahit pakaian, dan produk kerajinan tangan desa.'],
        ['name' => 'Perdagangan & Warung Kelontong', 'description' => 'Toko sembako, warung kelontong desa, dan kios dagang kebutuhan sehari-hari.'],
        ['name' => 'Jasa & Bengkel', 'description' => 'Jasa bengkel motor/las, servis alat pertanian, cukur, laundry, dan layanan teknik desa.'],
    ];

    public const DEFAULT_PARTNERSHIP_TYPES = [
        ['name' => 'Titip Jual / Konsinyasi di Gerai', 'description' => 'Produk UMKM dititipkan dan dipasarkan melalui rak display gerai KDKMP.'],
        ['name' => 'Pemasok Bahan Baku ke Koperasi', 'description' => 'UMKM menyuplai bahan mentah atau produk lokal secara berkala ke koperasi.'],
        ['name' => 'Pelanggan Bahan Baku / Pupuk / Gas', 'description' => 'UMKM bermitra sebagai pembeli rutin bahan pokok, minyak, atau gas dari gerai KDKMP.'],
        ['name' => 'UMKM Terdata (Belum Bermitra)', 'description' => 'UMKM terdata dalam profil desa dan berpotensi menjadi mitra di masa mendatang.'],
    ];

    public const DEFAULT_CHALLENGES = [
        ['name' => 'Permodalan Usaha', 'description' => 'Kebutuhan tambahan modal kerja atau pembiayaan mikro untuk ekspansi produksi.'],
        ['name' => 'Perizinan (NIB / Halal / PIRT)', 'description' => 'Pendampingan penerbitan Nomor Induk Berusaha, sertifikat Halal, maupun PIRT/BPOM.'],
        ['name' => 'Kemasan & Branding Produk', 'description' => 'Perbaikan desain kemasan, label merek, masa simpan, dan standar display ritel.'],
        ['name' => 'Pemasaran & Akses Pasar', 'description' => 'Perluasan distribusi offline/online agar penjualan lebih stabil.'],
        ['name' => 'Ketersediaan Bahan Baku', 'description' => 'Fluktuasi harga atau kontinuitas pasokan bahan baku produksi.'],
    ];

    public function run(): void
    {
        self::seedDefaults();
    }

    public static function seedDefaults(): void
    {
        $now = now();

        if (Schema::hasTable('umkm_classifications')) {
            foreach (self::DEFAULT_CLASSIFICATIONS as $item) {
                DB::table('umkm_classifications')->updateOrInsert(
                    ['name' => $item['name']],
                    [
                        'description' => $item['description'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        if (Schema::hasTable('umkm_partnership_types')) {
            foreach (self::DEFAULT_PARTNERSHIP_TYPES as $item) {
                DB::table('umkm_partnership_types')->updateOrInsert(
                    ['name' => $item['name']],
                    [
                        'description' => $item['description'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        if (Schema::hasTable('umkm_challenges')) {
            foreach (self::DEFAULT_CHALLENGES as $item) {
                DB::table('umkm_challenges')->updateOrInsert(
                    ['name' => $item['name']],
                    [
                        'description' => $item['description'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }
    }
}

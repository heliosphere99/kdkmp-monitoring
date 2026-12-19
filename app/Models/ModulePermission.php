<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModulePermission extends Model
{
    public const MODULES = [
        'dashboard' => 'Beranda / Dashboard',
        'absensi' => 'Absensi GPS',
        'sdm' => 'Kepegawaian / SDM',
        'master' => 'Master Data',
        'rak' => 'Rak & Barang Display (SO)',
        'stb' => 'Penerimaan Barang / STB',
        'qc_gudang' => 'QC, Stok, Retur & Gas',
        'riwayat_barang' => 'Riwayat Keluar Masuk Barang',
        'penjualan' => 'Penjualan & Setoran Agrinas',
        'operasional' => 'Operasional & Kemitraan',
        'sarpras' => 'SARPRAS & Utilitas',
        'umkm' => 'Data UMKM Desa',
        'kalender' => 'Kalender Operasional & Agenda',
        'dokumen' => 'Arsip Dokumen Koperasi',
        'surat' => 'Arsip Surat Masuk & Keluar',
        'kop_surat' => 'Kop Surat Otomatis',
        'laporan' => 'Laporan Terpadu & SHU',
        'laporan_eksternal' => 'Laporan Eksternal',
        'analisis_tiktok' => 'Analisis Konten TikTok',
        'catatan_akun' => 'Catatan & Akun',
        'portal' => 'Portal & Beranda',
        'pengaturan' => 'Master Pengaturan',
    ];

    protected $fillable = [
        'scope_type',
        'scope_value',
        'module_key',
        'can_view',
        'can_create',
        'can_edit',
        'can_delete',
        'can_export',
    ];

    protected function casts(): array
    {
        return [
            'can_view' => 'boolean',
            'can_create' => 'boolean',
            'can_edit' => 'boolean',
            'can_delete' => 'boolean',
            'can_export' => 'boolean',
        ];
    }
}

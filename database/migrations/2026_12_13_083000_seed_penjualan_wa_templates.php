<?php

use App\Models\WaTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wa_templates')) {
            return;
        }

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
    }

    public function down(): void
    {
        if (Schema::hasTable('wa_templates')) {
            WaTemplate::whereIn('kode', ['penjualan-shift-lengkap', 'penjualan-harian-ringkas'])->delete();
        }
    }
};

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

        // Tambahkan template resmi Link Publik STB & Hasil QC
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

        // Perbarui template bawaan lama hanya jika belum dikustomisasi oleh user
        $oldStbGrup = "*LAPORAN PENERIMAAN BARANG (STB)*\nGerai: {NAMA_KDKMP}\nTanggal: {TANGGAL} ({JAM_WIB})\nPenyalur: {PENYALUR}\nNo. DO: {NO_DO}\nNo. PO: {NO_PO}\nPenerima: {PENERIMA}\n\n*Daftar Barang:*\n{DAFTAR_BARANG}\n\nBukti Foto: {JUMLAH_FOTO} lampiran\nCatatan: {CATATAN}";
        WaTemplate::where('kode', 'stb-grup')
            ->where('isi_template', $oldStbGrup)
            ->update([
                'isi_template' => "*LAPORAN PENERIMAAN BARANG (STB)*\nGerai: {NAMA_KDKMP}\nNo. STB: {NO_STB}\nTanggal: {TANGGAL} ({JAM_WIB})\nPenyalur: {PENYALUR}\nNo. DO: {NO_DO}\nNo. PO: {NO_PO}\nPenerima: {PENERIMA}\n\n*Daftar Barang:*\n{DAFTAR_BARANG}\n\nBukti Foto: {JUMLAH_FOTO} lampiran\nCatatan: {CATATAN}\n\n*Tautan Dokumen Resmi & PDF A4:*\n{LINK_PUBLIK}\n⏳ {MASA_BERLAKU_LINK}\n— Dikirim melalui {APLIKASI_BRANDING}",
            ]);

        $oldBabinsa = "Yth. Bapak Babinsa / Pendamping,\nKami laporkan barang masuk di *{NAMA_KDKMP}* pada {TANGGAL} pukul {JAM_WIB}.\nSumber: {PENYALUR} (DO: {NO_DO})\nRincian:\n{DAFTAR_BARANG}\nPetugas Penerima: {PENERIMA}. Terima kasih.";
        WaTemplate::where('kode', 'stb-babinsa')
            ->where('isi_template', $oldBabinsa)
            ->update([
                'isi_template' => "Yth. Bapak Babinsa / Pendamping,\nKami laporkan barang masuk di *{NAMA_KDKMP}* pada {TANGGAL} pukul {JAM_WIB}.\nSumber: {PENYALUR} (DO: {NO_DO})\nRincian:\n{DAFTAR_BARANG}\nPetugas Penerima: {PENERIMA}.\n\nDokumen & Foto Resmi:\n{LINK_PUBLIK}\n({MASA_BERLAKU_LINK})\n— {APLIKASI_BRANDING}",
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('wa_templates')) {
            return;
        }

        WaTemplate::whereIn('kode', ['stb-link-publik', 'qc-link-publik'])->delete();
    }
};

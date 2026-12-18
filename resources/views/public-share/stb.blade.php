@extends('public-share.layout')
@section('title', 'Laporan Penerimaan Barang (STB) - ' . $stb->no_stb)
@section('topbar_title', 'Laporan Penerimaan Barang (STB) — ' . $stb->no_stb)
@section('pdf_url', $pdfUrl)

@section('content')
    <!-- Banner Info Masa Berlaku -->
    <div class="rounded-2xl border {{ !empty($shareMeta['is_unlimited']) ? 'border-emerald-200 bg-emerald-50/80 text-emerald-900' : 'border-amber-200 bg-amber-50/90 text-amber-950' }} px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs shadow-2xs">
        <div class="flex items-center gap-2 font-semibold">
            <span class="text-base leading-none">⏳</span>
            <span>{{ $shareMeta['expiry_banner'] ?? 'Tautan publik aktif.' }}</span>
        </div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-white/90 border border-black/10 text-[11px] font-extrabold shrink-0">
            Sisa Aktif: {{ $shareMeta['remaining_label'] ?? '-' }}
        </span>
    </div>

    <!-- Kartu Utama Dokumen -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-5 sm:p-7 space-y-6">
        @include('public-share.partials.logo-header', [
            'compact' => false,
            'shareLogos' => $shareLogos,
            'identitas' => $identitas,
            'docTitle' => 'Surat Terima Barang (STB) — ' . $stb->no_stb,
            'statusBadgeHtml' => '<span class="inline-flex items-center px-3 py-1 rounded-full bg-teal-50 border border-teal-200 text-[#134E5E] text-xs font-extrabold">Penerimaan Resmi</span>',
        ])

        <!-- Informasi Metadata STB -->
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5 text-xs">
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Nomor STB</div>
                <div class="font-mono font-extrabold text-sm text-[#134E5E] mt-0.5">{{ $stb->no_stb }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">No. DO / No. PO</div>
                <div class="font-mono font-bold text-slate-800 mt-0.5">{{ $stb->no_do ?: '-' }} / {{ $stb->no_po ?: '-' }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Waktu Terima Barang</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $tanggalStr }} &bull; {{ $jamStr }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70 sm:col-span-2 lg:col-span-2">
                <div class="text-[11px] font-semibold text-slate-500">Pengirim / Penyalur</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $stb->supplier?->nama ?? '-' }}</div>
                @if($stb->supplier?->alamat)
                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $stb->supplier->alamat }}</div>
                @endif
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Penerima di Gerai</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $stb->receiver?->name ?? '-' }}</div>
            </div>
        </div>

        <!-- Tabel Rincian Barang Diterima (Resmi, Tanpa Data QC/Stok Internal) -->
        <div class="space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-extrabold text-slate-800">Rincian Barang Diterima</h2>
                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold">{{ $formattedItems->count() }} Jenis Barang</span>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-[#134E5E] text-white">
                        <tr>
                            <th class="px-3 py-2.5 text-center w-10">No</th>
                            <th class="px-3.5 py-2.5 text-left">Nama Barang</th>
                            <th class="px-3.5 py-2.5 text-left">Spesifikasi</th>
                            <th class="px-3.5 py-2.5 text-center">Jumlah</th>
                            <th class="px-3.5 py-2.5 text-center">Satuan</th>
                            <th class="px-3.5 py-2.5 text-center">Kondisi</th>
                            <th class="px-3.5 py-2.5 text-left">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach($formattedItems as $idx => $item)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-3 py-2.5 text-center font-semibold text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-3.5 py-2.5">
                                    <div class="font-bold text-slate-800">{{ $item['nama'] }}</div>
                                    <div class="text-[10px] font-mono text-slate-400">{{ $item['sku'] }}</div>
                                </td>
                                <td class="px-3.5 py-2.5 text-slate-700">{{ $item['spesifikasi'] }}</td>
                                <td class="px-3.5 py-2.5 text-center font-extrabold text-[#134E5E] text-sm">{{ $item['jumlah'] }}</td>
                                <td class="px-3.5 py-2.5 text-center font-bold text-slate-700">{{ $item['satuan'] }}</td>
                                <td class="px-3.5 py-2.5 text-center">
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">{{ $item['kondisi'] }}</span>
                                </td>
                                <td class="px-3.5 py-2.5 text-slate-600 leading-snug">
                                    {{ $item['keterangan'] }}
                                    @if(!empty($item['pos_qty_info']))
                                        <div class="text-[11px] text-slate-500 font-semibold">(Konversi Satuan: {{ $item['pos_qty_info'] }})</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Catatan (Hanya tampil jika share_show_notes = true) -->
        @if($showNotes && !empty($stb->catatan))
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
                <div class="font-extrabold text-slate-700 mb-1">Catatan Penerimaan:</div>
                <div class="whitespace-pre-line text-slate-700 leading-relaxed">{{ $stb->catatan }}</div>
            </div>
        @endif

        <!-- Galeri Foto Bukti Penerimaan + Zoom Lightbox + Download Satuan -->
        @include('public-share.partials.photo-gallery', [
            'title' => 'Foto Bukti Penerimaan',
            'photos' => $photos,
            'stbNo' => $stb->no_stb,
            'emptyMessage' => 'Tidak ada lampiran foto bukti pada dokumen penerimaan ini.',
        ])

        <!-- Bar Bawah Cetak & QR -->
        <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                @if(!empty($qrUri))
                    <img src="{{ $qrUri }}" alt="QR Verifikasi" class="w-14 h-14 rounded-xl border border-slate-200 p-0.5 bg-white shrink-0">
                @endif
                <div class="text-xs text-slate-600">
                    <div class="font-bold text-slate-800">Tautan Verifikasi Resmi</div>
                    <div class="text-[11px] text-slate-500">Dokumen ini dapat diunduh sebagai PDF A4 siap cetak.</div>
                </div>
            </div>
            <a href="{{ $pdfUrl }}" target="_blank"
               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold shadow-xs transition">
                📄 Unduh / Cetak PDF A4
            </a>
        </div>
    </div>
@endsection

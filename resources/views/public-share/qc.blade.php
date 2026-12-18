@extends('public-share.layout')
@section('title', 'Laporan Hasil QC Droping - ' . $stb->no_stb)
@section('topbar_title', 'Laporan Hasil QC Droping — ' . $stb->no_stb)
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

    <!-- Kartu Utama Hasil QC -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-5 sm:p-7 space-y-6">
        @include('public-share.partials.logo-header', [
            'compact' => false,
            'shareLogos' => $shareLogos,
            'identitas' => $identitas,
            'docTitle' => 'Laporan Hasil Pemeriksaan Fisik (QC Droping) — ' . $stb->no_stb,
            'statusBadgeHtml' => '<span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-extrabold">✓ Selesai Diperiksa QC</span>',
        ])

        <!-- Ringkasan Angka QC -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                <div class="text-[11px] font-semibold text-slate-500">Jumlah Jenis Barang</div>
                <div class="text-xl font-black text-slate-800 mt-0.5">{{ $totals['items_count'] }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-sky-50/70 border border-sky-200">
                <div class="text-[11px] font-semibold text-sky-700">Total Qty Diterima</div>
                <div class="text-xl font-black text-sky-900 mt-0.5">{{ $totals['diterima_fmt'] }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200">
                <div class="text-[11px] font-semibold text-emerald-700">Total Qty Baik (Lolos QC)</div>
                <div class="text-xl font-black text-emerald-800 mt-0.5">{{ $totals['baik_fmt'] }}</div>
            </div>
            <div class="p-3.5 rounded-2xl {{ ($totals['rusak_raw'] ?? 0) > 0 ? 'bg-rose-50 border-rose-200' : 'bg-slate-50 border-slate-200' }} border">
                <div class="text-[11px] font-semibold {{ ($totals['rusak_raw'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-500' }}">Total Qty Rusak / Retur</div>
                <div class="text-xl font-black {{ ($totals['rusak_raw'] ?? 0) > 0 ? 'text-rose-800' : 'text-slate-700' }} mt-0.5">{{ $totals['rusak_fmt'] }}</div>
            </div>
        </div>

        <!-- Metadata STB & Pemeriksaan -->
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5 text-xs">
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Nomor STB &amp; DO / PO</div>
                <div class="font-mono font-extrabold text-[#134E5E] mt-0.5">{{ $stb->no_stb }}</div>
                <div class="text-[11px] text-slate-500 mt-0.5">DO: {{ $stb->no_do ?: '-' }} &bull; PO: {{ $stb->no_po ?: '-' }}</div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Penyalur / Pengirim</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $stb->supplier?->nama ?? '-' }}</div>
                @if($stb->supplier?->alamat)
                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $stb->supplier->alamat }}</div>
                @endif
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                <div class="text-[11px] font-semibold text-slate-500">Waktu Pemeriksaan QC</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $tanggalQcStr }} &bull; {{ $jamQcStr }}</div>
                <div class="text-[11px] text-slate-500 mt-0.5">Petugas: <strong>{{ $inspection?->inspector?->name ?? '-' }}</strong></div>
            </div>
        </div>

        <!-- Tabel Rincian Hasil QC per Barang -->
        <div class="space-y-2.5">
            <h2 class="text-sm font-extrabold text-slate-800">Hasil Pemeriksaan per Item</h2>
            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-[#134E5E] text-white">
                        <tr>
                            <th class="px-3 py-2.5 text-center w-10">No</th>
                            <th class="px-3.5 py-2.5 text-left">Produk</th>
                            <th class="px-3 py-2.5 text-center">Qty Diterima</th>
                            <th class="px-3 py-2.5 text-center">Qty Baik</th>
                            <th class="px-3 py-2.5 text-center">Qty Rusak / Retur</th>
                            <th class="px-3.5 py-2.5 text-left">Batch &amp; Kedaluwarsa</th>
                            <th class="px-3.5 py-2.5 text-left">Keterangan / Alasan Rusak</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach($qcItems as $idx => $item)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-3 py-2.5 text-center font-semibold text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-3.5 py-2.5">
                                    <div class="font-bold text-slate-800">
                                        {{ $item['nama'] }}
                                        @if($item['kondisi_gas'])
                                            <span class="ml-1 text-[11px] font-bold text-sky-700">({{ $item['kondisi_gas'] }})</span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] font-mono text-slate-400">{{ $item['sku'] }}</div>
                                </td>
                                <td class="px-3 py-2.5 text-center font-bold text-slate-700 whitespace-nowrap">{{ $item['qty_diterima_fmt'] }} {{ $item['unit'] }}</td>
                                <td class="px-3 py-2.5 text-center font-extrabold text-emerald-700 whitespace-nowrap">{{ $item['qty_baik_fmt'] }} {{ $item['unit'] }}</td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                    @if($item['qty_rusak'] > 0)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-extrabold">{{ $item['qty_rusak_fmt'] }} {{ $item['unit'] }}</span>
                                    @else
                                        <span class="text-slate-400 font-semibold">0</span>
                                    @endif
                                </td>
                                <td class="px-3.5 py-2.5 text-slate-700">
                                    <div class="font-mono text-[11px]">Batch: <strong>{{ $item['kode_batch'] }}</strong></div>
                                    <div class="text-[11px] text-slate-500">Exp: {{ $item['expired_date'] }}</div>
                                </td>
                                <td class="px-3.5 py-2.5 text-slate-700 leading-snug">{{ $item['alasan_rusak'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Catatan QC (Hanya tampil jika qc_share_show_notes = true) -->
        @if($showNotes && !empty($inspection?->catatan))
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
                <div class="font-extrabold text-slate-700 mb-1">Catatan Pemeriksaan QC:</div>
                <div class="whitespace-pre-line text-slate-700 leading-relaxed">{{ $inspection->catatan }}</div>
            </div>
        @endif

        <!-- Galeri Foto Dokumentasi QC (Khusus qc_inspections.photos saja) -->
        @include('public-share.partials.photo-gallery', [
            'title' => 'Foto Dokumentasi QC',
            'photos' => $photos,
            'stbNo' => $stb->no_stb,
            'emptyMessage' => 'Tidak ada lampiran foto dokumentasi QC pada pemeriksaan ini.',
        ])

        <!-- Bar Bawah Cetak & QR -->
        <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                @if(!empty($qrUri))
                    <img src="{{ $qrUri }}" alt="QR Verifikasi Hasil QC" class="w-14 h-14 rounded-xl border border-slate-200 p-0.5 bg-white shrink-0">
                @endif
                <div class="text-xs text-slate-600">
                    <div class="font-bold text-slate-800">Tautan Verifikasi Hasil QC</div>
                    <div class="text-[11px] text-slate-500">Unduh laporan lengkap hasil QC dalam format PDF A4.</div>
                </div>
            </div>
            <a href="{{ $pdfUrl }}" target="_blank"
               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold shadow-xs transition">
                📄 Unduh / Cetak PDF A4
            </a>
        </div>
    </div>
@endsection

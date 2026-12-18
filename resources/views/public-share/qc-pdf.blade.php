@extends('layouts.print-a4')
@section('title', 'Laporan Hasil QC Droping - ' . $stb->no_stb)
@section('back_url', !empty($isPublic) ? $publicUrl : ($backUrl ?? route('qc.index', ['tab' => 'qc'])))
@section('doc_heading', 'Laporan Hasil QC Droping — ' . $stb->no_stb)

@section('a4_content')
    @php
        $minRows = 8;
        $emptyRowsCount = max(0, $minRows - count($qcItems));
        $rightMetaHtml = '<div class="text-[9.5px] text-slate-500 leading-tight">'
            . '<div>Status: <strong class="uppercase text-emerald-700">Selesai QC</strong></div>'
            . '<div>Cetak: ' . e($printedAt ?? '-') . '</div>'
            . '</div>';
    @endphp

    <div class="border-2 border-slate-900">
        @include('public-share.partials.logo-header', [
            'compact' => true,
            'shareLogos' => $shareLogos,
            'identitas' => $identitas,
            'docTitle' => 'LAPORAN HASIL QC DROPING',
            'docSubtitle' => 'No. STB: ' . $stb->no_stb,
            'rightMetaHtml' => $rightMetaHtml,
        ])

        <!-- Blok Metadata STB & Pemeriksaan QC -->
        <table class="w-full border-collapse text-[11px] text-slate-900 border-b-2 border-slate-900">
            <tbody>
                <tr class="border-b border-slate-300">
                    <td class="px-2.5 py-1 font-semibold w-32">No. STB</td>
                    <td class="py-1 w-3 text-center">:</td>
                    <td class="px-2 py-1 font-mono font-bold">{{ $stb->no_stb }}</td>
                    <td class="px-2.5 py-1 font-semibold w-32 border-l border-slate-300">No. DO / PO</td>
                    <td class="py-1 w-3 text-center">:</td>
                    <td class="px-2 py-1 font-mono font-bold">{{ $stb->no_do ?: '-' }} / {{ $stb->no_po ?: '-' }}</td>
                </tr>
                <tr class="border-b border-slate-300">
                    <td class="px-2.5 py-1 font-semibold">Penyalur / Pengirim</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-bold">{{ $stb->supplier?->nama ?? '-' }}</td>
                    <td class="px-2.5 py-1 font-semibold border-l border-slate-300">Waktu Terima</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1">{{ $tanggalTerimaStr }} {{ $jamTerimaStr }}</td>
                </tr>
                <tr>
                    <td class="px-2.5 py-1 font-semibold">Waktu Pemeriksaan QC</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-semibold">{{ $tanggalQcStr }} {{ $jamQcStr }}</td>
                    <td class="px-2.5 py-1 font-semibold border-l border-slate-300">Petugas QC</td>
                    <td class="py-1 text-center">:</td>
                    <td class="px-2 py-1 font-bold">{{ $inspection?->inspector?->name ?? '-' }}</td>
                </tr>
            </tbody>
        </table>

        <!-- Tabel 7 Kolom Hasil QC -->
        <table class="w-full border-collapse text-[10px] text-slate-900">
            <thead>
                <tr class="bg-slate-100 border-b-2 border-slate-900">
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-8 font-extrabold">No</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-left font-extrabold">Nama Barang</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-20 font-extrabold">Qty Diterima</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-20 font-extrabold">Qty Baik</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-center w-20 font-extrabold">Qty Rusak</th>
                    <th class="border-r border-slate-900 px-2 py-1.5 text-left w-32 font-extrabold">Batch &amp; Expired</th>
                    <th class="px-2 py-1.5 text-left w-40 font-extrabold">Alasan Rusak / Ket.</th>
                </tr>
            </thead>
            <tbody>
                @foreach($qcItems as $idx => $item)
                    <tr class="border-b border-slate-400">
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center font-semibold">{{ $idx + 1 }}</td>
                        <td class="border-r border-slate-900 px-2 py-1.5">
                            <div class="font-bold">
                                {{ $item['nama'] }}
                                @if($item['kondisi_gas'])
                                    <span class="font-semibold text-slate-600">({{ $item['kondisi_gas'] }})</span>
                                @endif
                            </div>
                            <div class="text-[8.5px] font-mono text-slate-500">{{ $item['sku'] }}</div>
                        </td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center font-bold whitespace-nowrap">{{ $item['qty_diterima_fmt'] }} {{ $item['unit'] }}</td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center font-extrabold text-emerald-800 whitespace-nowrap">{{ $item['qty_baik_fmt'] }} {{ $item['unit'] }}</td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-center font-extrabold {{ $item['qty_rusak'] > 0 ? 'text-rose-700' : 'text-slate-400' }} whitespace-nowrap">
                            {{ $item['qty_rusak'] > 0 ? $item['qty_rusak_fmt'].' '.$item['unit'] : '0' }}
                        </td>
                        <td class="border-r border-slate-900 px-2 py-1.5 text-[9.5px] leading-tight">
                            <div class="font-mono">Batch: {{ $item['kode_batch'] }}</div>
                            <div>Exp: {{ $item['expired_date'] }}</div>
                        </td>
                        <td class="px-2 py-1.5 text-[9.5px] leading-snug">{{ $item['alasan_rusak'] }}</td>
                    </tr>
                @endforeach

                @for($b = 0; $b < $emptyRowsCount; $b++)
                    <tr class="border-b border-slate-300 h-6">
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="border-r border-slate-900 px-2 py-1">&nbsp;</td>
                        <td class="px-2 py-1">&nbsp;</td>
                    </tr>
                @endfor

                <!-- Baris Total Rekap -->
                <tr class="bg-slate-100 border-t-2 border-slate-900 font-extrabold text-[10.5px]">
                    <td class="border-r border-slate-900 px-2 py-1.5 text-right" colspan="2">TOTAL REKAP ({{ $totals['items_count'] }} Item)</td>
                    <td class="border-r border-slate-900 px-2 py-1.5 text-center">{{ $totals['diterima_fmt'] }}</td>
                    <td class="border-r border-slate-900 px-2 py-1.5 text-center text-emerald-800">{{ $totals['baik_fmt'] }}</td>
                    <td class="border-r border-slate-900 px-2 py-1.5 text-center {{ ($totals['rusak_raw'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-600' }}">{{ $totals['rusak_fmt'] }}</td>
                    <td class="px-2 py-1.5" colspan="2"></td>
                </tr>
            </tbody>
        </table>

        <!-- Catatan QC (Tampil di publik hanya jika qc_share_show_notes = true) -->
        @if($showNotes && !empty($inspection?->catatan))
            <div class="border-t-2 border-slate-900 px-3 py-2 text-[10px] bg-slate-50">
                <strong>Catatan Pemeriksaan QC:</strong>
                <div class="whitespace-pre-line text-slate-700 mt-0.5">{{ $inspection->catatan }}</div>
            </div>
        @endif

        <!-- Blok Tanda Tangan & QR Verifikasi -->
        <div class="border-t-2 border-slate-900 px-6 py-5 grid grid-cols-12 items-end text-[11px] text-slate-900">
            <div class="col-span-5 text-center">
                <div class="font-semibold">Mengetahui,</div>
                <div class="h-16"></div>
                <div class="font-bold">(___________________)</div>
                <div class="text-[9.5px] text-slate-500 mt-0.5">Manajer / Kepala Gudang</div>
            </div>
            <div class="col-span-2 flex flex-col items-center justify-center">
                @if(!empty($qrUri))
                    <img src="{{ $qrUri }}" alt="QR Verifikasi QC" class="w-14 h-14 border border-slate-300 rounded p-0.5 bg-white">
                    <div class="text-[8px] text-slate-500 mt-0.5 text-center">QR Verifikasi</div>
                @endif
            </div>
            <div class="col-span-5 text-center">
                <div class="text-slate-700">{{ kdkmp_tempat_tanggal_cetak($inspection?->inspected_at ?? ($stb->tanggal_terima ?? now())) }}</div>
                <div class="font-semibold">Diperiksa Oleh,</div>
                <div class="h-16"></div>
                <div class="font-bold">({{ $inspection?->inspector?->name ?? '___________________' }})</div>
                <div class="text-[9.5px] text-slate-500 mt-0.5">Petugas QC KDKMP</div>
            </div>
        </div>
    </div>

    @if(!empty($photos))
        <div class="mt-4">
            <div class="text-[11px] font-bold text-[#134E5E] mb-2">Lampiran Foto Dokumentasi QC:</div>
            <div class="flex flex-wrap gap-2.5">
                @foreach($photos as $ph)
                    <img src="{{ $ph['view_url'] }}" alt="{{ $ph['name'] }}" class="w-36 h-28 object-cover border border-slate-300 rounded">
                @endforeach
            </div>
        </div>
    @endif
@endsection

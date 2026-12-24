@extends('layouts.print-a4')
@section('title', 'Berita Acara Retur - ' . $retur->no_retur)
@section('back_url', route('qc.index', ['tab' => 'retur']))
@section('doc_heading', 'Berita Acara Retur Barang — ' . $retur->no_retur)

@section('a4_content')
    @php
        $fmtQ = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
        $unitName = $retur->product?->unit?->nama ?? '';
        $showReallocDetail = !empty($includeReallocated) && (float) ($qtyDialihkan ?? 0) > 0;
        $displayQty = isset($sisaRetur) ? (float) $sisaRetur : (float) $retur->qty;
    @endphp

    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-5">
        <div class="text-sm font-black tracking-wide uppercase text-[#134E5E]">BERITA ACARA RETUR BARANG ({{ $retur->no_retur }})</div>
        <div class="text-[11px] text-slate-600 mt-0.5">Dicetak: {{ $printedAt ?? '-' }}</div>
    </div>

    <div class="border border-slate-300 rounded-lg p-4 mb-5 bg-slate-50/60 text-[11px] space-y-2">
        <div class="grid grid-cols-3 gap-2">
            <div class="text-slate-500 font-semibold">Tanggal Retur</div>
            <div class="col-span-2 font-semibold text-slate-900">: {{ format_tanggal_id($retur->tanggal_retur, true) }}</div>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <div class="text-slate-500 font-semibold">Penyalur / Agen</div>
            <div class="col-span-2 font-bold text-slate-900">: {{ $retur->supplier?->nama ?? '-' }}</div>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <div class="text-slate-500 font-semibold">Produk &amp; Jumlah</div>
            <div class="col-span-2 font-bold text-[#134E5E]">
                @if($showReallocDetail)
                    : {{ $retur->product?->nama ?? '-' }}
                    <div class="mt-1.5 rounded border border-indigo-200 bg-white p-2 text-[10px] space-y-1 font-normal text-slate-800">
                        <div class="flex justify-between"><span>Qty Retur Awal:</span><strong>{{ $fmtQ($qtyAwal) }} {{ $unitName }}</strong></div>
                        <div class="flex justify-between text-indigo-800"><span>Dialihkan ke Stok Jual:</span><strong>{{ $fmtQ($qtyDialihkan) }} {{ $unitName }}</strong></div>
                        <div class="flex justify-between border-t border-slate-200 pt-1 text-[#134E5E] font-bold"><span>Sisa Menunggu Dijemput:</span><strong>{{ $fmtQ($displayQty) }} {{ $unitName }}</strong></div>
                    </div>
                    <div class="mt-1 text-[9.5px] font-normal italic text-slate-600">
                        Catatan: {{ $fmtQ($qtyDialihkan) }} {{ $unitName }} telah dialihkan ke stok jual.
                    </div>
                @else
                    : {{ $retur->product?->nama ?? '-' }} ({{ $fmtQ($displayQty) }} {{ $unitName }})
                @endif
            </div>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <div class="text-slate-500 font-semibold">Alasan Kerusakan</div>
            <div class="col-span-2 text-slate-800">: {{ $retur->alasan }}</div>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <div class="text-slate-500 font-semibold">Status &amp; Penyelesaian</div>
            <div class="col-span-2 font-bold text-slate-900">
                : {{ strtoupper($retur->statusLabel()) }} {{ $retur->status === 'selesai' && $retur->jenis_penyelesaian ? "({$retur->jenis_penyelesaian})" : '' }}
            </div>
        </div>
    </div>

    @if($showReallocDetail && !empty($activeReallocLogs) && $activeReallocLogs->count() > 0)
        <div class="mb-5">
            <div class="text-[11px] font-bold text-indigo-900 mb-1.5">Rincian Pengalihan ke Stok Jual:</div>
            <table class="w-full border-collapse border border-slate-300 text-[10px]">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border border-slate-300 px-2 py-1 text-left">Tanggal</th>
                        <th class="border border-slate-300 px-2 py-1 text-center">Qty</th>
                        <th class="border border-slate-300 px-2 py-1 text-left">Alasan</th>
                        <th class="border border-slate-300 px-2 py-1 text-left">Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($activeReallocLogs as $lg)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1">{{ format_tanggal_id($lg->created_at, true) }}</td>
                            <td class="border border-slate-300 px-2 py-1 text-center font-bold">{{ $fmtQ($lg->qty) }} {{ $unitName }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ $lg->alasan }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ $lg->creator?->name ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if(!empty($photoUrls))
        <div class="mb-5">
            <div class="text-[11px] font-bold text-[#134E5E] mb-2">Lampiran Bukti Kerusakan:</div>
            <div class="flex flex-wrap gap-2.5">
                @foreach($photoUrls as $uri)
                    <img src="{{ $uri }}" alt="Bukti Kerusakan Retur" class="w-40 h-28 object-cover border border-slate-300 rounded">
                @endforeach
            </div>
        </div>
    @endif

    <div class="mt-8 flex items-end justify-between gap-6 text-[11px]">
        <div>
            @if(!empty($qrUri))
                <img src="{{ $qrUri }}" alt="QR Berita Acara Retur" class="w-16 h-16 border border-slate-200 rounded p-0.5 bg-white">
                <div class="text-[9px] text-slate-500 mt-1">QR Verifikasi Retur</div>
            @endif
        </div>
        <div class="text-center w-52">
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak($retur->tanggal_retur ?? now()) }}</div>
            <div class="text-slate-600">Petugas Pencatat Retur,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $retur->creator?->name ?? (auth()->user()?->name ?? 'Admin Gerai') }}</div>
        </div>
    </div>
@endsection

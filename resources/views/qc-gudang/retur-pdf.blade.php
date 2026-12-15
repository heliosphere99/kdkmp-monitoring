@extends('layouts.print-a4')
@section('title', 'Berita Acara Retur - ' . $retur->no_retur)
@section('back_url', route('qc.index', ['tab' => 'retur']))
@section('doc_heading', 'Berita Acara Retur Barang — ' . $retur->no_retur)

@section('a4_content')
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
                : {{ $retur->product?->nama ?? '-' }} ({{ number_format($retur->qty, 0, ',', '.') }} {{ $retur->product?->unit?->nama ?? '' }})
            </div>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <div class="text-slate-500 font-semibold">Alasan Kerusakan</div>
            <div class="col-span-2 text-slate-800">: {{ $retur->alasan }}</div>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <div class="text-slate-500 font-semibold">Status &amp; Penyelesaian</div>
            <div class="col-span-2 font-bold text-slate-900">
                : {{ strtoupper($retur->status) }} {{ $retur->jenis_penyelesaian ? "({$retur->jenis_penyelesaian})" : '' }}
            </div>
        </div>
    </div>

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

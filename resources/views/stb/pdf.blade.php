@extends('layouts.print-a4')
@section('title', 'Surat Terima Barang (STB) - ' . $stb->no_stb)
@section('back_url', route('stb.index'))
@section('doc_heading', 'Surat Terima Barang (STB) — ' . $stb->no_stb)

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-[#134E5E]">SURAT TERIMA BARANG (STB)</div>
        <div class="text-[11px] text-slate-600 mt-0.5">Dicetak: {{ $printedAt ?? '-' }}</div>
    </div>

    <div class="border border-slate-300 rounded-lg p-3 mb-4 bg-slate-50/60">
        <table class="w-full text-[11px] text-slate-700">
            <tbody>
                <tr>
                    <td class="py-0.5 w-28 font-semibold text-slate-500">No. STB</td>
                    <td class="py-0.5 w-3">:</td>
                    <td class="py-0.5 font-mono font-extrabold text-[#134E5E]">{{ $stb->no_stb }}</td>
                    <td class="py-0.5 w-28 font-semibold text-slate-500">Penyalur</td>
                    <td class="py-0.5 w-3">:</td>
                    <td class="py-0.5 font-bold">{{ $stb->supplier?->nama ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="py-0.5 font-semibold text-slate-500">No. DO / PO</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5">{{ $stb->no_do ?: '-' }} / {{ $stb->no_po ?: '-' }}</td>
                    <td class="py-0.5 font-semibold text-slate-500">Waktu Terima</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5">{{ format_tanggal_id($stb->tanggal_terima, true) }}</td>
                </tr>
                <tr>
                    <td class="py-0.5 font-semibold text-slate-500">Penerima</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-semibold">{{ $stb->receiver?->name ?? '-' }}</td>
                    <td class="py-0.5 font-semibold text-slate-500">Status QC</td>
                    <td class="py-0.5">:</td>
                    <td class="py-0.5 font-bold uppercase">{{ $stb->qc_status }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @php
        $showHargaBeli = $stb->items->contains(fn ($it) => $it->harga_beli_satuan !== null && (float) $it->harga_beli_satuan > 0);
    @endphp
    <table class="w-full border-collapse text-[10.5px] mb-4">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2 py-1.5 text-center w-9">No</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">SKU &amp; Nama Produk</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left w-20">Satuan</th>
                <th class="border border-slate-300 px-2 py-1.5 text-right w-16">Qty</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left w-36">Kondisi Gas / Expired</th>
                @if($showHargaBeli)
                    <th class="border border-slate-300 px-2 py-1.5 text-right w-24">Harga Beli</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($stb->items as $idx => $item)
                <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                    <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $idx + 1 }}</td>
                    <td class="border border-slate-300 px-2 py-1.5">
                        <div class="font-bold text-slate-900">{{ $item->product?->nama }}</div>
                        <div class="text-[9px] font-mono text-slate-500">{{ $item->product?->sku }}</div>
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">{{ $item->product?->unit?->nama ?? '-' }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-bold">{{ number_format($item->qty_diterima, 0, ',', '.') }}</td>
                    <td class="border border-slate-300 px-2 py-1.5">{{ $item->kondisi_gas ?: ($item->expired_date ? 'Exp: '.$item->expired_date->format('d/m/Y') : '-') }}</td>
                    @if($showHargaBeli)
                        <td class="border border-slate-300 px-2 py-1.5 text-right">{{ $item->harga_beli_satuan !== null ? rupiah($item->harga_beli_satuan) : '-' }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($stb->catatan)
        <div class="mb-4 text-[10.5px] bg-slate-50 border border-slate-200 rounded px-3 py-2">
            <strong>Catatan:</strong> {{ $stb->catatan }}
        </div>
    @endif

    @if(!empty($photoUrls))
        <div class="mb-5">
            <div class="text-[11px] font-bold text-[#134E5E] mb-2">Lampiran Foto Bukti Penerimaan:</div>
            <div class="flex flex-wrap gap-2.5">
                @foreach($photoUrls as $uri)
                    <img src="{{ $uri }}" alt="Bukti Penerimaan STB" class="w-36 h-28 object-cover border border-slate-300 rounded">
                @endforeach
            </div>
        </div>
    @endif

    <div class="mt-6 flex items-end justify-between gap-6 text-[11px]">
        <div>
            @if(!empty($qrUri))
                <img src="{{ $qrUri }}" alt="QR Verifikasi STB" class="w-16 h-16 border border-slate-200 rounded p-0.5 bg-white">
                <div class="text-[9px] text-slate-500 mt-1">QR Verifikasi Dokumen STB</div>
            @endif
        </div>
        <div class="text-center w-52">
            <div class="text-slate-600">Petugas Penerima,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $stb->receiver?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection

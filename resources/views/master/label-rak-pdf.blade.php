@extends('layouts.print-a4')
@section('title', 'Cetak Label Harga Rak - ' . ($geraiName ?? 'KDKMP'))
@section('back_url', route('master.produk.label-rak'))
@section('doc_heading', 'Cetak Label Harga Rak (' . count($labels) . ' Label)')

@section('a4_content')
    <div class="flex items-center justify-between border-b-2 border-[#134E5E] pb-2 mb-4">
        <div class="flex items-center gap-2.5">
            @if(!empty($logos['kiri_url'] ?? $logos['utama_url'] ?? null))
                <img src="{{ $logos['kiri_url'] ?? $logos['utama_url'] }}" alt="Logo Gerai" class="w-9 h-9 object-contain">
            @endif
            <div>
                <div class="text-xs font-black text-[#134E5E] uppercase">LABEL HARGA RAK — {{ $geraiName }}</div>
                <div class="text-[10px] text-slate-500">Total: {{ count($labels) }} label &bull; Barcode 1D (Code 128) &bull; Dicetak: {{ $printedAt ?? '-' }}</div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-3 gap-2.5">
        @foreach($labels as $lbl)
            @php
                $prod = $lbl['product'];
                $barcodeUri = $lbl['barcode_uri'] ?? $lbl['qr'] ?? null;
                $barcodeCode = $lbl['barcode_code'] ?? ($prod->barcode ?: $prod->sku);
            @endphp
            <div class="border-2 border-[#134E5E] rounded-lg p-2.5 bg-white flex flex-col justify-between gap-1.5 break-inside-avoid">
                <div>
                    @if(in_array('nama', $attrs, true))
                        <div class="text-[10.5px] font-extrabold text-slate-900 leading-tight">{{ $prod->nama }}</div>
                    @endif
                    @if(in_array('kemasan', $attrs, true) && $prod->keterangan_kemasan)
                        <div class="text-[8.5px] text-slate-500 mt-0.5">{{ $prod->keterangan_kemasan }}</div>
                    @endif
                    @if(in_array('harga', $attrs, true))
                        <div class="mt-1 text-sm font-black text-[#134E5E] leading-none">
                            {{ rupiah($prod->harga_jual) }}
                            @if(in_array('satuan', $attrs, true))
                                <span class="text-[8.5px] font-normal text-slate-600">/ {{ $prod->unit?->nama }}</span>
                            @endif
                        </div>
                    @endif
                </div>
                @if(($showBarcode ?? (in_array('barcode', $attrs, true) || in_array('qr', $attrs, true))) && !empty($barcodeUri))
                    <div class="pt-1 border-t border-slate-100">
                        <img src="{{ $barcodeUri }}" alt="Barcode {{ $barcodeCode }}" class="w-full h-11 object-contain">
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endsection

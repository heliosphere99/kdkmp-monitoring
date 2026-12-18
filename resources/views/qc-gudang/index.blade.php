@extends('layouts.app')
@section('title', 'QC, Stok, Retur & Gas')

@section('subtabs')
    @php
        $tabs = [
            'qc' => 'QC Droping STB',
            'stok' => 'Saldo Stok & Display',
            'kadaluwarsa' => 'Batch & Kedaluwarsa',
            'retur' => 'Retur Barang',
            'gas' => 'SO Sirkulasi Tabung Gas',
        ];
    @endphp
    @foreach($tabs as $key => $label)
        <a
            href="{{ route('qc.index', ['tab' => $key]) }}"
            class="py-3 text-sm font-semibold border-b-2 whitespace-nowrap transition {{ $tab === $key ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}"
        >
            {{ $label }}
        </a>
    @endforeach
@endsection

@section('content')
    @if($tab === 'qc')
        @include('qc-gudang.partials.qc')
    @elseif($tab === 'stok')
        @include('qc-gudang.partials.stok')
    @elseif($tab === 'kadaluwarsa')
        @include('qc-gudang.partials.kadaluwarsa')
    @elseif($tab === 'retur')
        @include('qc-gudang.partials.retur')
    @elseif($tab === 'gas')
        @include('qc-gudang.partials.gas')
    @endif
@endsection

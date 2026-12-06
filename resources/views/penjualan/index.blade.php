@extends('layouts.app')
@section('title', 'Penjualan & Setoran Agrinas')

@section('subtabs')
    @php
        $tabs = [
            'penjualan' => 'Penjualan & Penyaluran Pupuk',
            'riwayat-konsumen' => 'Riwayat Pembelian Customer',
            'penjualan-barang' => 'Penjualan Barang (Terlaris)',
            'statistik' => 'Statistik Penjualan',
            'tutup-shift' => 'Rekonsiliasi Tutup Shift',
            'setoran-agrinas' => 'Bukti Transfer Rekening Agrinas',
        ];
    @endphp
    @foreach($tabs as $key => $label)
        <a
            href="{{ route('penjualan.index', ['tab' => $key]) }}"
            class="py-3 text-sm font-semibold border-b-2 whitespace-nowrap transition {{ $tab === $key ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}"
        >
            {{ $label }}
        </a>
    @endforeach
@endsection

@section('content')
    @if($tab === 'penjualan')
        @include('penjualan.partials.transaksi')
    @elseif($tab === 'riwayat-konsumen')
        @include('penjualan.partials.riwayat-konsumen')
    @elseif($tab === 'penjualan-barang')
        @include('penjualan.partials.penjualan-barang')
    @elseif($tab === 'statistik')
        @include('penjualan.partials.statistik')
    @elseif($tab === 'tutup-shift')
        @include('penjualan.partials.shift')
    @elseif($tab === 'setoran-agrinas')
        @include('penjualan.partials.setoran-agrinas')
    @endif
@endsection

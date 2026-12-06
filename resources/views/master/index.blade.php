@extends('layouts.app')
@section('title', 'Master Data')

@section('subtabs')
    @php
        $tabs = [
            'produk' => 'Produk / Komoditas',
            'satuan' => 'Satuan',
            'penyalur' => 'Penyalur / Agen',
            'konsumen' => 'Konsumen, Anggota & Petani',
            'pembayaran' => 'Pembayaran & Kategori',
        ];
    @endphp
    @foreach($tabs as $key => $label)
        <a
            href="{{ route('master.index', ['tab' => $key]) }}"
            class="py-3 text-sm font-semibold border-b-2 transition {{ $tab === $key ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}"
        >
            {{ $label }}
        </a>
    @endforeach
@endsection

@section('content')
    @if($tab === 'produk')
        @include('master.partials.produk')
    @elseif($tab === 'satuan')
        @include('master.partials.satuan')
    @elseif($tab === 'penyalur')
        @include('master.partials.penyalur')
    @elseif($tab === 'konsumen')
        @include('master.partials.konsumen')
    @elseif($tab === 'pembayaran')
        @include('master.partials.pembayaran')
    @endif
@endsection

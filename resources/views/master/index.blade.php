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
        @if(kdkmp_setting('enable_public_portal', '0') === '1' && (auth()->user()?->isManager() || kdkmp_can('portal', 'can_edit')))
            @php $publicStockOn = kdkmp_setting('portal_show_public_stock', '1') === '1'; @endphp
            <div class="mb-4 rounded-2xl border {{ $publicStockOn ? 'border-emerald-200 bg-emerald-50/70' : 'border-amber-200 bg-amber-50/80' }} px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 text-xs">
                <div class="space-y-0.5">
                    <div class="font-extrabold {{ $publicStockOn ? 'text-emerald-900' : 'text-amber-900' }}">
                        {{ $publicStockOn ? '🌐 Katalog Stok Publik (/stok) & Cuplikan Beranda: AKTIF' : '🙈 Katalog Stok Publik (/stok) & Cuplikan Beranda: NONAKTIF' }}
                    </div>
                    <div class="text-[11px] {{ $publicStockOn ? 'text-emerald-700' : 'text-amber-800' }}">
                        Gunakan saklar cepat ini untuk menyembunyikan sementara info stok publik bila ada isu sensitif atau pencatatan stok sedang berlangsung.
                    </div>
                </div>
                <form action="{{ route('portal.toggle-stock') }}" method="POST" class="shrink-0">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl font-extrabold text-white cursor-pointer transition {{ $publicStockOn ? 'bg-amber-600 hover:bg-amber-700' : 'bg-[#16A34A] hover:bg-emerald-700' }}">
                        {{ $publicStockOn ? 'Matikan Tampilan Stok Publik' : 'Aktifkan Tampilan Stok Publik' }}
                    </button>
                </form>
            </div>
        @endif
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

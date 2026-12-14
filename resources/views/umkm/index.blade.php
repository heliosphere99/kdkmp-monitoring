@extends('layouts.app')
@section('title', 'Pendataan & Kemitraan UMKM Desa')

@section('subtabs')
    @php
        $tabs = [
            'data' => 'Daftar & Statistik UMKM Desa',
            'referensi' => 'Kelola Klasifikasi & Referensi',
        ];
    @endphp
    @foreach($tabs as $key => $label)
        <a
            href="{{ route('umkm.index', ['tab' => $key]) }}"
            class="py-3 text-sm font-semibold border-b-2 whitespace-nowrap transition {{ $tab === $key ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}"
        >
            {{ $label }}
        </a>
    @endforeach
@endsection

@section('content')
    @if($errors->any())
        <div class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs text-rose-800 space-y-1">
            <div class="font-bold">Terjadi kesalahan validasi:</div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($tab === 'referensi')
        @include('umkm.partials.referensi')
    @else
        @include('umkm.partials.data')
    @endif
@endsection

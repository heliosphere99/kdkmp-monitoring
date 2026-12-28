@extends('portal.public.layout')
@section('title', 'Buku Tamu')
@section('body_attrs')
    x-data="guestBookHomeManager({
        openCreateOnError: {{ $errors->any() ? 'true' : 'false' }},
        oldInstitution: @js(old('institution', ''))
    })"
@endsection

@php
    $nowWib = now($tz ?? 'Asia/Jakarta');
    $institutions = \App\Models\GuestBook::INSTITUTION_SUGGESTIONS;
    $guestbookSearchUrl = route('buku-tamu.index');
@endphp

@section('content')
<div>
    {{-- Header Halaman Seragam --}}
    <section class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9 space-y-1">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#134E5E]">Kunjungan Gerai</p>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Buku Tamu</h1>
            <p class="text-sm text-slate-600">Pencatatan dan riwayat kunjungan tamu gerai koperasi.</p>
        </div>
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
        @include('guestbook._card', ['guestbookSearchUrl' => route('buku-tamu.index')])
    </div>
</div>
@endsection

@push('modals')
    @include('guestbook._modals', ['nowWib' => $nowWib, 'institutions' => $institutions])
@endpush

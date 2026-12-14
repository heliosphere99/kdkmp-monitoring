@extends('portal.public.layout')
@section('title', 'Buku Tamu Publik')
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
<div class="max-w-6xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    @include('guestbook._card', ['guestbookSearchUrl' => route('buku-tamu.index')])
</div>
@endsection

@push('modals')
    @include('guestbook._modals', ['nowWib' => $nowWib, 'institutions' => $institutions])
@endpush

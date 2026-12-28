@extends('portal.public.layout')
@section('title', 'Pusat Unduhan')

@section('content')
@php $cats = \App\Models\PortalDownload::CATEGORIES; @endphp

<div>
    {{-- Header Halaman Seragam --}}
    <section class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9 space-y-4">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#134E5E]">Dokumen Publik</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Pusat Unduhan</h1>
                <p class="text-sm text-slate-600">Formulir pendaftaran anggota, pendataan UMKM, dan dokumen resmi koperasi.</p>
            </div>

            <div class="flex flex-wrap gap-2" role="navigation" aria-label="Filter kategori unduhan">
                <a href="{{ route('portal.public.downloads') }}"
                   class="inline-flex items-center min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs font-semibold border transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] {{ $category === '' ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-700 border-slate-300 hover:border-[#134E5E] hover:text-[#134E5E]' }}">
                    Semua
                </a>
                @foreach($cats as $k => $lbl)
                    <a href="{{ route('portal.public.downloads', ['kategori' => $k]) }}"
                       class="inline-flex items-center min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs font-semibold border transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] {{ $category === $k ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-700 border-slate-300 hover:border-[#134E5E] hover:text-[#134E5E]' }}">
                        {{ $lbl }}
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
        <div class="space-y-3">
            @forelse($items as $dl)
                <article class="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="space-y-1.5 min-w-0">
                        <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-semibold">{{ $cats[$dl->category] ?? $dl->category }}</span>
                        <h2 class="text-base font-bold text-slate-900 leading-snug">{{ $dl->title }}</h2>
                        @if($dl->description)
                            <p class="text-sm text-slate-600 leading-relaxed">{{ $dl->description }}</p>
                        @endif
                        <div class="text-xs text-slate-600 flex flex-wrap items-center gap-x-2 gap-y-0.5 pt-0.5">
                            @if($dl->source_type === 'telegram')
                                <span class="font-mono text-[11px]">{{ $dl->file_name }}</span>
                                <span aria-hidden="true">&middot;</span>
                                <span>{{ app(\App\Services\StorageDiagnosticService::class)->formatBytes($dl->file_size) }}</span>
                                <span aria-hidden="true">&middot;</span>
                            @endif
                            <span>Diunduh {{ number_format($dl->download_count) }} kali</span>
                        </div>
                    </div>

                    <div class="shrink-0">
                        @if($dl->source_type === 'telegram' && $dl->file_id)
                            <a href="{{ route('portal.download.telegram', $dl->file_id) }}"
                               class="inline-flex items-center justify-center gap-2 min-h-[42px] px-4 py-2 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                <span>Unduh Berkas</span>
                            </a>
                        @elseif($dl->external_url)
                            <a href="{{ $dl->external_url }}" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center justify-center gap-2 min-h-[42px] px-4 py-2 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                                <span>Buka Tautan</span>
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                            </a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center space-y-1.5">
                    <p class="text-sm font-semibold text-slate-800">Belum ada dokumen</p>
                    <p class="text-xs text-slate-600">
                        {{ $category !== '' ? 'Belum ada berkas pada kategori ini.' : 'Dokumen dan formulir publik akan tampil di sini setelah diterbitkan.' }}
                    </p>
                </div>
            @endforelse
        </div>

        <div>
            {{ $items->links('vendor.pagination.simkopdes') }}
        </div>
    </div>
</div>
@endsection

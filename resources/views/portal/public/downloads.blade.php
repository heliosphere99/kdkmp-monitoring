@extends('portal.public.layout')
@section('title', 'Pusat Unduhan')

@section('content')
@php $cats = \App\Models\PortalDownload::CATEGORIES; @endphp
<div class="max-w-5xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    <div class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#134E5E]">Pusat Unduhan Dokumen &amp; Formulir</h1>
            <p class="text-xs text-slate-500">Unduh formulir pendaftaran anggota, pendataan UMKM, dan dokumen publik resmi koperasi.</p>
        </div>
        <div class="flex flex-wrap gap-1.5 text-xs">
            <a href="{{ route('portal.public.downloads') }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === '' ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">Semua</a>
            @foreach($cats as $k => $lbl)
                <a href="{{ route('portal.public.downloads', ['kategori' => $k]) }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === $k ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">{{ $lbl }}</a>
            @endforeach
        </div>
    </div>

    <div class="space-y-3">
        @forelse($items as $dl)
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="space-y-1">
                    <span class="px-2 py-0.5 rounded bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $cats[$dl->category] ?? $dl->category }}</span>
                    <h2 class="text-sm font-extrabold text-slate-900">{{ $dl->title }}</h2>
                    @if($dl->description)<p class="text-xs text-slate-500">{{ $dl->description }}</p>@endif
                    <div class="text-[10px] text-slate-400">
                        @if($dl->source_type === 'telegram')
                            {{ $dl->file_name }} &bull; {{ app(\App\Services\StorageDiagnosticService::class)->formatBytes($dl->file_size) }} &bull;
                        @endif
                        Diunduh {{ number_format($dl->download_count) }} kali
                    </div>
                </div>
                <div class="shrink-0">
                    @if($dl->source_type === 'telegram' && $dl->file_id)
                        <a href="{{ route('portal.download.telegram', $dl->file_id) }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-extrabold">
                            ⬇ Unduh Berkas
                        </a>
                    @elseif($dl->external_url)
                        <a href="{{ $dl->external_url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-extrabold">
                            🔗 Buka Tautan Unduhan &rarr;
                        </a>
                    @endif
                </div>
            </div>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-xs text-slate-400">
                Belum ada dokumen yang dipublikasikan untuk diunduh.
            </div>
        @endforelse
    </div>

    {{ $items->links('vendor.pagination.simkopdes') }}
</div>
@endsection

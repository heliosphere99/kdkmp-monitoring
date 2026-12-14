@extends('portal.public.layout')
@section('title', 'Infografis & Promo')

@section('content')
@php $cats = \App\Models\PortalInfographic::CATEGORIES; @endphp
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    <div class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#134E5E]">Infografis Layanan &amp; Promo Gerai</h1>
            <p class="text-xs text-slate-500">Klik gambar untuk memperbesar tampilan atau unduh poster.</p>
        </div>
        <div class="flex flex-wrap gap-1.5 text-xs">
            <a href="{{ route('portal.public.infographics') }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === '' ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">Semua</a>
            @foreach($cats as $k => $lbl)
                <a href="{{ route('portal.public.infographics', ['kategori' => $k]) }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === $k ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">{{ $lbl }}</a>
            @endforeach
        </div>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse($items as $inf)
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs flex flex-col justify-between">
                <div class="aspect-[4/3] bg-slate-100 cursor-zoom-in overflow-hidden"
                     @click.stop="window.openLightbox?.(@js(route('portal.media', $inf->file_id)), @js($inf->title))">
                    <img src="{{ route('portal.media', $inf->file_id) }}" alt="{{ $inf->title }}" class="w-full h-full object-cover">
                </div>
                <div class="p-4 space-y-2">
                    <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 text-[10px] font-bold">{{ $cats[$inf->category] ?? $inf->category }}</span>
                    <h2 class="text-sm font-extrabold text-slate-900">{{ $inf->title }}</h2>
                    @if($inf->description)<p class="text-xs text-slate-500">{{ $inf->description }}</p>@endif
                    <div class="pt-2 flex gap-2">
                        <button type="button" @click.stop="window.openLightbox?.(@js(route('portal.media', $inf->file_id)), @js($inf->title))" class="flex-1 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">🔍 Zoom</button>
                        <a href="{{ route('portal.media', ['fileId' => $inf->file_id, 'download' => 1]) }}" class="flex-1 py-1.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold text-center">⬇ Unduh</a>
                    </div>
                </div>
            </div>
        @empty
            <div class="sm:col-span-2 lg:col-span-3 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-xs text-slate-400">
                Belum ada infografis atau promo yang dipublikasikan.
            </div>
        @endforelse
    </div>

    {{ $items->links('vendor.pagination.simkopdes') }}
</div>
@endsection

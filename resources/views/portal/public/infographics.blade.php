@extends('portal.public.layout')
@section('title', 'Infografis & Pengumuman')

@section('content')
@php $cats = \App\Models\PortalInfographic::CATEGORIES; @endphp

<div>
    {{-- Header Halaman Seragam --}}
    <section class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9 space-y-4">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#134E5E]">Informasi Visual</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Infografis &amp; Pengumuman</h1>
                <p class="text-sm text-slate-600">Pilih gambar untuk memperbesar atau mengunduh salinannya.</p>
            </div>

            <div class="flex flex-wrap gap-2" role="navigation" aria-label="Filter kategori infografis">
                <a href="{{ route('portal.public.infographics') }}"
                   class="inline-flex items-center min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs font-semibold border transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] {{ $category === '' ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-700 border-slate-300 hover:border-[#134E5E] hover:text-[#134E5E]' }}">
                    Semua
                </a>
                @foreach($cats as $k => $lbl)
                    <a href="{{ route('portal.public.infographics', ['kategori' => $k]) }}"
                       class="inline-flex items-center min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs font-semibold border transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] {{ $category === $k ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-700 border-slate-300 hover:border-[#134E5E] hover:text-[#134E5E]' }}">
                        {{ $lbl }}
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($items as $inf)
                <article class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs flex flex-col justify-between">
                    <div>
                        <button type="button"
                                @click.stop="window.openLightbox?.(@js(route('portal.media', $inf->file_id)), @js($inf->title))"
                                aria-label="Perbesar infografis {{ $inf->title }}"
                                class="block w-full aspect-[4/3] bg-slate-100 border-b border-slate-100 overflow-hidden cursor-zoom-in focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#134E5E]">
                            <img src="{{ route('portal.media', $inf->file_id) }}" alt="{{ $inf->title }}" class="w-full h-full object-cover">
                        </button>
                        <div class="p-4 pb-0 space-y-1.5">
                            <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-semibold">{{ $cats[$inf->category] ?? $inf->category }}</span>
                            <h2 class="text-sm font-bold text-slate-900 leading-snug">{{ $inf->title }}</h2>
                            @if($inf->description)
                                <p class="text-xs text-slate-600 leading-relaxed">{{ $inf->description }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="p-4 pt-3 mt-3 border-t border-slate-100 flex items-center gap-2">
                        <button type="button"
                                @click.stop="window.openLightbox?.(@js(route('portal.media', $inf->file_id)), @js($inf->title))"
                                class="flex-1 inline-flex items-center justify-center min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                            Perbesar
                        </button>
                        <a href="{{ route('portal.media', ['fileId' => $inf->file_id, 'download' => 1]) }}"
                           class="flex-1 inline-flex items-center justify-center min-h-[38px] px-3 py-1.5 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                            Unduh
                        </a>
                    </div>
                </article>
            @empty
                <div class="sm:col-span-2 lg:col-span-3 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center space-y-1.5">
                    <p class="text-sm font-semibold text-slate-800">Belum ada infografis</p>
                    <p class="text-xs text-slate-600">
                        {{ $category !== '' ? 'Belum ada infografis pada kategori ini.' : 'Infografis dan pengumuman akan tampil di sini setelah diterbitkan.' }}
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

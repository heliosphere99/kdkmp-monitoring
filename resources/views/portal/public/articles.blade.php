@extends('portal.public.layout')
@section('title', 'Artikel & Berita')

@section('content')
<div>
    {{-- Header Halaman Seragam --}}
    <section class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9 flex flex-col md:flex-row md:items-end md:justify-between gap-4">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#134E5E]">Publikasi</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Artikel &amp; Berita Koperasi</h1>
                <p class="text-sm text-slate-600">Kabar kegiatan, pengumuman, dan panduan layanan anggota.</p>
            </div>

            <form method="GET" action="{{ route('portal.public.articles') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full md:w-auto">
                <label for="article-q" class="sr-only">Cari artikel</label>
                <input id="article-q" type="text" name="q" value="{{ $q }}" placeholder="Cari judul artikel..."
                       class="flex-1 md:w-64 min-h-[42px] rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                <button type="submit"
                        class="min-h-[42px] px-4 py-2 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-semibold cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                    Cari
                </button>
                @if($q !== '')
                    <a href="{{ route('portal.public.articles') }}"
                       class="inline-flex items-center justify-center min-h-[42px] px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                        Reset
                    </a>
                @endif
            </form>
        </div>
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
        <div class="grid md:grid-cols-3 gap-5">
            @forelse($articles as $art)
                <a href="{{ route('portal.public.article.show', $art->slug) }}"
                   class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs hover:border-[#134E5E]/50 transition flex flex-col focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                    <div class="aspect-[16/9] bg-slate-100 border-b border-slate-100 overflow-hidden">
                        @if($art->thumbnail_file_id)
                            <img src="{{ route('portal.media', $art->thumbnail_file_id) }}" alt="{{ $art->title }}" class="w-full h-full object-cover">
                        @else
                            <div class="w-full h-full bg-slate-100 flex items-center justify-center text-slate-400" aria-hidden="true">
                                <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                            </div>
                        @endif
                    </div>
                    <div class="p-4 flex-1 flex flex-col justify-between gap-3">
                        <div class="space-y-1.5">
                            <h2 class="text-sm font-bold text-slate-900 leading-snug line-clamp-2">{{ $art->title }}</h2>
                            @if($art->excerpt)
                                <p class="text-xs text-slate-600 leading-relaxed line-clamp-3">{{ $art->excerpt }}</p>
                            @endif
                        </div>
                        <div class="text-xs text-slate-600 pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                            <span>{{ $art->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y') }}</span>
                            <span>{{ number_format($art->views_count) }} dibaca</span>
                        </div>
                    </div>
                </a>
            @empty
                <div class="md:col-span-3 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center space-y-2">
                    <p class="text-sm font-semibold text-slate-800">Belum ada artikel</p>
                    <p class="text-xs text-slate-600">
                        {{ $q !== '' ? 'Tidak ditemukan artikel yang cocok dengan kata kunci tersebut.' : 'Artikel dan berita koperasi akan tampil di sini setelah diterbitkan.' }}
                    </p>
                </div>
            @endforelse
        </div>

        <div>
            {{ $articles->links('vendor.pagination.simkopdes') }}
        </div>
    </div>
</div>
@endsection

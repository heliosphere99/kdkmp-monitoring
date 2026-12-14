@extends('portal.public.layout')
@section('title', 'Artikel & Berita Koperasi')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    <div class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#134E5E]">Artikel &amp; Berita Koperasi</h1>
            <p class="text-xs text-slate-500">Informasi kegiatan, pengumuman, dan edukasi anggota koperasi.</p>
        </div>
        <form method="GET" action="{{ route('portal.public.articles') }}" class="flex gap-2 text-xs">
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari artikel..." class="w-48 sm:w-64 rounded-xl border border-slate-300 px-3 py-2">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Cari</button>
        </form>
    </div>

    <div class="grid md:grid-cols-3 gap-5">
        @forelse($articles as $art)
            <a href="{{ route('portal.public.article.show', $art->slug) }}" class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs hover:shadow-md transition flex flex-col">
                <div class="aspect-[16/9] bg-slate-100">
                    @if($art->thumbnail_file_id)
                        <img src="{{ route('portal.media', $art->thumbnail_file_id) }}" alt="{{ $art->title }}" class="w-full h-full object-cover">
                    @else
                        <div class="w-full h-full bg-gradient-to-br from-[#134E5E]/15 to-emerald-100 flex items-center justify-center text-3xl">📰</div>
                    @endif
                </div>
                <div class="p-4 flex-1 flex flex-col justify-between space-y-2">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900 line-clamp-2">{{ $art->title }}</h2>
                        @if($art->excerpt)<p class="text-xs text-slate-500 mt-1 line-clamp-3">{{ $art->excerpt }}</p>@endif
                    </div>
                    <div class="text-[10px] text-slate-400 pt-2 border-t border-slate-100 flex justify-between">
                        <span>{{ $art->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y') }}</span>
                        <span>👁️ {{ number_format($art->views_count) }} dibaca</span>
                    </div>
                </div>
            </a>
        @empty
            <div class="md:col-span-3 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-xs text-slate-400">
                Belum ada artikel yang dipublikasikan.
            </div>
        @endforelse
    </div>

    {{ $articles->links('vendor.pagination.simkopdes') }}
</div>
@endsection

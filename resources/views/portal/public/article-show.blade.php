@extends('portal.public.layout')
@section('title', $article->title)

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <style>
        .kdkmp-rich-note { font-size: 0.95rem; line-height: 1.8; color: #1e293b; }
        .kdkmp-rich-note h1, .kdkmp-rich-note h2, .kdkmp-rich-note h3 { font-weight: 700; color: #0f172a; margin: 1.25em 0 0.5em; }
        .kdkmp-rich-note p { margin: 0.6em 0; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.5rem; margin: 0.6em 0; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.5rem; margin: 0.6em 0; }
        .kdkmp-rich-note table { width: 100%; border-collapse: collapse; margin: 1em 0; font-size: 0.875rem; }
        .kdkmp-rich-note th, .kdkmp-rich-note td { border: 1px solid #cbd5e1; padding: 8px 12px; }
        .kdkmp-rich-note th { background: #134E5E; color: #fff; text-align: left; }
        .kdkmp-rich-note img { max-width: 100%; height: auto; border-radius: 0.75rem; margin: 1rem auto; display: block; }
    </style>
@endpush

@section('content')
<div>
    {{-- Breadcrumb Bar Seragam --}}
    <section class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <a href="{{ route('portal.public.articles') }}"
               class="inline-flex items-center gap-1.5 min-h-[36px] text-sm font-semibold text-[#134E5E] hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] rounded">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                <span>Kembali ke Daftar Artikel</span>
            </a>
        </div>
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10">
        <div class="grid lg:grid-cols-12 gap-8 items-start">
            <article class="{{ $related->count() > 0 ? 'lg:col-span-8' : 'lg:col-span-10 lg:col-start-2' }} bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                @if($article->thumbnail_file_id)
                    <div class="aspect-[16/9] max-h-[400px] w-full bg-slate-100 border-b border-slate-100 overflow-hidden">
                        <img src="{{ route('portal.media', $article->thumbnail_file_id) }}" alt="{{ $article->title }}" class="w-full h-full object-cover">
                    </div>
                @endif
                <div class="p-6 sm:p-8 space-y-5">
                    <header class="space-y-3 pb-5 border-b border-slate-200">
                        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 leading-snug">{{ $article->title }}</h1>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600">
                            <span>Oleh <strong class="font-semibold text-slate-800">{{ $article->creator?->name ?? 'Pengurus KDKMP' }}</strong></span>
                            <span aria-hidden="true">&middot;</span>
                            <span>{{ $article->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                            <span aria-hidden="true">&middot;</span>
                            <span>{{ number_format($article->views_count) }} kali dibaca</span>
                        </div>
                    </header>

                    <div id="portal-article-body" class="kdkmp-rich-note">
                        {!! $renderedContent !!}
                    </div>
                </div>
            </article>

            @if($related->count() > 0)
                <aside class="lg:col-span-4 space-y-4">
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs space-y-3">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-[#134E5E]">Artikel Lainnya</h2>
                        <div class="divide-y divide-slate-100">
                            @foreach($related as $rel)
                                <a href="{{ route('portal.public.article.show', $rel->slug) }}"
                                   class="block py-3 first:pt-1 last:pb-1 group focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] rounded">
                                    <div class="text-sm font-semibold text-slate-900 group-hover:text-[#134E5E] leading-snug line-clamp-2 transition">{{ $rel->title }}</div>
                                    <div class="text-xs text-slate-600 mt-1">{{ $rel->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y') }}</div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </aside>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('portal-article-body');
    if (el && typeof window.renderMathInElement === 'function') {
        window.renderMathInElement(el, {
            delimiters: [{ left: '$$', right: '$$', display: true }, { left: '$', right: '$', display: false }],
            throwOnError: false,
        });
    }
});
</script>
@endpush

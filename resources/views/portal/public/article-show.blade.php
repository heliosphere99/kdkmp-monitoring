@extends('portal.public.layout')
@section('title', $article->title)

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <style>
        .kdkmp-rich-note { font-size: 14.5px; line-height: 1.82; color: #1e293b; }
        .kdkmp-rich-note h1, .kdkmp-rich-note h2, .kdkmp-rich-note h3 { font-weight: 800; color: #134E5E; margin: 1em 0 0.45em; }
        .kdkmp-rich-note p { margin: 0.5em 0; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.5rem; margin: 0.5em 0; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.5rem; margin: 0.5em 0; }
        .kdkmp-rich-note table { width: 100%; border-collapse: collapse; margin: 0.8em 0; font-size: 12.5px; }
        .kdkmp-rich-note th, .kdkmp-rich-note td { border: 1px solid #cbd5e1; padding: 6px 10px; }
        .kdkmp-rich-note th { background: #134E5E; color: #fff; }
        .kdkmp-rich-note img { max-width: 100%; height: auto; border-radius: 0.75rem; margin: 0.75rem auto; display: block; }
    </style>
@endpush

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    <a href="{{ route('portal.public.articles') }}" class="inline-flex items-center gap-1 text-xs font-bold text-[#134E5E] hover:underline">&larr; Semua Artikel</a>

    <article class="bg-white rounded-3xl border border-slate-200/80 shadow-2xs overflow-hidden">
        @if($article->thumbnail_file_id)
            <img src="{{ route('portal.media', $article->thumbnail_file_id) }}" alt="{{ $article->title }}" class="w-full max-h-[380px] object-cover">
        @endif
        <div class="p-6 sm:p-8 space-y-4">
            <h1 class="text-xl sm:text-3xl font-extrabold text-slate-900 leading-snug">{{ $article->title }}</h1>
            <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500 pb-4 border-b border-slate-100">
                <span>Oleh: <strong>{{ $article->creator?->name ?? 'Admin KDKMP' }}</strong></span>
                <span>&bull;</span>
                <span>{{ $article->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</span>
                <span>&bull;</span>
                <span>👁️ {{ number_format($article->views_count) }} kali dibaca</span>
            </div>

            <div id="portal-article-body" class="kdkmp-rich-note">
                {!! $renderedContent !!}
            </div>
        </div>
    </article>

    @if($related->count() > 0)
        <div class="space-y-3">
            <h2 class="text-base font-extrabold text-[#134E5E]">Artikel Lainnya</h2>
            <div class="grid sm:grid-cols-3 gap-3">
                @foreach($related as $rel)
                    <a href="{{ route('portal.public.article.show', $rel->slug) }}" class="bg-white rounded-2xl border border-slate-200 p-4 text-xs hover:border-[#134E5E]">
                        <div class="font-bold text-slate-900 line-clamp-2">{{ $rel->title }}</div>
                        <div class="text-[10px] text-slate-400 mt-1">{{ $rel->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y') }}</div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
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

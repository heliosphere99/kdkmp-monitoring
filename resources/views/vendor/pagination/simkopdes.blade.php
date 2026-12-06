@php
    $perPageParam = $perPageParam ?? 'per_page';
    $pageParam = method_exists($paginator, 'getPageName') ? $paginator->getPageName() : 'page';
    $perPage = (int) request($perPageParam, $paginator->perPage());
@endphp
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-slate-100 text-xs text-slate-600">
    <div class="flex flex-wrap items-center gap-3">
        <form method="GET" class="inline-flex items-center gap-1.5">
            @foreach(request()->except([$perPageParam, $pageParam]) as $k => $v)
                @if(is_array($v))
                    @foreach($v as $sub)
                        <input type="hidden" name="{{ $k }}[]" value="{{ $sub }}">
                    @endforeach
                @else
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endif
            @endforeach
            <span>Tampilkan</span>
            <select name="{{ $perPageParam }}" onchange="this.form.submit()" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#134E5E]">
                @foreach([10, 25, 50, 100] as $opt)
                    <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }}</option>
                @endforeach
            </select>
            <span>baris</span>
        </form>

        <span>
            Menampilkan
            <strong class="text-slate-800">{{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }}</strong>
            dari
            <strong class="text-slate-800">{{ $paginator->total() }}</strong> data
        </span>
    </div>

    @if ($paginator->hasPages())
        <nav class="flex items-center gap-1" aria-label="Pagination">
            @if ($paginator->onFirstPage())
                <span class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-slate-300 cursor-not-allowed">‹</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 transition">‹</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 py-1.5 text-slate-400">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="px-3 py-1.5 rounded-lg bg-[#134E5E] text-white font-semibold shadow-xs">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-700 hover:bg-[#134E5E]/10 hover:text-[#134E5E] transition">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 transition">›</a>
            @else
                <span class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-slate-300 cursor-not-allowed">›</span>
            @endif
        </nav>
    @endif
</div>

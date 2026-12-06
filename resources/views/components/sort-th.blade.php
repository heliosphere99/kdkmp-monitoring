@props(['column', 'label'])
@php
    $currentSort = request('sort');
    $currentDir = strtolower(request('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
    $nextDir = ($currentSort === $column && $currentDir === 'asc') ? 'desc' : 'asc';
    $url = request()->fullUrlWithQuery(['sort' => $column, 'dir' => $nextDir, 'page' => 1]);
@endphp
<th {{ $attributes->merge(['class' => 'px-3.5 py-3 text-left']) }}>
    <a href="{{ $url }}" class="inline-flex items-center gap-1 hover:text-emerald-200 transition">
        <span>{{ $label }}</span>
        @if($currentSort === $column)
            <span class="text-[10px]">{{ $currentDir === 'asc' ? '▲' : '▼' }}</span>
        @else
            <span class="text-[10px] opacity-40">⇅</span>
        @endif
    </a>
</th>

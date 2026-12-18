@php
    $shareLogos = $shareLogos ?? ['show_logo_1' => true, 'show_logo_2' => false, 'logo_1_url' => null, 'logo_2_url' => null];
    $show1 = ! empty($shareLogos['show_logo_1']) && ! empty($shareLogos['logo_1_url']);
    $show2 = ! empty($shareLogos['show_logo_2']) && ! empty($shareLogos['logo_2_url']);
    $compact = $compact ?? false;
@endphp

@if($compact)
    <div class="grid grid-cols-12 items-center gap-2 border-b-2 border-slate-900 px-3 py-2.5">
        <div class="col-span-3 flex items-center gap-2">
            @if($show1)
                <img src="{{ $shareLogos['logo_1_url'] }}" alt="Logo Kiri" class="h-11 max-w-[115px] object-contain">
            @elseif($show2)
                <img src="{{ $shareLogos['logo_2_url'] }}" alt="Logo" class="h-11 max-w-[115px] object-contain">
            @else
                <div class="text-[10px] font-extrabold text-[#134E5E] leading-tight uppercase">
                    {{ $identitas['gerai_name'] ?? 'KDKMP' }}
                </div>
            @endif
        </div>
        <div class="col-span-6 text-center">
            <div class="text-sm sm:text-base font-black tracking-wider uppercase text-slate-900">{{ $docTitle }}</div>
            <div class="text-[10px] font-mono text-slate-600 mt-0.5">{{ $docSubtitle ?? '' }}</div>
        </div>
        <div class="col-span-3 flex flex-col items-end justify-center text-right gap-1">
            @if($show1 && $show2)
                <img src="{{ $shareLogos['logo_2_url'] }}" alt="Logo Kanan" class="h-10 max-w-[100px] object-contain">
            @endif
            @if(!empty($rightMetaHtml))
                {!! $rightMetaHtml !!}
            @endif
        </div>
    </div>
@else
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-slate-200">
        <div class="flex items-center gap-3.5 min-w-0">
            @if($show1)
                <img src="{{ $shareLogos['logo_1_url'] }}" alt="Logo 1" class="h-14 w-14 rounded-2xl object-contain bg-white border border-slate-200 p-1.5 shrink-0">
            @elseif($show2)
                <img src="{{ $shareLogos['logo_2_url'] }}" alt="Logo 2" class="h-14 w-14 rounded-2xl object-contain bg-white border border-slate-200 p-1.5 shrink-0">
            @endif
            <div class="min-w-0">
                <div class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-700">{{ $identitas['kop_header'] ?: ($identitas['gerai_name'] ?? 'KDKMP') }}</div>
                <h1 class="text-lg sm:text-xl font-black text-[#134E5E] leading-tight mt-0.5">{{ $docTitle }}</h1>
                @if(!empty($identitas['alamat_lengkap']))
                    <p class="text-xs text-slate-500 mt-0.5 truncate">{{ $identitas['alamat_lengkap'] }}</p>
                @endif
            </div>
        </div>
        <div class="flex items-center gap-3 shrink-0">
            @if($show1 && $show2)
                <img src="{{ $shareLogos['logo_2_url'] }}" alt="Logo 2" class="h-14 w-14 rounded-2xl object-contain bg-white border border-slate-200 p-1.5 shrink-0">
            @endif
            @if(!empty($statusBadgeHtml))
                {!! $statusBadgeHtml !!}
            @endif
        </div>
    </div>
@endif

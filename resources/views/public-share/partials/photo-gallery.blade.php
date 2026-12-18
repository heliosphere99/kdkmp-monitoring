<div class="space-y-3">
    <div class="flex items-center justify-between gap-2">
        <h2 class="text-sm font-extrabold text-slate-800">{{ $title }}</h2>
        @if(!empty($photos))
            <span class="text-[11px] text-slate-500">Klik foto atau tombol Zoom untuk memperbesar, atau unduh satu per satu.</span>
        @endif
    </div>

    @if(!empty($photos))
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($photos as $ph)
                @php $caption = $stbNo . ' — ' . $ph['name']; @endphp
                <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs flex flex-col justify-between">
                    <div class="aspect-[4/3] bg-slate-100 cursor-zoom-in overflow-hidden"
                         @click.stop="window.openLightbox?.(@js($ph['view_url']), @js($caption))">
                        <img
                            src="{{ $ph['view_url'] }}"
                            alt="{{ $ph['name'] }}"
                            class="w-full h-full object-cover hover:scale-105 transition duration-200"
                        >
                    </div>
                    <div class="p-3.5 space-y-2.5">
                        <div class="text-xs font-bold text-slate-700 truncate" title="{{ $ph['name'] }}">{{ $ph['name'] }}</div>
                        <div class="flex gap-2">
                            <button type="button"
                                    @click.stop="window.openLightbox?.(@js($ph['view_url']), @js($caption))"
                                    class="flex-1 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer transition">
                                🔍 Zoom
                            </button>
                            <a href="{{ $ph['download_url'] }}"
                               class="flex-1 py-1.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold text-center transition">
                                ⬇ Unduh Foto
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="rounded-2xl border border-dashed border-slate-200 bg-slate-50/60 p-5 text-center text-xs text-slate-400">
            {{ $emptyMessage }}
        </div>
    @endif
</div>

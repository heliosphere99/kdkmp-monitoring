@props([
    'name' => 'photos',
    'maxFiles' => 5,
    'initial' => [],
    'initialExpr' => null,
    'label' => 'Upload Foto / Bukti (Maks. 5 Foto)',
    'hint' => 'Mendukung kompresi otomatis, live preview, dan rotasi ↺ 90° / ↻ 90°.',
])

<div
    x-data="photoUploader({
        name: @js($name),
        maxFiles: {{ (int) $maxFiles }},
        initial: {!! $initialExpr ?: \Illuminate\Support\Js::from($initial ?? []) !!}
    })"
    class="space-y-3"
>
    <div class="flex items-center justify-between gap-2">
        <label class="block text-sm font-semibold text-slate-700">
            {{ $label }}
            <span class="text-xs font-normal text-slate-500 ml-1" x-text="`(${items.length}/${maxFiles})`"></span>
        </label>
        <span x-show="processing" class="text-xs text-[#134E5E] font-medium animate-pulse">Memproses gambar...</span>
    </div>

    <input type="hidden" :name="`${name}__submitted`" value="1">
    <div class="flex flex-wrap items-center gap-3">
        <label
            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-dashed border-[#134E5E]/50 bg-[#134E5E]/5 hover:bg-[#134E5E]/10 text-[#134E5E] text-xs font-semibold cursor-pointer transition"
            :class="{ 'opacity-50 pointer-events-none': maxFiles > 1 && items.length >= maxFiles }"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <span x-text="maxFiles === 1 && items.length > 0 ? 'Ganti Foto' : 'Pilih Foto'"></span>
            <input type="file" accept="image/*" :multiple="maxFiles > 1" @change="handleFiles($event)" class="hidden" :disabled="maxFiles > 1 && items.length >= maxFiles">
        </label>
        <span class="text-xs text-slate-500">{{ $hint }}</span>
    </div>

    <div x-show="items.length > 0" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3 pt-1">
        <template x-for="(item, index) in items" :key="item.uid">
            <div class="group relative rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
                <div class="aspect-square bg-white relative overflow-hidden cursor-zoom-in p-1" @click="window.openLightbox(item.previewUrl, item.name)">
                    <img :src="item.previewUrl" :alt="item.name" class="w-full h-full object-contain" />
                </div>

                <!-- Hidden Inputs Submitted with Form -->
                <input type="hidden" :name="`${name}[${index}][data_url]`" :value="item.data_url">
                <input type="hidden" :name="`${name}[${index}][local_path]`" :value="item.local_path">
                <input type="hidden" :name="`${name}[${index}][telegram_file_id]`" :value="item.telegram_file_id">
                <input type="hidden" :name="`${name}[${index}][name]`" :value="item.name">

                <!-- Controls: Rotate Left, Rotate Right, Delete -->
                <div class="flex items-center justify-between gap-1 px-1.5 py-1.5 bg-slate-50 border-t border-slate-100">
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            @click="rotateItem(index, -90)"
                            title="Putar Kiri 90°"
                            class="px-1.5 py-1 rounded-md bg-white border border-slate-200 text-slate-700 hover:bg-[#134E5E] hover:text-white text-[11px] font-semibold transition"
                        >
                            ↺ 90°
                        </button>
                        <button
                            type="button"
                            @click="rotateItem(index, 90)"
                            title="Putar Kanan 90°"
                            class="px-1.5 py-1 rounded-md bg-white border border-slate-200 text-slate-700 hover:bg-[#134E5E] hover:text-white text-[11px] font-semibold transition"
                        >
                            ↻ 90°
                        </button>
                    </div>
                    <button
                        type="button"
                        @click="removeItem(index)"
                        title="Hapus Foto"
                        class="p-1 rounded-md text-rose-600 hover:bg-rose-50 transition"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
            </div>
        </template>
    </div>
</div>

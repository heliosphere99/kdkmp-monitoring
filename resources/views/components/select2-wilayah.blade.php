@props([
    'label' => null,
    'codeModel' => '',
    'nameModel' => '',
    'codeInput' => '',
    'nameInput' => '',
    'optionsExpr' => '[]',
    'asyncUrl' => '',
    'placeholder' => '-- Pilih Wilayah --',
    'searchPlaceholder' => '🔍 Ketik nama wilayah...',
    'disabledExpr' => 'false',
    'onChange' => '',
    'triggerClass' => 'px-3 py-2 text-xs',
])

<div
    x-data="select2Search({ placeholder: @js($placeholder), asyncUrl: @js($asyncUrl) })"
    @click.outside="open = false"
    @keydown.escape.window="open = false"
    class="relative"
>
    @if($label)
        <label class="block text-xs font-bold text-slate-700 mb-1">{{ $label }}</label>
    @endif

    @if($codeInput)
        <input type="hidden" name="{{ $codeInput }}" x-model="{{ $codeModel }}">
    @endif
    @if($nameInput)
        <input type="hidden" name="{{ $nameInput }}" x-model="{{ $nameModel }}">
    @endif

    <!-- Select2 Box Trigger -->
    <div
        @click="openDropdown({{ $disabledExpr }})"
        class="w-full rounded-xl border bg-white {{ $triggerClass }} flex items-center justify-between gap-2 transition select-none"
        :class="{
            'border-[#134E5E] ring-2 ring-[#134E5E]/15': open,
            'border-slate-300 hover:border-slate-400 cursor-pointer': !({{ $disabledExpr }}) && !open,
            'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed': {{ $disabledExpr }}
        }"
    >
        <span
            class="truncate"
            :class="{{ $nameModel }} ? 'text-slate-800 font-medium' : 'text-slate-400'"
            x-text="{{ $nameModel }} || placeholder"
        ></span>

        <div class="flex items-center gap-1 flex-shrink-0">
            <button
                type="button"
                x-show="{{ $nameModel }} && !({{ $disabledExpr }})"
                @click.stop="{{ $codeModel }} = ''; {{ $nameModel }} = ''; {{ $onChange }}"
                class="text-slate-400 hover:text-rose-600 px-1 font-bold"
                title="Kosongkan"
            >×</button>
            <svg class="w-3.5 h-3.5 text-slate-400 transition-transform" :class="{'rotate-180': open}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
            </svg>
        </div>
    </div>

    <!-- Select2 Dropdown Panel -->
    <div
        x-show="open"
        x-cloak
        class="absolute left-0 right-0 mt-1 z-[70] bg-white rounded-xl border border-slate-200 shadow-xl overflow-hidden"
    >
        <div class="p-2 border-b border-slate-100 bg-slate-50">
            <input
                x-ref="searchBox"
                type="text"
                x-model="search"
                @input="onSearchInput()"
                placeholder="{{ $searchPlaceholder }}"
                class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none"
            >
        </div>

        <div class="max-h-56 overflow-y-auto py-1">
            <div x-show="loading" class="px-3 py-3 text-xs text-slate-400 text-center">Memuat data wilayah...</div>

            @if($asyncUrl)
                <template x-for="opt in asyncOptions" :key="opt.code">
                    <button
                        type="button"
                        @click="{{ $codeModel }} = String(opt.code); {{ $nameModel }} = opt.name; open = false; {{ $onChange }}"
                        class="w-full text-left px-3 py-2 text-xs hover:bg-[#134E5E] hover:text-white transition flex items-center justify-between gap-2"
                        :class="String({{ $codeModel }}) === String(opt.code) ? 'bg-[#134E5E]/10 text-[#134E5E] font-bold' : 'text-slate-700'"
                    >
                        <span x-text="opt.name"></span>
                        <span class="text-[10px] opacity-65" x-text="opt.province || opt.code"></span>
                    </button>
                </template>
                <div x-show="!loading && asyncOptions.length === 0" class="px-3 py-3 text-xs text-slate-400 text-center">Wilayah tidak ditemukan.</div>
            @else
                <template x-for="opt in filterLocal({{ $optionsExpr }})" :key="opt.code">
                    <button
                        type="button"
                        @click="{{ $codeModel }} = String(opt.code); {{ $nameModel }} = opt.name; open = false; {{ $onChange }}"
                        class="w-full text-left px-3 py-2 text-xs hover:bg-[#134E5E] hover:text-white transition flex items-center justify-between gap-2"
                        :class="String({{ $codeModel }}) === String(opt.code) ? 'bg-[#134E5E]/10 text-[#134E5E] font-bold' : 'text-slate-700'"
                    >
                        <span x-text="opt.name"></span>
                        <span class="text-[10px] font-mono opacity-60 shrink-0" x-text="opt.subtitle || opt.code"></span>
                    </button>
                </template>
                <div x-show="filterLocal({{ $optionsExpr }}).length === 0" class="px-3 py-3 text-xs text-slate-400 text-center">Tidak ditemukan.</div>
            @endif
        </div>
    </div>
</div>

@props([
    'startDate',
    'endDate',
    'startName' => 'start_date',
    'endName' => 'end_date',
    'label' => 'Rentang Tanggal',
])

@php
    $tz = kdkmp_setting('timezone', 'Asia/Jakarta');
    $nowTz = now($tz);
    $presets = [
        [
            'label' => 'Hari Ini',
            'start' => $nowTz->copy()->toDateString(),
            'end' => $nowTz->copy()->toDateString(),
        ],
        [
            'label' => 'Minggu Ini',
            'start' => $nowTz->copy()->startOfWeek()->toDateString(),
            'end' => $nowTz->copy()->endOfWeek()->toDateString(),
        ],
        [
            'label' => 'Bulan Ini',
            'start' => $nowTz->copy()->startOfMonth()->toDateString(),
            'end' => $nowTz->copy()->endOfMonth()->toDateString(),
        ],
        [
            'label' => 'Bulan Lalu',
            'start' => $nowTz->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'end' => $nowTz->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
        ],
        [
            'label' => 'Tahun Ini',
            'start' => $nowTz->copy()->startOfYear()->toDateString(),
            'end' => $nowTz->copy()->endOfYear()->toDateString(),
        ],
        [
            'label' => 'Tahun Lalu',
            'start' => $nowTz->copy()->subYearNoOverflow()->startOfYear()->toDateString(),
            'end' => $nowTz->copy()->subYearNoOverflow()->endOfYear()->toDateString(),
        ],
    ];
@endphp

<div
    x-data="{
        open: false,
        start: @js($startDate),
        end: @js($endDate),
        presets: @js($presets),
        formatId(iso) {
            if (!iso) return '-';
            const months = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
            const p = iso.split('-');
            if (p.length !== 3) return iso;
            const m = parseInt(p[1], 10) - 1;
            return `${p[2]} ${months[m] || p[1]} ${p[0]}`;
        },
        get displayRange() {
            return `${this.formatId(this.start)} — ${this.formatId(this.end)}`;
        },
        pickPreset(p) {
            this.start = p.start;
            this.end = p.end;
            this.open = false;
            this.$nextTick(() => this.$el.closest('form')?.submit());
        },
        syncBounds() {
            if (this.start && this.end && this.end < this.start) {
                this.end = this.start;
            }
        }
    }"
    class="relative"
>
    <label class="block text-[11px] font-bold text-slate-600 mb-1">{{ $label }}</label>
    <input type="hidden" name="{{ $startName }}" :value="start">
    <input type="hidden" name="{{ $endName }}" :value="end">

    <button
        type="button"
        @click="open = !open"
        class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-700 shadow-2xs transition cursor-pointer"
    >
        <svg class="w-4 h-4 text-[#134E5E]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
        </svg>
        <span x-text="displayRange"></span>
        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
        </svg>
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="open = false"
        class="absolute left-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl border border-slate-200 shadow-xl p-4 z-40 space-y-3"
    >
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase tracking-wide">Pilih Cepat (DateRangePicker)</div>
        <div class="grid grid-cols-2 gap-1.5">
            <template x-for="p in presets" :key="p.label">
                <button
                    type="button"
                    @click="pickPreset(p)"
                    class="px-2.5 py-1.5 rounded-xl border text-left text-[11px] font-bold transition cursor-pointer"
                    :class="(start === p.start && end === p.end) ? 'border-[#16A34A] bg-emerald-50 text-emerald-800' : 'border-slate-200 hover:bg-slate-50 text-slate-700'"
                    x-text="p.label"
                ></button>
            </template>
        </div>

        <div class="pt-2 border-t border-slate-100 grid grid-cols-2 gap-2.5">
            <div>
                <label class="block text-[10px] font-bold text-slate-500 mb-1">Dari Tanggal</label>
                <input type="date" x-model="start" @change="syncBounds()" class="w-full rounded-xl border border-slate-300 px-2.5 py-1.5 text-xs font-semibold">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-500 mb-1">Sampai Tanggal</label>
                <input type="date" x-model="end" @change="syncBounds()" class="w-full rounded-xl border border-slate-300 px-2.5 py-1.5 text-xs font-semibold">
            </div>
        </div>

        <div class="flex items-center justify-end gap-2 pt-1">
            <button type="button" @click="open = false" class="px-3 py-1.5 rounded-xl border border-slate-200 text-[11px] font-semibold text-slate-600 cursor-pointer">Tutup</button>
            <button type="submit" @click="open = false" class="px-3.5 py-1.5 rounded-xl bg-[#134E5E] text-white text-[11px] font-bold cursor-pointer">Terapkan</button>
        </div>
    </div>
</div>

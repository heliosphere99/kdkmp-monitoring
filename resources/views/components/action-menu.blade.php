@props([
    'label' => 'Menu Aksi Lainnya',
    'width' => 'w-48',
])

<div
    x-data="{
        open: false,
        top: 0,
        left: 0,
        toggle(btn) {
            if (this.open) { this.open = false; return; }
            const rect = btn.getBoundingClientRect();
            const menuW = 192;
            const estH = 220;
            const spaceBelow = window.innerHeight - rect.bottom;
            this.top = spaceBelow < estH ? Math.max(8, rect.top - estH) : (rect.bottom + 4);
            this.left = Math.max(8, Math.min(window.innerWidth - menuW - 8, rect.right - menuW));
            this.open = true;
            this.$nextTick(() => {
                const panel = this.$refs.menuPanel;
                if (!panel) return;
                const h = panel.offsetHeight || estH;
                const sb = window.innerHeight - rect.bottom;
                this.top = sb < h + 8 ? Math.max(8, rect.top - h - 4) : (rect.bottom + 4);
                this.left = Math.max(8, Math.min(window.innerWidth - (panel.offsetWidth || menuW) - 8, rect.right - (panel.offsetWidth || menuW)));
            });
        }
    }"
    @keydown.escape.window="open = false"
    @scroll.window="if (open) open = false"
    @resize.window="if (open) open = false"
    class="inline-flex"
>
    <button
        type="button"
        @click.stop="toggle($el)"
        title="{{ $label }}"
        aria-label="{{ $label }}"
        class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 hover:text-[#134E5E] transition cursor-pointer"
    >
        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
            <path d="M10 6a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3z"/>
        </svg>
    </button>

    <div
        x-ref="menuPanel"
        x-show="open"
        x-cloak
        @click.outside="open = false"
        @click="if ($event.target.closest('a, button:not([data-keep-open])')) open = false"
        :style="`top: ${top}px; left: ${left}px;`"
        class="fixed z-[90] {{ $width }} rounded-xl border border-slate-200 bg-white shadow-xl py-1.5 text-left text-xs text-slate-700"
    >
        {{ $slot }}
    </div>
</div>

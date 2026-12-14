<div
    x-data="{
        open: false,
        url: '',
        caption: '',
        zoom: 1,
        init() {
            window.addEventListener('kdkmp-lightbox', (e) => {
                this.url = e.detail?.url || '';
                this.caption = e.detail?.caption || '';
                this.zoom = 1;
                setTimeout(() => {
                    this.open = true;
                }, 0);
            });
        }
    }"
    x-show="open"
    x-cloak
    @keydown.escape.window="open = false"
    class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-xs"
>
    <div @click.outside="open = false" class="relative max-w-5xl w-full flex flex-col items-center">
        <div class="mb-3 flex flex-wrap items-center justify-center gap-2 z-10">
            <button
                type="button"
                @click="zoom = Math.max(0.5, Number((zoom - 0.25).toFixed(2)))"
                class="px-3 py-1.5 rounded-full bg-white/15 hover:bg-white/25 text-white text-xs font-bold cursor-pointer transition"
                title="Perkecil"
            >
                🔍- Perkecil
            </button>
            <button
                type="button"
                @click="zoom = 1"
                class="px-3 py-1.5 rounded-full bg-white/15 hover:bg-white/25 text-white text-xs font-bold cursor-pointer transition"
                x-text="Math.round(zoom * 100) + '%'"
            >
                100%
            </button>
            <button
                type="button"
                @click="zoom = Math.min(3, Number((zoom + 0.25).toFixed(2)))"
                class="px-3 py-1.5 rounded-full bg-white/15 hover:bg-white/25 text-white text-xs font-bold cursor-pointer transition"
                title="Perbesar"
            >
                🔍+ Perbesar
            </button>
            <button
                type="button"
                @click="open = false"
                class="px-3 py-1.5 rounded-full bg-rose-600/90 hover:bg-rose-600 text-white text-xs font-bold cursor-pointer transition inline-flex items-center gap-1"
            >
                ✕ Tutup
            </button>
        </div>

        <div class="max-h-[78vh] max-w-full overflow-auto rounded-xl bg-slate-900/40 p-2">
            <img
                :src="url"
                :alt="caption"
                @click="zoom = zoom === 1 ? 1.75 : 1"
                :style="`transform: scale(${zoom}); transform-origin: center center;`"
                class="max-h-[74vh] w-auto rounded-xl shadow-2xl object-contain bg-white transition-transform duration-150 cursor-zoom-in mx-auto"
            />
        </div>
        <p x-show="caption" x-text="caption" class="mt-3 text-sm text-white/95 font-semibold text-center"></p>
    </div>
</div>

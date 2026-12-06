<div
    x-data="{
        open: false,
        url: '',
        caption: '',
        init() {
            window.addEventListener('kdkmp-lightbox', (e) => {
                this.url = e.detail.url;
                this.caption = e.detail.caption || '';
                this.open = true;
            });
        }
    }"
    x-show="open"
    x-cloak
    @keydown.escape.window="open = false"
    class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs"
>
    <div @click.outside="open = false" class="relative max-w-4xl w-full flex flex-col items-center">
        <button
            type="button"
            @click="open = false"
            class="absolute -top-10 right-0 text-white/80 hover:text-white bg-white/10 hover:bg-white/20 rounded-full p-2 transition"
        >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
        <img :src="url" :alt="caption" class="max-h-[82vh] w-auto rounded-xl shadow-2xl object-contain bg-white" />
        <p x-show="caption" x-text="caption" class="mt-3 text-sm text-white/90 font-medium text-center"></p>
    </div>
</div>

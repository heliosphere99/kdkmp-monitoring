<div
    x-data="{
        open: false,
        title: 'Konfirmasi Aksi',
        message: '',
        type: 'warning',
        confirmText: 'Ya, Lanjutkan',
        callback: null,
        show(detail) {
            this.title = detail.title || 'Konfirmasi Aksi';
            this.message = detail.message || 'Apakah Anda yakin ingin melanjutkan?';
            this.type = detail.type || 'warning';
            this.confirmText = detail.confirmText || 'Ya, Lanjutkan';
            this.callback = detail.onConfirm || null;
            this.open = true;
        },
        confirm() {
            this.open = false;
            if (typeof this.callback === 'function') {
                this.callback();
            }
        }
    }"
    x-init="window.addEventListener('kdkmp-confirm', (e) => show(e.detail))"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[9998] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
>
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-90"
        x-transition:enter-end="opacity-100 scale-100"
        @click.outside="open = false"
        class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 text-center border border-slate-100"
    >
        <div
            class="mx-auto w-14 h-14 rounded-full flex items-center justify-center mb-4 animate-bounce"
            :class="{
                'bg-rose-100 text-rose-600': type === 'danger',
                'bg-amber-100 text-amber-600': type === 'warning',
                'bg-emerald-100 text-emerald-600': type === 'info',
            }"
        >
            <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
        </div>

        <h3 class="text-lg font-bold text-slate-800" x-text="title"></h3>
        <p class="text-sm text-slate-600 mt-2 leading-relaxed" x-text="message"></p>

        <div class="mt-6 flex items-center justify-center gap-3">
            <button
                type="button"
                @click="open = false"
                class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-sm font-medium hover:bg-slate-50 transition"
            >
                Batal
            </button>
            <button
                type="button"
                @click="confirm()"
                class="px-5 py-2.5 rounded-xl text-white text-sm font-semibold shadow-sm transition"
                :class="{
                    'bg-rose-600 hover:bg-rose-700': type === 'danger',
                    'bg-[#134E5E] hover:bg-[#0F3D4C]': type !== 'danger',
                }"
                x-text="confirmText"
            ></button>
        </div>
    </div>
</div>

<div
    x-data="{
        toasts: [],
        add(type, message, title = null) {
            const id = Date.now() + Math.random();
            const titles = {
                success: 'Berhasil',
                error: 'Terjadi Kesalahan',
                warning: 'Perhatian',
                info: 'Informasi'
            };
            const item = {
                id,
                type: type || 'info',
                title: title || titles[type] || 'Notifikasi',
                message,
                progress: 100
            };
            this.toasts.push(item);
            const duration = type === 'error' ? 6500 : 4200;
            const interval = 50;
            const step = (100 / duration) * interval;
            const timer = setInterval(() => {
                const target = this.toasts.find(t => t.id === id);
                if (!target) { clearInterval(timer); return; }
                target.progress -= step;
                if (target.progress <= 0) {
                    clearInterval(timer);
                    this.remove(id);
                }
            }, interval);
        },
        remove(id) {
            this.toasts = this.toasts.filter(t => t.id !== id);
        }
    }"
    x-init="
        window.addEventListener('kdkmp-toast', (e) => add(e.detail.type, e.detail.message, e.detail.title));
        @if(session('success'))
            add('success', @js(session('success')));
        @endif
        @if(session('error'))
            add('error', @js(session('error')));
        @endif
        @if(session('warning'))
            add('warning', @js(session('warning')));
        @endif
        @if(session('info'))
            add('info', @js(session('info')));
        @endif
        @if($errors->any())
            add('error', @js($errors->first()), 'Validasi Gagal');
        @endif
    "
    id="kdkmp-toast-container"
    class="fixed top-3.5 inset-x-3 sm:inset-x-auto sm:top-4 sm:right-4 z-[99999] flex flex-col gap-2 w-auto sm:w-full sm:max-w-sm pointer-events-none"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-x-6 scale-95"
            x-transition:enter-end="opacity-100 translate-x-0 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-x-0"
            x-transition:leave-end="opacity-0 translate-x-6"
            class="pointer-events-auto relative overflow-hidden rounded-xl bg-white shadow-lg border border-slate-200/80"
        >
            <div class="flex items-start gap-3 p-3.5">
                <div
                    class="flex-shrink-0 w-9 h-9 rounded-lg flex items-center justify-center"
                    :class="{
                        'bg-emerald-50 text-emerald-600': toast.type === 'success',
                        'bg-rose-50 text-rose-600': toast.type === 'error',
                        'bg-amber-50 text-amber-600': toast.type === 'warning',
                        'bg-sky-50 text-sky-600': toast.type === 'info',
                    }"
                >
                    <template x-if="toast.type === 'success'">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    </template>
                    <template x-if="toast.type === 'error'">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                    </template>
                    <template x-if="toast.type === 'warning'">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </template>
                    <template x-if="toast.type === 'info'">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </template>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-slate-800" x-text="toast.title"></p>
                    <p class="text-xs text-slate-600 mt-0.5 leading-relaxed" x-text="toast.message"></p>
                </div>
                <button type="button" @click="remove(toast.id)" class="text-slate-400 hover:text-slate-600 p-1">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="h-1 w-full bg-slate-100">
                <div
                    class="h-full transition-all duration-75"
                    :class="{
                        'bg-emerald-500': toast.type === 'success',
                        'bg-rose-500': toast.type === 'error',
                        'bg-amber-500': toast.type === 'warning',
                        'bg-sky-500': toast.type === 'info',
                    }"
                    :style="'width:' + Math.max(0, toast.progress) + '%'"
                ></div>
            </div>
        </div>
    </template>
</div>

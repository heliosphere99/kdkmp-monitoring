import './bootstrap';
import Alpine from 'alpinejs';
import L from 'leaflet';
import Quagga from '@ericblade/quagga2';

// Fix Leaflet default marker icons for Vite bundling
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({
    iconRetinaUrl: markerIcon2x,
    iconUrl: markerIcon,
    shadowUrl: markerShadow,
});

window.Alpine = Alpine;
window.L = L;
window.Quagga = Quagga;

window.appUrl = function (path = '') {
    const base = (document.querySelector('meta[name="app-base"]')?.content || '').replace(/\/$/, '');
    if (!path) return base || '/';
    if (/^https?:\/\//i.test(path) || path.startsWith('data:')) return path;
    return base + (path.startsWith('/') ? path : '/' + path);
};

// Global Toast Bus
window.showToast = function (type, message, title = null) {
    window.dispatchEvent(new CustomEvent('kdkmp-toast', {
        detail: { type, message, title }
    }));
};

// Global Image Lightbox
window.openLightbox = function (url, caption = '') {
    window.dispatchEvent(new CustomEvent('kdkmp-lightbox', {
        detail: { url, caption }
    }));
};

// Reusable Photo Uploader with Canvas Compression & 90-degree Rotation
Alpine.data('photoUploader', (config = {}) => ({
    name: config.name || 'photos',
    maxFiles: config.maxFiles || 5,
    maxKb: config.maxKb || null,
    items: [],
    processing: false,

    init() {
        const initial = Array.isArray(config.initial) ? config.initial : [];
        this.items = initial.slice(0, this.maxFiles).map((item, idx) => {
            const localPath = typeof item === 'string' ? item : (item.local_path || '');
            const url = localPath ? window.appUrl(localPath) : (item.data_url || '');
            return {
                uid: 'init-' + idx + '-' + Date.now(),
                name: item.original_name || item.name || ('Foto ' + (idx + 1)),
                previewUrl: url,
                data_url: item.data_url || '',
                local_path: localPath,
                telegram_file_id: item.telegram_file_id || '',
                rotation: 0,
            };
        });
    },

    async handleFiles(event) {
        const files = Array.from(event.target.files || []);
        event.target.value = '';
        if (!files.length) return;

        const remaining = this.maxFiles - this.items.length;
        if (this.maxFiles > 1 && remaining <= 0) {
            window.showToast('warning', `Maksimal ${this.maxFiles} foto per transaksi.`);
            return;
        }

        const selected = this.maxFiles === 1 ? files.slice(0, 1) : files.slice(0, remaining);
        if (this.maxFiles > 1 && files.length > remaining) {
            window.showToast('info', `Hanya ${remaining} foto pertama yang ditambahkan (batas maks. ${this.maxFiles}).`);
        }

        this.processing = true;
        for (const file of selected) {
            if (!file.type.startsWith('image/')) continue;
            try {
                const dataUrl = await this.compressImageFile(file);
                const newItem = {
                    uid: 'new-' + Math.random().toString(36).slice(2),
                    name: file.name,
                    previewUrl: dataUrl,
                    data_url: dataUrl,
                    local_path: '',
                    telegram_file_id: '',
                    rotation: 0,
                };
                if (this.maxFiles === 1) {
                    this.items = [newItem];
                } else {
                    this.items.push(newItem);
                }
            } catch (err) {
                console.error(err);
                window.showToast('error', `Gagal memproses foto ${file.name}.`);
            }
        }
        this.processing = false;
    },

    async replaceWithFile(event) {
        const file = (event.target.files || [])[0];
        event.target.value = '';
        if (!file || !file.type.startsWith('image/')) return;
        this.processing = true;
        try {
            const dataUrl = await this.compressImageFile(file);
            this.items = [{
                uid: 'new-' + Math.random().toString(36).slice(2),
                name: file.name,
                previewUrl: dataUrl,
                data_url: dataUrl,
                local_path: '',
                telegram_file_id: '',
                rotation: 0,
            }];
        } catch (err) {
            console.error(err);
            window.showToast('error', `Gagal memproses foto ${file.name}.`);
        }
        this.processing = false;
    },

    detectOutputMime(hint = '') {
        if (/^data:image\/png/i.test(hint) || hint === 'image/png' || /\.png(\?|$)/i.test(hint)) {
            return 'image/png';
        }
        if (/^data:image\/webp/i.test(hint) || hint === 'image/webp' || /\.webp(\?|$)/i.test(hint)) {
            return 'image/webp';
        }
        return 'image/jpeg';
    },

    encodeCanvasUnderLimit(sourceCanvas, initialQuality = 0.82, outputMime = 'image/jpeg') {
        const calcBytes = (dataUrl) => {
            const b64 = dataUrl.split(',')[1] || '';
            return Math.ceil((b64.length * 3) / 4);
        };
        let canvas = sourceCanvas;
        let dataUrl = outputMime === 'image/png'
            ? canvas.toDataURL('image/png')
            : canvas.toDataURL(outputMime, initialQuality);
        if (!this.maxKb) return dataUrl;

        const maxBytes = this.maxKb * 1024;
        if (outputMime !== 'image/png') {
            const qualities = [0.72, 0.60, 0.48, 0.36];
            for (const q of qualities) {
                if (calcBytes(dataUrl) <= maxBytes) return dataUrl;
                dataUrl = canvas.toDataURL(outputMime, q);
            }
        }

        // Scale down canvas further if still over maxBytes (keeps PNG alpha channel intact)
        for (let step = 0; step < 4 && calcBytes(dataUrl) > maxBytes; step++) {
            const smaller = document.createElement('canvas');
            smaller.width = Math.max(240, Math.round(canvas.width * 0.72));
            smaller.height = Math.max(240, Math.round(canvas.height * 0.72));
            smaller.getContext('2d').drawImage(canvas, 0, 0, smaller.width, smaller.height);
            canvas = smaller;
            dataUrl = outputMime === 'image/png'
                ? canvas.toDataURL('image/png')
                : canvas.toDataURL(outputMime, 0.68);
        }
        return dataUrl;
    },

    compressImageFile(file, maxDim = 1600, quality = 0.82) {
        const outputMime = this.detectOutputMime(file.type || file.name);
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = (e) => {
                const img = new Image();
                img.onload = () => {
                    let { width, height } = img;
                    const cap = this.maxKb && this.maxKb <= 500 ? Math.min(maxDim, 1200) : maxDim;
                    if (width > cap || height > cap) {
                        const ratio = Math.min(cap / width, cap / height);
                        width = Math.round(width * ratio);
                        height = Math.round(height * ratio);
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d');
                    ctx.clearRect(0, 0, width, height);
                    ctx.drawImage(img, 0, 0, width, height);
                    resolve(this.encodeCanvasUnderLimit(canvas, quality, outputMime));
                };
                img.onerror = reject;
                img.src = e.target.result;
            };
            reader.onerror = reject;
            reader.readAsDataURL(file);
        });
    },

    async rotateItem(index, deg) {
        const item = this.items[index];
        if (!item) return;

        this.processing = true;
        try {
            const src = item.data_url || item.previewUrl;
            const outputMime = this.detectOutputMime(src || item.name || '');
            const rotatedDataUrl = await this.rotateImageOnCanvas(src, deg, 0.84, outputMime);
            item.data_url = rotatedDataUrl;
            item.previewUrl = rotatedDataUrl;
            item.rotation = (item.rotation + deg + 360) % 360;
        } catch (err) {
            console.error(err);
            window.showToast('error', 'Gagal memutar gambar.');
        }
        this.processing = false;
    },

    rotateImageOnCanvas(src, deg, quality = 0.84, outputMime = 'image/jpeg') {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => {
                const rad = (deg * Math.PI) / 180;
                const swap = Math.abs(deg) === 90 || Math.abs(deg) === 270;
                const canvas = document.createElement('canvas');
                canvas.width = swap ? img.height : img.width;
                canvas.height = swap ? img.width : img.height;
                const ctx = canvas.getContext('2d');
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate(rad);
                ctx.drawImage(img, -img.width / 2, -img.height / 2);
                resolve(this.encodeCanvasUnderLimit(canvas, quality, outputMime));
            };
            img.onerror = reject;
            img.src = src;
        });
    },

    removeItem(index) {
        this.items.splice(index, 1);
    },
}));

// Reusable Select2-style Searchable Dropdown for Wilayah & Async Search
Alpine.data('select2Search', (config = {}) => ({
    open: false,
    search: '',
    loading: false,
    asyncOptions: [],
    placeholder: config.placeholder || '-- Pilih --',
    asyncUrl: config.asyncUrl || '',
    debounceTimer: null,

    async openDropdown(disabled = false) {
        if (disabled) return;
        this.open = !this.open;
        if (this.open) {
            this.search = '';
            if (this.asyncUrl && this.asyncOptions.length === 0) {
                await this.fetchAsync('');
            }
            this.$nextTick(() => this.$refs.searchBox?.focus());
        }
    },

    onSearchInput() {
        if (!this.asyncUrl) return;
        clearTimeout(this.debounceTimer);
        this.debounceTimer = setTimeout(() => this.fetchAsync(this.search), 220);
    },

    async fetchAsync(q) {
        this.loading = true;
        try {
            const sep = this.asyncUrl.includes('?') ? '&' : '?';
            const res = await fetch(window.appUrl(`${this.asyncUrl}${sep}q=${encodeURIComponent(q || '')}`));
            const json = await res.json();
            this.asyncOptions = json.data || [];
        } catch (e) {
            this.asyncOptions = [];
        }
        this.loading = false;
    },

    filterLocal(list) {
        const arr = Array.isArray(list) ? list : [];
        const q = (this.search || '').trim().toLowerCase();
        if (!q) return arr;
        return arr.filter(it =>
            String(it.name || '').toLowerCase().includes(q) ||
            String(it.code || '').toLowerCase().includes(q) ||
            String(it.subtitle || '').toLowerCase().includes(q) ||
            String(it.province || '').toLowerCase().includes(q)
        );
    }
}));

// Global SweetAlert2-like Confirm Handler for [data-confirm]
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.confirm && !form.dataset.confirmed) {
        e.preventDefault();
        window.dispatchEvent(new CustomEvent('kdkmp-confirm', {
            detail: {
                title: form.dataset.confirmTitle || 'Konfirmasi Aksi',
                message: form.dataset.confirm,
                type: form.dataset.confirmType || 'warning',
                confirmText: form.dataset.confirmOk || 'Ya, Lanjutkan',
                onConfirm: () => {
                    form.dataset.confirmed = 'true';
                    form.submit();
                }
            }
        }));
    }
});

document.addEventListener('click', (e) => {
    const btn = e.target.closest('a[data-confirm], button[data-confirm]:not([type="submit"])');
    if (btn && !btn.dataset.confirmed) {
        e.preventDefault();
        window.dispatchEvent(new CustomEvent('kdkmp-confirm', {
            detail: {
                title: btn.dataset.confirmTitle || 'Konfirmasi Aksi',
                message: btn.dataset.confirm,
                type: btn.dataset.confirmType || 'warning',
                confirmText: btn.dataset.confirmOk || 'Ya, Lanjutkan',
                onConfirm: () => {
                    if (btn.tagName === 'A' && btn.href) {
                        window.location.href = btn.href;
                    } else if (btn.form) {
                        btn.form.dataset.confirmed = 'true';
                        btn.form.submit();
                    }
                }
            }
        }));
    }
});

// Offline/intranet SweetAlert2 fallback when CDN is unavailable
if (typeof window.Swal === 'undefined') {
    window.Swal = {
        _loadingEl: null,
        showLoading() {
            if (this._loadingEl) {
                this._loadingEl.style.display = 'inline-flex';
            }
        },
        fire(opts = {}) {
            return new Promise((resolve) => {
                const overlay = document.createElement('div');
                overlay.className = 'fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs';

                const card = document.createElement('div');
                card.className = 'bg-white rounded-2xl shadow-2xl max-w-lg w-full p-6 border border-slate-200 text-left space-y-4';

                const iconBadge = opts.icon === 'warning'
                    ? '<div class="mx-auto w-12 h-12 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center text-xl font-bold">!</div>'
                    : '<div class="mx-auto w-12 h-12 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-xl font-bold">?</div>';

                const titleEl = document.createElement('h3');
                titleEl.className = 'text-base font-extrabold text-slate-900 text-center';
                titleEl.textContent = opts.title || 'Konfirmasi';

                const bodyEl = document.createElement('div');
                bodyEl.className = 'text-xs text-slate-700';
                if (opts.html) {
                    bodyEl.innerHTML = opts.html;
                } else {
                    bodyEl.textContent = opts.text || '';
                }

                const actions = document.createElement('div');
                actions.className = 'flex flex-wrap items-center justify-center gap-2.5 pt-2';

                const loadingBadge = document.createElement('span');
                loadingBadge.className = 'items-center gap-1.5 text-xs font-semibold text-slate-600';
                loadingBadge.style.display = 'none';
                loadingBadge.textContent = 'Memproses...';
                this._loadingEl = loadingBadge;

                const cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.className = 'px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer';
                cancelBtn.textContent = opts.cancelButtonText || 'Batal';
                cancelBtn.onclick = () => {
                    overlay.remove();
                    resolve({ isConfirmed: false, isDismissed: true });
                };

                const confirmBtn = document.createElement('button');
                confirmBtn.type = 'button';
                confirmBtn.className = 'px-5 py-2 rounded-xl text-white text-xs font-bold shadow-xs cursor-pointer';
                confirmBtn.style.backgroundColor = opts.confirmButtonColor || '#134E5E';
                confirmBtn.textContent = opts.confirmButtonText || 'OK';
                confirmBtn.onclick = async () => {
                    confirmBtn.disabled = true;
                    cancelBtn.disabled = true;
                    if (typeof opts.preConfirm === 'function') {
                        await opts.preConfirm();
                    }
                    overlay.remove();
                    resolve({ isConfirmed: true, isDismissed: false });
                };

                if (opts.showCancelButton !== false) {
                    actions.appendChild(cancelBtn);
                }
                actions.appendChild(confirmBtn);
                actions.appendChild(loadingBadge);

                const iconWrap = document.createElement('div');
                iconWrap.innerHTML = iconBadge;

                card.appendChild(iconWrap);
                card.appendChild(titleEl);
                card.appendChild(bodyEl);
                card.appendChild(actions);
                overlay.appendChild(card);
                document.body.appendChild(overlay);
            });
        }
    };
}

// Bersihkan parameter kosong pada seluruh form GET agar URL filter tetap ringkas
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!form || String(form.method || '').toUpperCase() !== 'GET') return;

    const disabledTemp = [];
    form.querySelectorAll('input[name], select[name], textarea[name]').forEach((el) => {
        if (el.disabled) return;
        const type = (el.type || '').toLowerCase();
        if ((type === 'checkbox' || type === 'radio') && !el.checked) return;
        if (String(el.value ?? '').trim() === '') {
            el.disabled = true;
            disabledTemp.push(el);
        }
    });

    if (disabledTemp.length > 0) {
        setTimeout(() => {
            disabledTemp.forEach((el) => {
                el.disabled = false;
            });
        }, 120);
    }
});

Alpine.start();

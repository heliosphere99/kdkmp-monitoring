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

// Global AJAX Modal Submit: pertahankan modal terbuka & seluruh isian form saat terjadi error validasi/server
(function () {
    const ERROR_RING_CLASSES = ['border-rose-500', 'ring-2', 'ring-rose-200'];

    function clearModalFormErrors(form) {
        if (!form) return;
        form.querySelectorAll('[data-modal-error-box]').forEach((el) => el.remove());
        form.querySelectorAll('[data-modal-field-error="1"]').forEach((el) => {
            el.classList.remove(...ERROR_RING_CLASSES);
            delete el.dataset.modalFieldError;
        });
    }

    function watchModalCloseForCleanup(form) {
        const overlay = form.closest('.fixed.inset-0');
        if (!overlay || overlay.dataset.kdkmpErrorObserver === '1') return;
        overlay.dataset.kdkmpErrorObserver = '1';

        const observer = new MutationObserver(() => {
            const styleDisplay = overlay.style.display;
            if (styleDisplay === 'none' || overlay.hasAttribute('hidden')) {
                overlay.querySelectorAll('form').forEach((f) => clearModalFormErrors(f));
            }
        });
        observer.observe(overlay, { attributes: true, attributeFilter: ['style', 'hidden', 'class'] });
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function findInputForErrorKey(form, key) {
        const cleanKey = String(key || '').trim();
        if (!cleanKey || cleanKey === '_general') return null;

        // Ubah dot-notation Laravel (mis. items.0.qty_diterima) -> items[0][qty_diterima]
        const parts = cleanKey.split('.');
        const bracketName = parts.length > 1
            ? parts[0] + parts.slice(1).map((p) => `[${p}]`).join('')
            : cleanKey;

        const candidates = [cleanKey, bracketName, `${cleanKey}[]`];
        for (const candidate of candidates) {
            const found = Array.from(form.elements).find((el) => el.name === candidate && el.type !== 'hidden');
            if (found) return found;
        }
        return null;
    }

    function renderModalErrors(form, messages, errorsObj) {
        clearModalFormErrors(form);
        watchModalCloseForCleanup(form);

        const uniqueMsgs = Array.from(new Set(messages.filter(Boolean)));
        if (uniqueMsgs.length === 0) {
            uniqueMsgs.push('Gagal menyimpan data. Silakan periksa kembali isian Anda.');
        }

        const box = document.createElement('div');
        box.setAttribute('data-modal-error-box', '1');
        box.className = 'mb-3 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-900 shadow-2xs';

        const listHtml = uniqueMsgs.length === 1
            ? `<p class="font-semibold">${escapeHtml(uniqueMsgs[0])}</p>`
            : `<ul class="list-disc pl-4 space-y-0.5 font-medium">${uniqueMsgs.map((m) => `<li>${escapeHtml(m)}</li>`).join('')}</ul>`;

        box.innerHTML = `
            <div class="flex items-start justify-between gap-2">
                <div class="space-y-1">
                    <div class="font-extrabold text-rose-800">⚠️ Data Belum Tersimpan (Periksa Isian Anda)</div>
                    ${listHtml}
                </div>
                <button type="button" data-dismiss-modal-error class="text-rose-500 hover:text-rose-800 font-bold text-sm leading-none px-1 cursor-pointer" title="Tutup pesan">&times;</button>
            </div>
        `;
        box.querySelector('[data-dismiss-modal-error]')?.addEventListener('click', () => box.remove());

        form.prepend(box);

        let firstInvalidEl = null;
        if (errorsObj && typeof errorsObj === 'object') {
            Object.keys(errorsObj).forEach((key) => {
                const fieldEl = findInputForErrorKey(form, key);
                if (fieldEl) {
                    fieldEl.classList.add(...ERROR_RING_CLASSES);
                    fieldEl.dataset.modalFieldError = '1';
                    if (!firstInvalidEl) firstInvalidEl = fieldEl;
                }
            });
        }

        try {
            box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            if (firstInvalidEl && typeof firstInvalidEl.focus === 'function') {
                firstInvalidEl.focus({ preventScroll: true });
            }
        } catch (err) {}
    }

    document.addEventListener('input', (e) => {
        const target = e.target;
        if (target?.dataset?.modalFieldError === '1') {
            target.classList.remove(...ERROR_RING_CLASSES);
            delete target.dataset.modalFieldError;
        }
    });

    window.kdkmpRefreshPartialZone = async function kdkmpRefreshPartialZone(zoneId, toastMessage = '', toastLevel = 'success') {
        const zone = zoneId
            ? document.querySelector(`[data-kdkmp-partial-zone="${zoneId}"]`)
            : null;
        if (!zone) {
            window.location.reload();
            return false;
        }

        try {
            const res = await fetch(window.location.href, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
            });

            if (!res.ok) {
                window.location.reload();
                return false;
            }

            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nextZone = doc.querySelector(`[data-kdkmp-partial-zone="${zoneId}"]`);
            if (!nextZone) {
                window.location.reload();
                return false;
            }

            const sx = window.scrollX;
            const sy = window.scrollY;

            nextZone.querySelectorAll('script[data-kdkmp-json-sync]').forEach((sc) => {
                const targetVar = sc.getAttribute('data-kdkmp-json-sync');
                if (targetVar) {
                    try {
                        window[targetVar] = JSON.parse(sc.textContent || '{}');
                    } catch (e) {}
                }
            });

            window.Alpine?.destroyTree?.(zone);
            zone.innerHTML = nextZone.innerHTML;
            window.Alpine?.initTree?.(zone);

            window.scrollTo(sx, sy);

            if (toastMessage) {
                window.showToast?.(toastLevel || 'success', toastMessage);
            }

            window.dispatchEvent(new CustomEvent('kdkmp-partial-refreshed', { detail: { zoneId } }));
            return true;
        } catch (err) {
            window.location.reload();
            return false;
        }
    };

    window.submitModalFormAjax = async function submitModalFormAjax(form, submitter = null) {
        if (!form || form.dataset.kdkmpModalSubmitting === '1') return;
        form.dataset.kdkmpModalSubmitting = '1';
        clearModalFormErrors(form);

        const partialZone = form.closest('[data-kdkmp-partial-zone]');
        const partialZoneId = partialZone?.dataset?.kdkmpPartialZone || '';

        const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
        const btnStates = submitButtons.map((btn) => ({
            btn,
            wasDisabled: btn.disabled,
            originalText: btn.tagName === 'BUTTON' ? btn.innerHTML : btn.value,
        }));

        submitButtons.forEach((btn) => {
            btn.disabled = true;
            if (btn.tagName === 'BUTTON' && !btn.querySelector('span[x-show]')) {
                btn.dataset.kdkmpOrigLabel = btn.innerHTML;
                btn.textContent = 'Menyimpan...';
            }
        });

        try {
            const formData = new FormData(form);
            if (submitter && submitter.name && !formData.has(submitter.name)) {
                formData.append(submitter.name, submitter.value ?? '');
            }

            const actionUrl = form.getAttribute('action') || window.location.href;
            const reqHeaders = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Kdkmp-Modal-Ajax': '1',
            };
            if (partialZoneId) {
                reqHeaders['X-Kdkmp-Modal-Partial'] = '1';
            }

            const res = await fetch(actionUrl, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: reqHeaders,
            });

            const contentType = res.headers.get('content-type') || '';
            let json = null;
            if (contentType.includes('application/json')) {
                json = await res.json().catch(() => null);
            }

            if (res.ok && json && json.ok) {
                if (json.partial_refresh && partialZoneId) {
                    await window.kdkmpRefreshPartialZone(partialZoneId, json.message || 'Data berhasil disimpan.', json.level || 'success');
                    return;
                }
                const targetUrl = json.redirect || window.location.href;
                if (targetUrl === window.location.href) {
                    window.location.reload();
                } else {
                    window.location.href = targetUrl;
                }
                return;
            }

            // Fallback bila server merespons HTML redirect langsung tanpa middleware JSON
            if (res.ok && res.redirected && res.url && !contentType.includes('application/json')) {
                window.location.href = res.url;
                return;
            }

            const messages = [];
            const errorsObj = (json && json.errors && typeof json.errors === 'object') ? json.errors : {};

            Object.values(errorsObj).forEach((arr) => {
                if (Array.isArray(arr)) {
                    arr.forEach((m) => messages.push(String(m)));
                } else if (arr) {
                    messages.push(String(arr));
                }
            });

            if (messages.length === 0) {
                if (res.status === 419) {
                    messages.push('Sesi keamanan halaman (CSRF) berakhir. Muat ulang halaman atau salin teks penting Anda terlebih dahulu.');
                } else if (res.status === 413) {
                    messages.push('Ukuran berkas yang diunggah melebihi batas maksimal server.');
                } else if (res.status === 403) {
                    messages.push((json && json.message) || 'Anda tidak memiliki izin untuk melakukan aksi ini.');
                } else if (json && json.message) {
                    messages.push(String(json.message));
                } else {
                    messages.push(`Gagal memproses permintaan (HTTP ${res.status}). Periksa kembali isian Anda.`);
                }
            }

            renderModalErrors(form, messages, errorsObj);
            window.showToast?.('error', messages[0], 'Validasi Gagal');
            window.dispatchEvent(new CustomEvent('kdkmp-modal-ajax-error', {
                detail: { form, status: res.status, errors: errorsObj, message: messages[0] },
            }));
        } catch (err) {
            const netMsg = 'Koneksi ke server terputus atau gagal mengirim data. Isian modal Anda tetap aman, silakan coba klik Simpan lagi.';
            renderModalErrors(form, [netMsg], {});
            window.showToast?.('error', netMsg, 'Gagal Mengirim');
            window.dispatchEvent(new CustomEvent('kdkmp-modal-ajax-error', {
                detail: { form, status: 0, errors: {}, message: netMsg },
            }));
        } finally {
            delete form.dataset.kdkmpModalSubmitting;
            btnStates.forEach(({ btn, wasDisabled, originalText }) => {
                btn.disabled = wasDisabled;
                if (btn.dataset.kdkmpOrigLabel !== undefined) {
                    btn.innerHTML = btn.dataset.kdkmpOrigLabel;
                    delete btn.dataset.kdkmpOrigLabel;
                } else if (btn.tagName === 'BUTTON' && !btn.querySelector('span[x-show]')) {
                    btn.innerHTML = originalText;
                }
            });
        }
    };

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || e.defaultPrevented) return;
        if (String(form.method || '').toUpperCase() === 'GET') return;
        if (form.dataset.noModalAjax === '1' || form.dataset.confirm) return;

        const actionAttr = String(form.getAttribute('action') || '');
        if (actionAttr.endsWith('/logout')) return;

        const isInsideModal = form.closest('.fixed.inset-0') !== null || form.hasAttribute('data-modal-ajax');
        if (!isInsideModal) return;

        e.preventDefault();
        window.submitModalFormAjax(form, e.submitter || null);
    });
})();

// Global Helper: Hitung mundur HH:MM & Notifikasi Keras Auto-Shutoff Kuota Gemini AI
window.formatGeminiCountdown = function (exhaustedUntilIso) {
    if (!exhaustedUntilIso) return '00:00';
    const targetMs = Date.parse(exhaustedUntilIso);
    if (Number.isNaN(targetMs)) return '00:00';
    const diffSec = Math.max(0, Math.floor((targetMs - Date.now()) / 1000));
    if (diffSec <= 0) return '00:00';
    const hours = Math.floor(diffSec / 3600);
    let minutes = Math.floor((diffSec % 3600) / 60);
    if (hours === 0 && minutes === 0) minutes = 1;
    return String(hours).padStart(2, '0') + ':' + String(minutes).padStart(2, '0');
};

window.showGeminiQuotaExhaustedModal = function (exhaustedUntilIso, customMessage, resetTimeWib) {
    const targetLabel = resetTimeWib || 'pukul 15.00 WIB (00:00 waktu Pasifik)';
    const extraNotice = customMessage
        ? `<div class="mt-2 rounded-lg bg-rose-100/80 border border-rose-200 px-3 py-2 text-[11px] font-semibold text-rose-800">${String(customMessage).replace(/</g, '&lt;').replace(/>/g, '&gt;')}</div>`
        : '';

    const initialHhMm = window.formatGeminiCountdown(exhaustedUntilIso);

    const htmlBody = `
        <div class="text-left space-y-3 text-xs sm:text-sm text-slate-700 leading-relaxed">
            <div class="rounded-xl border-2 border-rose-500 bg-rose-50 p-3.5 text-rose-950 space-y-2">
                <p class="font-semibold">
                    Batas pemakaian gratis Gemini API hari ini telah tercapai. Demi mencegah biaya tambahan atau error berulang, seluruh fitur AI dimatikan sementara dan dapat diaktifkan kembali dalam
                    <strong id="kdkmp-gemini-swal-countdown" class="inline-block px-2 py-0.5 rounded-md bg-rose-600 text-white font-mono text-sm tracking-wider">${initialHhMm}</strong>
                    (<span class="font-bold">${targetLabel}</span>).
                </p>
                <p class="text-xs text-rose-900">
                    Silakan lanjutkan pengisian data secara manual.
                </p>
                ${extraNotice}
            </div>
        </div>
    `;

    let timerId = null;
    const startTick = () => {
        const el = document.getElementById('kdkmp-gemini-swal-countdown');
        if (el) {
            el.textContent = window.formatGeminiCountdown(exhaustedUntilIso);
        }
        timerId = window.setInterval(() => {
            const targetEl = document.getElementById('kdkmp-gemini-swal-countdown');
            if (!targetEl) return;
            targetEl.textContent = window.formatGeminiCountdown(exhaustedUntilIso);
        }, 1000);
    };

    if (typeof window.Swal === 'undefined') {
        alert(`KUOTA HARIAN AI HABIS — FITUR AI DIMATIKAN OTOMATIS\n\nDapat diaktifkan kembali dalam ${initialHhMm} (${targetLabel}). Silakan lanjutkan pengisian data secara manual.`);
        return Promise.resolve();
    }

    const promise = window.Swal.fire({
        icon: 'error',
        title: 'KUOTA HARIAN AI HABIS — FITUR AI DIMATIKAN OTOMATIS',
        html: htmlBody,
        allowOutsideClick: false,
        allowEscapeKey: false,
        confirmButtonText: 'Mengerti, Gunakan Input Manual',
        confirmButtonColor: '#DC2626',
        showCancelButton: false,
        didOpen: () => startTick(),
        willClose: () => {
            if (timerId) {
                clearInterval(timerId);
                timerId = null;
            }
        },
    });

    // Pastikan countdown tetap berjalan pada fallback Swal offline
    window.setTimeout(() => {
        if (!timerId && document.getElementById('kdkmp-gemini-swal-countdown')) {
            startTick();
        }
    }, 30);

    return promise.finally(() => {
        if (timerId) {
            clearInterval(timerId);
            timerId = null;
        }
    });
};

Alpine.start();

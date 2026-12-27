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
                    const partialZone = form.closest('[data-kdkmp-partial-zone]');
                    if (partialZone && form.dataset.noModalAjax !== '1' && typeof window.submitModalFormAjax === 'function') {
                        delete form.dataset.confirmed;
                        window.submitModalFormAjax(form);
                        return;
                    }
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

        const prevPos = zone.style.position;
        if (!prevPos || prevPos === 'static') zone.style.position = 'relative';
        zone.classList.add('opacity-65', 'transition-opacity', 'duration-150');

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
        } finally {
            zone.classList.remove('opacity-65');
            if (!prevPos) zone.style.removeProperty('position');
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

// Reusable AJAX Search, Filter, DateRangePicker, Pagination & Delete Engine for [data-kdkmp-ajax-root]
(() => {
    if (window.__kdkmpGenericAjaxBound) return;
    window.__kdkmpGenericAjaxBound = true;

    let activeController = null;
    let searchTimer = null;

    function setLoading(root, isLoading) {
        if (!root) return;
        root.querySelectorAll('[data-kdkmp-ajax-swap]').forEach((el) => {
            el.classList.toggle('opacity-55', isLoading);
            el.classList.toggle('pointer-events-none', isLoading);
        });
        root.querySelectorAll('[data-kdkmp-ajax-spinner]').forEach((el) => {
            el.classList.toggle('hidden', !isLoading);
            el.classList.toggle('flex', isLoading);
        });
    }

    function buildFilterUrl(form) {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
        const fd = new FormData(form);
        for (const [key, val] of fd.entries()) {
            const s = String(val ?? '').trim();
            if (s !== '') {
                url.searchParams.set(key, s);
            } else {
                url.searchParams.delete(key);
            }
        }
        url.searchParams.delete('page');
        return url.toString();
    }

    function syncExportLinks(root, urlString) {
        const cur = new URL(urlString, window.location.origin);
        root.querySelectorAll('[data-kdkmp-ajax-export-link]').forEach((link) => {
            const base = link.dataset.baseUrl || link.getAttribute('href').split('?')[0];
            link.dataset.baseUrl = base;
            const target = new URL(base, window.location.origin);
            cur.searchParams.forEach((v, k) => {
                if (k !== 'page' && k !== 'per_page' && v !== '') {
                    target.searchParams.set(k, v);
                }
            });
            link.setAttribute('href', target.toString());
        });
    }

    async function fetchAndSwap(root, urlString, { pushUrl = true, scrollTop = false } = {}) {
        if (!root) return false;
        if (activeController) activeController.abort();
        activeController = new AbortController();
        setLoading(root, true);

        try {
            const res = await fetch(urlString, {
                method: 'GET',
                credentials: 'same-origin',
                signal: activeController.signal,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
            });
            if (!res.ok) {
                window.location.href = urlString;
                return false;
            }
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nextRoot = doc.querySelector('[data-kdkmp-ajax-root]');
            if (!nextRoot) {
                window.location.href = urlString;
                return false;
            }

            root.querySelectorAll('[data-kdkmp-ajax-swap]').forEach((cur) => {
                const key = cur.getAttribute('data-kdkmp-ajax-swap');
                const nxt = nextRoot.querySelector(`[data-kdkmp-ajax-swap="${key}"]`);
                if (nxt) {
                    window.Alpine?.destroyTree?.(cur);
                    cur.innerHTML = nxt.innerHTML;
                    window.Alpine?.initTree?.(cur);
                }
            });

            if (pushUrl) {
                window.history.replaceState(null, '', urlString);
            }
            syncExportLinks(root, urlString);
            window.dispatchEvent(new CustomEvent('kdkmp-ajax-swapped', { detail: { url: urlString, root } }));

            if (scrollTop) {
                const tbl = root.querySelector('[data-kdkmp-ajax-swap="table"]');
                tbl?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
            return true;
        } catch (err) {
            if (err && err.name === 'AbortError') return false;
            window.showToast?.('error', 'Gagal memuat data terbaru. Periksa koneksi Anda.');
            return false;
        } finally {
            setLoading(root, false);
        }
    }

    function submitFilter(form) {
        const root = form?.closest?.('[data-kdkmp-ajax-root]');
        if (!root || !form) return;
        fetchAndSwap(root, buildFilterUrl(form), { pushUrl: true });
    }

    document.addEventListener('input', (e) => {
        const input = e.target;
        if (!input || input.name !== 'q') return;
        const form = input.closest('form[data-kdkmp-ajax-filter]');
        if (!form) return;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => submitFilter(form), 350);
    });

    document.addEventListener('change', (e) => {
        const el = e.target;
        if (!el || (el.tagName !== 'SELECT' && !(el.tagName === 'INPUT' && el.type === 'date'))) return;
        const form = el.closest('form[data-kdkmp-ajax-filter]');
        if (!form) return;
        submitFilter(form);
    });

    document.addEventListener('kdkmp-filter-change', (e) => {
        const form = e.target?.closest?.('form[data-kdkmp-ajax-filter]');
        if (!form) return;
        submitFilter(form);
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form?.matches?.('form[data-kdkmp-ajax-filter]')) {
            e.preventDefault();
            clearTimeout(searchTimer);
            submitFilter(form);
            return;
        }

        if (form?.matches?.('form[data-kdkmp-ajax-delete-confirm]')) {
            e.preventDefault();
            if (form.dataset.deleting === '1') return;
            const root = form.closest('[data-kdkmp-ajax-root]');
            const msg = form.dataset.kdkmpAjaxDeleteConfirm || 'Yakin ingin menghapus data ini?';
            const title = form.dataset.confirmTitle || 'Konfirmasi Hapus';

            window.dispatchEvent(new CustomEvent('kdkmp-confirm', {
                detail: {
                    title,
                    message: msg,
                    type: 'warning',
                    confirmText: 'Ya, Hapus',
                    onConfirm: async () => {
                        form.dataset.deleting = '1';
                        const zone = form.closest('[data-kdkmp-partial-zone]');
                        const zoneId = zone?.dataset?.kdkmpPartialZone || '';
                        try {
                            const res = await fetch(form.getAttribute('action'), {
                                method: 'POST',
                                body: new FormData(form),
                                credentials: 'same-origin',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-Kdkmp-Modal-Ajax': '1',
                                    'X-Kdkmp-Modal-Partial': '1',
                                },
                            });
                            const json = await res.json().catch(() => null);
                            if (res.ok && json && json.ok) {
                                if (zoneId && typeof window.kdkmpRefreshPartialZone === 'function') {
                                    await window.kdkmpRefreshPartialZone(zoneId, json.message || 'Data berhasil dihapus.', json.level || 'success');
                                } else {
                                    await fetchAndSwap(root, window.location.href, { pushUrl: false });
                                    window.showToast?.('success', json.message || 'Data berhasil dihapus.');
                                }
                            } else {
                                window.showToast?.('error', json?.message || `Gagal menghapus data (HTTP ${res.status}).`);
                            }
                        } catch (err) {
                            window.showToast?.('error', 'Terjadi kesalahan jaringan saat menghapus data.');
                        } finally {
                            delete form.dataset.deleting;
                        }
                    },
                },
            }));
        }
    });

    document.addEventListener('click', (e) => {
        const resetLink = e.target.closest('a[data-kdkmp-ajax-reset]');
        if (resetLink) {
            const form = resetLink.closest('form[data-kdkmp-ajax-filter]');
            const root = resetLink.closest('[data-kdkmp-ajax-root]');
            if (form && root) {
                e.preventDefault();
                clearTimeout(searchTimer);
                form.querySelectorAll('input[name="q"], input[type="date"]').forEach((i) => { i.value = ''; });
                form.querySelectorAll('select').forEach((s) => {
                    if (s.dataset.defaultValue !== undefined) {
                        s.value = s.dataset.defaultValue;
                    } else if (Array.from(s.options).some((opt) => opt.value === '')) {
                        s.value = '';
                    } else if (s.options.length > 0) {
                        s.selectedIndex = 0;
                    }
                });
                window.dispatchEvent(new CustomEvent('kdkmp-daterange-set', {
                    detail: { form, start: resetLink.dataset.resetStart || '', end: resetLink.dataset.resetEnd || '' },
                }));
                fetchAndSwap(root, resetLink.href, { pushUrl: true });
                return;
            }
        }

        const pageOrSortLink = e.target.closest('[data-kdkmp-ajax-root] [data-kdkmp-ajax-swap] nav a[href], [data-kdkmp-ajax-root] [data-kdkmp-ajax-swap] a[href*="sort="]');
        if (pageOrSortLink) {
            const root = pageOrSortLink.closest('[data-kdkmp-ajax-root]');
            const isPager = Boolean(pageOrSortLink.closest('nav'));
            e.preventDefault();
            fetchAndSwap(root, pageOrSortLink.href, { pushUrl: true, scrollTop: isPager });
        }
    });
})();

// Universal Progressive Live-Search + "Memuat data..." Overlay + AJAX Filter/Pagination
// untuk seluruh modul bertabel (.simkop-table) yang belum memakai [data-sarpras-root] / [data-kdkmp-ajax-root]
(() => {
    if (window.__kdkmpUniversalTableAjaxBound) return;
    window.__kdkmpUniversalTableAjaxBound = true;

    let activeAbort = null;
    let debounceTimer = null;

    function isOptedOut(el) {
        return !el
            || el.closest('[data-sarpras-root]') !== null
            || el.closest('[data-kdkmp-ajax-root]') !== null
            || el.closest('[data-no-auto-ajax]') !== null
            || el.closest('.fixed.inset-0') !== null;
    }

    function getMainTableWraps(docRoot) {
        const scope = docRoot.querySelector('main') || docRoot;
        return Array.from(scope.querySelectorAll('table.simkop-table'))
            .filter((tbl) => !tbl.closest('.fixed.inset-0'))
            .map((tbl) => tbl.closest('.overflow-x-auto') || tbl.parentElement)
            .filter((el, idx, arr) => el && arr.indexOf(el) === idx);
    }

    function findTargetTableWrap(form) {
        const wraps = getMainTableWraps(document);
        if (wraps.length === 0) return null;
        // Pilih tabel terdekat setelah form filter (di luar modal)
        for (const w of wraps) {
            const pos = form.compareDocumentPosition(w);
            if (pos & Node.DOCUMENT_POSITION_FOLLOWING) {
                return w;
            }
        }
        return wraps[0];
    }

    function findAdjacentPagination(tableWrap) {
        if (!tableWrap) return null;
        let sibling = tableWrap.nextElementSibling;
        let steps = 0;
        while (sibling && steps < 3) {
            if (sibling.tagName === 'NAV' || sibling.querySelector('nav[aria-label]') || sibling.querySelector('a[href*="page="]')) {
                return sibling;
            }
            sibling = sibling.nextElementSibling;
            steps++;
        }
        return null;
    }

    function ensureSpinnerOverlay(tableWrap) {
        if (!tableWrap) return null;
        let host = tableWrap.parentElement;
        if (!host) return null;
        const pos = window.getComputedStyle(host).position;
        if (pos === 'static') host.style.position = 'relative';

        let spinner = host.querySelector(':scope > [data-kdkmp-auto-spinner]');
        if (!spinner) {
            spinner = document.createElement('div');
            spinner.setAttribute('data-kdkmp-auto-spinner', '1');
            spinner.className = 'hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]';
            spinner.innerHTML = '<div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]"><span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>Memuat data...</div>';
            host.appendChild(spinner);
        }
        return spinner;
    }

    function setWrapLoading(tableWrap, loading) {
        if (!tableWrap) return;
        const spinner = ensureSpinnerOverlay(tableWrap);
        tableWrap.classList.toggle('opacity-55', loading);
        tableWrap.classList.toggle('pointer-events-none', loading);
        tableWrap.classList.add('transition-opacity', 'duration-150');
        if (spinner) {
            spinner.classList.toggle('hidden', !loading);
            spinner.classList.toggle('flex', loading);
        }
    }

    function buildGetUrl(form) {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
        const fd = new FormData(form);
        for (const [k, v] of fd.entries()) {
            const s = String(v ?? '').trim();
            if (s !== '') {
                url.searchParams.set(k, s);
            } else {
                url.searchParams.delete(k);
            }
        }
        url.searchParams.delete('page');
        return url.toString();
    }

    function isGetFilterForm(form) {
        if (!form || form.tagName !== 'FORM') return false;
        if (String(form.method || '').toUpperCase() !== 'GET') return false;
        if (isOptedOut(form)) return false;
        if (!form.querySelector('input[name="q"], input[name="search"]')) return false;
        return Boolean(findTargetTableWrap(form));
    }

    async function autoSwapTable(targetWrap, urlString, { pushUrl = true, scrollTop = false } = {}) {
        if (!targetWrap) return false;
        const allWraps = getMainTableWraps(document);
        const targetIndex = allWraps.indexOf(targetWrap);
        if (targetIndex < 0) return false;

        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();
        setWrapLoading(targetWrap, true);

        try {
            const res = await fetch(urlString, {
                method: 'GET',
                credentials: 'same-origin',
                signal: activeAbort.signal,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
            });
            if (!res.ok) {
                window.location.href = urlString;
                return false;
            }
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nextWraps = getMainTableWraps(doc);
            const nextWrap = nextWraps[targetIndex];
            if (!nextWrap) {
                window.location.href = urlString;
                return false;
            }

            window.Alpine?.destroyTree?.(targetWrap);
            targetWrap.innerHTML = nextWrap.innerHTML;
            window.Alpine?.initTree?.(targetWrap);

            const curPager = findAdjacentPagination(targetWrap);
            const nextPager = findAdjacentPagination(nextWrap);
            if (curPager && nextPager) {
                curPager.innerHTML = nextPager.innerHTML;
                curPager.classList.remove('hidden');
            } else if (curPager && !nextPager) {
                curPager.innerHTML = '';
            } else if (!curPager && nextPager) {
                targetWrap.insertAdjacentElement('afterend', nextPager.cloneNode(true));
            }

            if (pushUrl) {
                window.history.replaceState(null, '', urlString);
            }
            if (scrollTop) {
                targetWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
            window.dispatchEvent(new CustomEvent('kdkmp-auto-table-swapped', { detail: { url: urlString } }));
            return true;
        } catch (err) {
            if (err && err.name === 'AbortError') return false;
            window.showToast?.('error', 'Gagal memuat data tabel. Periksa koneksi Anda.');
            return false;
        } finally {
            setWrapLoading(targetWrap, false);
        }
    }

    function neutralizeInlineSubmit(root) {
        (root || document).querySelectorAll('form[method="GET"] select[onchange*="submit"], form[method="get"] select[onchange*="submit"]').forEach((sel) => {
            const form = sel.closest('form');
            if (isGetFilterForm(form)) {
                sel.removeAttribute('onchange');
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => neutralizeInlineSubmit(document));
    } else {
        neutralizeInlineSubmit(document);
    }
    window.addEventListener('kdkmp-partial-refreshed', () => neutralizeInlineSubmit(document));

    // Debounced live search on all eligible GET filter forms
    document.addEventListener('input', (e) => {
        const input = e.target;
        if (!input || (input.name !== 'q' && input.name !== 'search')) return;
        const form = input.closest('form');
        if (!isGetFilterForm(form)) return;
        const wrap = findTargetTableWrap(form);
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => autoSwapTable(wrap, buildGetUrl(form), { pushUrl: true }), 350);
    });

    // Select dropdown filter changes
    document.addEventListener('change', (e) => {
        const el = e.target;
        if (!el || el.tagName !== 'SELECT') return;
        const form = el.closest('form');
        if (!isGetFilterForm(form)) return;
        const wrap = findTargetTableWrap(form);
        autoSwapTable(wrap, buildGetUrl(form), { pushUrl: true });
    });

    // Form submit (termasuk dari <x-daterangepicker> requestSubmit())
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!isGetFilterForm(form)) return;
        e.preventDefault();
        clearTimeout(debounceTimer);
        const wrap = findTargetTableWrap(form);
        autoSwapTable(wrap, buildGetUrl(form), { pushUrl: true });
    });

    // Pagination links inside card containing table.simkop-table
    document.addEventListener('click', (e) => {
        const link = e.target.closest('main nav a[href]');
        if (!link || isOptedOut(link)) return;
        const href = String(link.getAttribute('href') || '');
        if (!href || !href.includes('page=')) return;
        const pagerNav = link.closest('nav');
        if (!pagerNav) return;

        // Pastikan link milik pagination tabel (bukan sidebar/subtabs)
        const wraps = getMainTableWraps(document);
        for (const w of wraps) {
            const adj = findAdjacentPagination(w);
            if (adj && (adj === pagerNav || adj.contains(pagerNav))) {
                e.preventDefault();
                autoSwapTable(w, link.href, { pushUrl: true, scrollTop: true });
                return;
            }
        }
    });
})();

Alpine.start();

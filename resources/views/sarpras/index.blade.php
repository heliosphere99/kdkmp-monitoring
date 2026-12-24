@extends('layouts.app')
@section('title', 'SARPRAS & Utilitas Gerai')

@section('subtabs')
    @php
        $tabs = [
            'aset' => '1. Data Aset SARPRAS',
            'kejadian' => '2. Kejadian, Kerusakan & Bencana',
            'utilitas' => '3. Listrik, Wi-Fi & Air',
            'bbm' => '4. BBM Kendaraan',
            'penerimaan' => '5. Penerimaan / Pengambilan',
        ];
    @endphp
    @foreach($tabs as $key => $label)
        <a href="{{ route('sarpras.index', ['tab' => $key]) }}"
           class="py-3 text-xs sm:text-sm font-semibold border-b-2 transition whitespace-nowrap {{ $tab === $key ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
            {{ $label }}
        </a>
    @endforeach
@endsection

@section('content')
    <div data-sarpras-root data-active-tab="{{ $tab }}" class="relative">
        @if($tab === 'aset')
            <div data-kdkmp-partial-zone="sarpras-aset">
                @include('sarpras.partials.aset')
            </div>
        @elseif($tab === 'kejadian')
            <div data-kdkmp-partial-zone="sarpras-kejadian">
                @include('sarpras.partials.kejadian')
            </div>
        @elseif($tab === 'utilitas')
            <div data-kdkmp-partial-zone="sarpras-utilitas">
                @include('sarpras.partials.utilitas')
            </div>
        @elseif($tab === 'bbm')
            <div data-kdkmp-partial-zone="sarpras-bbm">
                @include('sarpras.partials.bbm')
            </div>
        @elseif($tab === 'penerimaan')
            <div data-kdkmp-partial-zone="sarpras-penerimaan">
                @include('sarpras.partials.penerimaan')
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
(() => {
    if (window.__kdkmpSarprasAjaxBound) return;
    window.__kdkmpSarprasAjaxBound = true;

    let activeController = null;
    let searchTimer = null;

    function getRoot() {
        return document.querySelector('[data-sarpras-root]');
    }

    function setLoading(isLoading) {
        const root = getRoot();
        if (!root) return;
        root.querySelectorAll('[data-sarpras-swap="summary"], [data-sarpras-swap="table"]').forEach((el) => {
            el.classList.toggle('opacity-55', isLoading);
            el.classList.toggle('pointer-events-none', isLoading);
        });
        root.querySelectorAll('[data-sarpras-spinner]').forEach((el) => {
            el.classList.toggle('hidden', !isLoading);
            el.classList.toggle('flex', isLoading);
        });
    }

    function buildFilterUrl(form) {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
        const fd = new FormData(form);
        for (const [key, val] of fd.entries()) {
            const strVal = String(val ?? '').trim();
            if (key === 'start_date' || key === 'end_date') {
                url.searchParams.set(key, strVal);
            } else if (strVal !== '') {
                url.searchParams.set(key, strVal);
            } else {
                url.searchParams.delete(key);
            }
        }
        // Jika Tab 3/4/5 memilih Semua Waktu (kedua tanggal kosong), tandai all_time=1 agar tidak fallback ke bulan ini
        const tabVal = url.searchParams.get('tab') || '';
        if ((tabVal === 'utilitas' || tabVal === 'bbm' || tabVal === 'penerimaan')
            && url.searchParams.get('start_date') === ''
            && url.searchParams.get('end_date') === '') {
            url.searchParams.set('all_time', '1');
        } else {
            url.searchParams.delete('all_time');
        }
        url.searchParams.delete('page');
        return url.toString();
    }

    function syncExportLinks(urlString) {
        const root = getRoot();
        if (!root) return;
        const curUrl = new URL(urlString, window.location.origin);
        root.querySelectorAll('[data-sarpras-export-link]').forEach((link) => {
            const base = link.dataset.baseUrl || link.getAttribute('href').split('?')[0];
            link.dataset.baseUrl = base;
            const target = new URL(base, window.location.origin);
            ['q', 'category_id', 'kondisi', 'sumber'].forEach((k) => {
                const v = curUrl.searchParams.get(k);
                if (v) target.searchParams.set(k, v);
            });
            link.setAttribute('href', target.toString());
        });
    }

    function syncResetButton(form, urlString) {
        const resetBtn = form?.querySelector('[data-sarpras-reset]');
        if (!resetBtn) return;
        const u = new URL(urlString, window.location.origin);
        const tabVal = u.searchParams.get('tab') || '';
        let hasActive = false;
        if (tabVal === 'aset') {
            hasActive = ['q', 'category_id', 'kondisi', 'sumber'].some((k) => (u.searchParams.get(k) || '') !== '');
        } else if (tabVal === 'kejadian') {
            hasActive = ['q', 'cakupan', 'prioritas', 'status', 'start_date', 'end_date'].some((k) => (u.searchParams.get(k) || '') !== '');
        } else if (tabVal === 'utilitas') {
            hasActive = ['q', 'account_id', 'utility_type', 'sumber_biaya', 'all_time'].some((k) => (u.searchParams.get(k) || '') !== '')
                || (u.searchParams.has('start_date') && u.searchParams.get('start_date') !== (resetBtn.dataset.resetStart || ''))
                || (u.searchParams.has('end_date') && u.searchParams.get('end_date') !== (resetBtn.dataset.resetEnd || ''));
        } else if (tabVal === 'bbm') {
            hasActive = ['q', 'asset_id', 'jenis_bbm', 'sumber_biaya', 'all_time'].some((k) => (u.searchParams.get(k) || '') !== '')
                || (u.searchParams.has('start_date') && u.searchParams.get('start_date') !== (resetBtn.dataset.resetStart || ''))
                || (u.searchParams.has('end_date') && u.searchParams.get('end_date') !== (resetBtn.dataset.resetEnd || ''));
        } else if (tabVal === 'penerimaan') {
            hasActive = ['q', 'jenis', 'status_qc', 'all_time'].some((k) => (u.searchParams.get(k) || '') !== '')
                || (u.searchParams.has('start_date') && u.searchParams.get('start_date') !== (resetBtn.dataset.resetStart || ''))
                || (u.searchParams.has('end_date') && u.searchParams.get('end_date') !== (resetBtn.dataset.resetEnd || ''));
        }
        resetBtn.classList.toggle('hidden', !hasActive);
    }

    async function fetchAndSwap(urlString, options = {}) {
        const { pushUrl = true, scrollTopTable = false } = options;
        const root = getRoot();
        if (!root) return false;

        if (activeController) activeController.abort();
        activeController = new AbortController();
        setLoading(true);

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
            const nextRoot = doc.querySelector('[data-sarpras-root]');
            if (!nextRoot) {
                window.location.href = urlString;
                return false;
            }

            ['summary', 'table'].forEach((slot) => {
                const cur = root.querySelector(`[data-sarpras-swap="${slot}"]`);
                const nxt = nextRoot.querySelector(`[data-sarpras-swap="${slot}"]`);
                if (cur && nxt) {
                    window.Alpine?.destroyTree?.(cur);
                    cur.innerHTML = nxt.innerHTML;
                    window.Alpine?.initTree?.(cur);
                }
            });

            const shareScript = nextRoot.querySelector('script[data-sarpras-share-map]');
            if (shareScript) {
                try {
                    const parsed = JSON.parse(shareScript.textContent || '{}');
                    window.dispatchEvent(new CustomEvent('sarpras-share-map-replace', { detail: parsed }));
                } catch (e) {}
            }

            const pageIdsScript = nextRoot.querySelector('script[data-sarpras-page-ids]');
            if (pageIdsScript) {
                try {
                    const parsedIds = JSON.parse(pageIdsScript.textContent || '[]');
                    window.dispatchEvent(new CustomEvent('sarpras-page-ids-replace', { detail: parsedIds }));
                } catch (e) {}
            }

            if (pushUrl) {
                window.history.replaceState(null, '', urlString);
            }

            syncExportLinks(urlString);
            const activeForm = root.querySelector('form[data-sarpras-filter]');
            syncResetButton(activeForm, urlString);

            if (scrollTopTable) {
                const tbl = root.querySelector('[data-sarpras-swap="table"]');
                tbl?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }

            return true;
        } catch (err) {
            if (err && err.name === 'AbortError') return false;
            window.showToast?.('error', 'Gagal memuat data terbaru. Periksa koneksi Anda.');
            return false;
        } finally {
            setLoading(false);
        }
    }

    function submitFilter(form) {
        if (!form) return;
        fetchAndSwap(buildFilterUrl(form), { pushUrl: true });
    }

    @if($tab === 'aset' && kdkmp_can('sarpras', 'can_delete'))
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    async function bulkDeleteAssets(ids, endpointUrl) {
        if (!Array.isArray(ids) || ids.length === 0) return false;
        const count = ids.length;
        let confirmed = false;

        if (window.Swal) {
            const ask = await Swal.fire({
                title: `Hapus ${count} aset terpilih?`,
                text: 'Aset yang masih memiliki riwayat Laporan Kejadian atau Log BBM otomatis dilindungi dan dilewati.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Hapus Terpilih',
                cancelButtonText: 'Batal',
            });
            confirmed = Boolean(ask.isConfirmed);
        } else {
            confirmed = window.confirm(`Hapus ${count} aset terpilih? Aset yang masih memiliki riwayat kejadian/BBM akan dilewati.`);
        }

        if (!confirmed) return false;

        try {
            const res = await fetch(endpointUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({ ids }),
            });

            const json = await res.json().catch(() => null);
            if (!res.ok || !json || !json.ok) {
                const errMsg = json?.message || `Gagal menghapus aset massal (HTTP ${res.status}).`;
                if (window.Swal) {
                    await Swal.fire({ icon: 'error', title: 'Gagal Menghapus', text: errMsg });
                } else {
                    window.showToast?.('error', errMsg);
                }
                return false;
            }

            const deletedCount = Number(json.deleted_count || 0);
            const skippedCount = Number(json.skipped_count || 0);
            const skippedItems = Array.isArray(json.skipped_items) ? json.skipped_items : [];

            if (window.Swal) {
                if (skippedCount > 0) {
                    const listHtml = skippedItems
                        .map((it) => `<li style="margin-bottom:4px;"><strong>${escapeHtml(it.kode_aset)}</strong> — ${escapeHtml(it.nama_aset)} <span style="color:#b45309;">(${escapeHtml(it.reason)})</span></li>`)
                        .join('');
                    await Swal.fire({
                        icon: deletedCount > 0 ? 'warning' : 'info',
                        title: `${deletedCount} Dihapus, ${skippedCount} Dilewati`,
                        html: `<div style="text-align:left;font-size:12px;"><p style="margin-bottom:8px;">${escapeHtml(json.message)}</p><div style="max-height:180px;overflow-y:auto;padding:8px 10px;border-radius:10px;background:#fffbeb;border:1px solid #fcd34d;"><ul style="list-style:disc;padding-left:16px;margin:0;">${listHtml}</ul></div></div>`,
                        confirmButtonColor: '#134E5E',
                    });
                } else {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Berhasil Dihapus',
                        text: `${deletedCount} aset berhasil dihapus.`,
                        confirmButtonColor: '#134E5E',
                    });
                }
            } else {
                window.showToast?.(skippedCount > 0 ? 'warning' : 'success', json.message || `${deletedCount} aset berhasil dihapus.`);
            }

            return true;
        } catch (e) {
            if (window.Swal) {
                await Swal.fire({ icon: 'error', title: 'Koneksi Bermasalah', text: 'Terjadi kesalahan jaringan saat menghapus aset massal.' });
            } else {
                window.showToast?.('error', 'Terjadi kesalahan jaringan saat menghapus aset massal.');
            }
            return false;
        }
    }
    @else
    async function bulkDeleteAssets() { return false; }
    @endif

    window.sarprasAjax = {
        fetchAndSwap,
        submitFilter,
        bulkDeleteAssets,
        refreshCurrent: (opts = {}) => fetchAndSwap(window.location.href, { pushUrl: false, ...opts }),
    };

    // Debounced live search
    document.addEventListener('input', (e) => {
        const input = e.target;
        if (!input || input.name !== 'q') return;
        const form = input.closest('form[data-sarpras-filter]');
        if (!form) return;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => submitFilter(form), 350);
    });

    // Select filter change
    document.addEventListener('change', (e) => {
        const el = e.target;
        if (!el || el.tagName !== 'SELECT') return;
        const form = el.closest('form[data-sarpras-filter]');
        if (!form) return;
        submitFilter(form);
    });

    // DateRangePicker AJAX change
    document.addEventListener('kdkmp-filter-change', (e) => {
        const form = e.target?.closest?.('form[data-sarpras-filter]');
        if (!form) return;
        submitFilter(form);
    });

    // Prevent normal GET form submit on filter bar
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form?.matches?.('form[data-sarpras-filter]')) {
            e.preventDefault();
            clearTimeout(searchTimer);
            submitFilter(form);
            return;
        }

        // AJAX Delete with SweetAlert2-style confirmation
        if (form?.matches?.('form[data-sarpras-delete-confirm]')) {
            e.preventDefault();
            if (form.dataset.deleting === '1') return;
            const confirmMsg = form.dataset.sarprasDeleteConfirm || 'Yakin ingin menghapus data ini?';
            const confirmTitle = form.dataset.confirmTitle || 'Konfirmasi Hapus';

            window.dispatchEvent(new CustomEvent('kdkmp-confirm', {
                detail: {
                    title: confirmTitle,
                    message: confirmMsg,
                    type: 'warning',
                    confirmText: 'Ya, Hapus',
                    onConfirm: async () => {
                        form.dataset.deleting = '1';
                        const partialZone = form.closest('[data-kdkmp-partial-zone]');
                        const zoneId = partialZone?.dataset?.kdkmpPartialZone || '';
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
                                    await fetchAndSwap(window.location.href, { pushUrl: false });
                                    window.showToast?.('success', json.message || 'Data berhasil dihapus.');
                                }
                            } else {
                                window.showToast?.('error', json?.message || `Gagal menghapus data (HTTP ${res.status}).`, 'Tidak Dapat Dihapus');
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

    // Reset filter button & AJAX pagination links
    document.addEventListener('click', (e) => {
        const resetLink = e.target.closest('a[data-sarpras-reset]');
        if (resetLink) {
            const form = resetLink.closest('form[data-sarpras-filter]');
            if (form) {
                e.preventDefault();
                clearTimeout(searchTimer);
                form.querySelectorAll('input[name="q"]').forEach((i) => { i.value = ''; });
                form.querySelectorAll('select').forEach((s) => { s.value = ''; });
                const startDef = resetLink.dataset.resetStart || '';
                const endDef = resetLink.dataset.resetEnd || '';
                window.dispatchEvent(new CustomEvent('kdkmp-daterange-set', {
                    detail: { form, start: startDef, end: endDef },
                }));
                fetchAndSwap(resetLink.href, { pushUrl: true });
                return;
            }
        }

        const pageLink = e.target.closest('[data-sarpras-root] [data-sarpras-swap="table"] nav a[href]');
        if (pageLink) {
            e.preventDefault();
            fetchAndSwap(pageLink.href, { pushUrl: true, scrollTopTable: true });
        }
    });
})();
</script>
@endpush

<div
    data-kdkmp-partial-zone="qc-gudang-retur"
    data-retur-root
    x-data="{
        returModal: false,
        waOpen: false,
        pdfOpen: false,
        pdfData: {},
        pdfIncludeReallocated: true,
        waTemplates: @js($waReturTemplates->map(fn($t) => ['id'=>$t->id, 'nama'=>$t->nama, 'isi'=>$t->isi_template])),
        selectedTpl: '{{ $waReturTemplates->first()?->id ?? '' }}',
        waData: {},
        waIncludeReallocated: true,
        waPreview: '',
        waPhone: '',
        reallocOpen: false,
        reallocLoading: false,
        reallocError: '',
        reallocData: {},
        reallocQty: '',
        reallocAlasan: '',
        historyOpen: false,
        historyData: {},
        historyCancelBusyId: null,
        tableLoading: false,
        searchTimer: null,
        activeAbort: null,
        openWa(data) {
            this.waData = data;
            this.waPhone = (data.supplier_wa || '').replace(/[^0-9]/g, '');
            this.waIncludeReallocated = Number(data.qty_dialihkan || 0) > 0;
            this.renderWa();
            this.waOpen = true;
        },
        openPdfModal(data) {
            if (Number(data.qty_dialihkan || 0) <= 0) {
                window.open(data.pdf_url + '?include_reallocated=0', '_blank');
                return;
            }
            this.pdfData = data;
            this.pdfIncludeReallocated = true;
            this.pdfOpen = true;
        },
        confirmOpenPdf() {
            const url = (this.pdfData.pdf_url || '') + '?include_reallocated=' + (this.pdfIncludeReallocated ? '1' : '0');
            window.open(url, '_blank');
            this.pdfOpen = false;
        },
        renderWa() {
            const tpl = this.waTemplates.find(t => String(t.id) === String(this.selectedTpl)) || this.waTemplates[0];
            if (!tpl) { this.waPreview = ''; return; }
            const hasRealloc = Number(this.waData.qty_dialihkan || 0) > 0;
            const unit = this.waData.unit_name ? (' ' + this.waData.unit_name) : '';
            let daftarBarang = this.waData.daftar_barang_clean || this.waData.daftar_barang || '-';
            if (this.waIncludeReallocated && hasRealloc) {
                daftarBarang = this.waData.daftar_barang_with_realloc || daftarBarang;
            }
            let txt = tpl.isi;
            Object.entries({
                '{NAMA_KDKMP}': @js(kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan')),
                '{ALAMAT_KDKMP}': @js(kdkmp_alamat_lengkap() ?: kdkmp_setting('alamat_gerai', '-')),
                '{TELEPON_WA}': @js(kdkmp_setting('telepon_wa', '-')),
                '{NO_RETUR}': this.waData.no_retur || '-',
                '{TANGGAL}': this.waData.tanggal || '-',
                '{PENYALUR}': this.waData.penyalur || '-',
                '{NO_DO}': this.waData.no_do || '-',
                '{DAFTAR_BARANG}': daftarBarang,
                '{ALASAN_RETUR}': this.waData.alasan || '-',
                '{JUMLAH_FOTO}': String(this.waData.jumlah_foto || 0),
                '{NAMA_APLIKASI}': @js(kdkmp_setting('app_name', config('app.name', 'KDKMP Monitoring'))),
                '{VERSI_APLIKASI}': @js('v'.kdkmp_app_version()),
                '{APLIKASI_BRANDING}': @js(kdkmp_app_branding()),
            }).forEach(([k, v]) => { txt = txt.split(k).join(v); });
            if (this.waIncludeReallocated && hasRealloc) {
                txt += '\n\n*Catatan Pengalihan Stok:*\n'
                    + 'Qty Retur Awal: ' + this.waData.qty_awal_fmt + unit
                    + '\nDialihkan ke Stok Jual: ' + this.waData.qty_dialihkan_fmt + unit
                    + '\nSisa Menunggu Dijemput: *' + this.waData.sisa_retur_fmt + unit + '*';
            }
            this.waPreview = txt;
        },
        openRealloc(data) {
            this.reallocError = '';
            this.reallocData = data;
            this.reallocQty = '';
            this.reallocAlasan = '';
            this.reallocOpen = true;
        },
        async submitRealloc() {
            if (this.reallocLoading) return;
            this.reallocError = '';
            const qtyNum = parseFloat(this.reallocQty);
            if (!qtyNum || qtyNum <= 0) {
                this.reallocError = 'Masukkan jumlah (qty) pengalihan yang valid.';
                return;
            }
            if (qtyNum > Number(this.reallocData.sisa_retur || 0) + 0.0001) {
                this.reallocError = 'Qty melebihi sisa klaim retur (' + (this.reallocData.sisa_retur_fmt || '0') + ').';
                return;
            }
            if (!String(this.reallocAlasan || '').trim()) {
                this.reallocError = 'Alasan pengalihan ke stok jual wajib diisi.';
                return;
            }
            this.reallocLoading = true;
            try {
                const res = await fetch(this.reallocData.reallocate_url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Kdkmp-Modal-Ajax': '1',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                    body: JSON.stringify({ qty: qtyNum, alasan: this.reallocAlasan }),
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.ok) {
                    const firstErr = json?.errors ? Object.values(json.errors).flat()[0] : null;
                    this.reallocError = firstErr || json?.message || 'Gagal mengalihkan retur ke stok jual.';
                    return;
                }
                this.reallocOpen = false;
                await this.refreshTableAjax(window.location.href, false);
                window.showToast?.('success', json.message || 'Retur berhasil dialihkan ke stok jual.');
            } catch (e) {
                this.reallocError = 'Terjadi kesalahan jaringan saat memproses pengalihan.';
            } finally {
                this.reallocLoading = false;
            }
        },
        openHistory(data) {
            this.historyData = data;
            this.historyOpen = true;
        },
        async confirmCancelRealloc(log) {
            if (!log || log.status !== 'aktif' || this.historyCancelBusyId) return;
            let cancelReason = '';
            if (window.Swal) {
                const ask = await Swal.fire({
                    title: 'Batal Alih ke Stok Jual?',
                    html: '<div style=font-size:12px;text-align:left;>Batalkan pengalihan <strong>' + log.qty_fmt + ' ' + (this.historyData.unit_name || '') + '</strong> (Batch <code>' + (log.batch_code || '-') + '</code>)?<br><span style=color:#64748b;>Sistem akan mengecek terlebih dahulu apakah stok Ex-Retur sudah terjual di POS.</span></div>',
                    input: 'text',
                    inputLabel: 'Alasan pembatalan (opsional)',
                    inputPlaceholder: 'Mis. Salah input jumlah pengalihan',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Batal Alih',
                    cancelButtonText: 'Tutup',
                });
                if (!ask.isConfirmed) return;
                cancelReason = String(ask.value || '').trim();
            } else if (!confirm('Batalkan pengalihan ' + log.qty_fmt + ' ke stok jual?')) {
                return;
            }
            this.historyCancelBusyId = log.id;
            try {
                const res = await fetch(log.cancel_url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Kdkmp-Modal-Ajax': '1',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                    body: JSON.stringify({ cancel_reason: cancelReason }),
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.ok) {
                    const errMsg = json?.message || 'Tidak dapat membatalkan pengalihan.';
                    if (window.Swal) {
                        await Swal.fire({ icon: 'error', title: 'Batal Alih Ditolak', text: errMsg, confirmButtonColor: '#134E5E' });
                    } else {
                        window.showToast?.('error', errMsg);
                    }
                    return;
                }
                this.historyOpen = false;
                await this.refreshTableAjax(window.location.href, false);
                if (window.Swal) {
                    await Swal.fire({ icon: 'success', title: 'Berhasil Dibatalkan', text: json.message, confirmButtonColor: '#134E5E' });
                } else {
                    window.showToast?.('success', json.message);
                }
            } catch (e) {
                if (window.Swal) {
                    await Swal.fire({ icon: 'error', title: 'Koneksi Bermasalah', text: 'Gagal menghubungi server.' });
                } else {
                    window.showToast?.('error', 'Gagal menghubungi server.');
                }
            } finally {
                this.historyCancelBusyId = null;
            }
        },
        buildReturFilterUrl() {
            const form = this.$refs.filterForm;
            const url = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
            const fd = new FormData(form);
            for (const [k, v] of fd.entries()) {
                const sv = String(v ?? '').trim();
                if (sv !== '') url.searchParams.set(k, sv);
                else url.searchParams.delete(k);
            }
            url.searchParams.delete('page');
            return url.toString();
        },
        onReturSearchInput() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => this.refreshTableAjax(this.buildReturFilterUrl(), true), 350);
        },
        onReturFilterChange() {
            clearTimeout(this.searchTimer);
            this.refreshTableAjax(this.buildReturFilterUrl(), true);
        },
        async refreshTableAjax(urlString, pushUrl = true) {
            if (this.activeAbort) this.activeAbort.abort();
            this.activeAbort = new AbortController();
            this.tableLoading = true;
            try {
                const res = await fetch(urlString, {
                    method: 'GET',
                    credentials: 'same-origin',
                    signal: this.activeAbort.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                });
                if (!res.ok) { window.location.href = urlString; return; }
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextArea = doc.querySelector('[data-retur-table-swap]');
                const curArea = this.$el.querySelector('[data-retur-table-swap]');
                if (curArea && nextArea) {
                    window.Alpine?.destroyTree?.(curArea);
                    curArea.innerHTML = nextArea.innerHTML;
                    window.Alpine?.initTree?.(curArea);
                }
                if (pushUrl) window.history.replaceState(null, '', urlString);
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                window.showToast?.('error', 'Gagal memuat ulang data retur.');
            } finally {
                this.tableLoading = false;
            }
        },
        handleTableClick(e) {
            const pageLink = e.target.closest('nav a[href], th a[href]');
            if (pageLink) {
                e.preventDefault();
                this.refreshTableAjax(pageLink.href, true);
            }
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Manajemen Retur Barang</h1>
            <p class="text-xs text-slate-500">Antrean retur otomatis dari QC Droping &amp; input retur mandiri, alih ke stok jual (Ex-Retur QC), klaim WA &amp; Berita Acara PDF A4.</p>
        </div>
        @if(kdkmp_can('qc_gudang', 'can_create'))
            <button type="button" @click="returModal=true" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer shrink-0">+ Input Retur Mandiri</button>
        @endif
    </div>

    <form x-ref="filterForm" method="GET" action="{{ route('qc.index') }}" @submit.prevent="onReturFilterChange()" class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
        <input type="hidden" name="tab" value="retur">
        <div class="sm:col-span-8 relative">
            <input type="text" name="q" value="{{ request('q') }}" @input="onReturSearchInput()" placeholder="Cari No. Retur, produk, penyalur, atau alasan..."
                   class="w-full rounded-xl border border-slate-200 bg-white pl-3.5 pr-8 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
            <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
        </div>
        <select name="status" @change="onReturFilterChange()" class="sm:col-span-4 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
            <option value="">Semua Status</option>
            <option value="menunggu" @selected(request('status') === 'menunggu')>Menunggu Penjemputan</option>
            <option value="dialihkan_sebagian" @selected(request('status') === 'dialihkan_sebagian')>Dialihkan Sebagian</option>
            <option value="dialihkan_penuh" @selected(request('status') === 'dialihkan_penuh')>Dialihkan ke Stok Jual / Selesai</option>
            <option value="selesai" @selected(request('status') === 'selesai')>Selesai (Supplier)</option>
        </select>
    </form>

    <div class="relative">
        <div x-show="tableLoading" x-cloak class="absolute inset-0 z-20 flex items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
            <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                Memuat data...
            </div>
        </div>

        <div data-retur-table-swap @click="handleTableClick($event)" :class="tableLoading ? 'opacity-55 pointer-events-none' : ''" class="space-y-3 transition-opacity duration-150">
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs simkop-table">
                    <thead>
                        <tr>
                            <x-sort-th column="no_retur" label="No. Retur" />
                            <x-sort-th column="tanggal_retur" label="Tanggal" />
                            <th class="px-3 py-3 text-left">Penyalur &amp; Produk</th>
                            <x-sort-th column="qty" label="Retur / Dialihkan / Sisa" />
                            <th class="px-3 py-3 text-left">Alasan</th>
                            <x-sort-th column="status" label="Status" />
                            <th class="px-3 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($returns as $r)
                            @php
                                $fmtQ = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
                                $qtyAwal = (float) $r->qty;
                                $qtyDialihkan = (float) ($r->qty_dialihkan_jual ?? 0);
                                $sisaRetur = $r->sisaRetur();
                                $unitName = $r->product?->unit?->nama ?? '';
                                $activeLogsCount = $r->reallocationLogs->where('status', 'aktif')->count();
                                $allLogsCount = $r->reallocationLogs->count();
                                $hppPreview = (float) ($r->getAttribute('hpp_satuan_preview') ?? ($r->product?->harga_beli ?? 0));
                                $hargaJualPos = (float) ($r->product?->harga_jual ?? 0);

                                $statusClass = match ($r->status) {
                                    'selesai' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'dialihkan_penuh' => 'bg-indigo-50 text-indigo-800 border-indigo-200',
                                    'dialihkan_sebagian' => 'bg-sky-50 text-sky-800 border-sky-200',
                                    default => 'bg-amber-50 text-amber-800 border-amber-200',
                                };

                                $waPayload = [
                                    'no_retur' => $r->no_retur,
                                    'tanggal' => format_tanggal_id($r->tanggal_retur),
                                    'penyalur' => $r->supplier?->nama ?? '-',
                                    'supplier_wa' => $r->supplier?->no_whatsapp ?? '',
                                    'no_do' => $r->stb?->no_do ?: '-',
                                    'unit_name' => $unitName,
                                    'qty_awal' => $qtyAwal,
                                    'qty_awal_fmt' => $fmtQ($qtyAwal),
                                    'qty_dialihkan' => $qtyDialihkan,
                                    'qty_dialihkan_fmt' => $fmtQ($qtyDialihkan),
                                    'sisa_retur' => $sisaRetur,
                                    'sisa_retur_fmt' => $fmtQ($sisaRetur),
                                    'daftar_barang_clean' => "• {$r->product?->nama}: {$fmtQ($sisaRetur)} {$unitName}",
                                    'daftar_barang_with_realloc' => "• {$r->product?->nama}: Sisa Klaim {$fmtQ($sisaRetur)} {$unitName} (Retur Awal: {$fmtQ($qtyAwal)}, Dialihkan ke Stok Jual: {$fmtQ($qtyDialihkan)})",
                                    'daftar_barang' => "• {$r->product?->nama}: {$fmtQ($sisaRetur)} {$unitName}",
                                    'alasan' => $r->alasan,
                                    'jumlah_foto' => count($r->photos ?? []),
                                ];

                                $pdfPayload = [
                                    'no_retur' => $r->no_retur,
                                    'pdf_url' => route('qc.retur.pdf', $r),
                                    'qty_awal_fmt' => $fmtQ($qtyAwal),
                                    'qty_dialihkan' => $qtyDialihkan,
                                    'qty_dialihkan_fmt' => $fmtQ($qtyDialihkan),
                                    'sisa_retur_fmt' => $fmtQ($sisaRetur),
                                    'unit_name' => $unitName,
                                ];

                                $reallocPayload = [
                                    'id' => $r->id,
                                    'no_retur' => $r->no_retur,
                                    'product_name' => $r->product?->nama ?? '-',
                                    'unit_name' => $unitName,
                                    'qty_awal_fmt' => $fmtQ($qtyAwal),
                                    'qty_dialihkan_fmt' => $fmtQ($qtyDialihkan),
                                    'sisa_retur' => $sisaRetur,
                                    'sisa_retur_fmt' => $fmtQ($sisaRetur),
                                    'hpp_fmt' => rupiah($hppPreview),
                                    'harga_jual_fmt' => rupiah($hargaJualPos),
                                    'reallocate_url' => route('qc.retur.reallocate', $r),
                                ];

                                $historyPayload = [
                                    'no_retur' => $r->no_retur,
                                    'product_name' => $r->product?->nama ?? '-',
                                    'unit_name' => $unitName,
                                    'qty_awal_fmt' => $fmtQ($qtyAwal),
                                    'qty_dialihkan_fmt' => $fmtQ($qtyDialihkan),
                                    'sisa_retur_fmt' => $fmtQ($sisaRetur),
                                    'logs' => $r->reallocationLogs->map(fn ($lg) => [
                                        'id' => $lg->id,
                                        'status' => $lg->status,
                                        'qty_fmt' => $fmtQ($lg->qty),
                                        'hpp_fmt' => rupiah($lg->hpp_satuan),
                                        'harga_jual_fmt' => rupiah($lg->harga_jual_pos),
                                        'batch_code' => $lg->stockBatch?->kode_batch ?? '-',
                                        'batch_sisa_fmt' => $fmtQ($lg->stockBatch?->qty_sisa ?? 0),
                                        'alasan' => $lg->alasan,
                                        'creator_name' => $lg->creator?->name ?? '-',
                                        'created_at_label' => format_tanggal_id($lg->created_at, true),
                                        'canceller_name' => $lg->canceller?->name ?? '-',
                                        'cancelled_at_label' => $lg->cancelled_at ? format_tanggal_id($lg->cancelled_at, true) : '-',
                                        'cancel_reason' => $lg->cancel_reason ?: '',
                                        'cancel_url' => route('qc.retur.reallocate.cancel', $lg),
                                    ])->values()->all(),
                                ];
                            @endphp
                            <tr>
                                <td class="px-3 py-2.5 font-mono font-bold text-[#134E5E] whitespace-nowrap">{{ $r->no_retur }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap">{{ format_tanggal_id($r->tanggal_retur, true) }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="font-bold text-slate-800">{{ $r->product?->nama }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $r->supplier?->nama }}</div>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <div class="text-[10.5px] text-slate-500">Retur Awal: <span class="font-semibold text-slate-700">{{ $fmtQ($qtyAwal) }}</span> {{ $unitName }}</div>
                                    @if($qtyDialihkan > 0)
                                        <div class="mt-0.5">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-indigo-50 border border-indigo-200 text-indigo-800 text-[10px] font-bold">
                                                ↗️ Dialihkan: {{ $fmtQ($qtyDialihkan) }}
                                            </span>
                                        </div>
                                    @endif
                                    <div class="mt-0.5 text-xs font-extrabold text-[#134E5E]">
                                        Sisa Klaim: {{ $fmtQ($sisaRetur) }} {{ $unitName }}
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 max-w-xs">{{ $r->alasan }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $statusClass }}">
                                        {{ $r->statusLabel() }}
                                    </span>
                                    @if($r->status === 'selesai' && $r->jenis_penyelesaian)
                                        <div class="text-[10px] text-emerald-700 mt-0.5">{{ $r->jenis_penyelesaian }}</div>
                                    @endif
                                </td>
                                <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center justify-center gap-1">
                                        @if(kdkmp_can('qc_gudang', 'can_edit') && $r->canBeReallocated())
                                            <button type="button" @click='openRealloc(@json($reallocPayload))'
                                                    title="Alihkan sebagian/seluruh retur ke Stok Jual"
                                                    class="px-2 h-7 inline-flex items-center gap-1 rounded-lg bg-indigo-50 hover:bg-indigo-600 border border-indigo-200 text-indigo-800 hover:text-white text-[10px] font-extrabold transition cursor-pointer">
                                                ↗️ Alihkan
                                            </button>
                                        @elseif($allLogsCount > 0)
                                            <button type="button" @click='openHistory(@json($historyPayload))'
                                                    title="Riwayat Pengalihan & Batal Alih"
                                                    class="px-2 h-7 inline-flex items-center gap-1 rounded-lg bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-700 text-[10px] font-bold transition cursor-pointer">
                                                Riwayat ({{ $activeLogsCount }})
                                            </button>
                                        @endif
                                        <button type="button" @click='openWa(@json($waPayload))' title="Kirim Info Retur via WA" aria-label="Kirim Info Retur via WA" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white transition cursor-pointer"><x-action-icon name="wa" /></button>
                                        <button type="button" @click='openPdfModal(@json($pdfPayload))' title="Cetak Berita Acara PDF" aria-label="Cetak Berita Acara PDF" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition cursor-pointer"><x-action-icon name="pdf" /></button>
                                        @if((kdkmp_can('qc_gudang', 'can_edit') && $r->canBeReallocated() && $allLogsCount > 0) || !in_array($r->status, ['selesai', 'dialihkan_penuh'], true))
                                            <x-action-menu width="w-56">
                                                @if(kdkmp_can('qc_gudang', 'can_edit') && $r->canBeReallocated() && $allLogsCount > 0)
                                                    <button type="button" @click='openHistory(@json($historyPayload))' class="w-full px-3 py-2 flex items-center gap-2 hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer">
                                                        <span>🕘</span> Riwayat Alih ({{ $activeLogsCount }})
                                                    </button>
                                                @endif
                                                @if(!in_array($r->status, ['selesai', 'dialihkan_penuh'], true))
                                                    <form action="{{ route('qc.retur.resolve', $r) }}" method="POST" class="px-3 py-2 space-y-1.5" data-confirm="Selesaikan sisa retur {{ $r->no_retur }} ({{ $fmtQ($sisaRetur) }} {{ $unitName }})?">
                                                        @csrf
                                                        <div class="text-[10px] font-bold text-slate-500 uppercase">Selesaikan Sisa Retur</div>
                                                        <select name="jenis_penyelesaian" data-keep-open class="w-full rounded-lg border border-slate-300 text-[11px] px-2 py-1 bg-white">
                                                            <option value="Ganti Barang Baru">Ganti Barang Baru</option>
                                                            <option value="Potong Tagihan">Potong Tagihan</option>
                                                        </select>
                                                        <button type="submit" class="w-full py-1.5 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-[11px] font-bold cursor-pointer">
                                                            ✓ Selesaikan Retur
                                                        </button>
                                                    </form>
                                                @endif
                                            </x-action-menu>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-slate-400">Tidak ada data retur barang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $returns->links('vendor.pagination.simkopdes') }}
        </div>
    </div>

    <!-- Modal Input Retur Mandiri -->
    <div x-show="returModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="returModal=false" class="bg-white rounded-3xl max-w-xl w-full p-6 my-8">
            <h3 class="font-extrabold text-base text-[#134E5E] mb-4">Input Retur Barang Mandiri</h3>
            <form action="{{ route('qc.retur.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold mb-1">Penyalur / Agen *</label>
                    <select name="supplier_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Produk *</label>
                        <select name="product_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            @foreach($allProducts as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Qty Retur *</label>
                        <input type="number" step="0.01" min="0.01" name="qty" value="1" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Alasan Kerusakan / Retur *</label>
                    <textarea name="alasan" rows="2" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                </div>
                <x-photo-uploader name="photos" :max-files="5" label="Foto Bukti Kerusakan (Maks. 5)" />
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="returModal=false" class="px-4 py-2 rounded-xl border text-xs cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Simpan Retur</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Alihkan Retur ke Stok Jual -->
    <div x-show="reallocOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="reallocOpen=false" class="bg-white rounded-3xl max-w-lg w-full p-5 sm:p-6 my-8 space-y-4 text-xs">
            <div class="flex items-start justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-indigo-900">↗️ Alihkan Retur ke Stok Jual</h3>
                    <p class="text-[11px] text-slate-500 mt-0.5" x-text="(reallocData.no_retur || '') + ' • ' + (reallocData.product_name || '')"></p>
                </div>
                <button type="button" @click="reallocOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                <div>
                    <div class="text-[10px] text-slate-500">Retur Awal</div>
                    <div class="font-bold text-slate-800" x-text="(reallocData.qty_awal_fmt || '0') + ' ' + (reallocData.unit_name || '')"></div>
                </div>
                <div>
                    <div class="text-[10px] text-slate-500">Sudah Dialihkan</div>
                    <div class="font-bold text-indigo-800" x-text="(reallocData.qty_dialihkan_fmt || '0') + ' ' + (reallocData.unit_name || '')"></div>
                </div>
                <div>
                    <div class="text-[10px] text-slate-500">Sisa Klaim</div>
                    <div class="font-extrabold text-[#134E5E]" x-text="(reallocData.sisa_retur_fmt || '0') + ' ' + (reallocData.unit_name || '')"></div>
                </div>
                <div>
                    <div class="text-[10px] text-slate-500">HPP Asal (Snapshot)</div>
                    <div class="font-bold text-slate-800" x-text="reallocData.hpp_fmt || 'Rp 0'"></div>
                </div>
                <div class="col-span-1 sm:col-span-2">
                    <div class="text-[10px] text-slate-500">Harga Jual POS (Read-Only Master)</div>
                    <div class="font-extrabold text-emerald-700" x-text="reallocData.harga_jual_fmt || 'Rp 0'"></div>
                </div>
            </div>

            <div x-show="reallocError" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-rose-700 font-semibold" x-text="reallocError"></div>

            <form @submit.prevent="submitRealloc()" class="space-y-3">
                <div>
                    <label class="block font-bold mb-1">Qty Dialihkan ke Stok Jual * <span class="text-slate-400 font-normal" x-text="'(Maks. ' + (reallocData.sisa_retur_fmt || '0') + ')'"></span></label>
                    <input type="number" step="0.01" min="0.01" :max="reallocData.sisa_retur" x-model="reallocQty" required placeholder="Mis. 3"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                </div>
                <div>
                    <label class="block font-bold mb-1">Alasan / Catatan Pengalihan *</label>
                    <textarea x-model="reallocAlasan" rows="2" required placeholder="Mis. Dijual kondisi berkutu atas permintaan pembeli / diskon etalase"
                              class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 px-3 py-2 text-[11px] text-indigo-900">
                    Stok akan masuk sebagai batch <strong>Ex-Retur QC</strong> dan langsung menambah <strong>Stok Jual (POS)</strong> tanpa menimpa <strong>Qty Retur Awal</strong>.
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="reallocOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" :disabled="reallocLoading" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold cursor-pointer disabled:opacity-50">
                        <span x-show="!reallocLoading">Simpan Pengalihan</span>
                        <span x-show="reallocLoading" x-cloak>Menyimpan...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Riwayat Pengalihan & Batal Alih -->
    <div x-show="historyOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="historyOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-6 my-8 max-h-[90vh] overflow-y-auto space-y-4 text-xs">
            <div class="flex items-start justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]">Riwayat Pengalihan ke Stok Jual</h3>
                    <p class="text-[11px] text-slate-500" x-text="(historyData.no_retur || '') + ' • ' + (historyData.product_name || '') + ' (Awal: ' + (historyData.qty_awal_fmt || '0') + ' | Dialihkan: ' + (historyData.qty_dialihkan_fmt || '0') + ' | Sisa: ' + (historyData.sisa_retur_fmt || '0') + ')'"></p>
                </div>
                <button type="button" @click="historyOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>

            <div class="space-y-2.5">
                <template x-for="lg in (historyData.logs || [])" :key="'hlg-' + lg.id">
                    <div class="p-3.5 rounded-2xl border space-y-1.5" :class="lg.status === 'aktif' ? 'border-indigo-200 bg-indigo-50/40' : 'border-slate-200 bg-slate-50 opacity-80'">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase" :class="lg.status === 'aktif' ? 'bg-indigo-600 text-white' : 'bg-slate-300 text-slate-700'" x-text="lg.status"></span>
                                <span class="font-mono font-bold text-[#134E5E]" x-text="lg.batch_code"></span>
                                <span class="font-extrabold text-slate-800" x-text="lg.qty_fmt + ' ' + (historyData.unit_name || '')"></span>
                            </div>
                            @if(kdkmp_can('qc_gudang', 'can_edit'))
                                <button type="button"
                                        x-show="lg.status === 'aktif'"
                                        @click="confirmCancelRealloc(lg)"
                                        :disabled="historyCancelBusyId === lg.id"
                                        class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-600 border border-rose-200 text-rose-700 hover:text-white text-[10px] font-bold cursor-pointer disabled:opacity-50 transition">
                                    ↩ Batal Alih
                                </button>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-700">Alasan: <strong x-text="lg.alasan"></strong></div>
                        <div class="text-[10.5px] text-slate-500 flex flex-wrap gap-x-3 gap-y-0.5">
                            <span>HPP: <strong x-text="lg.hpp_fmt"></strong></span>
                            <span>Harga POS: <strong x-text="lg.harga_jual_fmt"></strong></span>
                            <span>Oleh: <strong x-text="lg.creator_name"></strong> (<span x-text="lg.created_at_label"></span>)</span>
                        </div>
                        <div x-show="lg.status === 'dibatalkan'" class="text-[10.5px] text-rose-700 bg-rose-50/70 rounded-lg px-2 py-1 border border-rose-100">
                            Dibatalkan oleh <strong x-text="lg.canceller_name"></strong> pada <span x-text="lg.cancelled_at_label"></span> — <span x-text="lg.cancel_reason || '-'"></span>
                        </div>
                    </div>
                </template>
            </div>

            <div class="flex justify-end pt-2 border-t border-slate-100">
                <button type="button" @click="historyOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Opsi Cetak PDF Retur -->
    <div x-show="pdfOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="pdfOpen=false" class="bg-white rounded-3xl max-w-md w-full p-6 space-y-4 text-xs">
            <h3 class="font-extrabold text-base text-[#134E5E]">Cetak PDF Berita Acara Retur</h3>
            <div class="rounded-2xl bg-slate-50 border border-slate-200 p-3 space-y-1">
                <div class="font-mono font-bold text-[#134E5E]" x-text="pdfData.no_retur"></div>
                <div class="text-slate-600" x-text="'Retur Awal: ' + (pdfData.qty_awal_fmt || '0') + ' | Dialihkan: ' + (pdfData.qty_dialihkan_fmt || '0') + ' | Sisa Klaim: ' + (pdfData.sisa_retur_fmt || '0') + ' ' + (pdfData.unit_name || '')"></div>
            </div>
            <label class="flex items-start gap-2.5 p-3 rounded-2xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                <input type="checkbox" x-model="pdfIncludeReallocated" class="mt-0.5 rounded border-slate-300 text-[#134E5E]">
                <div>
                    <div class="font-bold text-slate-800">Tampilkan catatan barang yang telah dialihkan ke stok jual</div>
                    <div class="text-[10.5px] text-slate-500">Jika tidak dicentang, PDF hanya menampilkan sisa klaim bersih tanpa catatan pengalihan.</div>
                </div>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" @click="pdfOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                <button type="button" @click="confirmOpenPdf()" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">🖨️ Buka PDF A4</button>
            </div>
        </div>
    </div>

    <!-- Modal WA Klaim Retur -->
    <div x-show="waOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="waOpen=false" class="bg-white rounded-3xl max-w-lg w-full p-6 space-y-3 text-xs">
            <h3 class="font-extrabold text-base text-[#134E5E]">Resume WA Klaim Retur</h3>
            <label x-show="Number(waData.qty_dialihkan || 0) > 0" class="flex items-start gap-2.5 p-2.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                <input type="checkbox" x-model="waIncludeReallocated" @change="renderWa()" class="mt-0.5 rounded border-slate-300 text-[#134E5E]">
                <div>
                    <div class="font-bold text-slate-800">Tampilkan catatan barang yang telah dialihkan ke stok jual</div>
                    <div class="text-[10px] text-slate-500">Menyertakan rincian Retur Awal, Dialihkan, dan Sisa Menunggu Dijemput.</div>
                </div>
            </label>
            <textarea x-model="waPreview" rows="9" class="w-full rounded-xl border border-emerald-200 bg-emerald-50/40 p-3 text-xs"></textarea>
            <div class="flex justify-end gap-2">
                <button type="button" @click="waOpen=false" class="px-3 py-2 rounded-xl border text-xs cursor-pointer">Tutup</button>
                <button type="button" @click="navigator.clipboard.writeText(waPreview); window.showToast('success','Disalin!')" class="px-4 py-2 rounded-xl border text-xs font-bold cursor-pointer">Salin</button>
                <button type="button" @click="window.open((waPhone ? 'https://wa.me/' + waPhone : 'https://wa.me/') + '?text=' + encodeURIComponent(waPreview), '_blank')" class="px-4 py-2 rounded-xl bg-[#16A34A] text-white text-xs font-bold cursor-pointer">Kirim WA</button>
            </div>
        </div>
    </div>
</div>

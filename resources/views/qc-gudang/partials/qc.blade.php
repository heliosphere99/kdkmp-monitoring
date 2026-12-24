<div data-kdkmp-partial-zone="qc-gudang-qc">
<div
    x-data="{
        qcModalOpen: false,
        formDirty: false,
        activeStb: { id: null, no_stb: '', no_do: '', no_po: '', supplier: '', tanggal_terima: '', submit_url: '', catatan: '', items: [] },
        qcShareMap: @js($qcSharePayloads ?? []),
        updateQcShareState(share) {
            if (!share || share.type !== 'qc' || !share.stb_id) return;
            this.qcShareMap = { ...this.qcShareMap, [String(share.stb_id)]: share };
        },
        openQcModal(payload) {
            this.activeStb = {
                id: payload.id,
                no_stb: payload.no_stb || '',
                no_do: payload.no_do || '-',
                no_po: payload.no_po || '-',
                supplier: payload.supplier || '-',
                tanggal_terima: payload.tanggal_terima || '-',
                submit_url: payload.submit_url || '',
                catatan: '',
                items: (payload.items || []).map(it => ({
                    ...it,
                    qty_diterima: this.roundQty(Math.max(0, this.parseSafeQty(it.qty_diterima))),
                    qty_baik: this.roundQty(Math.max(0, this.parseSafeQty(it.qty_baik))),
                    qty_rusak: this.roundQty(Math.max(0, this.parseSafeQty(it.qty_rusak))),
                })),
            };
            this.formDirty = false;
            this.qcModalOpen = true;
        },
        parseSafeQty(val) {
            if (val === '' || val === null || val === undefined) return 0;
            const n = Number(String(val).replace(',', '.'));
            return Number.isFinite(n) ? n : 0;
        },
        roundQty(val) {
            return Math.round(Number(val || 0) * 100) / 100;
        },
        syncFromRusak(it, el) {
            const rawVal = el ? el.value : it.qty_rusak;
            const total = this.roundQty(Math.max(0, this.parseSafeQty(it.qty_diterima)));
            if (rawVal === '' || rawVal === null || rawVal === undefined) {
                it.qty_rusak = '';
                it.qty_baik = total;
                this.formDirty = true;
                return;
            }
            let rusak = this.parseSafeQty(rawVal);
            const clamped = rusak < 0 || rusak > total;
            if (rusak < 0) rusak = 0;
            if (rusak > total) rusak = total;
            rusak = this.roundQty(rusak);
            const baik = this.roundQty(Math.max(0, total - rusak));
            it.qty_rusak = rusak;
            it.qty_baik = baik;
            if (clamped && el) el.value = String(rusak);
            this.formDirty = true;
        },
        syncFromBaik(it, el) {
            const rawVal = el ? el.value : it.qty_baik;
            const total = this.roundQty(Math.max(0, this.parseSafeQty(it.qty_diterima)));
            if (rawVal === '' || rawVal === null || rawVal === undefined) {
                it.qty_baik = '';
                it.qty_rusak = total;
                this.formDirty = true;
                return;
            }
            let baik = this.parseSafeQty(rawVal);
            const clamped = baik < 0 || baik > total;
            if (baik < 0) baik = 0;
            if (baik > total) baik = total;
            baik = this.roundQty(baik);
            const rusak = this.roundQty(Math.max(0, total - baik));
            it.qty_baik = baik;
            it.qty_rusak = rusak;
            if (clamped && el) el.value = String(baik);
            this.formDirty = true;
        },
        normalizePairOnBlur(it, field) {
            const total = this.roundQty(Math.max(0, this.parseSafeQty(it.qty_diterima)));
            if (field === 'rusak') {
                const val = it.qty_rusak === '' ? 0 : this.parseSafeQty(it.qty_rusak);
                const clamped = this.roundQty(Math.min(total, Math.max(0, val)));
                it.qty_rusak = clamped;
                it.qty_baik = this.roundQty(Math.max(0, total - clamped));
            } else {
                const val = it.qty_baik === '' ? total : this.parseSafeQty(it.qty_baik);
                const clamped = this.roundQty(Math.min(total, Math.max(0, val)));
                it.qty_baik = clamped;
                it.qty_rusak = this.roundQty(Math.max(0, total - clamped));
            }
        },
        closeModalDirectly() {
            this.qcModalOpen = false;
            this.formDirty = false;
        },
        attemptCloseModal() {
            if (!this.qcModalOpen) return;
            if (!this.formDirty) {
                this.closeModalDirectly();
                return;
            }
            if (window.Swal) {
                Swal.fire({
                    title: 'Tutup form pemeriksaan QC?',
                    text: 'Perubahan jumlah baik/rusak atau catatan yang belum disimpan akan hilang.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Tutup',
                    cancelButtonText: 'Lanjut Mengisi',
                }).then(res => {
                    if (res.isConfirmed) {
                        this.closeModalDirectly();
                    }
                });
            } else if (confirm('Tutup form pemeriksaan QC? Perubahan yang belum disimpan akan hilang.')) {
                this.closeModalDirectly();
            }
        }
    }"
    @keydown.escape.window="if (qcModalOpen) attemptCloseModal()"
    @stb-share-updated.window="updateQcShareState($event.detail)"
    class="space-y-5"
>
    <!-- Antrean Pemeriksaan Fisik (Tabel Ringkas + Paginasi Terpisah qc_page) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-base sm:text-lg font-extrabold text-slate-800">Antrean Pemeriksaan Fisik (QC Droping STB)</h1>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold {{ ($pendingTotalCount ?? $pendingStbs->total()) > 0 ? 'bg-amber-100 text-amber-900 border border-amber-300' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                        {{ $pendingTotalCount ?? $pendingStbs->total() }} STB Menunggu QC
                    </span>
                </div>
                <p class="text-xs text-slate-500">
                    Barang baik otomatis menambah <code class="px-1 py-0.5 rounded bg-slate-100 text-slate-700">stok_gudang</code> (+ batch kedaluwarsa &amp; saldo gas), barang rusak otomatis masuk antrean Retur.
                </p>
            </div>

            <form method="GET" action="{{ route('qc.index') }}" class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
                <input type="hidden" name="tab" value="qc">
                @if(request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
                @if(request('page'))<input type="hidden" name="page" value="{{ request('page') }}">@endif
                @if(request('per_page'))<input type="hidden" name="per_page" value="{{ request('per_page') }}">@endif
                @if(request('qc_per_page'))<input type="hidden" name="qc_per_page" value="{{ request('qc_per_page') }}">@endif
                <div class="relative flex-1 sm:w-64 lg:w-72 min-w-0">
                    <input
                        type="text"
                        name="qc_q"
                        value="{{ $qcQ ?? '' }}"
                        placeholder="Cari No. STB, DO/PO, atau penyalur..."
                        class="w-full rounded-xl border border-slate-200 pl-3 pr-9 py-2 text-xs focus:border-[#134E5E] focus:outline-none"
                    >
                    <button type="submit" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-[#134E5E] cursor-pointer" title="Cari Antrean">🔍</button>
                </div>
                @if(!empty($qcQ))
                    <a href="{{ route('qc.index', array_filter(request()->except(['qc_q', 'qc_page']), fn($v) => $v !== null && $v !== '')) }}"
                       class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-center w-10">No</th>
                        <th class="px-3.5 py-3 text-left">No. STB</th>
                        <th class="px-3.5 py-3 text-left">Penyalur / Pengirim</th>
                        <th class="px-3.5 py-3 text-left whitespace-nowrap">Tanggal Terima</th>
                        <th class="px-3.5 py-3 text-center whitespace-nowrap">Jumlah Item / Total Qty</th>
                        <th class="px-3.5 py-3 text-center">Status</th>
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($pendingStbs as $idx => $stb)
                        @php
                            $totalQty = (float) $stb->items->sum('qty_diterima');
                            $totalQtyFmt = rtrim(rtrim(number_format($totalQty, 2, ',', '.'), '0'), ',');
                            $itemsCount = $stb->items->count();
                            $qcModalPayload = [
                                'id' => $stb->id,
                                'no_stb' => $stb->no_stb,
                                'no_do' => $stb->no_do ?: '-',
                                'no_po' => $stb->no_po ?: '-',
                                'supplier' => $stb->supplier?->nama ?? '-',
                                'tanggal_terima' => format_tanggal_id($stb->tanggal_terima, true).' '.kdkmp_tz_label(),
                                'submit_url' => route('qc.submit', $stb),
                                'items' => $stb->items->map(fn ($it) => [
                                    'id' => $it->id,
                                    'nama' => $it->product?->nama ?? '-',
                                    'sku' => $it->product?->sku ?? '',
                                    'unit' => $it->product?->unit?->nama ?? '',
                                    'kondisi_gas' => $it->kondisi_gas ?: '',
                                    'qty_diterima' => (float) $it->qty_diterima,
                                    'qty_diterima_fmt' => rtrim(rtrim(number_format((float) $it->qty_diterima, 2, ',', '.'), '0'), ','),
                                    'qty_baik' => (float) $it->qty_diterima,
                                    'qty_rusak' => 0,
                                    'kode_batch' => (string) ($it->kode_batch ?? ''),
                                    'tanpa_kadaluarsa' => (bool) ($it->product?->tanpa_kadaluarsa ?? false),
                                    'expired_date' => $it->expired_date ? $it->expired_date->format('Y-m-d') : '',
                                    'alasan_rusak' => '',
                                ])->values()->all(),
                            ];
                        @endphp
                        <tr class="hover:bg-amber-50/30 transition-colors">
                            <td class="px-3 py-2.5 text-center text-slate-500">{{ ($pendingStbs->firstItem() ?? 1) + $idx }}</td>
                            <td class="px-3.5 py-2.5 whitespace-nowrap">
                                <div class="font-mono font-extrabold text-[#134E5E]">{{ $stb->no_stb }}</div>
                                @if($stb->no_do || $stb->no_po)
                                    <div class="text-[10px] text-slate-500">
                                        @if($stb->no_do) DO: {{ $stb->no_do }} @endif
                                        @if($stb->no_do && $stb->no_po) &bull; @endif
                                        @if($stb->no_po) PO: {{ $stb->no_po }} @endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-semibold text-slate-800">{{ $stb->supplier?->nama ?? '-' }}</div>
                                @if($stb->supplier?->kategori)
                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold">{{ $stb->supplier->kategori }}</span>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 whitespace-nowrap text-slate-700">
                                {{ format_tanggal_id($stb->tanggal_terima, true) }} {{ kdkmp_tz_label() }}
                            </td>
                            <td class="px-3.5 py-2.5 text-center whitespace-nowrap">
                                <div class="font-bold text-slate-800">{{ $itemsCount }} Item</div>
                                <div class="text-[11px] text-slate-500">Total Qty: <strong class="text-[#134E5E]">{{ $totalQtyFmt ?: '0' }}</strong></div>
                            </td>
                            <td class="px-3.5 py-2.5 text-center whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-extrabold">
                                    Menunggu QC
                                </span>
                            </td>
                            <td class="px-3.5 py-2.5 text-center whitespace-nowrap">
                                @if(kdkmp_can('qc_gudang', 'can_create'))
                                    <button
                                        type="button"
                                        @click='openQcModal(@json($qcModalPayload))'
                                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                                    >
                                        ✓ QC Sekarang
                                    </button>
                                @else
                                    <span class="text-[11px] text-slate-400">Hanya Lihat</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-8 text-center text-xs text-slate-400">
                                @if(!empty($qcQ))
                                    Tidak ada antrean STB yang cocok dengan kata kunci <strong>"{{ $qcQ }}"</strong>.
                                @else
                                    Semua STB sudah melewati pemeriksaan QC.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pendingStbs->links('vendor.pagination.simkopdes', ['perPageParam' => 'qc_per_page']) }}
    </div>

    <!-- Riwayat QC Droping Selesai -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <h2 class="text-base font-extrabold text-slate-800">Riwayat QC Droping Selesai</h2>
            <form method="GET" action="{{ route('qc.index') }}" class="flex items-center gap-2 w-full sm:w-auto">
                <input type="hidden" name="tab" value="qc">
                @if(request('qc_q'))<input type="hidden" name="qc_q" value="{{ request('qc_q') }}">@endif
                @if(request('qc_page'))<input type="hidden" name="qc_page" value="{{ request('qc_page') }}">@endif
                @if(request('qc_per_page'))<input type="hidden" name="qc_per_page" value="{{ request('qc_per_page') }}">@endif
                @if(request('per_page'))<input type="hidden" name="per_page" value="{{ request('per_page') }}">@endif
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari riwayat No. STB..." class="w-full sm:w-56 rounded-xl border border-slate-200 px-3 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">Cari</button>
            </form>
        </div>
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-left">Waktu QC</th><th class="px-3 py-2.5 text-left">No. STB &amp; Penyalur</th><th class="px-3 py-2.5 text-left">Petugas QC</th><th class="px-3 py-2.5 text-left">Catatan</th><th class="px-3 py-2.5 text-center">Aksi</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($inspections as $ins)
                        <tr>
                            <td class="px-3 py-2.5 whitespace-nowrap">{{ format_tanggal_id($ins->inspected_at, true) }}</td>
                            <td class="px-3 py-2.5 font-bold">{{ $ins->stb?->no_stb }} <span class="font-normal text-slate-500">({{ $ins->stb?->supplier?->nama }})</span></td>
                            <td class="px-3 py-2.5">{{ $ins->inspector?->name }}</td>
                            <td class="px-3 py-2.5 text-slate-600">{{ $ins->catatan ?: '-' }}</td>
                            <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                @if($ins->stb)
                                    <div class="inline-flex items-center justify-center gap-1">
                                        <template x-if="qcShareMap['{{ $ins->stb->id }}'] && qcShareMap['{{ $ins->stb->id }}'].is_active">
                                            <button type="button"
                                                    @click="$dispatch('open-stb-share', qcShareMap['{{ $ins->stb->id }}'])"
                                                    :title="'Link Publik QC Aktif • ' + (qcShareMap['{{ $ins->stb->id }}'].views_count || 0) + ' kali dilihat'"
                                                    class="px-2 h-7 inline-flex items-center gap-1 rounded-lg bg-teal-50 hover:bg-teal-100 border border-teal-200 text-[#134E5E] text-[10px] font-extrabold transition cursor-pointer">
                                                👁️ <span x-text="qcShareMap['{{ $ins->stb->id }}'].views_count || 0"></span>
                                            </button>
                                        </template>
                                        @if(kdkmp_can('qc_gudang', 'can_edit') && $ins->stb->qc_status === 'completed')
                                            <button type="button"
                                                    @click="$dispatch('open-stb-share', qcShareMap['{{ $ins->stb->id }}'])"
                                                    title="Bagikan Link Publik Hasil QC"
                                                    class="inline-flex items-center gap-1 px-2.5 h-7 rounded-lg border text-[11px] font-bold transition cursor-pointer"
                                                    :class="(qcShareMap['{{ $ins->stb->id }}'] && qcShareMap['{{ $ins->stb->id }}'].is_active) ? 'bg-[#134E5E] border-[#134E5E] text-white' : 'bg-teal-50 border-teal-200 hover:bg-[#134E5E] text-[#134E5E] hover:text-white'">
                                                🔗 Bagikan Link
                                            </button>
                                        @endif
                                        <a href="{{ route('qc.report.pdf', $ins->stb) }}" target="_blank" title="Cetak PDF A4 Hasil QC"
                                           class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition">
                                            <x-action-icon name="pdf" />
                                        </a>
                                    </div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Belum ada riwayat QC.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $inspections->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Pemeriksaan Fisik QC Droping STB -->
    <div
        x-show="qcModalOpen"
        x-cloak
        @click.self="attemptCloseModal()"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs overflow-y-auto"
    >
        <div
            @click.stop
            class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-5xl w-full max-h-[92vh] flex flex-col overflow-hidden"
        >
            <!-- Header Modal -->
            <div class="px-5 py-4 bg-gradient-to-r from-[#134E5E] to-[#1D6A7B] text-white flex items-start justify-between gap-3 shrink-0">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm sm:text-base font-extrabold">Pemeriksaan Fisik (QC Droping STB)</h3>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-300 text-amber-950 font-mono text-[11px] font-extrabold" x-text="activeStb.no_stb"></span>
                    </div>
                    <p class="text-[11px] text-teal-100 mt-1 truncate">
                        <span x-text="activeStb.supplier"></span> &bull;
                        <span x-text="activeStb.tanggal_terima"></span>
                    </p>
                </div>
                <button
                    type="button"
                    @click="attemptCloseModal()"
                    class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-white text-sm font-bold shrink-0 cursor-pointer"
                    aria-label="Tutup Modal QC"
                >✕</button>
            </div>

            <!-- Form Isi QC -->
            <form
                x-ref="qcForm"
                :action="activeStb.submit_url"
                method="POST"
                @input="formDirty = true"
                @change="formDirty = true"
                class="flex-1 flex flex-col min-h-0"
            >
                @csrf

                <div class="p-4 sm:p-5 overflow-y-auto flex-1 space-y-4">
                    <!-- Ringkasan Info STB -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 p-3.5 rounded-2xl bg-slate-50 border border-slate-200 text-xs">
                        <div>
                            <div class="text-[10px] text-slate-500 font-semibold">No. STB</div>
                            <div class="font-mono font-extrabold text-[#134E5E]" x-text="activeStb.no_stb"></div>
                        </div>
                        <div>
                            <div class="text-[10px] text-slate-500 font-semibold">Penyalur / Pengirim</div>
                            <div class="font-bold text-slate-800 truncate" x-text="activeStb.supplier"></div>
                        </div>
                        <div>
                            <div class="text-[10px] text-slate-500 font-semibold">No. DO / PO</div>
                            <div class="font-semibold text-slate-700" x-text="`${activeStb.no_do} / ${activeStb.no_po}`"></div>
                        </div>
                        <div>
                            <div class="text-[10px] text-slate-500 font-semibold">Total Item / Waktu Terima</div>
                            <div class="font-semibold text-slate-700">
                                <strong x-text="(activeStb.items || []).length"></strong> item &bull;
                                <span x-text="activeStb.tanggal_terima"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Daftar Item Pemeriksaan -->
                    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-700">
                                <tr>
                                    <th class="p-2.5 text-left min-w-[160px]">Produk</th>
                                    <th class="p-2.5 text-center whitespace-nowrap">Qty STB</th>
                                    <th class="p-2.5 text-center w-24">Baik</th>
                                    <th class="p-2.5 text-center w-24">Rusak</th>
                                    <th class="p-2.5 text-left min-w-[125px]">Kode Batch</th>
                                    <th class="p-2.5 text-left min-w-[140px]">Expired Date</th>
                                    <th class="p-2.5 text-left min-w-[150px]">Catatan Kerusakan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="it in activeStb.items" :key="it.id">
                                    <tr>
                                        <td class="p-2.5">
                                            <div class="font-semibold text-slate-800">
                                                <span x-text="it.nama"></span>
                                                <template x-if="it.kondisi_gas">
                                                    <span class="ml-1 text-sky-700 font-bold" x-text="`(${it.kondisi_gas})`"></span>
                                                </template>
                                            </div>
                                            <div x-show="it.sku" class="text-[10px] font-mono text-slate-400" x-text="it.sku"></div>
                                        </td>
                                        <td class="p-2.5 text-center font-bold whitespace-nowrap text-[#134E5E]">
                                            <span x-text="it.qty_diterima_fmt"></span>
                                            <span x-text="it.unit"></span>
                                        </td>
                                        <td class="p-2.5">
                                            <input type="number" step="0.01" min="0" :max="it.qty_diterima" :name="`items[${it.id}][qty_baik]`" x-model="it.qty_baik"
                                                @input="syncFromBaik(it, $event.target)" @change="syncFromBaik(it, $event.target)" @blur="normalizePairOnBlur(it, 'baik')" required
                                                class="w-full min-w-[72px] rounded-lg border border-slate-300 px-2 py-1.5 text-center font-bold text-emerald-700">
                                        </td>
                                        <td class="p-2.5">
                                            <input type="number" step="0.01" min="0" :max="it.qty_diterima" :name="`items[${it.id}][qty_rusak]`" x-model="it.qty_rusak"
                                                @input="syncFromRusak(it, $event.target)" @change="syncFromRusak(it, $event.target)" @blur="normalizePairOnBlur(it, 'rusak')" required
                                                class="w-full min-w-[72px] rounded-lg border border-slate-300 px-2 py-1.5 text-center font-bold text-rose-700">
                                        </td>
                                        <td class="p-2.5">
                                            <input type="text" :name="`items[${it.id}][kode_batch]`" x-model="it.kode_batch" placeholder="Auto BCH-..."
                                                class="w-full rounded-lg border border-slate-300 px-2 py-1.5 font-mono uppercase">
                                        </td>
                                        <td class="p-2.5">
                                            <template x-if="it.tanpa_kadaluarsa">
                                                <span class="inline-block px-2 py-1.5 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-semibold">∞ Tanpa Expired</span>
                                            </template>
                                            <template x-if="!it.tanpa_kadaluarsa">
                                                <input type="date" :name="`items[${it.id}][expired_date]`" x-model="it.expired_date"
                                                    class="w-full rounded-lg border border-slate-300 px-2 py-1.5">
                                            </template>
                                        </td>
                                        <td class="p-2.5">
                                            <input type="text" :name="`items[${it.id}][alasan_rusak]`" x-model="it.alasan_rusak" placeholder="Opsional"
                                                class="w-full rounded-lg border border-slate-300 px-2 py-1.5">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <!-- Catatan & Uploader Foto -->
                    <div class="grid sm:grid-cols-2 gap-4 items-start pt-1">
                        <div>
                            <label class="block text-xs font-bold mb-1 text-slate-700">Catatan QC</label>
                            <textarea name="catatan" x-model="activeStb.catatan" rows="3" placeholder="Hasil pemeriksaan fisik..." class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs"></textarea>
                        </div>
                        <div>
                            <template x-if="qcModalOpen">
                                <x-photo-uploader name="photos" :max-files="5" label="Foto Dokumentasi QC (Maks. 5)" />
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Footer Tombol Aksi -->
                <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 shrink-0">
                    <button type="button" @click="attemptCloseModal()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer transition">
                        ✓ Selesaikan QC &amp; Masukkan Stok
                    </button>
                </div>
            </form>
        </div>
    </div>

    <x-stb-share-modal />
</div>
</div>

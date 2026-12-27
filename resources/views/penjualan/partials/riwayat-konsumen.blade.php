<div
    x-data="{
        detailOpen: false,
        selectedRow: null,
        basePrintUrl: '{{ route('penjualan.konsumen.print') }}',
        startDate: '{{ $startDate }}',
        endDate: '{{ $endDate }}',
        activeFilterParams: @js(array_filter([
            'status_konsumen' => $statusKonsumen ?? request('status_konsumen', ''),
            'asal_wilayah' => $asalWilayah ?? request('asal_wilayah', ''),
            'rt' => $rtFilter ?? request('rt', ''),
            'rw' => $rwFilter ?? request('rw', ''),
            'sumber_barang' => $sumberBarang ?? request('sumber_barang', ''),
        ], fn ($v) => $v !== null && $v !== '')),
        proofOverrides: {},
        modalSearch: '',
        modalDateFrom: '',
        modalDateTo: '',
        modalProofFilter: '',
        modalPage: 1,
        modalPerPage: 5,
        openDetail(row) {
            this.selectedRow = JSON.parse(JSON.stringify(row));
            this.applyOverridesToRow(this.selectedRow);
            this.modalSearch = '';
            this.modalDateFrom = '';
            this.modalDateTo = '';
            this.modalProofFilter = '';
            this.modalPage = 1;
            this.detailOpen = true;
        },
        resetModalFilters() {
            this.modalSearch = '';
            this.modalDateFrom = '';
            this.modalDateTo = '';
            this.modalProofFilter = '';
            this.modalPage = 1;
        },
        get filteredModalTransactions() {
            const list = this.selectedRow?.transactions ?? [];
            const q = (this.modalSearch || '').trim().toLowerCase();
            const from = this.modalDateFrom || '';
            const to = this.modalDateTo || '';
            const pf = this.modalProofFilter || '';

            return list.filter(trx => {
                if (from && (!trx.tanggal_iso || trx.tanggal_iso < from)) return false;
                if (to && (!trx.tanggal_iso || trx.tanggal_iso > to)) return false;
                const pCount = Number(trx.proof_count || 0);
                if (pf === 'has_proof' && pCount === 0) return false;
                if (pf === 'missing_proof' && pCount > 0) return false;
                if (q) {
                    const itemNames = (trx.items || []).map(it => `${it.nama || ''} ${it.sku || ''}`).join(' ');
                    const hay = `${trx.no_nota || ''} ${trx.kasir || ''} ${trx.metode || ''} ${trx.external_app_source || ''} ${itemNames}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
        },
        get modalTotalPages() {
            return Math.max(1, Math.ceil(this.filteredModalTransactions.length / Number(this.modalPerPage || 5)));
        },
        get paginatedModalTransactions() {
            const pp = Number(this.modalPerPage || 5);
            const p = Math.min(this.modalPage, this.modalTotalPages);
            return this.filteredModalTransactions.slice((p - 1) * pp, p * pp);
        },
        onSaleProofUpdated(updatedSale) {
            if (!updatedSale?.id) return;
            this.proofOverrides[String(updatedSale.id)] = updatedSale;
            if (this.selectedRow) {
                this.applyOverridesToRow(this.selectedRow);
            }
        },
        applyOverridesToRow(row) {
            if (!row?.transactions) return;
            row.transactions.forEach((trx, idx) => {
                const ov = this.proofOverrides[String(trx.id)];
                if (ov) {
                    row.transactions[idx] = { ...trx, ...ov };
                }
            });
        },
        getProofState(trx) {
            return this.proofOverrides[String(trx.id)] || trx;
        },
        rowProofStats(row) {
            let files = 0;
            let withProof = 0;
            const sources = [];
            const trxs = row?.transactions || [];
            trxs.forEach(t => {
                const st = this.getProofState(t);
                const cnt = Number(st.proof_count || 0);
                files += cnt;
                if (cnt > 0) {
                    withProof++;
                    if (st.external_app_source && !sources.includes(st.external_app_source)) {
                        sources.push(st.external_app_source);
                    }
                }
            });
            return {
                files,
                withProof,
                totalTrx: trxs.length,
                sources,
                singleTrx: trxs.length === 1 ? this.getProofState(trxs[0]) : null,
            };
        },
        openRowProofOrDetail(row) {
            const stats = this.rowProofStats(row);
            if (stats.singleTrx) {
                this.$dispatch('open-sale-proof-modal', stats.singleTrx);
            } else {
                this.openDetail(row);
            }
        },
        printHistoryUrl(row) {
            if (!row) return '#';
            const live = new URLSearchParams(window.location.search);
            const params = new URLSearchParams({
                start_date: live.get('start_date') || this.startDate,
                end_date: live.get('end_date') || this.endDate,
                key: row.key,
            });
            ['status_konsumen', 'asal_wilayah', 'rt', 'rw', 'sumber_barang'].forEach((k) => {
                const v = live.get(k) ?? this.activeFilterParams?.[k] ?? '';
                if (v) params.set(k, v);
            });
            return this.basePrintUrl + '?' + params.toString();
        }
    }"
    x-on:sale-proof-updated.window="onSaleProofUpdated($event.detail)"
    data-kdkmp-ajax-root
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-5"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Riwayat Pembelian Customer</h1>
            <p class="text-xs text-slate-500">Analisis pola belanja customer (Anggota, Petani, Warga Desa, dan Warga Luar Desa) dalam rentang tanggal terpilih.</p>
        </div>
    </div>

    <!-- Filter Bar (Live AJAX Tanpa Refresh) -->
    @php
        $custResetStart = now(kdkmp_setting('timezone', 'Asia/Jakarta'))->startOfMonth()->toDateString();
        $custResetEnd = now(kdkmp_setting('timezone', 'Asia/Jakarta'))->endOfMonth()->toDateString();
    @endphp
    <form method="GET" action="{{ route('penjualan.index') }}" data-kdkmp-ajax-filter class="flex flex-wrap items-end gap-3 pb-4 border-b border-slate-100">
        <input type="hidden" name="tab" value="riwayat-konsumen">

        <div class="flex-1 min-w-[200px]">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Konsumen</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama, NIK, No. WA, Poktan..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
        </div>

        <x-daterangepicker :start-date="$startDate" :end-date="$endDate" label="Periode Analisis" :ajax="true" />

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen</label>
            <select name="status_konsumen" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Segmen</option>
                <option value="anggota" @selected(($statusKonsumen ?? request('status_konsumen')) === 'anggota')>Anggota</option>
                <option value="petani" @selected(($statusKonsumen ?? request('status_konsumen')) === 'petani')>Petani</option>
                <option value="non_anggota" @selected(($statusKonsumen ?? request('status_konsumen')) === 'non_anggota')>Non-Anggota / Umum</option>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Wilayah</label>
            <select name="asal_wilayah" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Wilayah</option>
                <option value="Warga Desa" @selected(($asalWilayah ?? request('asal_wilayah')) === 'Warga Desa')>Warga Desa</option>
                <option value="Luar Desa" @selected(($asalWilayah ?? request('asal_wilayah')) === 'Luar Desa')>Luar Desa (Warga Luar)</option>
                <option value="umum" @selected(($asalWilayah ?? request('asal_wilayah')) === 'umum')>Pembeli Umum</option>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">RT</label>
            <select name="rt" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono font-semibold">
                <option value="">Semua RT</option>
                @foreach($rtOptions ?? [] as $rtOpt)
                    <option value="{{ $rtOpt }}" @selected(($rtFilter ?? request('rt')) === $rtOpt)>RT {{ $rtOpt }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">RW</label>
            <select name="rw" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono font-semibold">
                <option value="">Semua RW</option>
                @foreach($rwOptions ?? [] as $rwOpt)
                    <option value="{{ $rwOpt }}" @selected(($rwFilter ?? request('rw')) === $rwOpt)>RW {{ $rwOpt }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Sumber Barang</label>
            <select name="sumber_barang" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Sumber</option>
                <option value="AGRINAS" @selected(($sumberBarang ?? request('sumber_barang')) === 'AGRINAS')>Agrinas</option>
                <option value="UMKM" @selected(($sumberBarang ?? request('sumber_barang')) === 'UMKM')>UMKM</option>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Arsip Bukti</label>
            <select name="proof_status" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Transaksi</option>
                <option value="has_proof" @selected(request('proof_status') === 'has_proof')>Sudah Ada Bukti</option>
                <option value="missing_proof" @selected(request('proof_status') === 'missing_proof')>Belum Ada Bukti</option>
            </select>
        </div>

        <div class="flex items-center gap-1.5">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer transition">Filter</button>
            <a href="{{ route('penjualan.index', ['tab' => 'riwayat-konsumen', 'start_date' => $custResetStart, 'end_date' => $custResetEnd]) }}"
               data-kdkmp-ajax-reset
               data-reset-start="{{ $custResetStart }}"
               data-reset-end="{{ $custResetEnd }}"
               class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 transition">Reset</a>
        </div>
    </form>

    <div class="relative">
        <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-start justify-center pt-16 rounded-2xl bg-white/65 backdrop-blur-[1px]">
            <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                Memuat data...
            </div>
        </div>
        <div data-kdkmp-ajax-swap="table" class="space-y-5">
            @php
                $custTrendJsonPayload = $customerHistoryTrendChart ?? ['granularity' => 'daily', 'axis_title' => 'Hari / Tanggal', 'buckets' => [], 'series' => [], 'modes' => [], 'insights' => []];
            @endphp
            <script type="application/json" data-cust-trend-payload>{!! json_encode($custTrendJsonPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    <!-- KPI Ringkasan -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Total Konsumen Aktif</div>
            <div class="text-lg font-black text-[#134E5E] mt-0.5">{{ number_format($customerHistorySummary['total_konsumen'] ?? 0) }} Konsumen</div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Total Frekuensi Transaksi</div>
            <div class="text-lg font-black text-slate-800 mt-0.5">{{ number_format($customerHistorySummary['total_transaksi'] ?? 0) }}x Nota</div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Total Volume Barang Dibeli</div>
            <div class="text-lg font-black text-[#134E5E] mt-0.5">{{ $customerHistorySummary['total_qty_fmt'] ?? '0' }} unit</div>
        </div>
        <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200">
            <div class="text-emerald-800 font-semibold">Total Nilai Pembelian</div>
            <div class="text-lg font-black text-[#16A34A] mt-0.5">{{ $customerHistorySummary['total_belanja_rp'] ?? rupiah(0) }}</div>
        </div>
    </div>

    <!-- Grafik Tren Omzet Customer (Sumbu Y = Omzet Rp, Sumbu X = Tanggal / Bulan) -->
    @php
        $custTrendData = $customerHistoryTrendChart ?? ['granularity' => 'daily', 'axis_title' => 'Hari / Tanggal', 'buckets' => [], 'series' => []];
        $isCustMonthlyTrend = ($custTrendData['granularity'] ?? 'daily') === 'monthly';
        $custFilterBadges = array_filter([
            ($statusKonsumen ?? request('status_konsumen')) ? 'Segmen: ' . ucfirst(str_replace('_', ' ', (string) ($statusKonsumen ?? request('status_konsumen')))) : null,
            ($asalWilayah ?? request('asal_wilayah')) ? 'Wilayah: ' . ($asalWilayah ?? request('asal_wilayah')) : null,
            ($rtFilter ?? request('rt')) ? 'RT ' . ($rtFilter ?? request('rt')) : null,
            ($rwFilter ?? request('rw')) ? 'RW ' . ($rwFilter ?? request('rw')) : null,
            ($sumberBarang ?? request('sumber_barang')) ? 'Sumber: ' . ($sumberBarang ?? request('sumber_barang')) : null,
            request('proof_status') ? 'Arsip: ' . (request('proof_status') === 'has_proof' ? 'Sudah Ada Bukti' : 'Belum Ada Bukti') : null,
            request('q') ? 'Cari: "' . request('q') . '"' : null,
        ]);
    @endphp
    <div
        id="customer-revenue-trend-card"
        x-data="kdkmpCustomerRevenueTrendChart()"
        class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-4"
    >
        <!-- Header Khusus Cetak Browser -->
        <div class="hidden kdkmp-print-only border-b-2 border-[#134E5E] pb-3 mb-2">
            <div class="text-xs font-bold uppercase text-slate-500">{{ kdkmp_setting('gerai_name', 'KDKMP Monitoring') }}</div>
            <div class="text-base font-black text-[#134E5E]">
                Laporan Grafik Tren Omzet Customer (<span x-text="activeModeLabel()"></span> &mdash; {{ $isCustMonthlyTrend ? 'Per Bulan' : 'Per Hari / Tanggal' }})
            </div>
            <div class="text-[11px] text-slate-600 mt-0.5">
                Periode: <strong>{{ format_tanggal_id($startDate) }}</strong> s/d <strong>{{ format_tanggal_id($endDate) }}</strong>
                @if(!empty($custFilterBadges))
                    &bull; {{ implode(' • ', $custFilterBadges) }}
                @endif
                &bull; Dicetak: {{ format_tanggal_id(now(kdkmp_setting('timezone', 'Asia/Jakarta')), true) }}
            </div>
        </div>

        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h4 class="text-sm sm:text-base font-extrabold text-[#134E5E] flex flex-wrap items-center gap-2">
                    <span>📈 Tren Omzet Customer ({{ $isCustMonthlyTrend ? 'Per Bulan' : 'Per Tanggal' }})</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-[#134E5E] border border-teal-200">
                        Sumbu X: {{ $custTrendData['axis_title'] ?? 'Hari / Tanggal' }} &bull; Sumbu Y: Omzet (Rp)
                    </span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200" x-text="activeModeLabel()"></span>
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5" x-text="activeModeSubtitle()"></p>
            </div>

            <div class="flex flex-wrap items-center gap-2 kdkmp-print-hide shrink-0">
                <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[11px] font-bold">
                    <button type="button" @click="viewMode = 'line'"
                            :class="viewMode === 'line' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600'"
                            class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">Grafik Garis</button>
                    <button type="button" @click="viewMode = 'bar'"
                            :class="viewMode === 'bar' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600'"
                            class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">Grafik Batang</button>
                    <button type="button" @click="viewMode = 'table'"
                            :class="viewMode === 'table' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600'"
                            class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">Tabel Rincian</button>
                </div>
                <button type="button" @click="printChart()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-[11px] font-bold transition cursor-pointer">
                    🖨️ Cetak Grafik
                </button>
            </div>
        </div>

        <!-- Switcher Mode Analisis & Insight Perbandingan Retail -->
        <div class="space-y-3">
            <div class="flex flex-wrap items-center gap-2 kdkmp-print-hide">
                <span class="text-[11px] font-extrabold text-slate-600 uppercase tracking-wide mr-1">Mode Analisis:</span>
                <button
                    type="button"
                    @click="setAnalysisMode('sumber')"
                    :class="analysisMode === 'sumber' ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-2xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                    class="px-3 py-1.5 rounded-xl border text-[11px] font-bold transition cursor-pointer"
                >
                    📦 Total &bull; Agrinas &bull; UMKM
                </button>
                <button
                    type="button"
                    @click="setAnalysisMode('wilayah')"
                    :class="analysisMode === 'wilayah' ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-2xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                    class="px-3 py-1.5 rounded-xl border text-[11px] font-bold transition cursor-pointer"
                >
                    🏘️ Total &bull; Warga Desa &bull; Luar Desa
                </button>
                <button
                    type="button"
                    @click="setAnalysisMode('subsidi')"
                    :class="analysisMode === 'subsidi' ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-2xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                    class="px-3 py-1.5 rounded-xl border text-[11px] font-bold transition cursor-pointer"
                >
                    🏪 Total &bull; Subsidi &bull; Non-Subsidi (+UMKM)
                </button>
            </div>

            <template x-if="(insights.total_omzet || 0) > 0">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-2.5">
                    <!-- Insight 1: Subsidi vs Non-Subsidi (+UMKM) -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-[10px] font-bold text-slate-500 uppercase">
                            <span>Bauran Retail vs Subsidi</span>
                            <span
                                class="px-1.5 py-0.5 rounded-full text-[9px] font-extrabold"
                                :class="(insights.non_subsidi_pct || 0) >= 50 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'"
                                x-text="(insights.non_subsidi_pct || 0) >= 50 ? 'Retail Non-Subsidi Kuat' : 'Dominan Barang Subsidi'"
                            ></span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-rose-100 overflow-hidden flex">
                            <div class="h-full bg-rose-600 transition-all" :style="'width:' + Math.min(100, Number(insights.subsidi_pct || 0)) + '%'"></div>
                            <div class="h-full bg-teal-600 transition-all" :style="'width:' + Math.min(100, Number(insights.non_subsidi_pct || 0)) + '%'"></div>
                        </div>
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="text-rose-700 font-bold">Subsidi: <span x-text="insights.subsidi_pct + '%'"></span></span>
                            <span class="text-teal-700 font-bold">Non-Subsidi+UMKM: <span x-text="insights.non_subsidi_pct + '%'"></span></span>
                        </div>
                    </div>

                    <!-- Insight 2: Wilayah & Frekuensi Nota -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-[10px] font-bold text-slate-500 uppercase">
                            <span>Dominasi Pembeli (Nota)</span>
                            <span class="text-[10px] font-bold text-slate-600"
                                  x-text="((insights.warga_desa_nota || 0) + (insights.luar_desa_nota || 0) + (insights.umum_nota || 0)) + ' Total Nota'"></span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden flex">
                            <div class="h-full bg-emerald-600 transition-all" :style="'width:' + Math.min(100, Number(insights.warga_desa_pct || 0)) + '%'"></div>
                            <div class="h-full bg-amber-500 transition-all" :style="'width:' + Math.min(100, Number(insights.luar_desa_pct || 0)) + '%'"></div>
                            <div class="h-full bg-slate-500 transition-all" :style="'width:' + Math.min(100, Number(insights.umum_pct || 0)) + '%'"></div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2 text-[11px]">
                            <span class="text-emerald-700 font-bold">
                                Warga Desa: <span x-text="insights.warga_desa_pct + '%'"></span>
                                <span class="text-[10px] font-normal text-slate-500" x-text="'(' + (insights.warga_desa_nota || 0) + ')'"></span>
                            </span>
                            <span class="text-amber-700 font-bold">
                                Luar Desa: <span x-text="insights.luar_desa_pct + '%'"></span>
                                <span class="text-[10px] font-normal text-slate-500" x-text="'(' + (insights.luar_desa_nota || 0) + ')'"></span>
                            </span>
                        </div>
                    </div>

                    <!-- Insight 3: Agrinas vs UMKM -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-[10px] font-bold text-slate-500 uppercase">
                            <span>Sumber Stok (Agrinas vs UMKM)</span>
                            <span class="text-[10px] font-bold text-[#134E5E]" x-text="formatRp(insights.total_omzet || 0)"></span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden flex">
                            <div class="h-full bg-sky-600 transition-all" :style="'width:' + Math.min(100, Number(insights.agrinas_pct || 0)) + '%'"></div>
                            <div class="h-full bg-violet-600 transition-all" :style="'width:' + Math.min(100, Number(insights.umkm_pct || 0)) + '%'"></div>
                        </div>
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="text-sky-700 font-bold">Agrinas: <span x-text="insights.agrinas_pct + '%'"></span></span>
                            <span class="text-violet-700 font-bold">UMKM: <span x-text="insights.umkm_pct + '%'"></span></span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <template x-if="seriesList.length > 0 && buckets.length > 0">
            <div class="space-y-3">
                <!-- Toggle ON/OFF Per Seri Omzet -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <span class="font-bold text-slate-700">
                            Seri Omzet Ditampilkan (<span x-text="activeSeries.length"></span>/<span x-text="seriesList.length"></span> aktif):
                        </span>
                        <div class="flex items-center gap-2 kdkmp-print-hide">
                            <button type="button" @click="setAllSeries(true)" class="text-[#134E5E] font-bold hover:underline cursor-pointer">Nyalakan Semua</button>
                            <span class="text-slate-300">|</span>
                            <button type="button" @click="setAllSeries(false)" class="text-slate-500 font-semibold hover:underline cursor-pointer">Matikan Semua</button>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="s in seriesList" :key="s.key">
                            <button
                                type="button"
                                @click="toggleSeries(s.key)"
                                :class="isSeriesOn(s.key) ? 'bg-white border-slate-300 text-slate-800 shadow-2xs' : 'bg-slate-100/80 border-slate-200 text-slate-400 opacity-70'"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11px] font-bold transition cursor-pointer"
                            >
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="'background:' + (isSeriesOn(s.key) ? s.color : '#94A3B8')"></span>
                                <span x-text="s.nama"></span>
                                <span class="text-[10px] font-semibold" :class="isSeriesOn(s.key) ? 'text-slate-500' : 'text-slate-400'"
                                      x-text="'(' + s.total_omzet_rp + ')'"></span>
                                <span class="text-[9px] px-1.5 py-0.2 rounded-full font-extrabold"
                                      :class="isSeriesOn(s.key) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-500'"
                                      x-text="isSeriesOn(s.key) ? 'ON' : 'OFF'"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <template x-if="activeSeries.length === 0">
                    <div class="py-8 text-center rounded-xl border border-dashed border-slate-300 text-xs text-slate-500">
                        Semua seri grafik sedang <strong>OFF</strong>. Klik salah satu chip di atas untuk menyalakan kembali.
                    </div>
                </template>

                <template x-if="activeSeries.length > 0">
                    <div class="space-y-3">
                        <!-- Hover Info Strip (untuk Garis & Batang) -->
                        <div x-show="viewMode !== 'table'" class="rounded-xl bg-teal-50/60 border border-teal-200/80 px-3.5 py-2 text-[11px] flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-slate-500">Periode:</span>
                                <strong class="text-[#134E5E]" x-text="activeBucket ? activeBucket.full_label : '-'"></strong>
                                <span class="px-2 py-0.5 rounded-full bg-white border border-teal-200 text-[10px] font-bold text-[#134E5E]"
                                      x-text="(activeBucket ? activeBucket.nota_count : 0) + ' Nota'"></span>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <template x-for="s in activeSeries" :key="'tip-' + s.key">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full" :style="'background:' + s.color"></span>
                                        <span class="text-slate-600" x-text="s.nama + ':'"></span>
                                        <strong class="text-slate-900" x-text="formatRp(s.points[activeBucketIdx] || 0)"></strong>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Mode 1 & 2: SVG Grafik Garis / Grafik Batang (dirender via x-html tanpa tag template di dalam elemen SVG) -->
                        <div
                            x-show="viewMode !== 'table'"
                            class="overflow-x-auto"
                            @mousemove="onChartHover($event)"
                            @click="onChartHover($event)"
                            x-html="svgChartMarkup()"
                        ></div>

                        <!-- Mode 3: Tabel Rincian Matriks (Sumbu X vs Seri Omzet ON) -->
                        <div x-show="viewMode === 'table'" x-cloak class="overflow-x-auto rounded-xl border border-slate-200">
                            <table class="w-full text-xs simkop-table">
                                <thead>
                                    <tr>
                                        <th class="px-3 py-2 text-left">{{ $custTrendData['axis_title'] ?? 'Periode' }}</th>
                                        <th class="px-3 py-2 text-center">Nota</th>
                                        <template x-for="s in activeSeries" :key="'th-' + s.key">
                                            <th class="px-3 py-2 text-right" x-text="s.nama"></th>
                                        </template>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <template x-for="(b, idx) in buckets" :key="'tr-' + b.key">
                                        <tr class="hover:bg-slate-50">
                                            <td class="px-3 py-1.5 font-semibold text-slate-800 whitespace-nowrap" x-text="b.full_label"></td>
                                            <td class="px-3 py-1.5 text-center font-mono text-slate-600" x-text="(b.nota_count || 0) + 'x'"></td>
                                            <template x-for="s in activeSeries" :key="'td-' + s.key + '-' + idx">
                                                <td class="px-3 py-1.5 text-right font-mono"
                                                    :class="(s.points[idx] || 0) > 0 ? 'font-bold text-slate-900' : 'text-slate-300'"
                                                    x-text="formatRp(s.points[idx] || 0)"></td>
                                            </template>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot class="bg-slate-50 font-extrabold text-[#134E5E]">
                                    <tr>
                                        <td class="px-3 py-2">TOTAL PERIODE</td>
                                        <td class="px-3 py-2 text-center font-mono" x-text="grandNotaCount() + 'x'"></td>
                                        <template x-for="s in activeSeries" :key="'ft-' + s.key">
                                            <td class="px-3 py-2 text-right font-mono" x-text="s.total_omzet_rp"></td>
                                        </template>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </template>
            </div>
        </template>

        <template x-if="seriesList.length === 0 || buckets.length === 0">
            <div class="py-8 text-center text-xs text-slate-400">
                Belum ada transaksi customer pada periode dan filter ini untuk ditampilkan di grafik tren.
            </div>
        </template>
    </div>

    <!-- Header Paginasi & Rows per Page -->
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="text-slate-500">Menampilkan riwayat transaksi customer terurut dari total belanja terbesar.</div>
        <form method="GET" action="{{ route('penjualan.index') }}" data-kdkmp-ajax-filter class="flex items-center gap-2">
            @foreach(request()->except('per_page', 'page') as $k => $v)
                @if($v !== null && $v !== '')
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endif
            @endforeach
            <span class="text-slate-500">Baris:</span>
            <select name="per_page" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold">
                @foreach([10, 25, 50, 100] as $pp)
                    <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <!-- Tabel Riwayat Pembelian Customer -->
    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-2.5 text-center w-12">No</th>
                    <th class="px-3 py-2.5 text-left">Nama Konsumen &amp; Segmen</th>
                    <th class="px-3 py-2.5 text-center w-28">Transaksi</th>
                    <th class="px-3 py-2.5 text-left">Produk Favorit &amp; Ringkasan</th>
                    <th class="px-3 py-2.5 text-center w-44">Bukti Arsip</th>
                    <th class="px-3 py-2.5 text-right w-32">Total Belanja</th>
                    <th class="px-3 py-2.5 text-center w-24">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($customerHistoryPaginated as $idx => $row)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-3 py-2.5 text-center font-semibold text-slate-600">
                            {{ $customerHistoryPaginated->firstItem() + $idx }}
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-bold text-slate-800">{{ $row['nama'] }}</span>
                                @if($row['wilayah'] === 'Warga Desa')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">Warga Desa</span>
                                @elseif($row['wilayah'] === 'Luar Desa')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">Luar Desa</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">{{ $row['wilayah'] }}</span>
                                @endif
                                @if(!empty($row['is_anggota']))
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-sky-100 text-sky-800">Anggota</span>
                                @endif
                                @if(!empty($row['is_petani']))
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-teal-100 text-teal-800">Petani</span>
                                @endif
                                @if(!empty($row['rt_rw']) && $row['rt_rw'] !== '-')
                                    <span class="px-2 py-0.5 rounded-md font-mono text-[10px] font-bold bg-sky-50 text-sky-900 border border-sky-200">{{ $row['rt_rw'] }}</span>
                                @endif
                            </div>
                            <div class="text-[10px] text-slate-500 mt-0.5">
                                Belanja terakhir: {{ $row['last_purchase_at'] ?? '-' }}
                                @if(!empty($row['poktan']) && $row['poktan'] !== '-')
                                    &bull; Poktan: {{ $row['poktan'] }}
                                @endif
                            </div>
                        </td>
                        <td class="px-3 py-2.5 text-center">
                            <span class="px-2.5 py-1 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-extrabold">
                                {{ $row['jumlah_transaksi'] }}x
                            </span>
                            <div class="text-[10px] text-slate-500 mt-0.5">{{ $row['total_qty_fmt'] }} unit</div>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="font-semibold text-slate-800">Favorit: {{ $row['favorit'] ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500 line-clamp-2">{{ $row['items_summary'] }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            @php
                                $totalFiles = (int) ($row['total_proof_files'] ?? 0);
                                $proofTrx = (int) ($row['proof_trx_count'] ?? 0);
                                $totalTrx = (int) ($row['jumlah_transaksi'] ?? 0);
                                $sourcesList = (array) ($row['proof_sources'] ?? []);
                                $hasAnyPupuk = collect($row['transactions'] ?? [])->contains(fn($t) => !empty($t['has_pupuk']));
                                $initialProofLabel = $totalTrx === 1 && $totalFiles > 0
                                    ? "{$totalFiles}/5 File"
                                    : "{$totalFiles} File ({$proofTrx}/{$totalTrx} Nota)";
                            @endphp
                            <div class="flex items-center justify-center gap-1.5" x-data="{ rowRef: @js($row) }">
                                <template x-if="rowProofStats(rowRef).files > 0">
                                    <div class="flex flex-col items-center gap-0.5">
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold whitespace-nowrap"
                                              x-text="rowProofStats(rowRef).totalTrx === 1 ? `${rowProofStats(rowRef).files}/5 File` : `${rowProofStats(rowRef).files} File (${rowProofStats(rowRef).withProof}/${rowProofStats(rowRef).totalTrx} Nota)`">{{ $initialProofLabel }}</span>
                                        <span x-show="rowProofStats(rowRef).sources.length > 0"
                                              class="text-[10px] font-semibold text-[#134E5E] truncate max-w-[130px]"
                                              x-text="rowProofStats(rowRef).sources.join(', ')">{{ implode(', ', $sourcesList) }}</span>
                                    </div>
                                </template>
                                <template x-if="rowProofStats(rowRef).files === 0">
                                    <span class="px-2 py-0.5 rounded-full {{ $hasAnyPupuk ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' }} text-[10px] font-bold whitespace-nowrap">
                                        Belum Ada Bukti
                                    </span>
                                </template>
                                <button type="button"
                                        @click="openRowProofOrDetail(rowRef)"
                                        :title="rowProofStats(rowRef).files > 0 ? 'Lihat / Kelola Bukti Arsip' : 'Upload Bukti Transaksi'"
                                        :aria-label="rowProofStats(rowRef).files > 0 ? 'Lihat Bukti Arsip' : 'Upload Bukti Transaksi'"
                                        class="w-7 h-7 rounded-lg inline-flex items-center justify-center shrink-0 transition cursor-pointer"
                                        :class="rowProofStats(rowRef).files > 0 ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-[#134E5E] hover:bg-[#0F3D4C] text-white'">
                                    <template x-if="rowProofStats(rowRef).files > 0">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </template>
                                    <template x-if="rowProofStats(rowRef).files === 0">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                    </template>
                                </button>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 text-right font-extrabold text-[#16A34A]">
                            {{ $row['total_belanja_rp'] }}
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center justify-center gap-1.5">
                                <button
                                    type="button"
                                    @click='openDetail(@json($row))'
                                    title="Detail Riwayat Transaksi"
                                    aria-label="Detail Riwayat Transaksi"
                                    class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer transition"
                                >
                                    <x-action-icon name="detail" />
                                </button>
                                <a
                                    href="{{ route('penjualan.konsumen.print', ['start_date' => $startDate, 'end_date' => $endDate, 'key' => $row['key']]) }}"
                                    target="_blank"
                                    title="Cetak Riwayat Pembelian (A4)"
                                    aria-label="Cetak Riwayat Pembelian"
                                    class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white transition"
                                >
                                    <x-action-icon name="pdf" />
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                            Belum ada data transaksi customer pada rentang tanggal &amp; filter ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $customerHistoryPaginated->links('vendor.pagination.simkopdes') }}
        </div>
    </div>

    <!-- Modal Detail Riwayat Pembelian Customer -->
    <div
        x-show="detailOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4"
        @keydown.escape.window="detailOpen = false"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-3xl max-h-[88vh] flex flex-col overflow-hidden" @click.away="detailOpen = false">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="'Riwayat Pembelian — ' + (selectedRow?.nama ?? '')"></h3>
                    <p class="text-[11px] text-slate-500">
                        <span x-text="selectedRow?.wilayah ?? '-'"></span>
                        &bull; Total: <span class="font-bold text-emerald-700" x-text="selectedRow?.total_belanja_rp ?? ''"></span>
                        (<span x-text="(selectedRow?.jumlah_transaksi ?? 0) + 'x nota'"></span>)
                    </p>
                </div>
                <button type="button" @click="detailOpen = false" class="p-1.5 rounded-lg hover:bg-slate-200 text-slate-500 cursor-pointer">&times;</button>
            </div>

            <div class="p-5 overflow-y-auto space-y-3 text-xs">
                <div class="p-3 rounded-xl bg-emerald-50/60 border border-emerald-200 text-slate-700">
                    <span class="font-bold text-[#134E5E]">Produk Favorit:</span>
                    <span class="font-semibold" x-text="selectedRow?.favorit ?? '-'"></span>
                    <div class="text-[11px] text-slate-600 mt-0.5" x-text="selectedRow?.items_summary ?? ''"></div>
                </div>

                <!-- Filter Tanggal Transaksi, Pencarian & Status Bukti di Dalam Modal -->
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 grid sm:grid-cols-12 gap-2 items-end">
                    <div class="sm:col-span-4">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Cari Nota / Item / Sumber</label>
                        <input type="text" x-model="modalSearch" @input="modalPage = 1"
                               placeholder="No. Nota, barang, iPubers..."
                               class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Dari Tanggal</label>
                        <input type="date" x-model="modalDateFrom" @change="modalPage = 1"
                               class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Sampai Tanggal</label>
                        <input type="date" x-model="modalDateTo" @change="modalPage = 1"
                               class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                    </div>
                    <div class="sm:col-span-2 flex items-center gap-1">
                        <div class="flex-1 min-w-0">
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Bukti</label>
                            <select x-model="modalProofFilter" @change="modalPage = 1"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-1.5 py-1.5 text-xs font-semibold">
                                <option value="">Semua</option>
                                <option value="has_proof">Ada</option>
                                <option value="missing_proof">Belum</option>
                            </select>
                        </div>
                        <button type="button"
                                x-show="modalSearch || modalDateFrom || modalDateTo || modalProofFilter"
                                @click="resetModalFilters()"
                                title="Reset Filter Modal"
                                class="mt-4 px-2 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-[10px] font-bold text-slate-600 shrink-0 cursor-pointer">
                            ✕
                        </button>
                    </div>
                </div>

                <div class="space-y-2.5">
                    <template x-for="trx in paginatedModalTransactions" :key="trx.id">
                        <div class="border border-slate-200 rounded-xl p-3 bg-white">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                <div>
                                    <span class="font-mono font-extrabold text-[#134E5E]" x-text="trx.no_nota"></span>
                                    <span class="text-slate-400 mx-1">&bull;</span>
                                    <span class="text-slate-600" x-text="trx.tanggal"></span>
                                    <span class="text-slate-400 mx-1">&bull;</span>
                                    <span class="text-slate-500" x-text="'Kasir: ' + (trx.kasir || '-')"></span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-semibold" x-text="trx.metode"></span>
                                    <span class="font-extrabold text-slate-900" x-text="trx.total_rp"></span>
                                    <span x-show="(trx.proof_count || 0) > 0"
                                          class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold"
                                          x-text="`${trx.proof_count}/5 ${trx.external_app_source || 'Bukti'}`"></span>
                                    <span x-show="(trx.proof_count || 0) === 0"
                                          class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Belum Ada Bukti</span>
                                    <button type="button"
                                            @click="$dispatch('open-sale-proof-modal', trx)"
                                            :title="(trx.proof_count || 0) > 0 ? 'Lihat / Kelola Bukti Telegram Cloud' : 'Upload Bukti Transaksi Aplikasi Luar'"
                                            class="w-7 h-7 rounded-lg inline-flex items-center justify-center text-white transition cursor-pointer"
                                            :class="(trx.proof_count || 0) > 0 ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-[#134E5E] hover:bg-[#0F3D4C]'">
                                        <template x-if="(trx.proof_count || 0) > 0">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </template>
                                        <template x-if="(trx.proof_count || 0) === 0">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                        </template>
                                    </button>
                                    <a :href="trx.struk_url" target="_blank" title="Cetak Struk" aria-label="Cetak Struk"
                                       class="w-7 h-7 rounded-lg bg-sky-50 text-sky-700 hover:bg-sky-100 inline-flex items-center justify-center">
                                        <x-action-icon name="pdf" />
                                    </a>
                                </div>
                            </div>
                            <ul class="mt-2 space-y-1">
                                <template x-for="(it, ii) in (trx.items ?? [])" :key="ii">
                                    <li class="flex justify-between gap-2 text-[11px]">
                                        <span>
                                            <span class="font-semibold text-slate-800" x-text="it.nama"></span>
                                            <span class="text-[10px] px-1 rounded bg-slate-100 text-slate-600" x-text="it.sumber"></span>
                                            <span class="text-slate-500" x-text="'(' + it.qty_fmt + ' ' + it.satuan + ' × ' + it.harga_rp + ')'"></span>
                                        </span>
                                        <span class="font-bold text-slate-800" x-text="it.subtotal_rp"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>

                    <div x-show="filteredModalTransactions.length === 0" class="py-8 text-center rounded-xl border border-dashed border-slate-200 text-slate-400">
                        Tidak ada transaksi yang sesuai dengan filter tanggal/pencarian di atas.
                    </div>
                </div>

                <!-- Paginasi Daftar Transaksi di Dalam Modal -->
                <div x-show="filteredModalTransactions.length > 0" class="pt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                    <div class="flex items-center gap-2">
                        <select x-model.number="modalPerPage" @change="modalPage = 1" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold">
                            <option value="5">5</option>
                            <option value="10">10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                        <span>
                            Menampilkan
                            <strong x-text="((Math.min(modalPage, modalTotalPages) - 1) * Number(modalPerPage)) + 1"></strong>–<strong x-text="Math.min(Math.min(modalPage, modalTotalPages) * Number(modalPerPage), filteredModalTransactions.length)"></strong>
                            dari <strong x-text="filteredModalTransactions.length"></strong> transaksi
                        </span>
                    </div>
                    <div class="flex items-center gap-1" x-show="modalTotalPages > 1">
                        <button type="button" @click="modalPage = Math.max(1, modalPage - 1)" :disabled="modalPage <= 1"
                                class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 hover:bg-slate-50 cursor-pointer">‹</button>
                        <template x-for="p in modalTotalPages" :key="p">
                            <button type="button" @click="modalPage = p"
                                    class="px-2.5 py-1 rounded-lg text-xs font-semibold transition cursor-pointer"
                                    :class="Math.min(modalPage, modalTotalPages) === p ? 'bg-[#134E5E] text-white' : 'border border-slate-200 text-slate-700 hover:bg-slate-50'"
                                    x-text="p"></button>
                        </template>
                        <button type="button" @click="modalPage = Math.min(modalTotalPages, modalPage + 1)" :disabled="modalPage >= modalTotalPages"
                                class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 hover:bg-slate-50 cursor-pointer">›</button>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50 flex items-center justify-end gap-2">
                <a :href="printHistoryUrl(selectedRow)" target="_blank"
                   class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition">
                    🖨️ Cetak Riwayat (A4 + Kop Surat)
                </a>
                <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    @include('penjualan.partials.proof-modal')
</div>

@push('scripts')
<script>
window.KDKMP_CUST_REVENUE_TREND = @js($customerHistoryTrendChart ?? ['granularity' => 'daily', 'axis_title' => 'Hari / Tanggal', 'buckets' => [], 'series' => [], 'modes' => [], 'insights' => []]);

window.kdkmpCustomerRevenueTrendChart = function () {
    let payload = window.KDKMP_CUST_REVENUE_TREND || {};
    const domPayloadEl = document.querySelector('[data-cust-trend-payload]');
    if (domPayloadEl && domPayloadEl.textContent) {
        try {
            payload = JSON.parse(domPayloadEl.textContent);
            window.KDKMP_CUST_REVENUE_TREND = payload;
        } catch (e) {}
    }
    const buckets = Array.isArray(payload.buckets) ? payload.buckets : [];
    const fallbackSeries = Array.isArray(payload.series) ? payload.series : [];
    const modes = (payload.modes && typeof payload.modes === 'object') ? payload.modes : {
        sumber: {
            label: 'Sumber Barang (Total, Agrinas & UMKM)',
            subtitle: 'Klik chip untuk ON / OFF Total Omzet, Omzet Agrinas, atau Omzet UMKM, ganti tampilan Garis / Batang / Tabel, atau cetak via browser.',
            series: fallbackSeries,
        },
    };
    const insights = (payload.insights && typeof payload.insights === 'object') ? payload.insights : {};

    const initialEnabled = {};
    Object.values(modes).forEach(modeObj => {
        const list = Array.isArray(modeObj?.series) ? modeObj.series : [];
        list.forEach(s => {
            initialEnabled[String(s.key)] = Boolean(s.active_default);
        });
    });

    const primarySeries = Array.isArray(modes.sumber?.series) ? modes.sumber.series : fallbackSeries;
    let defaultIdx = Math.max(0, buckets.length - 1);
    for (let i = buckets.length - 1; i >= 0; i--) {
        if (primarySeries.some(s => (s.points[i] || 0) > 0)) {
            defaultIdx = i;
            break;
        }
    }

    return {
        viewMode: 'line',
        analysisMode: 'sumber',
        buckets,
        modes,
        fallbackSeries,
        insights,
        enabledMap: initialEnabled,
        hoverIdx: defaultIdx,
        get seriesList() {
            const m = this.modes[this.analysisMode];
            return Array.isArray(m?.series) ? m.series : this.fallbackSeries;
        },
        setAnalysisMode(mode) {
            if (this.modes[mode]) {
                this.analysisMode = mode;
            }
        },
        activeModeLabel() {
            return this.modes[this.analysisMode]?.label || 'Sumber Barang (Total, Agrinas & UMKM)';
        },
        activeModeSubtitle() {
            return this.modes[this.analysisMode]?.subtitle || 'Klik chip di bawah untuk ON / OFF seri grafik atau cetak via browser.';
        },
        isSeriesOn(key) {
            return Boolean(this.enabledMap[String(key)]);
        },
        toggleSeries(key) {
            const k = String(key);
            this.enabledMap[k] = !this.enabledMap[k];
        },
        setAllSeries(flag) {
            this.seriesList.forEach(s => {
                this.enabledMap[String(s.key)] = Boolean(flag);
            });
        },
        get activeSeries() {
            return this.seriesList.filter(s => this.isSeriesOn(s.key));
        },
        get activeBucketIdx() {
            if (!this.buckets.length) return 0;
            return Math.min(Math.max(0, this.hoverIdx), this.buckets.length - 1);
        },
        get activeBucket() {
            return this.buckets[this.activeBucketIdx] || null;
        },
        get maxY() {
            let maxVal = 0;
            this.activeSeries.forEach(s => {
                (s.points || []).forEach(v => {
                    if (Number(v) > maxVal) maxVal = Number(v);
                });
            });
            return maxVal > 0 ? maxVal : 100000;
        },
        get yTicks() {
            const m = this.maxY;
            const steps = 4;
            const ticks = [];
            for (let i = 0; i <= steps; i++) {
                const val = (m / steps) * i;
                ticks.push({
                    y: Math.round(254 - (i / steps) * 228),
                    label: this.formatCompactRp(val),
                });
            }
            return ticks;
        },
        slotW() {
            const n = Math.max(1, this.buckets.length);
            return 864 / n;
        },
        slotX(idx) {
            return 78 + idx * this.slotW();
        },
        centerX(idx) {
            return Math.round((this.slotX(idx) + this.slotW() / 2) * 10) / 10;
        },
        yCoord(val) {
            const v = Math.max(0, Number(val || 0));
            return Math.round((254 - (v / this.maxY) * 228) * 10) / 10;
        },
        linePoints(s) {
            return (s.points || []).map((v, idx) => this.centerX(idx) + ',' + this.yCoord(v)).join(' ');
        },
        groupedBarW() {
            const seriesCount = Math.max(1, this.activeSeries.length);
            const innerW = Math.max(6, this.slotW() * 0.78);
            return Math.max(2.5, Math.min(22, (innerW / seriesCount) - 1.2));
        },
        groupedBarX(idx, sIdx) {
            const count = Math.max(1, this.activeSeries.length);
            const bw = this.groupedBarW();
            const groupW = count * bw + (count - 1) * 1.2;
            return Math.round((this.centerX(idx) - groupW / 2 + sIdx * (bw + 1.2)) * 10) / 10;
        },
        shouldShowXLabel(idx) {
            const n = this.buckets.length;
            if (n <= 15) return true;
            return idx === 0 || idx === n - 1 || idx % 2 === 0;
        },
        grandNotaCount() {
            return this.buckets.reduce((acc, b) => acc + Number(b.nota_count || 0), 0);
        },
        formatCompactRp(v) {
            const num = Math.round(Number(v || 0));
            if (num <= 0) return 'Rp 0';
            if (num >= 1000000000) return 'Rp ' + (num / 1000000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' M';
            if (num >= 1000000) return 'Rp ' + (num / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
            if (num >= 1000) return 'Rp ' + Math.round(num / 1000).toLocaleString('id-ID') + ' rb';
            return 'Rp ' + num.toLocaleString('id-ID');
        },
        formatRp(v) {
            const num = Math.round(Number(v || 0));
            return 'Rp ' + num.toLocaleString('id-ID');
        },
        escHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        },
        onChartHover(ev) {
            const target = ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('[data-bidx]') : null;
            if (!target) return;
            const idx = parseInt(target.getAttribute('data-bidx'), 10);
            if (!Number.isNaN(idx) && idx >= 0 && idx < this.buckets.length && idx !== this.hoverIdx) {
                this.hoverIdx = idx;
            }
        },
        svgChartMarkup() {
            const ticksHtml = this.yTicks.map(tick => (
                `<g>` +
                `<line x1="78" y1="${tick.y}" x2="942" y2="${tick.y}" stroke="#E2E8F0" stroke-dasharray="3 3" />` +
                `<text x="70" y="${tick.y + 4}" text-anchor="end" font-size="10" fill="#64748B" font-weight="600">${this.escHtml(tick.label)}</text>` +
                `</g>`
            )).join('');

            const activeIdx = this.activeBucketIdx;
            const isBar = this.viewMode === 'bar';
            const isLine = this.viewMode === 'line';
            const activeList = this.activeSeries;

            const slotsHtml = this.buckets.map((b, idx) => {
                const slotFill = activeIdx === idx ? 'rgba(19, 78, 94, 0.06)' : 'transparent';
                const barsHtml = isBar ? activeList.map((s, sIdx) => {
                    const y = this.yCoord((s.points || [])[idx] || 0);
                    const h = Math.max(2, 254 - y);
                    return `<rect data-bidx="${idx}" x="${this.groupedBarX(idx, sIdx)}" y="${y}" width="${this.groupedBarW()}" height="${h}" fill="${this.escHtml(s.color)}" rx="2" class="cursor-pointer" />`;
                }).join('') : '';

                const labelHtml = this.shouldShowXLabel(idx)
                    ? `<text data-bidx="${idx}" x="${this.centerX(idx)}" y="274" text-anchor="middle" font-size="10" font-weight="${activeIdx === idx ? '800' : '600'}" fill="${activeIdx === idx ? '#134E5E' : '#64748B'}" class="cursor-pointer">${this.escHtml(b.label)}</text>`
                    : '';

                return `<g>` +
                    `<rect data-bidx="${idx}" x="${this.slotX(idx)}" y="18" width="${this.slotW()}" height="236" fill="${slotFill}" class="cursor-pointer" />` +
                    barsHtml +
                    labelHtml +
                    `</g>`;
            }).join('');

            const linesHtml = isLine ? activeList.map(s => {
                const col = this.escHtml(s.color);
                const dotsHtml = (s.points || []).map((val, idx) => {
                    const isFocused = activeIdx === idx;
                    return `<circle data-bidx="${idx}" cx="${this.centerX(idx)}" cy="${this.yCoord(val)}" r="${isFocused ? 5 : 3}" fill="${isFocused ? '#ffffff' : col}" stroke="${col}" stroke-width="2" class="cursor-pointer" />`;
                }).join('');
                return `<g>` +
                    `<polyline fill="none" stroke="${col}" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" points="${this.linePoints(s)}" />` +
                    dotsHtml +
                    `</g>`;
            }).join('') : '';

            return `<svg viewBox="0 0 960 300" class="w-full min-w-[660px] h-auto select-none">${ticksHtml}${slotsHtml}${linesHtml}</svg>`;
        },
        printChart() {
            const card = document.getElementById('customer-revenue-trend-card');
            if (!card) { window.print(); return; }
            const hiddenEls = [];
            let cur = card;
            while (cur && cur !== document.body) {
                const parent = cur.parentElement;
                if (parent) {
                    Array.from(parent.children).forEach(child => {
                        if (child !== cur && !child.classList.contains('kdkmp-print-hidden')) {
                            child.classList.add('kdkmp-print-hidden');
                            hiddenEls.push(child);
                        }
                    });
                }
                cur = parent;
            }
            document.body.classList.add('kdkmp-print-chart-mode');
            const cleanup = () => {
                document.body.classList.remove('kdkmp-print-chart-mode');
                hiddenEls.forEach(el => el.classList.remove('kdkmp-print-hidden'));
                window.removeEventListener('afterprint', cleanup);
            };
            window.addEventListener('afterprint', cleanup);
            setTimeout(() => window.print(), 60);
            setTimeout(cleanup, 3000);
        }
    };
};
</script>
@endpush

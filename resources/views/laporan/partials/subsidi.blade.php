<div
    x-data="{
        detailOpen: false,
        selectedRow: null,
        basePrintUrl: '{{ route('laporan.subsidi.customer-print') }}',
        startDate: '{{ $startDate }}',
        endDate: '{{ $endDate }}',
        productId: '{{ request('product_id') }}',
        openDetail(row) {
            this.selectedRow = row;
            this.detailOpen = true;
        },
        printHistoryUrl(row) {
            if (!row) return '#';
            const params = new URLSearchParams({
                start_date: this.startDate,
                end_date: this.endDate,
                key: row.key,
            });
            if (this.productId) {
                params.set('product_id', this.productId);
            }
            return this.basePrintUrl + '?' + params.toString();
        }
    }"
    class="space-y-5"
>
    <!-- KPI Ringkasan Sebaran Barang Subsidi -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="text-[11px] font-semibold text-slate-500">Total Konsumen Penerima</div>
            <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($subsidiSummary['total_konsumen'] ?? 0) }} Konsumen</div>
            <div class="text-[10.5px] text-emerald-700 font-semibold mt-0.5">Warga Desa: {{ number_format($subsidiSummary['warga_desa_konsumen'] ?? 0) }} org</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
            <div class="text-[11px] font-semibold text-emerald-800">Tepat Sasaran (Warga Desa)</div>
            <div class="text-lg font-black text-[#16A34A] mt-1">{{ number_format($subsidiSummary['warga_desa_pct'] ?? 0, 1, ',', '.') }}%</div>
            <div class="text-[10.5px] text-emerald-700 mt-0.5">Porsi volume tersalurkan ke warga desa</div>
        </div>
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="text-[11px] font-semibold text-slate-500">Total Transaksi Subsidi</div>
            <div class="text-lg font-black text-slate-800 mt-1">{{ number_format($subsidiSummary['total_transaksi'] ?? 0) }}x Nota</div>
            <div class="text-[10.5px] text-slate-400 mt-0.5">Periode terpilih</div>
        </div>
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="text-[11px] font-semibold text-slate-500">Total Volume Barang</div>
            <div class="text-lg font-black text-[#134E5E] mt-1">{{ $subsidiSummary['total_qty_fmt'] ?? '0' }} unit</div>
            <div class="text-[10.5px] text-slate-400 mt-0.5">Termasuk pupuk &amp; produk subsidi</div>
        </div>
        <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200 shadow-2xs col-span-2 lg:col-span-1">
            <div class="text-[11px] font-semibold text-amber-800">Total Nilai Subsidi</div>
            <div class="text-lg font-black text-amber-700 mt-1">{{ $subsidiSummary['total_nilai_rp'] ?? rupiah(0) }}</div>
            <div class="text-[10.5px] text-amber-700 mt-0.5">Nilai transaksi barang berlabel subsidi</div>
        </div>
    </div>

    <!-- Grafik Sebaran Barang Subsidi (Pure SVG & Progress Bars, Offline-Ready) -->
    @php
        $wargaRow = collect($subsidiWilayahChart ?? [])->firstWhere('label', 'Warga Desa');
        $luarRow = collect($subsidiWilayahChart ?? [])->firstWhere('label', 'Luar Desa');
        $umumRow = collect($subsidiWilayahChart ?? [])->firstWhere('label', 'Umum (Tanpa Profil)');

        $pctWarga = (float) ($wargaRow['pct'] ?? 0);
        $pctLuar = (float) ($luarRow['pct'] ?? 0);
        $pctUmum = max(0, (float) ($umumRow['pct'] ?? 0));

        $circ = 2 * pi() * 44; // r = 44 => ~276.46
        $dashWarga = ($pctWarga / 100) * $circ;
        $dashLuar = ($pctLuar / 100) * $circ;
        $dashUmum = ($pctUmum / 100) * $circ;
    @endphp
    <div class="grid lg:grid-cols-12 gap-4">
        <!-- Grafik 1: Verifikasi Penerima Warga Desa vs Luar Desa -->
        <div class="lg:col-span-5 rounded-2xl border border-slate-200 bg-slate-50/40 p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h4 class="text-sm font-extrabold text-[#134E5E]">Grafik Verifikasi Penerima Subsidi</h4>
                    <p class="text-[11px] text-slate-500">Memastikan barang subsidi diterima oleh Warga Desa</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                    {{ number_format($pctWarga, 1, ',', '.') }}% Warga Desa
                </span>
            </div>

            <div class="flex flex-col sm:flex-row items-center gap-5">
                <div class="relative w-36 h-36 flex-shrink-0">
                    <svg viewBox="0 0 120 120" class="w-36 h-36 -rotate-90">
                        <circle cx="60" cy="60" r="44" fill="none" stroke="#E2E8F0" stroke-width="16" />
                        @if($dashWarga > 0)
                            <circle cx="60" cy="60" r="44" fill="none" stroke="#16A34A" stroke-width="16"
                                stroke-dasharray="{{ round($dashWarga, 2) }} {{ round($circ, 2) }}"
                                stroke-dashoffset="0" />
                        @endif
                        @if($dashLuar > 0)
                            <circle cx="60" cy="60" r="44" fill="none" stroke="#F59E0B" stroke-width="16"
                                stroke-dasharray="{{ round($dashLuar, 2) }} {{ round($circ, 2) }}"
                                stroke-dashoffset="{{ round(-$dashWarga, 2) }}" />
                        @endif
                        @if($dashUmum > 0)
                            <circle cx="60" cy="60" r="44" fill="none" stroke="#64748B" stroke-width="16"
                                stroke-dasharray="{{ round($dashUmum, 2) }} {{ round($circ, 2) }}"
                                stroke-dashoffset="{{ round(-($dashWarga + $dashLuar), 2) }}" />
                        @endif
                    </svg>
                    <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                        <div class="text-lg font-black text-[#134E5E]">{{ number_format($pctWarga, 0) }}%</div>
                        <div class="text-[10px] font-semibold text-slate-500">Warga Desa</div>
                    </div>
                </div>

                <div class="flex-1 w-full space-y-2.5 text-xs">
                    @foreach([
                        ['row' => $wargaRow, 'dot' => 'bg-[#16A34A]', 'bar' => 'bg-[#16A34A]', 'title' => 'Warga Desa'],
                        ['row' => $luarRow, 'dot' => 'bg-amber-500', 'bar' => 'bg-amber-500', 'title' => 'Luar Desa'],
                        ['row' => $umumRow, 'dot' => 'bg-slate-500', 'bar' => 'bg-slate-500', 'title' => 'Umum (Tanpa Profil)'],
                    ] as $seg)
                        @php $sr = $seg['row'] ?? ['qty_fmt' => '0', 'transaksi' => 0, 'pct' => 0, 'nilai_rp' => rupiah(0)]; @endphp
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="inline-flex items-center gap-1.5 font-bold text-slate-700">
                                    <span class="w-2.5 h-2.5 rounded-full {{ $seg['dot'] }}"></span>
                                    {{ $seg['title'] }}
                                </span>
                                <span class="font-bold text-slate-900">{{ $sr['qty_fmt'] }} unit ({{ number_format((float) $sr['pct'], 1, ',', '.') }}%)</span>
                            </div>
                            <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                                <div class="h-full rounded-full {{ $seg['bar'] }}" style="width: {{ min(100, (float) $sr['pct']) }}%"></div>
                            </div>
                            <div class="text-[10px] text-slate-500 mt-0.5">{{ $sr['transaksi'] }} nota &bull; {{ $sr['nilai_rp'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Grafik 2: Distribusi per Barang Subsidi -->
        <div class="lg:col-span-7 rounded-2xl border border-slate-200 bg-slate-50/40 p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h4 class="text-sm font-extrabold text-[#134E5E]">Grafik Sebaran per Barang Subsidi (Termasuk Pupuk)</h4>
                    <p class="text-[11px] text-slate-500">Proporsi volume terjual &amp; tingkat penerimaan oleh Warga Desa per produk</p>
                </div>
            </div>

            <div class="space-y-3 max-h-60 overflow-y-auto pr-1">
                @forelse($subsidiProductChart ?? [] as $pc)
                    <div class="text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                            <div class="font-bold text-slate-800 flex items-center gap-1.5">
                                <span>{{ $pc['nama'] }}</span>
                                <span class="font-mono text-[10px] text-slate-400">({{ $pc['sku'] }})</span>
                                @if(!empty($pc['is_pupuk']))
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-bold">PUPUK e-RDKK</span>
                                @endif
                            </div>
                            <div class="text-right">
                                <span class="font-extrabold text-[#134E5E]">{{ $pc['qty_fmt'] }} {{ $pc['satuan'] }}</span>
                                <span class="text-[10px] text-slate-500 ml-1">({{ $pc['nilai_rp'] }})</span>
                            </div>
                        </div>
                        <div class="w-full h-3 rounded-full bg-slate-200 overflow-hidden flex">
                            <div class="h-full bg-[#134E5E] transition-all" style="width: {{ min(100, (float) $pc['pct']) }}%"></div>
                        </div>
                        <div class="flex justify-between text-[10px] text-slate-500 mt-0.5">
                            <span>Share total sebaran: {{ number_format((float) $pc['pct'], 1, ',', '.') }}%</span>
                            <span class="font-semibold text-emerald-700">Diterima Warga Desa: {{ number_format((float) $pc['warga_desa_pct'], 1, ',', '.') }}%</span>
                        </div>
                    </div>
                @empty
                    <div class="py-10 text-center text-xs text-slate-400">
                        Belum ada penyaluran barang subsidi atau pupuk e-RDKK pada periode dan filter ini.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Grafik 3: Tren Penjualan Harian / Bulanan Multi-Barang Subsidi (Garis, Batang, Tabel + Cetak Browser) -->
    @php
        $trendData = $subsidiTrendChart ?? ['granularity' => 'daily', 'axis_title' => 'Hari / Tanggal', 'buckets' => [], 'series' => []];
        $isMonthlyTrend = ($trendData['granularity'] ?? 'daily') === 'monthly';
        $activeFilterBadges = array_filter([
            request('asal_wilayah') ? 'Wilayah: ' . request('asal_wilayah') : null,
            request('rw') ? 'RW ' . request('rw') : null,
            request('rt') ? 'RT ' . request('rt') : null,
            request('status_konsumen') ? 'Segmen: ' . ucfirst(request('status_konsumen')) : null,
            request('q') ? 'Cari: "' . request('q') . '"' : null,
        ]);
    @endphp
    <div
        id="subsidi-trend-chart-card"
        x-data="kdkmpSubsidiTrendChart()"
        class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-4"
    >
        <!-- Header Khusus Cetak Browser -->
        <div class="hidden kdkmp-print-only border-b-2 border-[#134E5E] pb-3 mb-2">
            <div class="text-xs font-bold uppercase text-slate-500">{{ kdkmp_setting('gerai_name', 'KDKMP Monitoring') }}</div>
            <div class="text-base font-black text-[#134E5E]">
                Laporan Grafik Tren Penjualan Barang Subsidi ({{ $isMonthlyTrend ? 'Per Bulan' : 'Per Hari / Tanggal' }})
            </div>
            <div class="text-[11px] text-slate-600 mt-0.5">
                Periode: <strong>{{ format_tanggal_id($startDate) }}</strong> s/d <strong>{{ format_tanggal_id($endDate) }}</strong>
                @if(!empty($activeFilterBadges))
                    &bull; {{ implode(' • ', $activeFilterBadges) }}
                @endif
                &bull; Dicetak: {{ format_tanggal_id(now(kdkmp_setting('timezone', 'Asia/Jakarta')), true) }}
            </div>
        </div>

        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h4 class="text-sm sm:text-base font-extrabold text-[#134E5E] flex flex-wrap items-center gap-2">
                    <span>📈 Tren Penjualan Barang Subsidi ({{ $isMonthlyTrend ? 'Per Bulan' : 'Per Hari / Tanggal' }})</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-[#134E5E] border border-teal-200">
                        Sumbu X: {{ $trendData['axis_title'] ?? 'Hari / Tanggal' }} &bull; Sumbu Y: Qty
                    </span>
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Klik chip barang di bawah untuk menyalakan (<strong>ON</strong>) atau mematikan (<strong>OFF</strong>) perbandingan barang subsidi lain di grafik, ganti tampilan ke <strong>Garis / Batang / Tabel</strong>, atau cetak langsung lewat browser.
                </p>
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

        <template x-if="seriesList.length > 0 && buckets.length > 0">
            <div class="space-y-3">
                <!-- Toggle ON/OFF Per Barang Subsidi -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <span class="font-bold text-slate-700">
                            Pilih Barang Subsidi untuk Ditampilkan (<span x-text="activeSeries.length"></span>/<span x-text="seriesList.length"></span> aktif):
                        </span>
                        <div class="flex items-center gap-2 kdkmp-print-hide">
                            <button type="button" @click="setAllSeries(true)" class="text-[#134E5E] font-bold hover:underline cursor-pointer">Nyalakan Semua</button>
                            <span class="text-slate-300">|</span>
                            <button type="button" @click="setAllSeries(false)" class="text-slate-500 font-semibold hover:underline cursor-pointer">Matikan Semua</button>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="s in seriesList" :key="s.product_id">
                            <button
                                type="button"
                                @click="toggleSeries(s.product_id)"
                                :class="isSeriesOn(s.product_id) ? 'bg-white border-slate-300 text-slate-800 shadow-2xs' : 'bg-slate-100/80 border-slate-200 text-slate-400 opacity-70'"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11px] font-bold transition cursor-pointer"
                            >
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="'background:' + (isSeriesOn(s.product_id) ? s.color : '#94A3B8')"></span>
                                <span x-text="s.nama"></span>
                                <span class="text-[10px] font-semibold" :class="isSeriesOn(s.product_id) ? 'text-slate-500' : 'text-slate-400'"
                                      x-text="'(' + s.total_qty_fmt + ' ' + s.satuan + ')'"></span>
                                <span class="text-[9px] px-1.5 py-0.2 rounded-full font-extrabold"
                                      :class="isSeriesOn(s.product_id) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-500'"
                                      x-text="isSeriesOn(s.product_id) ? 'ON' : 'OFF'"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <template x-if="activeSeries.length === 0">
                    <div class="py-8 text-center rounded-xl border border-dashed border-slate-300 text-xs text-slate-500">
                        Semua barang sedang <strong>OFF</strong>. Klik salah satu chip barang di atas untuk menampilkan grafik.
                    </div>
                </template>

                <template x-if="activeSeries.length > 0">
                    <div class="space-y-3">
                        <!-- Hover Info Strip (untuk Garis & Batang) -->
                        <div x-show="viewMode !== 'table'" class="rounded-xl bg-teal-50/60 border border-teal-200/80 px-3.5 py-2 text-[11px] flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold text-slate-500">Periode:</span>
                                <strong class="text-[#134E5E] ml-1" x-text="activeBucket ? activeBucket.full_label : '-'"></strong>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <template x-for="s in activeSeries" :key="'tip-' + s.product_id">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full" :style="'background:' + s.color"></span>
                                        <span class="text-slate-600" x-text="s.nama + ':'"></span>
                                        <strong class="text-slate-900" x-text="formatQty(s.points[activeBucketIdx] || 0) + ' ' + s.satuan"></strong>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Mode 1 & 2: SVG Grafik Garis / Grafik Batang -->
                        <div
                            x-show="viewMode !== 'table'"
                            class="overflow-x-auto"
                            @mousemove="onChartHover($event)"
                            @click="onChartHover($event)"
                            x-html="svgChartMarkup()"
                        ></div>

                        <!-- Mode 3: Tabel Rincian Matriks (Sumbu X vs Produk ON) -->
                        <div x-show="viewMode === 'table'" x-cloak class="overflow-x-auto rounded-xl border border-slate-200">
                            <table class="w-full text-xs simkop-table">
                                <thead>
                                    <tr>
                                        <th class="px-3 py-2 text-left">{{ $trendData['axis_title'] ?? 'Periode' }}</th>
                                        <template x-for="s in activeSeries" :key="'th-' + s.product_id">
                                            <th class="px-3 py-2 text-right">
                                                <span x-text="s.nama"></span>
                                                <span class="font-normal opacity-80" x-text="'(' + s.satuan + ')'"></span>
                                            </th>
                                        </template>
                                        <th class="px-3 py-2 text-right">Total Qty</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <template x-for="(b, idx) in buckets" :key="'tr-' + b.key">
                                        <tr class="hover:bg-slate-50">
                                            <td class="px-3 py-1.5 font-semibold text-slate-800 whitespace-nowrap" x-text="b.full_label"></td>
                                            <template x-for="s in activeSeries" :key="'td-' + s.product_id + '-' + idx">
                                                <td class="px-3 py-1.5 text-right font-mono"
                                                    :class="(s.points[idx] || 0) > 0 ? 'font-bold text-slate-900' : 'text-slate-300'"
                                                    x-text="formatQty(s.points[idx] || 0)"></td>
                                            </template>
                                            <td class="px-3 py-1.5 text-right font-mono font-extrabold text-[#134E5E]" x-text="formatQty(bucketSum(idx))"></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot class="bg-slate-50 font-extrabold text-[#134E5E]">
                                    <tr>
                                        <td class="px-3 py-2">TOTAL PERIODE</td>
                                        <template x-for="s in activeSeries" :key="'ft-' + s.product_id">
                                            <td class="px-3 py-2 text-right font-mono" x-text="s.total_qty_fmt"></td>
                                        </template>
                                        <td class="px-3 py-2 text-right font-mono" x-text="formatQty(grandTotalActive())"></td>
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
                Belum ada transaksi barang subsidi pada periode dan filter ini untuk ditampilkan di grafik tren.
            </div>
        </template>
    </div>

    <!-- Rekapitulasi Sebaran per RT / RW -->
    @if(!empty($subsidiRtRwRecap) && count($subsidiRtRwRecap) > 0)
        <div class="rounded-2xl border border-slate-200 bg-slate-50/40 p-4">
            <div class="flex items-center justify-between mb-2.5">
                <div>
                    <h4 class="text-sm font-extrabold text-[#134E5E]">Rekap Penyaluran Barang Subsidi per RT / RW</h4>
                    <p class="text-[11px] text-slate-500">Pengelompokan otomatis berdasarkan RT &amp; RW standar 3 digit Dukcapil.</p>
                </div>
            </div>
            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-xs simkop-table">
                    <thead>
                        <tr>
                            <th class="px-3 py-2 text-left">RT / RW</th>
                            <th class="px-3 py-2 text-left">Wilayah</th>
                            <th class="px-3 py-2 text-center">Penerima</th>
                            <th class="px-3 py-2 text-center">Transaksi</th>
                            <th class="px-3 py-2 text-center">Total Qty</th>
                            <th class="px-3 py-2 text-right">Total Nilai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($subsidiRtRwRecap as $rec)
                            <tr>
                                <td class="px-3 py-1.5 font-mono font-bold text-sky-900">{{ $rec['label'] }}</td>
                                <td class="px-3 py-1.5">{{ $rec['wilayah'] }}</td>
                                <td class="px-3 py-1.5 text-center">{{ $rec['konsumen_count'] }} org</td>
                                <td class="px-3 py-1.5 text-center font-bold">{{ $rec['transaksi'] }}x</td>
                                <td class="px-3 py-1.5 text-center">{{ $rec['qty_fmt'] }} unit</td>
                                <td class="px-3 py-1.5 text-right font-extrabold text-[#134E5E]">{{ $rec['nilai_rp'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Tabel Konsumen Penerima Barang Subsidi (Dengan Paginasi) -->
    <div>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
            <div>
                <h3 class="text-sm font-extrabold text-[#134E5E]">Daftar Konsumen Penerima Barang Subsidi</h3>
                <p class="text-[11px] text-slate-500">Klik Detail untuk memeriksa rincian barang subsidi &amp; nota, atau Cetak Riwayat A4 dengan Kop Surat.</p>
            </div>
            <form method="GET" action="{{ route('laporan.index') }}" class="flex items-center gap-2 text-xs">
                @foreach(request()->except('per_page', 'page') as $k => $v)
                    @if($v !== null && $v !== '')
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                <span class="text-slate-500">Baris:</span>
                <select name="per_page" onchange="this.form.submit()" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold">
                    @foreach([10, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-2.5 text-center w-12">No</th>
                        <th class="px-3 py-2.5 text-left">Nama Konsumen</th>
                        <th class="px-3 py-2.5 text-center w-36">Jumlah Transaksi</th>
                        <th class="px-3 py-2.5 text-center w-52">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($subsidiPaginated as $idx => $row)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5 text-center font-semibold text-slate-600">
                                {{ $subsidiPaginated->firstItem() + $idx }}
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-bold text-slate-800">{{ $row['nama'] }}</span>
                                    @if(!empty($row['is_warga_desa']))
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
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    {{ $row['items_summary'] }} &bull; <span class="font-semibold text-[#134E5E]">{{ $row['total_belanja_rp'] }}</span>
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
                                <div class="flex items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        @click='openDetail(@json($row))'
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer transition"
                                    >
                                        Detail
                                    </button>
                                    <a
                                        href="{{ route('laporan.subsidi.customer-print', ['start_date' => $startDate, 'end_date' => $endDate, 'product_id' => request('product_id'), 'key' => $row['key']]) }}"
                                        target="_blank"
                                        class="px-2.5 py-1.5 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-[11px] font-bold transition"
                                    >
                                        Cetak Riwayat
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-slate-400">
                                Belum ada data konsumen penerima barang subsidi pada filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $subsidiPaginated->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Detail Riwayat Penerimaan Barang Subsidi Konsumen -->
    <div
        x-show="detailOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4"
        @keydown.escape.window="detailOpen = false"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-3xl max-h-[88vh] flex flex-col overflow-hidden" @click.away="detailOpen = false">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="'Detail Penerimaan Barang Subsidi — ' + (selectedRow?.nama ?? '')"></h3>
                    <p class="text-[11px] text-slate-500">
                        <span x-text="selectedRow?.wilayah ?? '-'"></span>
                        &bull; NIK: <span class="font-mono" x-text="selectedRow?.nik_masked ?? '-'"></span>
                        &bull; Total: <span class="font-bold text-emerald-700" x-text="selectedRow?.total_belanja_rp ?? ''"></span>
                    </p>
                </div>
                <button type="button" @click="detailOpen = false" class="p-1.5 rounded-lg hover:bg-slate-200 text-slate-500 cursor-pointer">&times;</button>
            </div>

            <div class="p-5 overflow-y-auto space-y-3 text-xs">
                <div class="p-3 rounded-xl bg-emerald-50/60 border border-emerald-200 text-slate-700">
                    <span class="font-bold text-[#134E5E]">Ringkasan Barang Subsidi Diterima:</span>
                    <span x-text="selectedRow?.items_summary ?? '-'"></span>
                </div>

                <div class="space-y-2.5">
                    <template x-for="(trx, ti) in (selectedRow?.transactions ?? [])" :key="ti">
                        <div class="border border-slate-200 rounded-xl p-3 bg-white">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                <div>
                                    <span class="font-mono font-extrabold text-[#134E5E]" x-text="trx.no_nota"></span>
                                    <span class="text-slate-400 mx-1">&bull;</span>
                                    <span class="text-slate-600" x-text="trx.tanggal"></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-semibold" x-text="trx.metode"></span>
                                    <span class="font-extrabold text-slate-900" x-text="trx.total_rp"></span>
                                </div>
                            </div>
                            <ul class="mt-2 space-y-1">
                                <template x-for="(it, ii) in (trx.items ?? [])" :key="ii">
                                    <li class="flex justify-between gap-2 text-[11px]">
                                        <span>
                                            <span class="font-semibold text-slate-800" x-text="it.nama"></span>
                                            <span class="text-slate-500" x-text="'(' + it.qty_fmt + ' ' + it.satuan + ' × ' + it.harga_rp + ')'"></span>
                                        </span>
                                        <span class="font-bold text-slate-800" x-text="it.subtotal_rp"></span>
                                    </li>
                                </template>
                            </ul>
                            <template x-if="trx.pupuk_info">
                                <div class="text-[10px] text-emerald-700 font-semibold mt-1.5" x-text="'Pupuk e-RDKK: ' + trx.pupuk_info"></div>
                            </template>
                        </div>
                    </template>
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
</div>

@push('scripts')
<script>
window.KDKMP_SUBSIDI_TREND = @js($subsidiTrendChart ?? ['granularity' => 'daily', 'axis_title' => 'Hari / Tanggal', 'buckets' => [], 'series' => []]);

window.kdkmpSubsidiTrendChart = function () {
    const payload = window.KDKMP_SUBSIDI_TREND || {};
    const buckets = Array.isArray(payload.buckets) ? payload.buckets : [];
    const seriesList = Array.isArray(payload.series) ? payload.series : [];
    const initialEnabled = {};
    seriesList.forEach(s => {
        initialEnabled[String(s.product_id)] = Boolean(s.active_default);
    });

    // Pilih bucket default yang punya penjualan, atau bucket terakhir
    let defaultIdx = Math.max(0, buckets.length - 1);
    for (let i = buckets.length - 1; i >= 0; i--) {
        if (seriesList.some(s => (s.points[i] || 0) > 0)) {
            defaultIdx = i;
            break;
        }
    }

    return {
        viewMode: 'line',
        buckets,
        seriesList,
        enabledMap: initialEnabled,
        hoverIdx: defaultIdx,
        isSeriesOn(pid) {
            return Boolean(this.enabledMap[String(pid)]);
        },
        toggleSeries(pid) {
            const k = String(pid);
            this.enabledMap[k] = !this.enabledMap[k];
        },
        setAllSeries(flag) {
            this.seriesList.forEach(s => {
                this.enabledMap[String(s.product_id)] = Boolean(flag);
            });
        },
        get activeSeries() {
            return this.seriesList.filter(s => this.isSeriesOn(s.product_id));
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
            return maxVal > 0 ? maxVal : 1;
        },
        get yTicks() {
            const m = this.maxY;
            const steps = 4;
            const ticks = [];
            for (let i = 0; i <= steps; i++) {
                const val = (m / steps) * i;
                ticks.push({
                    y: Math.round(254 - (i / steps) * 228),
                    label: this.formatQty(Math.round(val * 10) / 10),
                });
            }
            return ticks;
        },
        slotW() {
            const n = Math.max(1, this.buckets.length);
            return 882 / n;
        },
        slotX(idx) {
            return 60 + idx * this.slotW();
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
            const innerW = Math.max(6, this.slotW() * 0.76);
            return Math.max(3, Math.min(24, (innerW / seriesCount) - 1.5));
        },
        groupedBarX(idx, sIdx) {
            const count = Math.max(1, this.activeSeries.length);
            const bw = this.groupedBarW();
            const groupW = count * bw + (count - 1) * 1.5;
            return Math.round((this.centerX(idx) - groupW / 2 + sIdx * (bw + 1.5)) * 10) / 10;
        },
        shouldShowXLabel(idx) {
            const n = this.buckets.length;
            if (n <= 15) return true;
            return idx === 0 || idx === n - 1 || idx % 2 === 0;
        },
        bucketSum(idx) {
            return this.activeSeries.reduce((acc, s) => acc + Number((s.points || [])[idx] || 0), 0);
        },
        grandTotalActive() {
            return this.activeSeries.reduce((acc, s) => acc + Number(s.total_qty || 0), 0);
        },
        formatQty(v) {
            const num = Number(v || 0);
            if (Number.isInteger(num)) return num.toLocaleString('id-ID');
            return num.toLocaleString('id-ID', { maximumFractionDigits: 2 });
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
                `<line x1="60" y1="${tick.y}" x2="942" y2="${tick.y}" stroke="#E2E8F0" stroke-dasharray="3 3" />` +
                `<text x="52" y="${tick.y + 4}" text-anchor="end" font-size="10" fill="#64748B" font-weight="600">${this.escHtml(tick.label)}</text>` +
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
                    return `<circle data-bidx="${idx}" cx="${this.centerX(idx)}" cy="${this.yCoord(val)}" r="${isFocused ? 5 : 3.2}" fill="${isFocused ? '#ffffff' : col}" stroke="${col}" stroke-width="2" class="cursor-pointer" />`;
                }).join('');
                return `<g>` +
                    `<polyline fill="none" stroke="${col}" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" points="${this.linePoints(s)}" />` +
                    dotsHtml +
                    `</g>`;
            }).join('') : '';

            return `<svg viewBox="0 0 960 300" class="w-full min-w-[640px] h-auto select-none">${ticksHtml}${slotsHtml}${linesHtml}</svg>`;
        },
        printChart() {
            const card = document.getElementById('subsidi-trend-chart-card');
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

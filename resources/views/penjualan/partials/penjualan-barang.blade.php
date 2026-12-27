@php
    $top7Payload = [
        'omzet' => collect($productSalesTopCharts['omzet'] ?? ($productSalesTopChart ?? []))->values()->all(),
        'qty' => collect($productSalesTopCharts['qty'] ?? [])->values()->all(),
        'freq' => collect($productSalesTopCharts['freq'] ?? [])->values()->all(),
    ];
    $activeSort = request('sort', 'total_omzet');
    $activeDir = strtolower((string) request('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
    $hasMixedUnits = (bool) ($productSalesSummary['has_mixed_units'] ?? false);
@endphp

<div data-kdkmp-ajax-root class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Penjualan Barang (Peringkat Produk Terlaris)</h1>
            <p class="text-xs text-slate-500">Analisis peringkat produk paling laku berdasarkan <strong>Omzet (Rp)</strong>, <strong>Frekuensi Nota (x)</strong>, maupun <strong>Volume Qty</strong> agar adil lintas satuan (Kg, Pcs, Sak, Tabung).</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('penjualan.barang.print', request()->query()) }}"
                data-base-url="{{ route('penjualan.barang.print') }}"
                data-kdkmp-ajax-export-link
                target="_blank"
                class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition"
            >
                🖨️ Preview &amp; Cetak A4 (Kop Surat)
            </a>
            <a
                href="{{ route('penjualan.barang.excel', request()->query()) }}"
                data-base-url="{{ route('penjualan.barang.excel') }}"
                data-kdkmp-ajax-export-link
                class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition"
            >
                📊 Ekspor Excel (.xlsx)
            </a>
        </div>
    </div>

    <!-- Filter Bar (Live AJAX Tanpa Refresh) -->
    @php
        $pbResetStart = now(kdkmp_setting('timezone', 'Asia/Jakarta'))->startOfMonth()->toDateString();
        $pbResetEnd = now(kdkmp_setting('timezone', 'Asia/Jakarta'))->endOfMonth()->toDateString();
    @endphp
    <form method="GET" action="{{ route('penjualan.index') }}" data-kdkmp-ajax-filter class="flex flex-wrap items-end gap-3 pb-4 border-b border-slate-100">
        <input type="hidden" name="tab" value="penjualan-barang">
        @if(request()->filled('sort'))
            <input type="hidden" name="sort" value="{{ $activeSort }}">
            <input type="hidden" name="dir" value="{{ $activeDir }}">
        @endif

        <div class="flex-1 min-w-[180px]">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Barang</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama barang, SKU, Barcode..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
        </div>

        <x-daterangepicker :start-date="$startDate" :end-date="$endDate" label="Periode Penjualan" :ajax="true" />

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Barang</label>
            <select name="kategori" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Jenis Barang</option>
                @foreach(\App\Models\Product::categoryNames(false) as $kat)
                    <option value="{{ $kat }}" @selected(request('kategori') === $kat)>{{ $kat }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen Barang</label>
            <select name="segmen_barang" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Segmen</option>
                @foreach(\App\Models\Product::SEGMENTS as $segK => $segL)
                    <option value="{{ $segK }}" @selected(request('segmen_barang') === $segK)>{{ $segL }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Sumber Barang</label>
            <select name="sumber_barang" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Sumber</option>
                <option value="AGRINAS" @selected(request('sumber_barang') === 'AGRINAS')>PT. Agrinas Pangan Nusantara</option>
                <option value="UMKM" @selected(request('sumber_barang') === 'UMKM')>UMKM Lokal</option>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Satuan (Banding Sejenis)</label>
            <select name="unit_id" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Satuan</option>
                @foreach($units ?? [] as $u)
                    <option value="{{ $u->id }}" @selected((string) request('unit_id') === (string) $u->id)>{{ $u->nama }} ({{ $u->kode }})</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Metode Bayar</label>
            <select name="payment_method_id" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Metode</option>
                @foreach($paymentMethods as $pm)
                    <option value="{{ $pm->id }}" @selected((string) request('payment_method_id') === (string) $pm->id)>{{ $pm->nama }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center gap-1.5">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer transition">Filter</button>
            <a href="{{ route('penjualan.index', ['tab' => 'penjualan-barang', 'start_date' => $pbResetStart, 'end_date' => $pbResetEnd]) }}"
               data-kdkmp-ajax-reset
               data-reset-start="{{ $pbResetStart }}"
               data-reset-end="{{ $pbResetEnd }}"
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
            <script type="application/json" data-top7-payload>{!! json_encode($top7Payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    <!-- KPI Ringkasan -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Jenis Produk Terjual</div>
            <div class="text-lg font-black text-[#134E5E] mt-0.5">{{ number_format($productSalesSummary['total_jenis'] ?? 0) }} Produk</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Total Qty: {{ $productSalesSummary['total_qty_fmt'] ?? '0' }} unit</div>
        </div>
        <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200">
            <div class="text-emerald-800 font-semibold">Total Omzet Penjualan Barang</div>
            <div class="text-lg font-black text-[#16A34A] mt-0.5">{{ $productSalesSummary['total_omzet_rp'] ?? rupiah(0) }}</div>
            <div class="text-[11px] text-emerald-700 mt-0.5">Est. Laba: {{ $productSalesSummary['total_laba_rp'] ?? rupiah(0) }}</div>
        </div>
        <div class="p-4 rounded-xl bg-amber-50/70 border border-amber-200">
            <div class="text-amber-800 font-semibold">Terlaris #1 (Omzet Tertinggi)</div>
            <div class="text-sm font-black text-amber-900 mt-0.5 truncate" title="{{ $productSalesSummary['top_product_nama'] ?? '-' }}">
                {{ $productSalesSummary['top_product_nama'] ?? '-' }}
            </div>
            <div class="text-[11px] text-amber-700 mt-0.5">Omzet: {{ $productSalesSummary['top_product_omzet'] ?? rupiah(0) }}</div>
        </div>
        <div class="p-4 rounded-xl bg-sky-50/70 border border-sky-200">
            <div class="text-sky-800 font-semibold">Paling Sering Dibeli (Nota)</div>
            <div class="text-sm font-black text-sky-900 mt-0.5 truncate" title="{{ $productSalesSummary['top_freq_nama'] ?? '-' }}">
                {{ $productSalesSummary['top_freq_nama'] ?? '-' }}
            </div>
            <div class="text-[11px] text-sky-700 mt-0.5">
                {{ $productSalesSummary['top_freq_count'] ?? 0 }}x Nota &bull; Qty #1: {{ $productSalesSummary['top_qty_nama'] ?? '-' }} ({{ $productSalesSummary['top_product_qty'] ?? '-' }})
            </div>
        </div>
    </div>

    <!-- Perbandingan Segmen Barang (Agrinas Subsidi vs Agrinas Non-Subsidi vs UMKM) -->
    @if(!empty($productSalesSummary['segments']))
        <div class="grid sm:grid-cols-3 gap-3 text-xs">
            @foreach($productSalesSummary['segments'] as $segCard)
                @php
                    $segStyle = $segCard['key'] === 'agrinas_subsidi'
                        ? 'border-emerald-200 bg-emerald-50/40 text-emerald-800'
                        : ($segCard['key'] === 'agrinas_non_subsidi'
                            ? 'border-sky-200 bg-sky-50/40 text-sky-800'
                            : 'border-amber-200 bg-amber-50/40 text-amber-800');
                @endphp
                <div class="p-3.5 rounded-xl border {{ $segStyle }}">
                    <div class="flex items-center justify-between">
                        <span class="font-bold">{{ $segCard['label'] }}</span>
                        <span class="font-extrabold">{{ number_format((float) $segCard['pct'], 1, ',', '.') }}%</span>
                    </div>
                    <div class="text-base font-black mt-1">{{ $segCard['omzet_rp'] }}</div>
                    <div class="text-[11px] opacity-80 mt-0.5">{{ $segCard['qty_fmt'] }} unit terjual</div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Grafik Top 7 Barang Paling Laku (Interaktif: Omzet, Qty, Frekuensi Nota + Cetak) -->
    @if(!empty($top7Payload['omzet']) && count($top7Payload['omzet']) > 0)
        <div
            id="top7-product-chart-card"
            x-data="kdkmpTop7ProductChart()"
            class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-4"
        >
            <!-- Header Khusus Cetak -->
            <div class="hidden kdkmp-print-only border-b-2 border-[#134E5E] pb-3 mb-2">
                <div class="text-xs font-bold uppercase text-slate-500">{{ kdkmp_setting('gerai_name', 'KDKMP Monitoring') }}</div>
                <div class="text-base font-black text-[#134E5E]" x-text="'Grafik Top 7 Barang Paling Laku (' + metricTitle() + ')'"></div>
                <div class="text-[11px] text-slate-600 mt-0.5">
                    Periode: <strong>{{ format_tanggal_id($startDate) }}</strong> s/d <strong>{{ format_tanggal_id($endDate) }}</strong>
                    &bull; Dicetak: {{ format_tanggal_id(now(kdkmp_setting('timezone', 'Asia/Jakarta')), true) }}
                </div>
            </div>

            <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
                <div>
                    <h4 class="text-sm sm:text-base font-extrabold text-[#134E5E] flex flex-wrap items-center gap-2">
                        <span>🏆 Grafik Top 7 Barang Paling Laku</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-[#134E5E] border border-teal-200" x-text="metricTitle()"></span>
                    </h4>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Bandingkan peringkat berdasarkan <strong>Omzet (Rp)</strong>, <strong>Qty Terjual</strong>, atau <strong>Frekuensi Nota (x)</strong>, klik batang untuk lihat rincian produk, atau cetak via browser.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 kdkmp-print-hide shrink-0">
                    <!-- Switcher 3 Metrik -->
                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[11px] font-bold">
                        <button type="button" @click="setMetric('omzet')"
                                :class="metric === 'omzet' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">💰 Omzet (Rp)</button>
                        <button type="button" @click="setMetric('qty')"
                                :class="metric === 'qty' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">📦 Qty</button>
                        <button type="button" @click="setMetric('freq')"
                                :class="metric === 'freq' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">🧾 Frekuensi Nota</button>
                    </div>

                    <!-- Switcher Visualisasi -->
                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[11px] font-bold">
                        <button type="button" @click="chartType = 'bar'"
                                :class="chartType === 'bar' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600'"
                                class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">Batang Horizontal</button>
                        <button type="button" @click="chartType = 'column'"
                                :class="chartType === 'column' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600'"
                                class="px-2.5 py-1.5 rounded-lg transition cursor-pointer">Grafik Kolom</button>
                    </div>

                    <button type="button" @click="printChart()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-[11px] font-bold transition cursor-pointer">
                        🖨️ Cetak Grafik
                    </button>
                </div>
            </div>

            @if($hasMixedUnits)
                <div x-show="metric === 'qty'" x-cloak class="rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-2 text-[11px] text-amber-900 flex items-start gap-2">
                    <span class="shrink-0">💡</span>
                    <span>
                        <strong>Catatan Lintas Satuan:</strong> Produk bersatuan eceran kecil seperti <strong>Kg</strong> (mis. Pupuk) otomatis memiliki angka Qty lebih besar daripada barang kemasan (<strong>Pcs / Sak / Tabung</strong>). Gunakan tab <strong>Omzet (Rp)</strong> atau <strong>Frekuensi Nota</strong> untuk peringkat adil lintas satuan, atau pilih filter <strong>Satuan</strong> di atas untuk membandingkan barang sejenis.
                    </span>
                </div>
            @endif

            <!-- Spotlight Detail Produk Terpilih -->
            <template x-if="activeItem">
                <div class="rounded-xl bg-gradient-to-r from-[#134E5E]/5 via-teal-50/60 to-emerald-50/50 border border-teal-200/80 p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-[#134E5E] text-white font-black text-sm flex items-center justify-center shrink-0"
                             x-text="'#' + (activeIdx + 1)"></div>
                        <div class="min-w-0">
                            <div class="font-extrabold text-slate-900 truncate flex flex-wrap items-center gap-1.5">
                                <span x-text="activeItem.nama"></span>
                                <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-mono text-slate-600" x-text="activeItem.sku"></span>
                                <span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold"
                                      :class="activeItem.sumber === 'AGRINAS' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800'"
                                      x-text="activeItem.sumber"></span>
                            </div>
                            <div class="text-[11px] text-slate-500">
                                <span x-text="activeItem.kategori"></span>
                                &bull; Sisa stok jual: <strong x-text="activeItem.stok_jual_fmt + ' ' + activeItem.satuan"></strong>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3 sm:text-right shrink-0">
                        <div>
                            <div class="text-[10px] text-slate-500">Total Omzet</div>
                            <div class="font-extrabold text-[#16A34A]" x-text="activeItem.omzet_rp"></div>
                            <div class="text-[10px] text-slate-400" x-text="activeItem.omzet_pct + '% share'"></div>
                        </div>
                        <div>
                            <div class="text-[10px] text-slate-500">Volume Qty</div>
                            <div class="font-extrabold text-[#134E5E]" x-text="activeItem.qty_fmt + ' ' + activeItem.satuan"></div>
                            <div class="text-[10px] text-slate-400" x-text="'Laba: ' + activeItem.laba_rp"></div>
                        </div>
                        <div>
                            <div class="text-[10px] text-slate-500">Frekuensi</div>
                            <div class="font-extrabold text-sky-700" x-text="activeItem.frekuensi_nota + 'x Nota'"></div>
                            <div class="text-[10px] text-slate-400">Transaksi</div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- Mode 1: Horizontal Interactive Bar List -->
            <div x-show="chartType === 'bar'" class="grid md:grid-cols-2 gap-x-6 gap-y-3 text-xs">
                <template x-for="(item, idx) in currentList" :key="metric + '-bar-' + item.product_id">
                    <div
                        @mouseenter="hoverIdx = idx"
                        @click="hoverIdx = idx"
                        :class="activeIdx === idx ? 'bg-teal-50/70 border-teal-300 shadow-2xs' : 'bg-slate-50/50 border-slate-200/70 hover:border-slate-300'"
                        class="rounded-xl border p-3 transition cursor-pointer"
                    >
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <div class="flex items-center gap-2 min-w-0">
                                <span
                                    class="w-6 h-6 rounded-lg text-[11px] font-black flex items-center justify-center shrink-0 text-white"
                                    :style="'background:' + barColor(idx)"
                                    x-text="'#' + (idx + 1)"
                                ></span>
                                <div class="min-w-0">
                                    <div class="font-extrabold text-slate-800 truncate" x-text="item.nama"></div>
                                    <div class="text-[10px] text-slate-500 truncate">
                                        <span x-text="item.kategori"></span> &bull;
                                        <span x-text="item.frekuensi_nota + 'x Nota'"></span> &bull;
                                        <span x-text="item.qty_fmt + ' ' + item.satuan"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-black text-[#134E5E]" x-text="primaryValueLabel(item)"></div>
                                <div class="text-[10px] text-slate-500" x-text="secondaryValueLabel(item)"></div>
                            </div>
                        </div>

                        <div class="w-full h-2.5 rounded-full bg-slate-200/90 overflow-hidden">
                            <div
                                class="h-full rounded-full transition-all duration-300"
                                :style="'width:' + barPercent(item) + '%; background:' + barColor(idx)"
                            ></div>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Mode 2: Interactive Vertical Column SVG Chart (x-html tanpa <template> di dalam SVG) -->
            <div
                x-show="chartType === 'column'"
                x-cloak
                class="overflow-x-auto"
                @mousemove="onSvgHover($event)"
                @click="onSvgHover($event)"
                x-html="svgColumnMarkup()"
            ></div>
        </div>
    @endif

    <!-- Header Paginasi & Urutan Peringkat Tabel -->
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-slate-500 font-semibold">Urutkan Tabel:</span>
            @foreach([
                'total_omzet' => '💰 Omzet Tertinggi',
                'frekuensi_nota' => '🧾 Paling Sering Dibeli',
                'qty_terjual' => '📦 Volume Qty',
            ] as $sKey => $sLabel)
                <a href="{{ request()->fullUrlWithQuery(['sort' => $sKey, 'dir' => 'desc', 'page' => 1]) }}"
                   class="px-2.5 py-1 rounded-lg border text-[11px] font-bold transition {{ $activeSort === $sKey ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                    {{ $sLabel }}
                </a>
            @endforeach
        </div>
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

    <!-- Tabel Peringkat Penjualan Barang -->
    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-2.5 text-center w-12">Rank</th>
                    <x-sort-th column="nama" label="Nama Barang & SKU" />
                    <th class="px-3 py-2.5 text-left w-36">Jenis &amp; Sumber</th>
                    <x-sort-th column="frekuensi_nota" label="Nota" align="center" />
                    <x-sort-th column="qty_terjual" label="Qty Terjual" align="right" />
                    <x-sort-th column="total_omzet" label="Total Omzet" align="right" />
                    <th class="px-3 py-2.5 text-right w-32">Est. Laba</th>
                    <th class="px-3 py-2.5 text-right w-28">Sisa Stok Jual</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($productSalesPaginated as $idx => $row)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-3 py-2.5 text-center font-extrabold text-[#134E5E]">
                            #{{ $productSalesPaginated->firstItem() + $idx }}
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center gap-2.5">
                                @if(!empty($row['thumb']))
                                    <img src="{{ $row['thumb'] }}" alt="{{ $row['nama'] }}" class="w-9 h-9 rounded-lg object-cover border border-slate-200 flex-shrink-0">
                                @else
                                    <div class="w-9 h-9 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-[10px] font-bold text-slate-400 flex-shrink-0">BRG</div>
                                @endif
                                <div>
                                    <div class="font-bold text-slate-800">{{ $row['nama'] }}</div>
                                    <div class="text-[10px] font-mono text-slate-500">
                                        {{ $row['sku'] }}
                                        @if(!empty($row['is_subsidi']))
                                            <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-sans font-bold text-[9px]">SUBSIDI</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="font-semibold text-slate-700">{{ $row['kategori'] }}</div>
                            <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row['sumber'] === 'AGRINAS' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800' }}">
                                {{ $row['sumber'] }}
                            </span>
                        </td>
                        <td class="px-3 py-2.5 text-center font-bold text-slate-700">{{ $row['frekuensi_nota'] }}x</td>
                        <td class="px-3 py-2.5 text-right">
                            <div class="font-extrabold text-[#134E5E]">{{ $row['qty_fmt'] }} {{ $row['satuan'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ number_format((float) $row['qty_pct'], 1, ',', '.') }}% qty</div>
                        </td>
                        <td class="px-3 py-2.5 text-right">
                            <div class="font-extrabold text-slate-900">{{ $row['omzet_rp'] }}</div>
                            <div class="text-[10px] text-emerald-700 font-semibold">{{ number_format((float) ($row['omzet_pct'] ?? 0), 1, ',', '.') }}% omzet</div>
                        </td>
                        <td class="px-3 py-2.5 text-right font-bold text-[#16A34A]">{{ $row['laba_rp'] }}</td>
                        <td class="px-3 py-2.5 text-right font-semibold text-slate-600">{{ $row['stok_jual_fmt'] }} {{ $row['satuan'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-slate-400">
                            Belum ada data penjualan barang pada periode &amp; kategori yang dipilih.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $productSalesPaginated->links('vendor.pagination.simkopdes') }}
        </div>
    </div>
</div>

@push('scripts')
<script>
window.KDKMP_TOP7_PRODUCTS = @js($top7Payload);

window.kdkmpTop7ProductChart = function () {
    let datasets = window.KDKMP_TOP7_PRODUCTS || { omzet: [], qty: [], freq: [] };
    const domPayloadEl = document.querySelector('[data-top7-payload]');
    if (domPayloadEl && domPayloadEl.textContent) {
        try {
            datasets = JSON.parse(domPayloadEl.textContent);
            window.KDKMP_TOP7_PRODUCTS = datasets;
        } catch (e) {}
    }
    const palette = ['#16A34A', '#134E5E', '#0284C7', '#0D9488', '#F59E0B', '#7C3AED', '#64748B'];

    return {
        metric: 'omzet',
        chartType: 'bar',
        hoverIdx: 0,
        datasets,
        setMetric(m) {
            this.metric = m;
            this.hoverIdx = 0;
        },
        get currentList() {
            const arr = this.datasets[this.metric];
            return Array.isArray(arr) ? arr : [];
        },
        get activeIdx() {
            const len = this.currentList.length;
            if (!len) return 0;
            return Math.min(Math.max(0, this.hoverIdx), len - 1);
        },
        get activeItem() {
            return this.currentList[this.activeIdx] || null;
        },
        metricTitle() {
            if (this.metric === 'qty') return 'Berdasarkan Volume Qty Terjual';
            if (this.metric === 'freq') return 'Berdasarkan Frekuensi Nota Dibeli';
            return 'Berdasarkan Omzet Penjualan (Rp)';
        },
        metricValue(item) {
            if (!item) return 0;
            if (this.metric === 'qty') return Number(item.qty_terjual || 0);
            if (this.metric === 'freq') return Number(item.frekuensi_nota || 0);
            return Number(item.total_omzet || 0);
        },
        get maxVal() {
            let max = 0;
            this.currentList.forEach(item => {
                const v = this.metricValue(item);
                if (v > max) max = v;
            });
            return max > 0 ? max : 1;
        },
        barPercent(item) {
            return Math.max(4, Math.min(100, Math.round((this.metricValue(item) / this.maxVal) * 1000) / 10));
        },
        barColor(idx) {
            return palette[idx % palette.length];
        },
        primaryValueLabel(item) {
            if (this.metric === 'qty') return (item.qty_fmt || '0') + ' ' + (item.satuan || '');
            if (this.metric === 'freq') return (item.frekuensi_nota || 0) + 'x Nota';
            return item.omzet_rp || 'Rp 0';
        },
        secondaryValueLabel(item) {
            if (this.metric === 'qty') return (item.omzet_rp || 'Rp 0') + ' • ' + (item.frekuensi_nota || 0) + 'x';
            if (this.metric === 'freq') return (item.omzet_rp || 'Rp 0') + ' • ' + (item.qty_fmt || '0') + ' ' + (item.satuan || '');
            return (item.qty_fmt || '0') + ' ' + (item.satuan || '') + ' (' + (item.omzet_pct || 0) + '%)';
        },
        formatAxisTick(val) {
            if (this.metric === 'freq') return Math.round(val) + 'x';
            if (this.metric === 'qty') {
                const num = Math.round(val * 10) / 10;
                return num.toLocaleString('id-ID');
            }
            const num = Math.round(val);
            if (num <= 0) return 'Rp 0';
            if (num >= 1000000000) return 'Rp ' + (num / 1000000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + 'M';
            if (num >= 1000000) return 'Rp ' + (num / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + 'jt';
            if (num >= 1000) return 'Rp ' + Math.round(num / 1000).toLocaleString('id-ID') + 'rb';
            return 'Rp ' + num;
        },
        escHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        },
        shortName(name) {
            const s = String(name || '');
            return s.length > 16 ? s.slice(0, 15) + '…' : s;
        },
        onSvgHover(ev) {
            const target = ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('[data-topidx]') : null;
            if (!target) return;
            const idx = parseInt(target.getAttribute('data-topidx'), 10);
            if (!Number.isNaN(idx) && idx >= 0 && idx < this.currentList.length && idx !== this.hoverIdx) {
                this.hoverIdx = idx;
            }
        },
        svgColumnMarkup() {
            const list = this.currentList;
            if (!list.length) return '';

            const maxYVal = this.maxVal;
            const ticks = [0, 1, 2, 3, 4].map(i => {
                const v = (maxYVal / 4) * i;
                const y = Math.round(238 - (i / 4) * 204);
                return `<g>` +
                    `<line x1="78" y1="${y}" x2="940" y2="${y}" stroke="#E2E8F0" stroke-dasharray="3 3" />` +
                    `<text x="70" y="${y + 4}" text-anchor="end" font-size="10" fill="#64748B" font-weight="600">${this.escHtml(this.formatAxisTick(v))}</text>` +
                    `</g>`;
            }).join('');

            const n = list.length;
            const areaW = 862;
            const slotW = areaW / n;
            const barW = Math.min(68, Math.max(28, slotW * 0.56));
            const focusIdx = this.activeIdx;

            const cols = list.map((item, idx) => {
                const v = this.metricValue(item);
                const h = Math.max(4, Math.round((v / maxYVal) * 204));
                const y = 238 - h;
                const cx = Math.round((78 + idx * slotW + slotW / 2) * 10) / 10;
                const x = Math.round((cx - barW / 2) * 10) / 10;
                const col = this.barColor(idx);
                const isFocus = focusIdx === idx;
                const bg = isFocus ? 'rgba(19, 78, 94, 0.06)' : 'transparent';

                return `<g class="cursor-pointer">` +
                    `<rect data-topidx="${idx}" x="${78 + idx * slotW}" y="22" width="${slotW}" height="248" fill="${bg}" rx="8" />` +
                    `<rect data-topidx="${idx}" x="${x}" y="${y}" width="${barW}" height="${h}" fill="${col}" rx="7" opacity="${isFocus ? '1' : '0.88'}" />` +
                    `<text data-topidx="${idx}" x="${cx}" y="${Math.max(18, y - 6)}" text-anchor="middle" font-size="10" font-weight="800" fill="#0F172A">${this.escHtml(this.primaryValueLabel(item))}</text>` +
                    `<text data-topidx="${idx}" x="${cx}" y="256" text-anchor="middle" font-size="10" font-weight="${isFocus ? '800' : '600'}" fill="${isFocus ? '#134E5E' : '#334155'}">#${idx + 1} ${this.escHtml(this.shortName(item.nama))}</text>` +
                    `<text data-topidx="${idx}" x="${cx}" y="270" text-anchor="middle" font-size="9" fill="#64748B">${this.escHtml(item.satuan ? ('Satuan: ' + item.satuan) : '')}</text>` +
                    `</g>`;
            }).join('');

            return `<svg viewBox="0 0 960 288" class="w-full min-w-[640px] h-auto select-none">${ticks}${cols}</svg>`;
        },
        printChart() {
            const card = document.getElementById('top7-product-chart-card');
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

@php
    $summary = $salesStatsSummary ?? [];
    $periode = $summary['periode'] ?? request('periode', 'bulanan');
    $tahunAktif = (int) ($summary['tahun'] ?? now()->year);
    $bulanAktif = (int) ($summary['bulan'] ?? now()->month);
    $compTahun = $summary['compare_tahun'] ?? ($periode === 'tahunan' ? $tahunAktif - 1 : $tahunAktif);
    $compBulan = $summary['compare_bulan'] ?? max(1, $bulanAktif - 1);

    $monthOptions = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $yearOptions = range(max(date('Y') - 5, 2024), date('Y') + 2);
@endphp

<div
    x-data="{
        periode: '{{ $periode }}',
        hovered: null
    }"
    @kdkmp-ajax-swapped.window="periode = new URLSearchParams(window.location.search).get('periode') || 'bulanan';"
    data-kdkmp-ajax-root
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-5"
>
    <!-- Header & Export -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Statistik &amp; Perbandingan Penjualan</h1>
            <p class="text-xs text-slate-500">
                Mode <strong>Bulanan</strong> menampilkan grafik per <strong>Tanggal</strong> (1–31); Mode <strong>Tahunan</strong> menampilkan grafik per <strong>Bulan</strong> (Jan–Des) beserta pembanding periode sebelumnya.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('penjualan.statistik.print', request()->query()) }}"
                data-base-url="{{ route('penjualan.statistik.print') }}"
                data-kdkmp-ajax-export-link
                target="_blank"
                class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition"
            >
                🖨️ Ekspor PDF / Cetak A4
            </a>
            <a
                href="{{ route('penjualan.statistik.excel', request()->query()) }}"
                data-base-url="{{ route('penjualan.statistik.excel') }}"
                data-kdkmp-ajax-export-link
                class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition"
            >
                📊 Ekspor Excel (.xlsx)
            </a>
        </div>
    </div>

    <!-- Filter Form (Live AJAX Tanpa Refresh) -->
    <form method="GET" action="{{ route('penjualan.index') }}" data-kdkmp-ajax-filter class="flex flex-wrap items-end gap-3 pb-4 border-b border-slate-100">
        <input type="hidden" name="tab" value="statistik">

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Mode Grafik</label>
            <select
                name="periode"
                x-model="periode"
                class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-[#134E5E] bg-emerald-50/40"
            >
                <option value="bulanan" @selected($periode === 'bulanan')>Perbandingan Bulanan (Sumbu X: Tanggal)</option>
                <option value="tahunan" @selected($periode === 'tahunan')>Perbandingan Tahunan (Sumbu X: Bulan)</option>
            </select>
        </div>

        <div x-show="periode === 'bulanan'">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Bulan Utama</label>
            <select name="bulan" data-default-value="{{ now(kdkmp_setting('timezone', 'Asia/Jakarta'))->month }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                @foreach($monthOptions as $mNum => $mName)
                    <option value="{{ $mNum }}" @selected($bulanAktif === $mNum)>{{ $mName }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tahun Utama</label>
            <select name="tahun" data-default-value="{{ now(kdkmp_setting('timezone', 'Asia/Jakarta'))->year }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                @foreach($yearOptions as $y)
                    <option value="{{ $y }}" @selected($tahunAktif === (int) $y)>{{ $y }}</option>
                @endforeach
            </select>
        </div>

        <div x-show="periode === 'bulanan'">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Bandingkan Bulan</label>
            <select name="compare_bulan" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Otomatis (Bulan Lalu)</option>
                @foreach($monthOptions as $mNum => $mName)
                    <option value="{{ $mNum }}" @selected((int) request('compare_bulan') === $mNum)>{{ $mName }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tahun Pembanding</label>
            <select name="compare_tahun" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Otomatis ({{ $periode === 'tahunan' ? $tahunAktif - 1 : $compTahun }})</option>
                @foreach($yearOptions as $y)
                    <option value="{{ $y }}" @selected((int) request('compare_tahun') === (int) $y)>{{ $y }}</option>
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
                <option value="AGRINAS" @selected(request('sumber_barang') === 'AGRINAS')>AGRINAS</option>
                <option value="UMKM" @selected(request('sumber_barang') === 'UMKM')>UMKM</option>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tipe Bayar</label>
            <select name="tipe_pembayaran" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Tipe</option>
                <option value="tunai" @selected(request('tipe_pembayaran') === 'tunai')>Tunai</option>
                <option value="non_tunai" @selected(request('tipe_pembayaran') === 'non_tunai')>Non-Tunai</option>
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
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer transition">Tampilkan Grafik</button>
            <a href="{{ route('penjualan.index', ['tab' => 'statistik']) }}"
               data-kdkmp-ajax-reset
               @click="periode = 'bulanan'"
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

    <!-- KPI Ringkasan -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
        <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200">
            <div class="text-emerald-800 font-semibold">Omzet {{ $summary['primary_label'] ?? '-' }}</div>
            <div class="text-lg font-black text-[#16A34A] mt-0.5">{{ $summary['total_omzet_rp'] ?? rupiah(0) }}</div>
            <div class="text-[11px] text-emerald-700 mt-0.5">{{ number_format($summary['total_transaksi'] ?? 0) }} nota &bull; {{ $summary['total_qty_fmt'] ?? '0' }} unit</div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Pembanding ({{ $summary['compare_label'] ?? '-' }})</div>
            <div class="text-lg font-black text-slate-700 mt-0.5">{{ $summary['compare_total_omzet_rp'] ?? rupiah(0) }}</div>
            @php $g = (float) ($summary['growth_pct'] ?? 0); @endphp
            <div class="text-[11px] font-bold mt-0.5 {{ $g > 0 ? 'text-emerald-700' : ($g < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                {{ $g >= 0 ? '▲' : '▼' }} {{ number_format($g, 2, ',', '.') }}% ({{ $summary['selisih_total_rp'] ?? rupiah(0) }})
            </div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Tunai / Non-Tunai</div>
            <div class="font-bold text-emerald-800 mt-0.5">Tunai: {{ $summary['total_tunai_rp'] ?? rupiah(0) }}</div>
            <div class="text-[11px] font-bold text-sky-700 mt-0.5">Non-Tunai: {{ $summary['total_non_tunai_rp'] ?? rupiah(0) }}</div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Segmen Barang</div>
            <div class="text-[11px] font-bold text-emerald-700 mt-0.5">Subsidi: {{ $summary['total_agrinas_subsidi_rp'] ?? rupiah(0) }}</div>
            <div class="text-[11px] font-bold text-sky-700">Non-Sub: {{ $summary['total_agrinas_non_subsidi_rp'] ?? rupiah(0) }}</div>
            <div class="text-[11px] font-bold text-amber-700">UMKM: {{ $summary['total_umkm_rp'] ?? rupiah(0) }}</div>
        </div>
        <div class="p-4 rounded-xl bg-amber-50/70 border border-amber-200">
            <div class="text-amber-800 font-semibold">Puncak Penjualan</div>
            <div class="text-sm font-black text-[#134E5E] mt-0.5">{{ $summary['peak_label'] ?? '-' }}</div>
            <div class="text-[11px] text-amber-800 font-bold mt-0.5">{{ $summary['peak_omzet_rp'] ?? rupiah(0) }}</div>
        </div>
    </div>

    <!-- Grafik Batang Perbandingan SVG (Sumbu X = Tanggal untuk Bulanan, Bulan untuk Tahunan) -->
    @php
        $chartRows = $salesStatsRows ?? collect();
        $count = max(1, $chartRows->count());
        $maxVal = (float) ($summary['max_chart_val'] ?? 1);
        $svgW = 960;
        $svgH = 290;
        $padL = 74;
        $padR = 18;
        $padT = 22;
        $padB = 42;
        $plotW = $svgW - $padL - $padR;
        $plotH = $svgH - $padT - $padB;
        $slotW = $plotW / $count;
        $barW = max(5, min(22, $slotW * 0.36));
    @endphp
    <div class="rounded-2xl border border-slate-200 bg-slate-50/40 p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-extrabold text-[#134E5E]">
                    Grafik Perbandingan Penjualan: {{ $summary['primary_label'] ?? '-' }} vs {{ $summary['compare_label'] ?? '-' }}
                </h3>
                <p class="text-[11px] text-slate-500">
                    Sumbu X: <strong>{{ $summary['axis_title'] ?? '-' }}</strong> &bull; Sumbu Y: Omzet Penjualan (Rp)
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-4 text-[11px] font-bold">
                <span class="inline-flex items-center gap-1.5 text-[#134E5E]">
                    <span class="w-3 h-3 rounded-xs bg-[#16A34A]"></span>
                    {{ $summary['primary_label'] ?? 'Periode Utama' }}
                </span>
                <span class="inline-flex items-center gap-1.5 text-slate-600">
                    <span class="w-3 h-3 rounded-xs bg-amber-400"></span>
                    {{ $summary['compare_label'] ?? 'Pembanding' }}
                </span>
            </div>
        </div>

        <!-- Bar Tooltip Detail Interaktif -->
        <div class="min-h-[28px] rounded-xl bg-white border border-slate-200 px-3 py-1.5 text-[11px] flex flex-wrap items-center justify-between gap-2">
            <template x-if="hovered">
                <div class="flex flex-wrap items-center gap-3 w-full justify-between">
                    <div>
                        <span class="font-extrabold text-[#134E5E]" x-text="hovered.full_label"></span>
                        <span class="text-slate-400 mx-1">&bull;</span>
                        <span class="text-slate-600" x-text="hovered.transaksi_count + ' nota (' + hovered.qty_fmt + ' unit)'"></span>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span>
                            Utama: <strong class="text-[#16A34A]" x-text="hovered.omzet_rp"></strong>
                            <template x-if="hovered.omzet_dod_pct !== null && hovered.omzet_dod_pct !== undefined">
                                <span
                                    class="font-bold ml-0.5"
                                    :class="Number(hovered.omzet_dod_pct) > 0 ? 'text-emerald-600' : (Number(hovered.omzet_dod_pct) < 0 ? 'text-rose-600' : 'text-slate-500')"
                                    x-text="'(' + (Number(hovered.omzet_dod_pct) > 0 ? '+' : '') + Number(hovered.omzet_dod_pct).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%)'"
                                ></span>
                            </template>
                        </span>
                        <span>
                            Pembanding: <strong class="text-amber-700" x-text="hovered.compare_omzet_rp"></strong>
                            <template x-if="hovered.compare_dod_pct !== null && hovered.compare_dod_pct !== undefined">
                                <span
                                    class="font-bold ml-0.5"
                                    :class="Number(hovered.compare_dod_pct) > 0 ? 'text-emerald-600' : (Number(hovered.compare_dod_pct) < 0 ? 'text-rose-600' : 'text-slate-500')"
                                    x-text="'(' + (Number(hovered.compare_dod_pct) > 0 ? '+' : '') + Number(hovered.compare_dod_pct).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%)'"
                                ></span>
                            </template>
                        </span>
                        <span>Tunai: <strong class="text-slate-700" x-text="hovered.tunai_rp"></strong></span>
                        <span>Non-Tunai: <strong class="text-sky-700" x-text="hovered.non_tunai_rp"></strong></span>
                    </div>
                </div>
            </template>
            <template x-if="!hovered">
                <span class="text-slate-400">Arahkan kursor atau ketuk batang grafik untuk melihat rincian penjualan per {{ $periode === 'bulanan' ? 'tanggal' : 'bulan' }}.</span>
            </template>
        </div>

        <div class="overflow-x-auto">
            <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" class="w-full min-w-[680px] h-auto select-none">
                <!-- Grid horizontal & Label Y -->
                @for($step = 0; $step <= 4; $step++)
                    @php
                        $val = ($maxVal / 4) * $step;
                        $y = $padT + $plotH - (($plotH / 4) * $step);
                        $shortVal = $val >= 1000000
                            ? number_format($val / 1000000, 1, ',', '.') . ' jt'
                            : ($val >= 1000 ? number_format($val / 1000, 0, ',', '.') . ' rb' : number_format($val, 0, ',', '.'));
                    @endphp
                    <line x1="{{ $padL }}" y1="{{ round($y, 1) }}" x2="{{ $svgW - $padR }}" y2="{{ round($y, 1) }}"
                          stroke="{{ $step === 0 ? '#94A3B8' : '#E2E8F0' }}" stroke-width="1" stroke-dasharray="{{ $step === 0 ? '0' : '3,3' }}" />
                    <text x="{{ $padL - 8 }}" y="{{ round($y + 3, 1) }}" text-anchor="end" font-size="10" fill="#64748B">{{ $shortVal }}</text>
                @endfor

                <!-- Batang per Tanggal / Bulan -->
                @foreach($chartRows as $idx => $row)
                    @php
                        $cx = $padL + ($idx * $slotW) + ($slotW / 2);
                        $hPrim = ($row['omzet'] / $maxVal) * $plotH;
                        $hComp = ($row['compare_omzet'] / $maxVal) * $plotH;
                        $yPrim = $padT + $plotH - $hPrim;
                        $yComp = $padT + $plotH - $hComp;
                        $xComp = $cx - $barW - 1;
                        $xPrim = $cx + 1;
                    @endphp
                    <g
                        class="cursor-pointer"
                        @mouseenter='hovered = @json($row)'
                        @click='hovered = @json($row)'
                    >
                        <rect x="{{ round($padL + $idx * $slotW, 1) }}" y="{{ $padT }}" width="{{ round($slotW, 1) }}" height="{{ $plotH }}" fill="transparent" />
                        <!-- Compare Bar -->
                        @if($hComp > 0)
                            <rect
                                x="{{ round($xComp, 1) }}"
                                y="{{ round($yComp, 1) }}"
                                width="{{ round($barW, 1) }}"
                                height="{{ max(2, round($hComp, 1)) }}"
                                rx="2"
                                fill="#FBBF24"
                                opacity="0.85"
                            />
                        @endif
                        <!-- Primary Bar -->
                        @if($hPrim > 0)
                            <rect
                                x="{{ round($xPrim, 1) }}"
                                y="{{ round($yPrim, 1) }}"
                                width="{{ round($barW, 1) }}"
                                height="{{ max(2, round($hPrim, 1)) }}"
                                rx="2"
                                fill="#16A34A"
                            />
                        @endif
                        <!-- Sumbu X Label (Tanggal / Bulan) -->
                        <text
                            x="{{ round($cx, 1) }}"
                            y="{{ $padT + $plotH + 16 }}"
                            text-anchor="middle"
                            font-size="10"
                            font-weight="600"
                            fill="#334155"
                        >{{ $row['axis_label'] }}</text>
                    </g>
                @endforeach

                <text x="{{ round($padL + $plotW / 2, 1) }}" y="{{ $svgH - 6 }}" text-anchor="middle" font-size="10" font-weight="700" fill="#134E5E">
                    {{ $summary['axis_title'] ?? '' }}
                </text>
            </svg>
        </div>
    </div>

    <!-- Header Paginasi -->
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="text-slate-500">Rincian angka penjualan per {{ $periode === 'bulanan' ? 'tanggal' : 'bulan' }} pada periode terpilih.</div>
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

    <!-- Tabel Rincian Statistik (Berpaginasi) -->
    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-2.5 text-left">{{ $periode === 'bulanan' ? 'Tanggal' : 'Bulan' }}</th>
                    <th class="px-3 py-2.5 text-center">Nota</th>
                    <th class="px-3 py-2.5 text-right">Qty</th>
                    <th class="px-3 py-2.5 text-right">Tunai</th>
                    <th class="px-3 py-2.5 text-right">Non-Tunai</th>
                    <th class="px-3 py-2.5 text-right">Agrinas / UMKM</th>
                    <th class="px-3 py-2.5 text-right">Omzet ({{ $summary['primary_label'] ?? '' }})</th>
                    <th class="px-3 py-2.5 text-right">Pembanding ({{ $summary['compare_label'] ?? '' }})</th>
                    <th class="px-3 py-2.5 text-right">Pertumbuhan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($salesStatsPaginated as $row)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-3 py-2.5 font-bold text-[#134E5E]">{{ $row['full_label'] }}</td>
                        <td class="px-3 py-2.5 text-center font-semibold">{{ $row['transaksi_count'] }}</td>
                        <td class="px-3 py-2.5 text-right">{{ $row['qty_fmt'] }}</td>
                        <td class="px-3 py-2.5 text-right text-emerald-700 font-semibold">{{ $row['tunai_rp'] }}</td>
                        <td class="px-3 py-2.5 text-right text-sky-700 font-semibold">{{ $row['non_tunai_rp'] }}</td>
                        <td class="px-3 py-2.5 text-right text-[11px]">
                            <div>{{ $row['agrinas_rp'] }}</div>
                            <div class="text-slate-400">{{ $row['umkm_rp'] }}</div>
                        </td>
                        <td class="px-3 py-2.5 text-right font-extrabold text-slate-900 whitespace-nowrap">
                            <span>{{ $row['omzet_rp'] }}</span>
                            @if(($row['omzet_dod_pct'] ?? null) !== null)
                                @php $gpOmzet = (float) $row['omzet_dod_pct']; @endphp
                                <span class="ml-1 text-[11px] font-bold {{ $gpOmzet > 0 ? 'text-emerald-600' : ($gpOmzet < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                                    ({{ $gpOmzet > 0 ? '+' : '' }}{{ number_format($gpOmzet, 2, ',', '.') }}%)
                                </span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-right text-slate-600 whitespace-nowrap">
                            <span>{{ $row['compare_omzet_rp'] }}</span>
                            @if(($row['compare_dod_pct'] ?? null) !== null)
                                @php $gpComp = (float) $row['compare_dod_pct']; @endphp
                                <span class="ml-1 text-[11px] font-bold {{ $gpComp > 0 ? 'text-emerald-600' : ($gpComp < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                                    ({{ $gpComp > 0 ? '+' : '' }}{{ number_format($gpComp, 2, ',', '.') }}%)
                                </span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-right font-bold whitespace-nowrap {{ ($row['growth_pct'] ?? 0) > 0 ? 'text-emerald-700' : (($row['growth_pct'] ?? 0) < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                            @if($row['growth_pct'] === null)
                                <span class="text-slate-400">-</span>
                            @else
                                {{ $row['growth_pct'] > 0 ? '+' : '' }}{{ number_format((float) $row['growth_pct'], 2, ',', '.') }}%
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-8 text-center text-slate-400">Tidak ada data statistik penjualan pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $salesStatsPaginated->links('vendor.pagination.simkopdes') }}
        </div>
    </div>
</div>

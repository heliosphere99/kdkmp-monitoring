<div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Penjualan Barang (Peringkat Produk Terlaris)</h1>
            <p class="text-xs text-slate-500">Analisis produk paling laku berdasarkan rentang tanggal, jenis barang (kategori), dan sumber barang.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('penjualan.barang.print', request()->query()) }}"
                target="_blank"
                class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition"
            >
                🖨️ Preview &amp; Cetak A4 (Kop Surat)
            </a>
            <a
                href="{{ route('penjualan.barang.excel', request()->query()) }}"
                class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition"
            >
                📊 Ekspor Excel (.xlsx)
            </a>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('penjualan.index') }}" class="flex flex-wrap items-end gap-3 pb-4 border-b border-slate-100">
        <input type="hidden" name="tab" value="penjualan-barang">

        <div class="flex-1 min-w-[180px]">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Barang</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama barang, SKU, Barcode..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
        </div>

        <x-daterangepicker :start-date="$startDate" :end-date="$endDate" label="Periode Penjualan" />

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Barang</label>
            <select name="kategori" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Jenis Barang</option>
                @foreach(\App\Models\Product::CATEGORIES as $kat)
                    <option value="{{ $kat }}" @selected(request('kategori') === $kat)>{{ $kat }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen Barang</label>
            <select name="segmen_barang" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Segmen</option>
                @foreach(\App\Models\Product::SEGMENTS as $segK => $segL)
                    <option value="{{ $segK }}" @selected(request('segmen_barang') === $segK)>{{ $segL }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Sumber Barang</label>
            <select name="sumber_barang" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Sumber</option>
                <option value="AGRINAS" @selected(request('sumber_barang') === 'AGRINAS')>PT. Agrinas Pangan Nusantara</option>
                <option value="UMKM" @selected(request('sumber_barang') === 'UMKM')>UMKM Lokal</option>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Metode Bayar</label>
            <select name="payment_method_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Metode</option>
                @foreach($paymentMethods as $pm)
                    <option value="{{ $pm->id }}" @selected((string) request('payment_method_id') === (string) $pm->id)>{{ $pm->nama }}</option>
                @endforeach
            </select>
        </div>

        <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Filter</button>
    </form>

    <!-- KPI Ringkasan -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Jenis Produk Terjual</div>
            <div class="text-lg font-black text-[#134E5E] mt-0.5">{{ number_format($productSalesSummary['total_jenis'] ?? 0) }} Produk</div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Total Qty Terjual</div>
            <div class="text-lg font-black text-slate-800 mt-0.5">{{ $productSalesSummary['total_qty_fmt'] ?? '0' }} unit</div>
        </div>
        <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200">
            <div class="text-emerald-800 font-semibold">Total Omzet Penjualan Barang</div>
            <div class="text-lg font-black text-[#16A34A] mt-0.5">{{ $productSalesSummary['total_omzet_rp'] ?? rupiah(0) }}</div>
            <div class="text-[11px] text-emerald-700 mt-0.5">Est. Laba: {{ $productSalesSummary['total_laba_rp'] ?? rupiah(0) }}</div>
        </div>
        <div class="p-4 rounded-xl bg-amber-50/70 border border-amber-200">
            <div class="text-amber-800 font-semibold">Produk Paling Laku (#1)</div>
            <div class="text-sm font-black text-amber-800 mt-0.5 truncate" title="{{ $productSalesSummary['top_product_nama'] ?? '-' }}">
                {{ $productSalesSummary['top_product_nama'] ?? '-' }}
            </div>
            <div class="text-[11px] text-amber-700 mt-0.5">Terjual: {{ $productSalesSummary['top_product_qty'] ?? '-' }}</div>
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

    <!-- Grafik Top 8 Produk Terlaris -->
    @if(!empty($productSalesTopChart) && count($productSalesTopChart) > 0)
        @php
            $maxTopQty = max(1, (float) collect($productSalesTopChart)->max('qty_terjual'));
        @endphp
        <div class="rounded-2xl border border-slate-200 bg-slate-50/40 p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h4 class="text-sm font-extrabold text-[#134E5E]">Grafik Top {{ count($productSalesTopChart) }} Barang Paling Laku</h4>
                    <p class="text-[11px] text-slate-500">Perbandingan volume penjualan tertinggi pada periode dan kategori terpilih</p>
                </div>
            </div>
            <div class="grid md:grid-cols-2 gap-x-6 gap-y-2.5 text-xs">
                @foreach($productSalesTopChart as $idx => $tc)
                    @php $barPct = round(($tc['qty_terjual'] / $maxTopQty) * 100, 1); @endphp
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="font-bold text-slate-800 truncate">
                                <span class="text-[#134E5E] mr-1">#{{ $idx + 1 }}</span>{{ $tc['nama'] }}
                            </span>
                            <span class="font-extrabold text-[#134E5E] whitespace-nowrap">
                                {{ $tc['qty_fmt'] }} {{ $tc['satuan'] }}
                                <span class="text-[10px] text-slate-500 font-normal">({{ $tc['omzet_rp'] }})</span>
                            </span>
                        </div>
                        <div class="w-full h-2.5 rounded-full bg-slate-200 overflow-hidden">
                            <div class="h-full rounded-full {{ $idx === 0 ? 'bg-[#16A34A]' : 'bg-[#134E5E]' }}" style="width: {{ min(100, $barPct) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Header Paginasi -->
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="text-slate-500">Klik header kolom untuk mengurutkan peringkat barang terlaris atau omzet tertinggi.</div>
        <form method="GET" action="{{ route('penjualan.index') }}" class="flex items-center gap-2">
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
                            <div class="text-[10px] text-slate-400">{{ number_format((float) $row['qty_pct'], 1, ',', '.') }}% total qty</div>
                        </td>
                        <td class="px-3 py-2.5 text-right font-extrabold text-slate-900">{{ $row['omzet_rp'] }}</td>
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

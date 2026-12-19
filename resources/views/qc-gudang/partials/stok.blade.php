<div data-kdkmp-partial-zone="qc-gudang-stok" class="space-y-5">
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Monitoring Saldo Stok Gudang & Display Jual</h1>
                <p class="text-xs text-slate-500">Pindahkan stok dari Gudang ke Stok Jual (Display) & pantau konversi satuan kecil.</p>
            </div>
            <form method="GET" action="{{ route('qc.index') }}" class="flex flex-wrap gap-2">
                <input type="hidden" name="tab" value="stok">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari produk..." class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs">
                <select name="segmen_barang" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-semibold">
                    <option value="">Semua Segmen Barang</option>
                    @foreach(\App\Models\Product::SEGMENTS as $segK => $segL)
                        <option value="{{ $segK }}" @selected(request('segmen_barang') === $segK)>{{ $segL }}</option>
                    @endforeach
                </select>
                <select name="filter" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs">
                    <option value="">Semua Stok</option>
                    <option value="kritis" @selected(request('filter') === 'kritis')>Stok Kritis</option>
                </select>
            </form>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <x-sort-th column="nama" label="Produk" />
                        <x-sort-th column="stok_gudang" label="Stok Gudang" />
                        <x-sort-th column="stok_jual" label="Stok Jual (Display)" />
                        <th class="px-3.5 py-3 text-left">Ekuivalen Konversi</th>
                        <th class="px-3.5 py-3 text-center">Pindah Gudang → Display</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($products as $p)
                        @php $kritis = (float) $p->stok_jual <= (float) $p->stok_kritis; @endphp
                        <tr>
                            <td class="px-3.5 py-2.5"><div class="font-bold">{{ $p->nama }}</div><div class="text-[10px] text-slate-400">{{ $p->sku }}</div></td>
                            <td class="px-3.5 py-2.5 font-semibold">{{ rtrim(rtrim(number_format($p->stok_gudang, 2, ',', '.'), '0'), ',') }} {{ $p->unit?->nama }}</td>
                            <td class="px-3.5 py-2.5 font-bold {{ $kritis ? 'text-rose-600' : 'text-[#134E5E]' }}">
                                {{ rtrim(rtrim(number_format($p->stok_jual, 2, ',', '.'), '0'), ',') }} {{ $p->unit?->nama }}
                                @if($kritis)<span class="ml-1 px-1.5 py-0.5 rounded bg-rose-50 text-[10px]">Kritis</span>@endif
                            </td>
                            <td class="px-3.5 py-2.5 text-emerald-700">
                                @if((float) $p->isi_konversi > 1 && $p->satuan_kecil_info)
                                    Jual ≈ {{ number_format($p->ekuivalen_stok_jual, 0, ',', '.') }} {{ $p->satuan_kecil_info }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 text-center">
                                <form action="{{ route('qc.transfer-display', $p) }}" method="POST" class="inline-flex items-center gap-1">
                                    @csrf
                                    <input type="number" step="1" min="1" max="{{ $p->stok_gudang }}" name="qty" value="1" class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-center text-xs">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#134E5E] text-white text-[11px] font-semibold">→ Display</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $products->links('vendor.pagination.simkopdes') }}
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="text-base font-extrabold text-slate-800">Ringkasan Batch & Tanggal Kedaluwarsa Terdekat (FEFO)</h2>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('qc.index') }}" class="flex items-center gap-1.5">
                    @foreach(request()->except(['batch_q', 'batch_page']) as $k => $v)
                        @if(!is_array($v))
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endif
                    @endforeach
                    <input type="hidden" name="tab" value="stok">
                    <input type="text" name="batch_q" value="{{ request('batch_q') }}" placeholder="Cari batch / produk FEFO..." class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs">
                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">Cari</button>
                </form>
                <a href="{{ route('qc.index', ['tab' => 'kadaluwarsa']) }}" class="px-3 py-1.5 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition">
                    Kelola Batch, Filter & Export Excel →
                </a>
            </div>
        </div>
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-left">Produk</th><th class="px-3 py-2.5 text-left">Kode Batch</th><th class="px-3 py-2.5 text-left">Expired Date</th><th class="px-3 py-2.5 text-right">Qty Sisa</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($batches as $b)
                        @php
                            $daysLeft = now()->diffInDays($b->expired_date, false);
                            $badge = $daysLeft <= 0 ? 'bg-rose-100 text-rose-800' : ($daysLeft <= 30 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-50 text-emerald-700');
                        @endphp
                        <tr>
                            <td class="px-3 py-2.5 font-bold">{{ $b->product?->nama }}</td>
                            <td class="px-3 py-2.5 font-mono">{{ $b->kode_batch }}</td>
                            <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $badge }}">{{ $b->expired_date->format('d/m/Y') }} ({{ $daysLeft <= 0 ? 'Expired' : $daysLeft.' hari lagi' }})</span></td>
                            <td class="px-3 py-2.5 text-right font-bold">{{ rtrim(rtrim(number_format($b->qty_sisa, 2, ',', '.'), '0'), ',') }} {{ $b->product?->unit?->nama }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-slate-400">Belum ada batch dengan tanggal kedaluwarsa.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $batches->links('vendor.pagination.simkopdes', ['perPageParam' => 'batch_per_page']) }}
    </div>
</div>

<div
    x-data="{
        detailOpen: false,
        selectedRow: null,
        basePrintUrl: '{{ route('penjualan.konsumen.print') }}',
        startDate: '{{ $startDate }}',
        endDate: '{{ $endDate }}',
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
            return this.basePrintUrl + '?' + params.toString();
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-5"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Riwayat Pembelian Customer</h1>
            <p class="text-xs text-slate-500">Analisis pola belanja customer (Anggota, Petani, Warga Desa, dan Warga Luar Desa) dalam rentang tanggal terpilih.</p>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('penjualan.index') }}" class="flex flex-wrap items-end gap-3 pb-4 border-b border-slate-100">
        <input type="hidden" name="tab" value="riwayat-konsumen">

        <div class="flex-1 min-w-[200px]">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Konsumen</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama, NIK, No. WA, Poktan..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
        </div>

        <x-daterangepicker :start-date="$startDate" :end-date="$endDate" label="Periode Analisis" />

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen</label>
            <select name="status_konsumen" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Segmen</option>
                <option value="anggota" @selected(($statusKonsumen ?? request('status_konsumen')) === 'anggota')>Anggota</option>
                <option value="petani" @selected(($statusKonsumen ?? request('status_konsumen')) === 'petani')>Petani</option>
                <option value="non_anggota" @selected(($statusKonsumen ?? request('status_konsumen')) === 'non_anggota')>Non-Anggota / Umum</option>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Wilayah</label>
            <select name="asal_wilayah" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Wilayah</option>
                <option value="Warga Desa" @selected(($asalWilayah ?? request('asal_wilayah')) === 'Warga Desa')>Warga Desa</option>
                <option value="Luar Desa" @selected(($asalWilayah ?? request('asal_wilayah')) === 'Luar Desa')>Luar Desa (Warga Luar)</option>
                <option value="umum" @selected(($asalWilayah ?? request('asal_wilayah')) === 'umum')>Pembeli Umum</option>
            </select>
        </div>

        <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Filter</button>
    </form>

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

    <!-- Header Paginasi & Rows per Page -->
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="text-slate-500">Menampilkan riwayat transaksi customer terurut dari total belanja terbesar.</div>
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

    <!-- Tabel Riwayat Pembelian Customer -->
    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-2.5 text-center w-12">No</th>
                    <th class="px-3 py-2.5 text-left">Nama Konsumen &amp; Segmen</th>
                    <th class="px-3 py-2.5 text-center w-28">Transaksi</th>
                    <th class="px-3 py-2.5 text-left">Produk Favorit &amp; Ringkasan</th>
                    <th class="px-3 py-2.5 text-right w-32">Total Belanja</th>
                    <th class="px-3 py-2.5 text-center w-48">Aksi</th>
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
                        <td class="px-3 py-2.5 text-right font-extrabold text-[#16A34A]">
                            {{ $row['total_belanja_rp'] }}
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
                                    href="{{ route('penjualan.konsumen.print', ['start_date' => $startDate, 'end_date' => $endDate, 'key' => $row['key']]) }}"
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
                        <td colspan="6" class="px-4 py-8 text-center text-slate-400">
                            Belum ada data transaksi customer pada rentang tanggal &amp; filter ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $customerHistoryPaginated->links('vendor.pagination.simkopdes') }}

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

                <div class="space-y-2.5">
                    <template x-for="(trx, ti) in (selectedRow?.transactions ?? [])" :key="ti">
                        <div class="border border-slate-200 rounded-xl p-3 bg-white">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                <div>
                                    <span class="font-mono font-extrabold text-[#134E5E]" x-text="trx.no_nota"></span>
                                    <span class="text-slate-400 mx-1">&bull;</span>
                                    <span class="text-slate-600" x-text="trx.tanggal"></span>
                                    <span class="text-slate-400 mx-1">&bull;</span>
                                    <span class="text-slate-500" x-text="'Kasir: ' + (trx.kasir || '-')"></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-semibold" x-text="trx.metode"></span>
                                    <span class="font-extrabold text-slate-900" x-text="trx.total_rp"></span>
                                    <a :href="trx.struk_url" target="_blank" class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 text-[10px] font-bold hover:bg-sky-100">Struk</a>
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

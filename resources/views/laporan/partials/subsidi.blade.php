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
    <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Total Konsumen Penerima</div>
            <div class="text-lg font-black text-[#134E5E] mt-0.5">{{ number_format($subsidiSummary['total_konsumen'] ?? 0) }} Konsumen</div>
            <div class="text-[11px] text-emerald-700 font-semibold mt-0.5">Warga Desa: {{ number_format($subsidiSummary['warga_desa_konsumen'] ?? 0) }} org</div>
        </div>
        <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200">
            <div class="text-emerald-800 font-semibold">Tepat Sasaran (Warga Desa)</div>
            <div class="text-lg font-black text-[#16A34A] mt-0.5">{{ number_format($subsidiSummary['warga_desa_pct'] ?? 0, 1, ',', '.') }}%</div>
            <div class="text-[11px] text-emerald-700 mt-0.5">Porsi volume tersalurkan ke warga desa</div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Total Transaksi Subsidi</div>
            <div class="text-lg font-black text-slate-800 mt-0.5">{{ number_format($subsidiSummary['total_transaksi'] ?? 0) }}x Nota</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Periode terpilih</div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-slate-500">Total Volume Barang</div>
            <div class="text-lg font-black text-[#134E5E] mt-0.5">{{ $subsidiSummary['total_qty_fmt'] ?? '0' }} unit</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Termasuk pupuk &amp; produk subsidi</div>
        </div>
        <div class="p-4 rounded-xl bg-amber-50/70 border border-amber-200">
            <div class="text-amber-800 font-semibold">Total Nilai Subsidi</div>
            <div class="text-lg font-black text-amber-700 mt-0.5">{{ $subsidiSummary['total_nilai_rp'] ?? rupiah(0) }}</div>
            <div class="text-[11px] text-amber-700 mt-0.5">Nilai transaksi barang berlabel subsidi</div>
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

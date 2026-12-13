@php
    $defaultShiftDate = $activeOpenShift?->tanggal?->toDateString() ?? now()->toDateString();
    $defaultShiftName = $activeOpenShift?->shift_nama
        ?? ('Shift Harian — ' . now()->locale('id')->translatedFormat('l, d M Y'));
@endphp

<div
    x-data="{
        closeModal: false,
        detailOpen: false,
        detailData: {},
        detailTab: 'barang',
        itemSearch: '',
        itemPage: 1,
        itemPerPage: 10,
        custSearch: '',
        custPage: 1,
        custPerPage: 10,

        openShiftDetail(d, initialTab = 'barang') {
            this.detailData = d;
            this.detailTab = initialTab;
            this.itemSearch = '';
            this.itemPage = 1;
            this.custSearch = '';
            this.custPage = 1;
            this.detailOpen = true;
        },

        get filteredItems() {
            const list = this.detailData.items_breakdown || [];
            const q = (this.itemSearch || '').trim().toLowerCase();
            if (!q) return list;
            return list.filter(it =>
                (it.nama || '').toLowerCase().includes(q) ||
                (it.sku || '').toLowerCase().includes(q) ||
                (it.sumber || '').toLowerCase().includes(q)
            );
        },
        get itemTotalPages() {
            return Math.max(1, Math.ceil(this.filteredItems.length / Number(this.itemPerPage || 10)));
        },
        get paginatedItems() {
            const pp = Number(this.itemPerPage || 10);
            const p = Math.min(this.itemPage, this.itemTotalPages);
            return this.filteredItems.slice((p - 1) * pp, p * pp);
        },

        get filteredCustomers() {
            const list = this.detailData.customers_breakdown || [];
            const q = (this.custSearch || '').trim().toLowerCase();
            if (!q) return list;
            return list.filter(c =>
                (c.nama || '').toLowerCase().includes(q) ||
                (c.wilayah || '').toLowerCase().includes(q) ||
                (c.no_notas || '').toLowerCase().includes(q) ||
                (c.items_summary || '').toLowerCase().includes(q)
            );
        },
        get custTotalPages() {
            return Math.max(1, Math.ceil(this.filteredCustomers.length / Number(this.custPerPage || 10)));
        },
        get paginatedCustomers() {
            const pp = Number(this.custPerPage || 10);
            const p = Math.min(this.custPage, this.custTotalPages);
            return this.filteredCustomers.slice((p - 1) * pp, p * pp);
        }
    }"
    class="space-y-5"
>
    <!-- Status Open Shift Harian Banner + Tombol Buka Modal Tutup Shift -->
    <div class="bg-white rounded-2xl border {{ $activeOpenShift ? 'border-emerald-300 bg-emerald-50/40' : 'border-slate-200/80' }} shadow-2xs p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            @if($activeOpenShift)
                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold mb-1">
                    ● SHIFT HARIAN SEDANG BUKA
                </div>
                <h2 class="text-base font-extrabold text-[#134E5E]">{{ $activeOpenShift->shift_nama }}</h2>
                <p class="text-xs text-slate-600">
                    Dibuka oleh <strong>{{ $activeOpenShift->opener?->name ?? $activeOpenShift->user?->name }}</strong>
                    pada {{ format_tanggal_id($activeOpenShift->opened_at ?? $activeOpenShift->created_at, true) }}
                </p>
            @else
                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold mb-1">
                    ○ BELUM ADA SHIFT HARIAN AKTIF
                </div>
                <h2 class="text-base font-extrabold text-slate-800">Open Shift Harian (Berdasarkan Tanggal / Hari)</h2>
                <p class="text-xs text-slate-500">1 sesi shift berlaku untuk 1 hari operasional agar sinkron dengan kewajiban setor harian Agrinas.</p>
            @endif
        </div>

        <div class="flex flex-wrap items-end gap-2.5">
            @if(!$activeOpenShift && kdkmp_can('penjualan', 'can_create'))
                <form action="{{ route('penjualan.shift.open') }}" method="POST" @submit.prevent="window.confirmOpenShiftForm($el)" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal Operasional *</label>
                        <input type="date" name="tanggal" value="{{ now()->toDateString() }}" required class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Modal Awal / Kas Awal (Rp)</label>
                        <input type="number" name="modal_awal" min="0" step="1000" value="0" placeholder="0" class="w-36 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold">
                    </div>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                        ▶ Buka Shift Harian
                    </button>
                </form>
            @endif

            @if(!empty($pendingShiftWaPayload))
                <button type="button" @click="$dispatch('open-wa-sales-report', @js($pendingShiftWaPayload))"
                    class="px-3.5 py-2.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold shadow-2xs transition cursor-pointer">
                    💬 Kirim Rekap WA Sesi Ini
                </button>
            @endif

            @if(kdkmp_can('penjualan', 'can_create'))
                <button type="button" @click="closeModal = true" class="px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer">
                    🔒 Proses Tutup Shift Harian
                </button>
            @endif
        </div>
    </div>

    <!-- Ringkasan Live Sesi Berjalan (Full Width Cards) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-slate-500 font-semibold">Nota Belum Tutup Shift</div>
            <div class="text-xl font-black text-slate-800 mt-1">{{ $pendingShiftSummary['count'] }} Nota</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Omzet: <strong>{{ rupiah($pendingShiftSummary['total']) }}</strong></div>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-2xs">
            <div class="text-emerald-700 font-bold">Penerimaan Tunai</div>
            <div class="text-xl font-black text-emerald-700 mt-1">{{ rupiah($pendingShiftSummary['tunai']) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-sky-200 p-4 shadow-2xs">
            <div class="text-sky-700 font-bold">Penerimaan Non-Tunai</div>
            <div class="text-xl font-black text-sky-700 mt-1">{{ rupiah($pendingShiftSummary['non_tunai']) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-2xs">
            <div class="text-amber-700 font-bold">Segmen Barang (Sesi Ini)</div>
            <div class="text-base font-black text-amber-700 mt-1">{{ rupiah($pendingShiftSummary['total_agrinas']) }}</div>
            <div class="text-[10px] text-slate-500 space-y-0.5">
                <div>Subsidi: <strong>{{ rupiah($pendingShiftSummary['total_agrinas_subsidi'] ?? 0) }}</strong> &bull; Non-Sub: <strong>{{ rupiah($pendingShiftSummary['total_agrinas_non_subsidi'] ?? 0) }}</strong></div>
                <div>UMKM: <strong>{{ rupiah($pendingShiftSummary['total_umkm']) }}</strong></div>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-green-300 p-4 shadow-2xs col-span-2 sm:col-span-1">
            <div class="text-green-800 font-bold">Estimasi Keuntungan</div>
            <div class="text-xl font-black text-[#16A34A] mt-1">{{ rupiah($pendingShiftSummary['total_keuntungan']) }}</div>
            <div class="text-[10px] text-slate-400">HPP: {{ rupiah($pendingShiftSummary['total_hpp']) }}</div>
        </div>
    </div>

    <!-- Full Width: Laporan Otomatis Khusus Non-Tunai (Sesi Berjalan) -->
    <div class="bg-white rounded-2xl border border-sky-200/80 shadow-2xs p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div>
                <h2 class="text-sm font-extrabold text-sky-900">Laporan Otomatis Khusus Non-Tunai (Sesi Berjalan)</h2>
                <p class="text-[11px] text-slate-500">Daftar transaksi QRIS / Transfer Bank yang belum ditutup shift untuk pencocokan mutasi rekening.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-sky-100 text-sky-800 text-xs font-bold">
                Total Non-Tunai: {{ rupiah($pendingShiftSummary['non_tunai']) }}
            </span>
        </div>
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-2.5 text-left">No. Nota</th>
                        <th class="px-3 py-2.5 text-left">Waktu</th>
                        <th class="px-3 py-2.5 text-left">Konsumen</th>
                        <th class="px-3 py-2.5 text-left">Metode Non-Tunai</th>
                        <th class="px-3 py-2.5 text-right">Agrinas</th>
                        <th class="px-3 py-2.5 text-right">UMKM</th>
                        <th class="px-3 py-2.5 text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($pendingNonTunaiSales as $nt)
                        <tr>
                            <td class="px-3 py-2 font-mono font-bold text-[#134E5E]">{{ $nt->no_nota }}</td>
                            <td class="px-3 py-2">{{ format_tanggal_id($nt->tanggal_transaksi, true) }}</td>
                            <td class="px-3 py-2">{{ $nt->customer?->nama_lengkap ?? 'Umum' }}</td>
                            <td class="px-3 py-2"><span class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 font-semibold">{{ $nt->paymentMethod?->nama ?? 'Non-Tunai' }}</span></td>
                            <td class="px-3 py-2 text-right">{{ rupiah($nt->total_agrinas) }}</td>
                            <td class="px-3 py-2 text-right">{{ rupiah($nt->total_umkm) }}</td>
                            <td class="px-3 py-2 text-right font-bold text-sky-800">{{ rupiah($nt->total_grand) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-5 text-center text-slate-400">Belum ada transaksi non-tunai pada shift berjalan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Full Width: Riwayat Close Shift Harian & Laporan Otomatis -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Riwayat Close Shift Harian &amp; Laporan Otomatis</h2>
                <p class="text-xs text-slate-500">Dilengkapi detail rekap per barang &amp; per konsumen serta cetak <strong>Sales Per Day</strong> untuk pencocokan fisik barang gerai.</p>
            </div>
            <form method="GET" action="{{ route('penjualan.index') }}" class="flex flex-wrap gap-2">
                <input type="hidden" name="tab" value="tutup-shift">
                <input type="date" name="tanggal" value="{{ request('tanggal') }}" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari shift..." class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs">
                @if(request('q') || request('tanggal'))
                    <a href="{{ route('penjualan.index', ['tab' => 'tutup-shift']) }}" class="px-2.5 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-600">Reset</a>
                @endif
            </form>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-left">Close Shift &amp; Tanggal</th>
                        <th class="px-3 py-3 text-right">Tunai</th>
                        <th class="px-3 py-3 text-right">Non-Tunai</th>
                        <th class="px-3 py-3 text-right">Agrinas / UMKM</th>
                        <th class="px-3 py-3 text-right">Keuntungan</th>
                        <th class="px-3 py-3 text-center">Setoran Agrinas</th>
                        <th class="px-3 py-3 text-center">Aksi &amp; Sales Per Day</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($shifts as $sh)
                        @php
                            $disetor = (float) $sh->agrinasTransfers->sum('nominal');
                            $wajibTunaiAgrinas = $sh->sales->isNotEmpty()
                                ? (float) $sh->sales->where('tipe_pembayaran', 'tunai')->sum('total_agrinas')
                                : (float) $sh->total_agrinas;
                            $nonTunaiAgrinas = (float) $sh->sales->where('tipe_pembayaran', 'non_tunai')->sum('total_agrinas');
                            $sisaAgrinas = max(0, $wajibTunaiAgrinas - $disetor);
                            $nonTunaiRows = $sh->sales->where('tipe_pembayaran', 'non_tunai')->map(fn($nt) => [
                                'no_nota' => $nt->no_nota,
                                'waktu' => format_tanggal_id($nt->tanggal_transaksi, true),
                                'konsumen' => $nt->customer?->nama_lengkap ?? 'Umum',
                                'metode' => $nt->paymentMethod?->nama ?? 'Non-Tunai',
                                'total' => rupiah($nt->total_grand),
                            ])->values()->all();
                            $shiftDetail = [
                                'id' => $sh->id,
                                'tanggal' => format_tanggal_id($sh->tanggal),
                                'shift_nama' => $sh->shift_nama,
                                'kasir' => $sh->user?->name ?? '-',
                                'closed_at' => format_tanggal_id($sh->closed_at, true),
                                'total_sistem' => rupiah($sh->total_penjualan_sistem),
                                'tunai_sistem' => rupiah($sh->total_tunai_sistem),
                                'tunai_fisik' => rupiah($sh->tunai_fisik_laci),
                                'selisih' => rupiah($sh->selisih),
                                'selisih_neg' => (float) $sh->selisih < 0,
                                'non_tunai' => rupiah($sh->total_non_tunai_sistem),
                                'total_agrinas' => rupiah($sh->total_agrinas),
                                'total_umkm' => rupiah($sh->total_umkm),
                                'total_hpp' => rupiah($sh->total_hpp),
                                'total_keuntungan' => rupiah($sh->total_keuntungan),
                                'agrinas_disetor' => rupiah($disetor),
                                'agrinas_sisa' => rupiah($sisaAgrinas),
                                'has_agrinas_sisa' => $sisaAgrinas > 0,
                                'catatan' => $sh->catatan ?: '-',
                                'print_barang_url' => route('penjualan.shift.print', ['shift' => $sh, 'mode' => 'barang']),
                                'print_konsumen_url' => route('penjualan.shift.print', ['shift' => $sh, 'mode' => 'konsumen']),
                                'rincian_pembayaran' => collect($sh->rincian_pembayaran ?? [])->map(fn($r) => [
                                    'nama' => $r['nama'] ?? '-',
                                    'tipe' => $r['tipe'] ?? 'tunai',
                                    'count' => $r['count'] ?? 0,
                                    'total' => rupiah($r['total'] ?? 0),
                                ])->values()->all(),
                                'non_tunai_sales' => $nonTunaiRows,
                                'items_breakdown' => $sh->items_breakdown ?? [],
                                'customers_breakdown' => $sh->customers_breakdown ?? [],
                                'wa_payload' => $sh->wa_payload ?? [],
                            ];
                        @endphp
                        <tr>
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-[#134E5E]">{{ $sh->shift_nama }}</div>
                                <div class="text-[11px] text-slate-500">
                                    Tgl: {{ format_tanggal_id($sh->tanggal) }} &bull; Kasir: {{ $sh->user?->name }} &bull; {{ $sh->sales->count() }} Nota
                                </div>
                                <div class="text-[10px] text-slate-400">Tutup: {{ format_tanggal_id($sh->closed_at, true) }}</div>
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <div class="font-semibold">{{ rupiah($sh->total_tunai_sistem) }}</div>
                                <div class="text-[10px] text-slate-500">Fisik: {{ rupiah($sh->tunai_fisik_laci) }}</div>
                                <div class="text-[10px] font-bold {{ (float) $sh->selisih < 0 ? 'text-rose-600' : 'text-emerald-700' }}">Selisih: {{ rupiah($sh->selisih) }}</div>
                            </td>
                            <td class="px-3 py-2.5 text-right font-bold text-sky-700">{{ rupiah($sh->total_non_tunai_sistem) }}</td>
                            <td class="px-3 py-2.5 text-right">
                                <div class="text-amber-700 font-semibold">{{ rupiah($sh->total_agrinas) }}</div>
                                <div class="text-[10px] text-slate-500">UMKM: {{ rupiah($sh->total_umkm) }}</div>
                            </td>
                            <td class="px-3 py-2.5 text-right font-black text-[#16A34A]">{{ rupiah($sh->total_keuntungan) }}</td>
                            <td class="px-3 py-2.5 text-center">
                                @if((float) $sh->total_agrinas <= 0)
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-semibold">Nihil</span>
                                @elseif($wajibTunaiAgrinas <= 0 && $nonTunaiAgrinas > 0)
                                    <span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[10px] font-bold">Non-Tunai Otomatis</span>
                                @elseif($sisaAgrinas <= 0)
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">✓ Lunas</span>
                                @else
                                    <div class="inline-block px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Belum Lunas</div>
                                    <div class="text-[10px] text-rose-600 font-semibold mt-0.5">Sisa Tunai {{ rupiah($sisaAgrinas) }}</div>
                                @endif
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex flex-wrap items-center justify-center gap-1">
                                    <button type="button" @click='openShiftDetail(@json($shiftDetail), "barang")' title="Detail Laporan Shift" aria-label="Detail Laporan Shift"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-[11px] font-bold transition cursor-pointer">
                                        <x-action-icon name="detail" class="w-3.5 h-3.5" />
                                        <span>Detail</span>
                                    </button>
                                    <button type="button" @click='$dispatch("open-wa-sales-report", @json($sh->wa_payload ?? []))' title="Kirim Laporan Shift ke WhatsApp"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 hover:bg-emerald-600 text-emerald-800 hover:text-white text-[11px] font-bold transition cursor-pointer">
                                        <span>💬 WA</span>
                                    </button>
                                    <a href="{{ route('penjualan.shift.print', ['shift' => $sh, 'mode' => 'barang']) }}" target="_blank"
                                       title="Cetak Sales Per Day (Daftar Barang Terjual)"
                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-[11px] font-bold transition">
                                        <span>🖨️ Sales/Barang</span>
                                    </a>
                                    <a href="{{ route('penjualan.shift.print', ['shift' => $sh, 'mode' => 'konsumen']) }}" target="_blank"
                                       title="Cetak Sales Per Day (Berdasarkan Konsumen)"
                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-[#16A34A] text-emerald-700 hover:text-white text-[11px] font-bold transition">
                                        <span>👥 Sales/Konsumen</span>
                                    </a>
                                    @if($sisaAgrinas > 0)
                                        <a href="{{ route('penjualan.index', ['tab' => 'setoran-agrinas', 'shift_id' => $sh->id]) }}" title="Setor Agrinas" aria-label="Setor Agrinas"
                                           class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-amber-50 hover:bg-amber-600 text-amber-800 hover:text-white transition">
                                            <x-action-icon name="setor" />
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada riwayat tutup shift harian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $shifts->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Proses Tutup Shift Harian -->
    <div x-show="closeModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="closeModal = false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 shadow-2xl max-h-[90vh] overflow-y-auto space-y-4">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]">Tutup Shift Harian / Rekonsiliasi</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Ringkasan penjualan tunai, non-tunai, Agrinas/UMKM, dan total keuntungan sebelum tutup kasir.</p>
                </div>
                <button type="button" @click="closeModal = false" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold cursor-pointer">✕</button>
            </div>

            <div class="space-y-2 p-4 rounded-2xl bg-slate-50 border border-slate-200 text-xs">
                @if(($activeShiftModalAwal ?? 0) > 0)
                    <div class="flex justify-between"><span>Modal Awal / Kas Awal:</span><strong class="text-slate-800">{{ rupiah($activeShiftModalAwal) }}</strong></div>
                @endif
                <div class="flex justify-between"><span>Nota Belum Tutup Shift:</span><strong>{{ $pendingShiftSummary['count'] }} nota</strong></div>
                <div class="flex justify-between"><span>Total Omzet Sistem:</span><strong class="text-[#134E5E]">{{ rupiah($pendingShiftSummary['total']) }}</strong></div>
                <div class="flex justify-between"><span>Penerimaan Tunai:</span><strong class="text-emerald-700">{{ rupiah($pendingShiftSummary['tunai']) }}</strong></div>
                <div class="flex justify-between"><span>Penerimaan Non-Tunai:</span><strong class="text-sky-700">{{ rupiah($pendingShiftSummary['non_tunai']) }}</strong></div>

                <div class="pt-2 border-t border-slate-200 space-y-1.5">
                    <div class="flex justify-between"><span>Omzet Agrinas (Wajib Setor):</span><strong class="text-amber-700">{{ rupiah($pendingShiftSummary['total_agrinas']) }}</strong></div>
                    <div class="flex justify-between"><span>Omzet UMKM / Koperasi:</span><strong class="text-slate-700">{{ rupiah($pendingShiftSummary['total_umkm']) }}</strong></div>
                    <div class="flex justify-between"><span>Total HPP (Modal Beli):</span><strong class="text-slate-600">{{ rupiah($pendingShiftSummary['total_hpp']) }}</strong></div>
                    <div class="flex justify-between pt-1 border-t border-dashed border-slate-300 text-[13px]">
                        <span class="font-bold text-slate-800">Total Keuntungan:</span>
                        <strong class="text-[#16A34A] font-black">{{ rupiah($pendingShiftSummary['total_keuntungan']) }}</strong>
                    </div>
                    @if($pendingShiftSummary['items_without_hpp'] > 0)
                        <div class="text-[10px] text-slate-400 italic">* {{ $pendingShiftSummary['items_without_hpp'] }} item belum memiliki Harga Beli (HPP dihitung 0).</div>
                    @endif
                </div>
            </div>

            @if(!empty($pendingShiftSummary['payment_breakdown']))
                <div class="p-3 rounded-xl bg-sky-50/60 border border-sky-200/80 text-xs space-y-1">
                    <div class="font-bold text-sky-900 text-[11px]">Rincian per Metode Pembayaran</div>
                    @foreach($pendingShiftSummary['payment_breakdown'] as $pm)
                        <div class="flex justify-between">
                            <span>{{ $pm['nama'] }} ({{ $pm['count'] }}x)</span>
                            <strong class="{{ $pm['tipe'] === 'non_tunai' ? 'text-sky-700' : 'text-emerald-700' }}">{{ rupiah($pm['total']) }}</strong>
                        </div>
                    @endforeach
                </div>
            @endif

            <form action="{{ route('penjualan.shift.close') }}" method="POST" @submit.prevent="window.confirmCloseShiftForm($el)" class="space-y-3">
                @csrf
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Tanggal Close Shift (Hari) *</label>
                        <input type="date" name="tanggal" value="{{ $defaultShiftDate }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Uang Tunai Fisik di Laci (Rp) *</label>
                        <input type="number" step="0.01" min="0" name="tunai_fisik_laci" value="{{ (float) $pendingShiftSummary['tunai'] + (float) ($activeShiftModalAwal ?? 0) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Nama Shift Harian *</label>
                    <input type="text" name="shift_nama" value="{{ $defaultShiftName }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Catatan Rekonsiliasi</label>
                    <textarea name="catatan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="closeModal = false" class="px-4 py-2 rounded-xl border text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">
                        Proses Tutup Shift Harian
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail Laporan Otomatis Close Shift (Per Barang / Per Konsumen / Non-Tunai + Paginasi) -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-5xl w-full p-6 my-8 max-h-[92vh] overflow-y-auto shadow-2xl">
            <div class="flex items-start justify-between pb-3 border-b border-slate-100 gap-3">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="detailData.shift_nama"></h3>
                    <p class="text-xs text-slate-500">
                        Tanggal: <strong x-text="detailData.tanggal"></strong> &bull;
                        Kasir: <strong x-text="detailData.kasir"></strong> &bull;
                        Tutup: <span x-text="detailData.closed_at"></span>
                    </p>
                </div>
                <button type="button" @click="detailOpen=false" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold cursor-pointer">✕</button>
            </div>

            <div class="mt-4 space-y-4 text-xs">
                <div class="grid sm:grid-cols-4 gap-3">
                    <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200">
                        <div class="text-slate-500 text-[11px]">Total Omzet</div>
                        <div class="font-black text-sm text-[#134E5E] mt-0.5" x-text="detailData.total_sistem"></div>
                    </div>
                    <div class="p-3 rounded-2xl bg-emerald-50/60 border border-emerald-200">
                        <div class="text-slate-500 text-[11px]">Tunai (Sistem / Fisik)</div>
                        <div class="font-bold text-emerald-800 mt-0.5"><span x-text="detailData.tunai_sistem"></span> / <span x-text="detailData.tunai_fisik"></span></div>
                        <div class="text-[10px] font-bold" :class="detailData.selisih_neg ? 'text-rose-600' : 'text-emerald-700'">Selisih: <span x-text="detailData.selisih"></span></div>
                    </div>
                    <div class="p-3 rounded-2xl bg-sky-50/70 border border-sky-200">
                        <div class="text-slate-500 text-[11px]">Non-Tunai</div>
                        <div class="font-black text-sm text-sky-800 mt-0.5" x-text="detailData.non_tunai"></div>
                    </div>
                    <div class="p-3 rounded-2xl bg-green-50 border border-green-300">
                        <div class="text-green-800 text-[11px] font-bold">Total Keuntungan</div>
                        <div class="font-black text-sm text-[#16A34A] mt-0.5" x-text="detailData.total_keuntungan"></div>
                    </div>
                </div>

                <!-- Tab Switcher: Per Barang vs Per Konsumen vs Non-Tunai -->
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" @click="detailTab = 'barang'"
                                :class="detailTab === 'barang' ? 'bg-[#134E5E] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                class="px-3.5 py-1.5 rounded-xl font-bold transition cursor-pointer">
                            📦 Rekap Barang Keluar (<span x-text="(detailData.items_breakdown || []).length"></span>)
                        </button>
                        <button type="button" @click="detailTab = 'konsumen'"
                                :class="detailTab === 'konsumen' ? 'bg-[#134E5E] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                class="px-3.5 py-1.5 rounded-xl font-bold transition cursor-pointer">
                            👥 Rekap Per Konsumen (<span x-text="(detailData.customers_breakdown || []).length"></span>)
                        </button>
                        <button type="button" @click="detailTab = 'nontunai'"
                                :class="detailTab === 'nontunai' ? 'bg-[#134E5E] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                class="px-3.5 py-1.5 rounded-xl font-bold transition cursor-pointer">
                            💳 Transaksi Non-Tunai (<span x-text="(detailData.non_tunai_sales || []).length"></span>)
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" @click="$dispatch('open-wa-sales-report', detailData.wa_payload || {})" class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">
                            💬 Kirim Laporan WA
                        </button>
                        <a :href="detailData.print_barang_url || '#'" target="_blank" class="px-3 py-1.5 rounded-xl bg-teal-50 border border-teal-200 hover:bg-teal-100 text-[#134E5E] font-bold">
                            🖨️ Cetak Sales/Barang
                        </a>
                        <a :href="detailData.print_konsumen_url || '#'" target="_blank" class="px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-700 font-bold">
                            🖨️ Cetak Sales/Konsumen
                        </a>
                    </div>
                </div>

                <!-- Tab 1: Rekap Per Barang (Search + Pagination) -->
                <div x-show="detailTab === 'barang'" class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <input type="text" x-model="itemSearch" @input="itemPage = 1" placeholder="Cari SKU / nama barang / sumber..."
                               class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs w-full sm:w-64">
                        <div class="flex items-center gap-2 text-[11px] text-slate-500">
                            <span>Tampil:</span>
                            <select x-model="itemPerPage" @change="itemPage = 1" class="rounded-lg border border-slate-300 px-2 py-1 text-xs">
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="25">25</option>
                            </select>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                                <tr>
                                    <th class="px-3 py-2 text-center w-10">No</th>
                                    <th class="px-3 py-2 text-left">SKU &amp; Nama Barang</th>
                                    <th class="px-3 py-2 text-center">Sumber</th>
                                    <th class="px-3 py-2 text-center">Nota</th>
                                    <th class="px-3 py-2 text-right">Qty Terjual</th>
                                    <th class="px-3 py-2 text-right">Total Nilai</th>
                                    <th class="px-3 py-2 text-center">Stok Jual Sistem</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in paginatedItems" :key="it.product_id || idx">
                                    <tr>
                                        <td class="px-3 py-2 text-center text-slate-500" x-text="((itemPage - 1) * Number(itemPerPage)) + idx + 1"></td>
                                        <td class="px-3 py-2">
                                            <div class="font-bold text-slate-800" x-text="it.nama"></div>
                                            <div class="text-[10px] font-mono text-slate-400" x-text="it.sku"></div>
                                        </td>
                                        <td class="px-3 py-2 text-center"><span class="px-2 py-0.5 rounded bg-slate-100 text-[10px] font-bold" x-text="it.sumber"></span></td>
                                        <td class="px-3 py-2 text-center" x-text="it.nota_count + 'x'"></td>
                                        <td class="px-3 py-2 text-right font-extrabold text-[#134E5E]" x-text="`${it.qty_fmt} ${it.satuan}`"></td>
                                        <td class="px-3 py-2 text-right font-bold" x-text="it.total_nilai_rp"></td>
                                        <td class="px-3 py-2 text-center font-semibold text-slate-700" x-text="`${it.stok_jual_sekarang} ${it.satuan}`"></td>
                                    </tr>
                                </template>
                                <tr x-show="paginatedItems.length === 0">
                                    <td colspan="7" class="px-3 py-6 text-center text-slate-400">Tidak ada data barang terjual.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div x-show="filteredItems.length > 0" class="flex items-center justify-between text-[11px] text-slate-600">
                        <div>Menampilkan halaman <strong x-text="itemPage"></strong> dari <strong x-text="itemTotalPages"></strong> (<span x-text="filteredItems.length"></span> jenis barang)</div>
                        <div class="flex gap-1.5">
                            <button type="button" @click="if(itemPage > 1) itemPage--" :disabled="itemPage <= 1" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 cursor-pointer">← Prev</button>
                            <button type="button" @click="if(itemPage < itemTotalPages) itemPage++" :disabled="itemPage >= itemTotalPages" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 cursor-pointer">Next →</button>
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Rekap Per Konsumen (Search + Pagination) -->
                <div x-show="detailTab === 'konsumen'" class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <input type="text" x-model="custSearch" @input="custPage = 1" placeholder="Cari nama konsumen, no. nota, atau barang..."
                               class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs w-full sm:w-72">
                        <div class="flex items-center gap-2 text-[11px] text-slate-500">
                            <span>Tampil:</span>
                            <select x-model="custPerPage" @change="custPage = 1" class="rounded-lg border border-slate-300 px-2 py-1 text-xs">
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="25">25</option>
                            </select>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                                <tr>
                                    <th class="px-3 py-2 text-center w-10">No</th>
                                    <th class="px-3 py-2 text-left">Konsumen</th>
                                    <th class="px-3 py-2 text-center">Nota</th>
                                    <th class="px-3 py-2 text-left">No. Nota &amp; Metode</th>
                                    <th class="px-3 py-2 text-left">Barang Dibeli</th>
                                    <th class="px-3 py-2 text-right">Total Belanja</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(c, idx) in paginatedCustomers" :key="c.customer_id || idx">
                                    <tr>
                                        <td class="px-3 py-2 text-center text-slate-500" x-text="((custPage - 1) * Number(custPerPage)) + idx + 1"></td>
                                        <td class="px-3 py-2">
                                            <div class="font-bold text-slate-800" x-text="c.nama"></div>
                                            <div class="text-[10px] text-slate-400" x-text="c.wilayah"></div>
                                        </td>
                                        <td class="px-3 py-2 text-center font-bold" x-text="c.transaksi_count + 'x'"></td>
                                        <td class="px-3 py-2">
                                            <div class="font-mono text-[10.5px] font-semibold text-[#134E5E]" x-text="c.no_notas"></div>
                                            <div class="text-[10px] text-slate-400" x-text="c.metodes"></div>
                                        </td>
                                        <td class="px-3 py-2 text-slate-600" x-text="c.items_summary"></td>
                                        <td class="px-3 py-2 text-right font-extrabold text-[#134E5E]" x-text="c.total_belanja_rp"></td>
                                    </tr>
                                </template>
                                <tr x-show="paginatedCustomers.length === 0">
                                    <td colspan="6" class="px-3 py-6 text-center text-slate-400">Tidak ada data konsumen pada shift ini.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div x-show="filteredCustomers.length > 0" class="flex items-center justify-between text-[11px] text-slate-600">
                        <div>Menampilkan halaman <strong x-text="custPage"></strong> dari <strong x-text="custTotalPages"></strong> (<span x-text="filteredCustomers.length"></span> konsumen)</div>
                        <div class="flex gap-1.5">
                            <button type="button" @click="if(custPage > 1) custPage--" :disabled="custPage <= 1" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 cursor-pointer">← Prev</button>
                            <button type="button" @click="if(custPage < custTotalPages) custPage++" :disabled="custPage >= custTotalPages" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 cursor-pointer">Next →</button>
                        </div>
                    </div>
                </div>

                <!-- Tab 3: Metode Bayar & Transaksi Non-Tunai -->
                <div x-show="detailTab === 'nontunai'" class="space-y-3">
                    <div x-show="(detailData.rincian_pembayaran || []).length > 0">
                        <div class="font-bold text-slate-700 mb-1.5">Rekap per Metode Pembayaran</div>
                        <div class="grid sm:grid-cols-3 gap-2">
                            <template x-for="(r, idx) in (detailData.rincian_pembayaran || [])" :key="idx">
                                <div class="p-2.5 rounded-xl border border-slate-200 flex items-center justify-between">
                                    <div>
                                        <div class="font-bold text-slate-800" x-text="r.nama"></div>
                                        <div class="text-[10px] text-slate-400" x-text="r.count + ' transaksi'"></div>
                                    </div>
                                    <div class="font-extrabold" :class="r.tipe === 'non_tunai' ? 'text-sky-700' : 'text-emerald-700'" x-text="r.total"></div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs">
                            <thead class="bg-sky-50 text-sky-900">
                                <tr>
                                    <th class="px-3 py-2 text-left">No. Nota</th>
                                    <th class="px-3 py-2 text-left">Waktu</th>
                                    <th class="px-3 py-2 text-left">Konsumen</th>
                                    <th class="px-3 py-2 text-left">Metode Non-Tunai</th>
                                    <th class="px-3 py-2 text-right">Nominal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(nt, idx) in (detailData.non_tunai_sales || [])" :key="idx">
                                    <tr>
                                        <td class="px-3 py-2 font-mono font-bold text-[#134E5E]" x-text="nt.no_nota"></td>
                                        <td class="px-3 py-2" x-text="nt.waktu"></td>
                                        <td class="px-3 py-2" x-text="nt.konsumen"></td>
                                        <td class="px-3 py-2" x-text="nt.metode"></td>
                                        <td class="px-3 py-2 text-right font-bold text-sky-800" x-text="nt.total"></td>
                                    </tr>
                                </template>
                                <tr x-show="(detailData.non_tunai_sales || []).length === 0">
                                    <td colspan="5" class="px-3 py-4 text-center text-slate-400">Tidak ada transaksi non-tunai pada shift ini.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <a x-show="detailData.has_agrinas_sisa" :href="`{{ route('penjualan.index', ['tab' => 'setoran-agrinas']) }}&shift_id=${detailData.id}`" class="px-4 py-2 rounded-xl bg-amber-600 text-white text-xs font-bold">
                    Setor Tagihan Agrinas
                </a>
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>
</div>

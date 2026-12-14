@extends('layouts.app')
@section('title', 'Laporan Terpadu & SHU')

@section('subtabs')
    @php
        $tabs = [
            'keuangan' => 'Keuangan & Arus Kas',
            'peringkat' => 'Peringkat Konsumen & SHU',
            'stok' => 'Stok, Expired, Retur & Gas',
            'pupuk' => 'Penyaluran Pupuk e-RDKK',
            'subsidi' => 'Sebaran Barang Subsidi',
            'sdm' => 'Absensi & Data SDM',
        ];
    @endphp
    @foreach($tabs as $k => $l)
        <a href="{{ route('laporan.index', ['tab' => $k, 'start_date' => $startDate, 'end_date' => $endDate]) }}" class="py-3 text-sm font-semibold border-b-2 whitespace-nowrap transition {{ $tab === $k ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500' }}">
            {{ $l }}
        </a>
    @endforeach
@endsection

@section('content')
<div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-5">
    <form method="GET" action="{{ route('laporan.index') }}" class="flex flex-wrap items-end justify-between gap-3 pb-4 border-b border-slate-100">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="flex flex-wrap items-end gap-3">
            <x-daterangepicker :start-date="$startDate" :end-date="$endDate" label="Periode (Default Bulan Ini)" />
            @if($tab === 'keuangan')
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen Barang</label>
                    <select name="segmen_barang" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold">
                        <option value="">Semua Segmen Barang</option>
                        @foreach(\App\Models\Product::SEGMENTS as $segK => $segL)
                            <option value="{{ $segK }}" @selected(request('segmen_barang') === $segK)>{{ $segL }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Metode Pembayaran</label>
                    <select name="payment_method_id" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold">
                        <option value="">Semua Metode</option>
                        @foreach($paymentMethods ?? [] as $pm)
                            <option value="{{ $pm->id }}" @selected((string) request('payment_method_id') === (string) $pm->id)>{{ $pm->nama }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif($tab === 'peringkat')
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Wilayah</label>
                    <select name="asal_wilayah" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Semua</option>
                        <option value="Warga Desa" @selected(request('asal_wilayah') === 'Warga Desa')>Warga Desa</option>
                        <option value="Luar Desa" @selected(request('asal_wilayah') === 'Luar Desa')>Luar Desa</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">RT</label>
                    <select name="rt" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                        <option value="">Semua RT</option>
                        @foreach($rtOptions ?? [] as $rtOpt)
                            <option value="{{ $rtOpt }}" @selected(request('rt') === $rtOpt)>RT {{ $rtOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">RW</label>
                    <select name="rw" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                        <option value="">Semua RW</option>
                        @foreach($rwOptions ?? [] as $rwOpt)
                            <option value="{{ $rwOpt }}" @selected(request('rw') === $rwOpt)>RW {{ $rwOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Urutkan</label>
                    <select name="rank_by" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="omzet" @selected(request('rank_by', 'omzet') === 'omzet')>Total Belanja (Rp)</option>
                        <option value="frekuensi" @selected(request('rank_by') === 'frekuensi')>Frekuensi Kunjungan</option>
                    </select>
                </div>
                <label class="inline-flex items-center gap-1.5 text-xs pb-2"><input type="checkbox" name="only_anggota" value="1" @checked(request('only_anggota') === '1')> Anggota</label>
                <label class="inline-flex items-center gap-1.5 text-xs pb-2"><input type="checkbox" name="only_petani" value="1" @checked(request('only_petani') === '1')> Petani</label>
            @elseif($tab === 'subsidi')
                @php
                    $subsidiOptItems = ($subsidiProducts ?? collect())->map(fn ($p) => [
                        'id' => (string) $p->id,
                        'label' => $p->nama . ' (' . $p->sku . ')' . ($p->is_pupuk_subsidi ? ' [Pupuk e-RDKK]' : ''),
                        'search' => strtolower($p->nama . ' ' . $p->sku . ' ' . ($p->is_pupuk_subsidi ? 'pupuk erdkk' : '')),
                    ])->values();
                    $selProdId = (string) request('product_id', '');
                @endphp
                <div
                    class="min-w-[240px] relative"
                    x-data="{
                        open: false,
                        query: '',
                        selectedId: @js($selProdId),
                        options: @js($subsidiOptItems),
                        get selectedLabel() {
                            if (!this.selectedId) return 'Semua Barang Subsidi (Termasuk Pupuk)';
                            const found = this.options.find(o => o.id === String(this.selectedId));
                            return found ? found.label : 'Semua Barang Subsidi (Termasuk Pupuk)';
                        },
                        get filteredOptions() {
                            const q = this.query.trim().toLowerCase();
                            if (!q) return this.options;
                            return this.options.filter(o => o.search.includes(q));
                        },
                        choose(id) {
                            this.selectedId = id;
                            this.open = false;
                            this.query = '';
                        }
                    }"
                    @click.away="open = false"
                >
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Barang Subsidi (Searchable Select)</label>
                    <input type="hidden" name="product_id" :value="selectedId">
                    <button
                        type="button"
                        @click="open = !open; if (open) { $nextTick(() => $refs.prodSearchInput?.focus()); }"
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-left flex items-center justify-between gap-2 hover:border-[#134E5E] cursor-pointer"
                    >
                        <span class="truncate font-semibold text-slate-700" x-text="selectedLabel"></span>
                        <span class="text-slate-400 text-[10px]">&#9662;</span>
                    </button>
                    <div
                        x-show="open"
                        x-cloak
                        class="absolute z-40 mt-1 w-full min-w-[280px] rounded-xl border border-slate-200 bg-white shadow-xl p-2"
                    >
                        <input
                            x-ref="prodSearchInput"
                            type="text"
                            x-model="query"
                            placeholder="Ketik nama / SKU barang subsidi atau pupuk..."
                            class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs mb-1.5 focus:outline-none focus:border-[#134E5E]"
                        >
                        <div class="max-h-52 overflow-y-auto space-y-0.5 text-xs">
                            <button
                                type="button"
                                @click="choose('')"
                                class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-emerald-50 font-semibold cursor-pointer"
                                :class="selectedId === '' ? 'bg-[#134E5E] text-white hover:bg-[#134E5E]' : 'text-slate-700'"
                            >
                                Semua Barang Subsidi (Termasuk Pupuk)
                            </button>
                            <template x-for="opt in filteredOptions" :key="opt.id">
                                <button
                                    type="button"
                                    @click="choose(opt.id)"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-emerald-50 cursor-pointer"
                                    :class="selectedId === opt.id ? 'bg-[#134E5E] text-white hover:bg-[#134E5E]' : 'text-slate-700'"
                                    x-text="opt.label"
                                ></button>
                            </template>
                            <div x-show="filteredOptions.length === 0" class="px-2.5 py-2 text-[11px] text-slate-400 text-center">
                                Produk tidak ditemukan
                            </div>
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen</label>
                    <select name="status_konsumen" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Semua Segmen</option>
                        <option value="anggota" @selected(request('status_konsumen') === 'anggota')>Anggota</option>
                        <option value="petani" @selected(request('status_konsumen') === 'petani')>Petani</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Wilayah</label>
                    <select name="asal_wilayah" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Semua Wilayah</option>
                        <option value="Warga Desa" @selected(request('asal_wilayah') === 'Warga Desa')>Warga Desa</option>
                        <option value="Luar Desa" @selected(request('asal_wilayah') === 'Luar Desa')>Luar Desa</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">RT</label>
                    <select name="rt" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                        <option value="">Semua RT</option>
                        @foreach($rtOptions ?? [] as $rtOpt)
                            <option value="{{ $rtOpt }}" @selected(request('rt') === $rtOpt)>RT {{ $rtOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">RW</label>
                    <select name="rw" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                        <option value="">Semua RW</option>
                        @foreach($rwOptions ?? [] as $rwOpt)
                            <option value="{{ $rwOpt }}" @selected(request('rw') === $rwOpt)>RW {{ $rwOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Metode Bayar</label>
                    <select name="payment_method_id" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Semua Metode</option>
                        @foreach($paymentMethods ?? [] as $pm)
                            <option value="{{ $pm->id }}" @selected((string) request('payment_method_id') === (string) $pm->id)>{{ $pm->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-[160px]">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Konsumen</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama / NIK / Poktan..." class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                </div>
            @endif
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Terapkan Filter</button>
        </div>

        <div class="flex gap-2">
            @php $cleanQuery = array_filter(request()->except(['page', 'per_page']), fn($v) => $v !== null && $v !== ''); @endphp
            <a href="{{ route('laporan.pdf', $cleanQuery) }}" target="_blank" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">
                🖨️ Preview &amp; Cetak A4 (PDF)
            </a>
            <a href="{{ route('laporan.excel', $cleanQuery) }}" class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold">📊 Ekspor Excel (.xlsx)</a>
        </div>
    </form>

    @if($tab === 'keuangan')
        <div class="grid sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
            <div class="p-4 rounded-xl bg-slate-50 border"><div class="text-slate-500">Total Omzet</div><div class="text-base font-black text-[#134E5E]">{{ rupiah($summary['omzet_total']) }}</div></div>
            <div class="p-4 rounded-xl bg-emerald-50/50 border border-emerald-200"><div class="text-slate-500">Tunai / Non-Tunai</div><div class="font-bold text-emerald-800">{{ rupiah($summary['tunai']) }}</div><div class="text-[11px] font-bold text-sky-700">Non-Tunai: {{ rupiah($summary['non_tunai']) }}</div></div>
            <div class="p-4 rounded-xl bg-slate-50 border">
                <div class="text-slate-500">Segmen Barang</div>
                <div class="text-[11px] font-bold text-emerald-700">Subsidi: {{ rupiah($summary['omzet_agrinas_subsidi'] ?? 0) }}</div>
                <div class="text-[11px] font-bold text-sky-700">Non-Sub: {{ rupiah($summary['omzet_agrinas_non_subsidi'] ?? 0) }}</div>
                <div class="text-[11px] font-bold text-amber-700">UMKM: {{ rupiah($summary['omzet_umkm']) }}</div>
            </div>
            <div class="p-4 rounded-xl bg-slate-50 border"><div class="text-slate-500">Setoran Agrinas</div><div class="text-base font-black text-[#16A34A]">{{ rupiah($summary['setor_agrinas']) }}</div></div>
            <div class="p-4 rounded-xl bg-slate-50 border"><div class="text-slate-500">Pengeluaran Ops</div><div class="text-base font-black text-rose-600">{{ rupiah($summary['pengeluaran']) }}</div></div>
            <div class="p-4 rounded-xl bg-green-50 border border-green-300"><div class="text-green-800 font-bold">Total Keuntungan</div><div class="text-base font-black text-[#16A34A]">{{ rupiah($summary['total_keuntungan']) }}</div><div class="text-[10px] text-slate-500">HPP: {{ rupiah($summary['total_hpp']) }}</div></div>
        </div>

        @if(!empty($paymentBreakdown) && $paymentBreakdown->isNotEmpty())
            <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 space-y-2">
                <div class="text-xs font-extrabold text-[#134E5E]">Rincian Omzet per Metode Pembayaran (Periode Terpilih)</div>
                <div class="grid sm:grid-cols-2 md:grid-cols-4 gap-2.5 text-xs">
                    @foreach($paymentBreakdown as $pb)
                        <div class="p-2.5 rounded-xl bg-white border {{ $pb['tipe'] === 'tunai' ? 'border-emerald-200' : 'border-sky-200' }}">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-slate-800">{{ $pb['nama'] }}</span>
                                <span class="text-[10px] font-bold {{ $pb['tipe'] === 'tunai' ? 'text-emerald-700' : 'text-sky-700' }}">{{ number_format($pb['pct'], 1, ',', '.') }}%</span>
                            </div>
                            <div class="text-sm font-black text-[#134E5E] mt-0.5">{{ $pb['omzet_rp'] }}</div>
                            <div class="text-[10px] text-slate-500">{{ $pb['count'] }} transaksi</div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Ringkasan Otomatis Close Shift Harian -->
        <div>
            <h3 class="text-sm font-extrabold text-[#134E5E] mb-2">Laporan Otomatis Close Shift Harian</h3>
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs simkop-table">
                    <thead>
                        <tr>
                            <th class="px-3 py-2.5 text-left">Close Shift</th>
                            <th class="px-3 py-2.5 text-left">Tanggal</th>
                            <th class="px-3 py-2.5 text-right">Tunai</th>
                            <th class="px-3 py-2.5 text-right">Non-Tunai</th>
                            <th class="px-3 py-2.5 text-right">Agrinas / UMKM</th>
                            <th class="px-3 py-2.5 text-right">Total Keuntungan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($closedShifts as $sh)
                            <tr>
                                <td class="px-3 py-2 font-bold text-[#134E5E]">{{ $sh->shift_nama }}</td>
                                <td class="px-3 py-2">{{ format_tanggal_id($sh->tanggal) }}</td>
                                <td class="px-3 py-2 text-right font-semibold text-emerald-700">{{ rupiah($sh->total_tunai_sistem) }}</td>
                                <td class="px-3 py-2 text-right font-semibold text-sky-700">{{ rupiah($sh->total_non_tunai_sistem) }}</td>
                                <td class="px-3 py-2 text-right">{{ rupiah($sh->total_agrinas) }} / {{ rupiah($sh->total_umkm) }}</td>
                                <td class="px-3 py-2 text-right font-extrabold text-[#16A34A]">{{ rupiah($sh->total_keuntungan) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-5 text-center text-slate-400">Belum ada Close Shift harian pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tabel Khusus Transaksi Non-Tunai -->
        <div>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <h3 class="text-sm font-extrabold text-sky-900">Tabel Khusus Transaksi Non-Tunai (Otomatis)</h3>
                <div class="flex flex-wrap gap-1.5 text-[11px]">
                    @foreach($nonTunaiByMethod as $ntm)
                        <span class="px-2.5 py-0.5 rounded-full bg-sky-50 border border-sky-200 text-sky-800 font-bold">
                            {{ $ntm['nama'] }} ({{ $ntm['count'] }}x): {{ rupiah($ntm['omzet'] ?? $ntm['total'] ?? 0) }}
                        </span>
                    @endforeach
                </div>
            </div>
            <div class="overflow-x-auto rounded-xl border border-sky-200">
                <table class="w-full text-xs simkop-table">
                    <thead>
                        <tr>
                            <th class="px-3 py-2.5 text-left">No. Nota</th>
                            <th class="px-3 py-2.5 text-left">Tanggal</th>
                            <th class="px-3 py-2.5 text-left">Konsumen</th>
                            <th class="px-3 py-2.5 text-left">Metode Non-Tunai</th>
                            <th class="px-3 py-2.5 text-right">Agrinas</th>
                            <th class="px-3 py-2.5 text-right">UMKM</th>
                            <th class="px-3 py-2.5 text-right">Total Non-Tunai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($nonTunaiSales as $nt)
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
                            <tr><td colspan="7" class="py-5 text-center text-slate-400">Tidak ada transaksi non-tunai pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-left">No. Nota</th><th class="px-3 py-2.5 text-left">Tanggal</th><th class="px-3 py-2.5 text-left">Konsumen</th><th class="px-3 py-2.5 text-left">Metode Bayar</th><th class="px-3 py-2.5 text-right">Agrinas</th><th class="px-3 py-2.5 text-right">UMKM</th><th class="px-3 py-2.5 text-right">Total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($sales as $s)
                        <tr>
                            <td class="px-3 py-2 font-mono font-bold">{{ $s->no_nota }}</td>
                            <td class="px-3 py-2">{{ format_tanggal_id($s->tanggal_transaksi, true) }}</td>
                            <td class="px-3 py-2">{{ $s->customer?->nama_lengkap ?? 'Umum' }}</td>
                            <td class="px-3 py-2">{{ $s->paymentMethod?->nama ?? '-' }}</td>
                            <td class="px-3 py-2 text-right">{{ rupiah($s->total_agrinas) }}</td>
                            <td class="px-3 py-2 text-right">{{ rupiah($s->total_umkm) }}</td>
                            <td class="px-3 py-2 text-right font-bold">{{ rupiah($s->total_grand) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'peringkat')
        @if(!empty($peringkatRtRwRecap) && $peringkatRtRwRecap->count() > 0)
            <div class="mb-4 rounded-xl border border-slate-200 p-3.5 bg-slate-50/50">
                <div class="text-xs font-extrabold text-[#134E5E] mb-2">Rekap Belanja &amp; Kunjungan per RT / RW (Standar 3 Digit Dukcapil)</div>
                <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2 text-left">RT / RW</th>
                                <th class="px-3 py-2 text-left">Wilayah</th>
                                <th class="px-3 py-2 text-center">Jumlah Konsumen</th>
                                <th class="px-3 py-2 text-center">Frekuensi</th>
                                <th class="px-3 py-2 text-center">Total Item</th>
                                <th class="px-3 py-2 text-right">Total Belanja (Rp)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($peringkatRtRwRecap as $rec)
                                <tr>
                                    <td class="px-3 py-1.5 font-mono font-bold text-sky-900">{{ $rec['label'] }}</td>
                                    <td class="px-3 py-1.5">{{ $rec['wilayah'] }}</td>
                                    <td class="px-3 py-1.5 text-center">{{ $rec['konsumen'] }} org</td>
                                    <td class="px-3 py-1.5 text-center font-bold">{{ $rec['frekuensi'] }}x</td>
                                    <td class="px-3 py-1.5 text-center">{{ $rec['total_qty'] }}</td>
                                    <td class="px-3 py-1.5 text-right font-extrabold text-[#16A34A]">{{ rupiah($rec['total_belanja']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-center">Rank</th><th class="px-3 py-2.5 text-left">Nama Konsumen / Anggota</th><th class="px-3 py-2.5 text-left">RT / RW</th><th class="px-3 py-2.5 text-left">Wilayah & Status</th><th class="px-3 py-2.5 text-center">Frekuensi</th><th class="px-3 py-2.5 text-center">Total Item</th><th class="px-3 py-2.5 text-right">Total Belanja (Rp)</th><th class="px-3 py-2.5 text-left">Komoditas Favorit</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($rankings as $idx => $rk)
                        <tr>
                            <td class="px-3 py-2 text-center font-extrabold">#{{ $idx + 1 }}</td>
                            <td class="px-3 py-2 font-bold">{{ $rk['nama'] }}</td>
                            <td class="px-3 py-2 font-mono text-[11px] font-bold text-sky-900">{{ $rk['rt_rw'] ?? '-' }}</td>
                            <td class="px-3 py-2">{{ $rk['wilayah'] }} @if($rk['is_anggota'])<span class="px-1.5 py-0.5 rounded bg-teal-50 text-[#134E5E] text-[10px]">Anggota</span>@endif @if($rk['is_petani'])<span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 text-[10px]">Petani</span>@endif</td>
                            <td class="px-3 py-2 text-center font-bold">{{ $rk['frekuensi'] }}x</td>
                            <td class="px-3 py-2 text-center">{{ $rk['total_qty'] }}</td>
                            <td class="px-3 py-2 text-right font-extrabold text-[#16A34A]">{{ rupiah($rk['total_belanja']) }}</td>
                            <td class="px-3 py-2">{{ $rk['favorit'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'stok')
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-left">SKU & Produk</th><th class="px-3 py-2.5 text-left">Sumber</th><th class="px-3 py-2.5 text-right">Stok Gudang</th><th class="px-3 py-2.5 text-right">Stok Jual</th><th class="px-3 py-2.5 text-right">Harga Jual</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($products as $p)
                        <tr><td class="px-3 py-2 font-bold">{{ $p->nama }} ({{ $p->sku }})</td><td class="px-3 py-2">{{ $p->sumber_barang }}</td><td class="px-3 py-2 text-right">{{ $p->stok_gudang }} {{ $p->unit?->nama }}</td><td class="px-3 py-2 text-right font-bold">{{ $p->stok_jual }} {{ $p->unit?->nama }}</td><td class="px-3 py-2 text-right">{{ rupiah($p->harga_jual) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'pupuk')
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-left">Tanggal</th><th class="px-3 py-2.5 text-left">Petani & NIK (Tersamar)</th><th class="px-3 py-2.5 text-left">Poktan</th><th class="px-3 py-2.5 text-left">Musim & Pengambilan</th><th class="px-3 py-2.5 text-right">Total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($pupukSales as $ps)
                        <tr><td class="px-3 py-2">{{ format_tanggal_id($ps->tanggal_transaksi, true) }}</td><td class="px-3 py-2"><strong>{{ $ps->customer?->nama_lengkap ?? '-' }}</strong> ({{ $ps->customer?->nik_masked ?? '-' }})</td><td class="px-3 py-2">{{ $ps->customer?->nama_poktan ?? '-' }}</td><td class="px-3 py-2">{{ $ps->musim_tanam }} ({{ $ps->status_pengambilan_pupuk }})</td><td class="px-3 py-2 text-right font-bold">{{ rupiah($ps->total_grand) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'sdm')
        <div
            x-data="{
                detailOpen: false,
                selectedRecap: null,
                openDetail(recap) {
                    this.selectedRecap = recap;
                    this.detailOpen = true;
                },
                printEmployeeUrl(recap) {
                    if (!recap || !recap.id) return '#';
                    return window.appUrl(`/laporan/sdm/${recap.id}/pdf?start_date={{ urlencode($startDate) }}&end_date={{ urlencode($endDate) }}`);
                }
            }"
            class="space-y-4"
        >
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#134E5E]">Rekap Kehadiran Karyawan</h2>
                    <p class="text-[11px] text-slate-500">Periode <strong>{{ format_tanggal_id($startDate) }}</strong> s/d <strong>{{ format_tanggal_id($endDate) }}</strong> &bull; Dihitung <strong>Hadir</strong> apabila karyawan tercatat melakukan <strong>Cek In &amp; Cek Out</strong> di hari yang sama.</p>
                </div>
                <a href="{{ route('absensi.board') }}" class="px-3.5 py-2 rounded-xl bg-teal-50 hover:bg-teal-100 border border-teal-200 text-[#134E5E] text-xs font-bold transition self-start sm:self-auto">
                    📋 Buka Papan Kehadiran Harian →
                </a>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs simkop-table">
                    <thead>
                        <tr>
                            <th class="px-3 py-2.5 text-center w-12">No</th>
                            <th class="px-3 py-2.5 text-left">Nama Pegawai</th>
                            <th class="px-3 py-2.5 text-left">Jabatan</th>
                            <th class="px-3 py-2.5 text-center">Jumlah Hadir</th>
                            <th class="px-3 py-2.5 text-center w-44">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($attendanceRecap as $idx => $rec)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-3 py-2.5 text-center text-slate-500 font-semibold">{{ $idx + 1 }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="font-bold text-slate-800">{{ $rec['nama_lengkap'] }}</div>
                                    <div class="text-[10px] font-mono text-slate-500">{{ $rec['no_pegawai'] }}</div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $rec['jabatan'] }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-extrabold {{ $rec['jumlah_hadir'] > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                        {{ $rec['jumlah_hadir'] }} Hari
                                    </span>
                                    @if($rec['cek_in_only'] > 0)
                                        <div class="text-[10px] text-amber-700 mt-0.5">{{ $rec['cek_in_only'] }} hari belum Cek Out</div>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" @click='openDetail(@json($rec))'
                                                class="px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-[11px] font-bold transition cursor-pointer">
                                            Detail
                                        </button>
                                        <a href="{{ route('laporan.sdm.employee.pdf', ['employee' => $rec['id'], 'start_date' => $startDate, 'end_date' => $endDate]) }}"
                                           target="_blank"
                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition">
                                            🖨️ Cetak
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-slate-400">Belum ada data karyawan pada sistem.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Modal Detail Kehadiran Pegawai -->
            <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
                <div @click.outside="detailOpen = false" class="bg-white rounded-3xl max-w-3xl w-full p-6 my-8 shadow-2xl space-y-4 max-h-[88vh] overflow-y-auto">
                    <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                        <div>
                            <h3 class="text-base font-extrabold text-[#134E5E]" x-text="'Detail Kehadiran — ' + (selectedRecap?.nama_lengkap || '')"></h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                <span x-text="selectedRecap?.no_pegawai"></span> &bull;
                                <span x-text="selectedRecap?.jabatan"></span> &bull;
                                Total Hadir (Cek In &amp; Cek Out): <strong class="text-emerald-700" x-text="(selectedRecap?.jumlah_hadir ?? 0) + ' Hari'"></strong>
                            </p>
                        </div>
                        <button type="button" @click="detailOpen = false" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold cursor-pointer">✕</button>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                                <tr>
                                    <th class="px-3 py-2 text-left font-bold">Tanggal</th>
                                    <th class="px-3 py-2 text-center font-bold">Cek In</th>
                                    <th class="px-3 py-2 text-center font-bold">Cek Out</th>
                                    <th class="px-3 py-2 text-left font-bold">Ketepatan &amp; Jadwal</th>
                                    <th class="px-3 py-2 text-center font-bold">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-if="!selectedRecap?.details || selectedRecap.details.length === 0">
                                    <tr>
                                        <td colspan="5" class="py-6 text-center text-slate-400">Belum ada catatan absensi pada rentang tanggal ini.</td>
                                    </tr>
                                </template>
                                <template x-for="d in (selectedRecap?.details || [])" :key="d.raw_tanggal">
                                    <tr>
                                        <td class="px-3 py-2 font-semibold text-slate-800" x-text="d.tanggal"></td>
                                        <td class="px-3 py-2 text-center font-mono" x-text="d.masuk_jam"></td>
                                        <td class="px-3 py-2 text-center font-mono" x-text="d.pulang_jam"></td>
                                        <td class="px-3 py-2">
                                            <div class="font-semibold text-slate-700" x-text="d.status_ketepatan"></div>
                                            <div class="text-[10px] text-slate-400" x-text="d.status_jadwal"></div>
                                        </td>
                                        <td class="px-3 py-2 text-center">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                  :class="d.is_hadir ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
                                                  x-text="d.status_label"></span>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-end gap-2">
                        <a :href="printEmployeeUrl(selectedRecap)" target="_blank"
                           class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition">
                            🖨️ Preview &amp; Cetak A4 (Dengan Kop &amp; Foto)
                        </a>
                        <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700 cursor-pointer">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    @elseif($tab === 'subsidi')
        @include('laporan.partials.subsidi')
    @endif
</div>
@endsection

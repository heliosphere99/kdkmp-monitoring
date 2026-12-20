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
@php
    $isAjaxTab = in_array($tab, ['keuangan', 'peringkat', 'stok', 'pupuk', 'sdm'], true);
    $tzReport = kdkmp_setting('timezone', 'Asia/Jakarta');
    $defaultStartReport = now($tzReport)->startOfMonth()->toDateString();
    $defaultEndReport = now($tzReport)->endOfMonth()->toDateString();
    $hasActiveFilter = request()->anyFilled([
        'q', 'segmen_barang', 'payment_method_id', 'asal_wilayah', 'rt', 'rw',
        'only_anggota', 'only_petani', 'sumber_barang', 'poktan', 'product_id', 'status_konsumen',
    ])
        || ($tab === 'peringkat' && request('rank_by', 'omzet') !== 'omzet')
        || ($startDate !== $defaultStartReport)
        || ($endDate !== $defaultEndReport);
    $tabMeta = match ($tab) {
        'keuangan' => ['title' => 'Laporan Keuangan & Arus Kas', 'desc' => 'Ringkasan omzet, pembayaran, keuntungan/HPP, setoran Agrinas, penjualan, dan seluruh pengeluaran operasional.'],
        'peringkat' => ['title' => 'Peringkat Konsumen & SHU', 'desc' => 'Rekap loyalitas belanja konsumen per wilayah, RT/RW 3 digit, status anggota, dan petani e-RDKK.'],
        'stok' => ['title' => 'Stok, Expired, Retur & Gas', 'desc' => 'Pemantauan katalog stok gudang, stok etalase jual, status subsidi, dan produk yang mencapai batas kritis.'],
        'pupuk' => ['title' => 'Penyaluran Pupuk Bersubsidi e-RDKK', 'desc' => 'Rincian penyaluran pupuk bersubsidi berdasarkan petani, NIK tersamar, kelompok tani (Poktan), dan musim tanam.'],
        'subsidi' => ['title' => 'Sebaran Barang Subsidi', 'desc' => 'Verifikasi ketepatan sasaran penerima barang subsidi warga desa beserta grafik tren harian/bulanan.'],
        'sdm' => ['title' => 'Absensi & Data SDM', 'desc' => 'Rekapitulasi kehadiran karyawan (Cek In & Cek Out) serta akses cetak PDF A4 per pegawai.'],
        default => ['title' => 'Laporan Terpadu & SHU', 'desc' => 'Rekapitulasi operasional terpadu koperasi sesuai periode tanggal aktif.'],
    };
@endphp
<div @if($isAjaxTab) data-kdkmp-ajax-root @endif class="space-y-4">
    <!-- Header & Toolbar Terpadu (Seragam di Semua 6 Tab Laporan) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-lg font-extrabold text-[#134E5E]">{{ $tabMeta['title'] }}</h1>
                    <span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[11px] font-bold">
                        {{ format_tanggal_id($startDate) }} &mdash; {{ format_tanggal_id($endDate) }}
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">{{ $tabMeta['desc'] }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @php $cleanQuery = array_filter(request()->except(['page', 'sales_page', 'exp_page', 'per_page']), fn($v) => $v !== null && $v !== ''); @endphp
                <a href="{{ route('laporan.pdf', $cleanQuery) }}" target="_blank" @if($isAjaxTab) data-kdkmp-ajax-export-link @endif class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50 transition">
                    🖨️ Preview &amp; Cetak A4 (PDF)
                </a>
                <a href="{{ route('laporan.excel', $cleanQuery) }}" @if($isAjaxTab) data-kdkmp-ajax-export-link @endif class="px-3.5 py-2 rounded-xl border border-emerald-600 bg-white text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition">
                    📊 Ekspor Excel (.xlsx)
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('laporan.index') }}" @if($isAjaxTab) data-kdkmp-ajax-filter @endif class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 flex flex-wrap items-end gap-2.5">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <x-daterangepicker :start-date="$startDate" :end-date="$endDate" :ajax="$isAjaxTab" label="Periode (Default Bulan Ini)" />
            @if($tab === 'keuangan')
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen Barang</label>
                    <select name="segmen_barang" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        <option value="">Semua Segmen Barang</option>
                        @foreach(\App\Models\Product::SEGMENTS as $segK => $segL)
                            <option value="{{ $segK }}" @selected(request('segmen_barang') === $segK)>{{ $segL }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Metode Pembayaran</label>
                    <select name="payment_method_id" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        <option value="">Semua Metode</option>
                        @foreach($paymentMethods ?? [] as $pm)
                            <option value="{{ $pm->id }}" @selected((string) request('payment_method_id') === (string) $pm->id)>{{ $pm->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Baris</label>
                    <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        @foreach([10, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif($tab === 'peringkat')
                <div class="min-w-[160px] flex-1 sm:flex-none">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Konsumen</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama, RT/RW, favorit..." class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Wilayah</label>
                    <select name="asal_wilayah" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        <option value="">Semua</option>
                        <option value="Warga Desa" @selected(request('asal_wilayah') === 'Warga Desa')>Warga Desa</option>
                        <option value="Luar Desa" @selected(request('asal_wilayah') === 'Luar Desa')>Luar Desa</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">RT</label>
                    <select name="rt" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                        <option value="">Semua RT</option>
                        @foreach($rtOptions ?? [] as $rtOpt)
                            <option value="{{ $rtOpt }}" @selected(request('rt') === $rtOpt)>RT {{ $rtOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">RW</label>
                    <select name="rw" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-mono">
                        <option value="">Semua RW</option>
                        @foreach($rwOptions ?? [] as $rwOpt)
                            <option value="{{ $rwOpt }}" @selected(request('rw') === $rwOpt)>RW {{ $rwOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Urutkan</label>
                    <select name="rank_by" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        <option value="omzet" @selected(request('rank_by', 'omzet') === 'omzet')>Total Belanja (Rp)</option>
                        <option value="frekuensi" @selected(request('rank_by') === 'frekuensi')>Frekuensi Kunjungan</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Baris</label>
                    <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        @foreach([10, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="inline-flex items-center gap-1.5 text-xs pb-2 cursor-pointer"><input type="checkbox" name="only_anggota" value="1" @checked(request('only_anggota') === '1') onchange="this.form.dispatchEvent(new CustomEvent('kdkmp-filter-change', { bubbles: true }))"> Anggota</label>
                <label class="inline-flex items-center gap-1.5 text-xs pb-2 cursor-pointer"><input type="checkbox" name="only_petani" value="1" @checked(request('only_petani') === '1') onchange="this.form.dispatchEvent(new CustomEvent('kdkmp-filter-change', { bubbles: true }))"> Petani</label>
            @elseif($tab === 'stok')
                <div class="min-w-[180px] flex-1 sm:flex-none">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Barang / SKU</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama barang, SKU, barcode..." class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Sumber Pengadaan</label>
                    <select name="sumber_barang" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        <option value="">Semua Sumber</option>
                        <option value="AGRINAS" @selected(request('sumber_barang') === 'AGRINAS')>AGRINAS</option>
                        <option value="UMKM" @selected(request('sumber_barang') === 'UMKM')>UMKM</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Baris</label>
                    <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        @foreach([10, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif($tab === 'pupuk')
                <div class="min-w-[180px] flex-1 sm:flex-none">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Petani / NIK / Poktan</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama, NIK, Poktan, musim..." class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Kelompok Tani</label>
                    <select name="poktan" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        <option value="">Semua Poktan</option>
                        @foreach($poktanOptions ?? [] as $pkOpt)
                            <option value="{{ $pkOpt }}" @selected(request('poktan') === $pkOpt)>{{ $pkOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Baris</label>
                    <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        @foreach([10, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif($tab === 'sdm')
                <div class="min-w-[180px] flex-1 sm:flex-none">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Karyawan</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama, no. pegawai, jabatan..." class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Baris</label>
                    <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                        @foreach([10, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                        @endforeach
                    </select>
                </div>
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
            @if($isAjaxTab)
                <a href="{{ route('laporan.index', ['tab' => $tab, 'start_date' => $defaultStartReport, 'end_date' => $defaultEndReport]) }}"
                   data-kdkmp-ajax-reset
                   data-reset-start="{{ $defaultStartReport }}"
                   data-reset-end="{{ $defaultEndReport }}"
                   class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-600 shrink-0 {{ $hasActiveFilter ? '' : 'hidden' }}">
                    Reset
                </a>
            @else
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer shrink-0 transition">Terapkan Filter</button>
                @if($hasActiveFilter)
                    <a href="{{ route('laporan.index', ['tab' => $tab, 'start_date' => $defaultStartReport, 'end_date' => $defaultEndReport]) }}"
                       class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-600 shrink-0 transition">
                        Reset
                    </a>
                @endif
            @endif
        </form>
    </div>

    @if($tab === 'keuangan')
        <div data-kdkmp-ajax-swap="summary" class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3 text-xs transition-opacity duration-150">
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Total Omzet</div>
                <div class="text-base font-black text-[#134E5E] mt-1">{{ rupiah($summary['omzet_total']) }}</div>
            </div>
            <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-emerald-800">Tunai / Non-Tunai</div>
                <div class="font-extrabold text-emerald-800 mt-1">{{ rupiah($summary['tunai']) }}</div>
                <div class="text-[10.5px] font-bold text-sky-700">Non-Tunai: {{ rupiah($summary['non_tunai']) }}</div>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Segmen Barang</div>
                <div class="text-[10.5px] font-bold text-emerald-700 mt-0.5">Subsidi: {{ rupiah($summary['omzet_agrinas_subsidi'] ?? 0) }}</div>
                <div class="text-[10.5px] font-bold text-sky-700">Non-Sub: {{ rupiah($summary['omzet_agrinas_non_subsidi'] ?? 0) }}</div>
                <div class="text-[10.5px] font-bold text-amber-700">UMKM: {{ rupiah($summary['omzet_umkm']) }}</div>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Setoran Agrinas</div>
                <div class="text-base font-black text-[#16A34A] mt-1">{{ rupiah($summary['setor_agrinas']) }}</div>
            </div>
            <div class="p-4 rounded-2xl bg-rose-50/70 border border-rose-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-rose-800">Pengeluaran Ops</div>
                <div class="text-base font-black text-rose-600 mt-1">{{ rupiah($summary['pengeluaran']) }}</div>
                <div class="text-[10px] text-rose-600/80">Tanpa voucher (Rp 0)</div>
            </div>
            <div class="p-4 rounded-2xl bg-green-50/80 border border-green-300 shadow-2xs">
                <div class="text-[11px] font-bold text-green-800">Total Keuntungan</div>
                <div class="text-base font-black text-[#16A34A] mt-1">{{ rupiah($summary['total_keuntungan']) }}</div>
                <div class="text-[10px] text-slate-500">HPP: {{ rupiah($summary['total_hpp']) }}</div>
            </div>
        </div>

        <div class="relative">
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-2xl bg-white/75 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <svg class="w-4 h-4 animate-spin text-[#134E5E]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <span>Memuat data...</span>
                </div>
            </div>

            <div data-kdkmp-ajax-swap="table" class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-6 transition-opacity duration-150">
                @if(!empty($paymentBreakdown) && $paymentBreakdown->isNotEmpty())
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 space-y-2">
                        <div class="text-xs font-extrabold text-[#134E5E]">Rincian Omzet per Metode Pembayaran (Periode Terpilih)</div>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 text-xs">
                            @foreach($paymentBreakdown as $pb)
                                <div class="p-3 rounded-xl bg-white border {{ $pb['tipe'] === 'tunai' ? 'border-emerald-200' : 'border-sky-200' }}">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="font-bold text-slate-800 truncate">{{ $pb['nama'] }}</span>
                                        <span class="text-[10px] font-bold shrink-0 {{ $pb['tipe'] === 'tunai' ? 'text-emerald-700' : 'text-sky-700' }}">{{ number_format($pb['pct'], 1, ',', '.') }}%</span>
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
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <h3 class="text-sm font-extrabold text-[#134E5E]">Laporan Otomatis Close Shift Harian</h3>
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10.5px] font-bold">{{ $closedShifts->count() }} shift</span>
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs simkop-table">
                            <thead>
                                <tr>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Close Shift</th>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Tanggal</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Tunai</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Non-Tunai</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Agrinas / UMKM</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Total Keuntungan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($closedShifts as $sh)
                                    <tr>
                                        <td class="px-3 py-2 font-bold text-[#134E5E] whitespace-nowrap">{{ $sh->shift_nama }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap">{{ format_tanggal_id($sh->tanggal) }}</td>
                                        <td class="px-3 py-2 text-right font-semibold text-emerald-700 whitespace-nowrap">{{ rupiah($sh->total_tunai_sistem) }}</td>
                                        <td class="px-3 py-2 text-right font-semibold text-sky-700 whitespace-nowrap">{{ rupiah($sh->total_non_tunai_sistem) }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ rupiah($sh->total_agrinas) }} / {{ rupiah($sh->total_umkm) }}</td>
                                        <td class="px-3 py-2 text-right font-extrabold text-[#16A34A] whitespace-nowrap">{{ rupiah($sh->total_keuntungan) }}</td>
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
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">No. Nota</th>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Tanggal</th>
                                    <th class="px-3 py-2.5 text-left min-w-[140px]">Konsumen</th>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Metode Non-Tunai</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Agrinas</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">UMKM</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Total Non-Tunai</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($nonTunaiSales as $nt)
                                    <tr>
                                        <td class="px-3 py-2 font-mono font-bold text-[#134E5E] whitespace-nowrap">{{ $nt->no_nota }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap">{{ format_tanggal_id($nt->tanggal_transaksi, true) }}</td>
                                        <td class="px-3 py-2">{{ $nt->customer?->nama_lengkap ?? 'Umum' }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap"><span class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 font-semibold">{{ $nt->paymentMethod?->nama ?? 'Non-Tunai' }}</span></td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ rupiah($nt->total_agrinas) }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ rupiah($nt->total_umkm) }}</td>
                                        <td class="px-3 py-2 text-right font-bold text-sky-800 whitespace-nowrap">{{ rupiah($nt->total_grand) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="py-5 text-center text-slate-400">Tidak ada transaksi non-tunai pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Seluruh Transaksi Penjualan (Berpaginasi) -->
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-extrabold text-[#134E5E]">Daftar Seluruh Transaksi Penjualan</h3>
                        <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[10.5px] font-bold">{{ $sales->count() }} nota</span>
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs simkop-table">
                            <thead>
                                <tr>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">No. Nota</th>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Tanggal</th>
                                    <th class="px-3 py-2.5 text-left min-w-[140px]">Konsumen</th>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Metode Bayar</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Agrinas</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">UMKM</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($salesPage as $s)
                                    <tr>
                                        <td class="px-3 py-2 font-mono font-bold text-[#134E5E] whitespace-nowrap">{{ $s->no_nota }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap">{{ format_tanggal_id($s->tanggal_transaksi, true) }}</td>
                                        <td class="px-3 py-2">{{ $s->customer?->nama_lengkap ?? 'Umum' }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap">{{ $s->paymentMethod?->nama ?? '-' }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ rupiah($s->total_agrinas) }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ rupiah($s->total_umkm) }}</td>
                                        <td class="px-3 py-2 text-right font-bold whitespace-nowrap">{{ rupiah($s->total_grand) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="py-5 text-center text-slate-400">Tidak ada transaksi penjualan pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $salesPage->links('vendor.pagination.simkopdes') }}
                </div>

                <!-- Daftar Seluruh Pengeluaran Operasional (Berpaginasi, mengikuti filter tanggal utama) -->
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-extrabold text-[#134E5E]">Daftar Seluruh Pengeluaran Operasional</h3>
                        <span class="text-[11px] text-slate-500">
                            Total {{ $expenses->count() }} catatan (Voucher / Bantuan ditampilkan sebagai <strong class="text-purple-700">Voucher (Rp 0)</strong> &amp; tidak menambah total kas)
                        </span>
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs simkop-table">
                            <thead>
                                <tr>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Tanggal</th>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Kategori</th>
                                    <th class="px-3 py-2.5 text-left min-w-[200px]">Uraian / Sumber</th>
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">Sumber Dana</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Nominal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($expensesPage as $ex)
                                    @php
                                        $exMeta = ($expenseMetaById ?? [])[$ex->id] ?? $ex->buildDisplayMeta();
                                        $exIsVoucher = in_array($ex->sumber_dana, ['voucher_agrinas', 'voucher_bantuan'], true);
                                        $exBadgeCls = match ($ex->auto_source) {
                                            'utility_log' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                                            'fuel_log' => 'bg-sky-100 text-sky-800 border-sky-200',
                                            default => 'bg-slate-100 text-slate-600 border-slate-200',
                                        };
                                        $exSumberLabel = \App\Models\OperationalExpense::SUMBER_DANA_LABELS[$ex->sumber_dana ?? 'kas_gerai'] ?? 'Kas / Dana Gerai';
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap">{{ format_tanggal_id($ex->tanggal, true) }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap font-semibold text-slate-700">{{ $ex->category?->nama ?? '-' }}</td>
                                        <td class="px-3 py-2 max-w-[320px]">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-bold text-[#134E5E] truncate max-w-[220px]">{{ $exMeta['title'] }}</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-extrabold border shrink-0 {{ $exBadgeCls }}">{{ $exMeta['source_badge'] }}</span>
                                            </div>
                                            <div class="text-[11px] text-slate-500 truncate max-w-[300px]" title="{{ $exMeta['subtext'] }}">{{ $exMeta['subtext'] }}</div>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            @if($exIsVoucher)
                                                <span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-[10px] font-bold">{{ $exSumberLabel }}</span>
                                            @elseif($ex->sumber_dana === 'dana_pribadi')
                                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Biaya Pribadi</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold">Kas Gerai</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-extrabold {{ $exIsVoucher ? 'text-purple-700' : 'text-rose-600' }}">
                                            {{ $exIsVoucher ? 'Voucher (Rp 0)' : rupiah($ex->nominal) }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="py-5 text-center text-slate-400">Belum ada catatan pengeluaran pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                            <tfoot>
                                <tr class="bg-slate-50 border-t-2 border-slate-300">
                                    <td colspan="4" class="px-3 py-2.5 text-right font-extrabold text-slate-800 uppercase text-[11px]">
                                        Total Pengeluaran Kas (Tidak Termasuk Voucher / Bantuan)
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-black text-sm text-rose-600 whitespace-nowrap">
                                        {{ rupiah($summary['pengeluaran']) }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    {{ $expensesPage->links('vendor.pagination.simkopdes') }}
                </div>
            </div>
        </div>
    @elseif($tab === 'peringkat')
        <!-- Summary Cards Peringkat Konsumen -->
        <div data-kdkmp-ajax-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Total Konsumen</div>
                <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($peringkatSummary['total_konsumen'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-slate-400">Sesuai filter aktif</div>
            </div>
            <div class="p-4 rounded-2xl bg-teal-50/70 border border-teal-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-teal-800">Anggota Koperasi</div>
                <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($peringkatSummary['anggota_count'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-teal-700/80">Dari daftar hasil</div>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Total Frekuensi</div>
                <div class="text-lg font-black text-sky-700 mt-1">{{ number_format($peringkatSummary['total_frekuensi'] ?? 0, 0, ',', '.') }}x</div>
                <div class="text-[10px] text-slate-400">Kunjungan transaksi</div>
            </div>
            <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-emerald-800">Total Belanja</div>
                <div class="text-lg font-black text-[#16A34A] mt-1">{{ rupiah($peringkatSummary['total_belanja'] ?? 0) }}</div>
                <div class="text-[10px] text-emerald-700/80">Akumulasi periode</div>
            </div>
        </div>

        <div class="relative">
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/75 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <svg class="w-4 h-4 animate-spin text-[#134E5E]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <span>Memuat data...</span>
                </div>
            </div>

            <div data-kdkmp-ajax-swap="table" class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4 transition-opacity duration-150">
                @if(!empty($peringkatRtRwRecap) && $peringkatRtRwRecap->count() > 0)
                    <div class="rounded-xl border border-slate-200 p-3.5 bg-slate-50/50">
                        <div class="text-xs font-extrabold text-[#134E5E] mb-2">Rekap Belanja &amp; Kunjungan per RT / RW (Standar 3 Digit Dukcapil)</div>
                        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                            <table class="w-full text-xs simkop-table">
                                <thead>
                                    <tr>
                                        <th class="px-3 py-2 text-left whitespace-nowrap">RT / RW</th>
                                        <th class="px-3 py-2 text-left whitespace-nowrap">Wilayah</th>
                                        <th class="px-3 py-2 text-center whitespace-nowrap">Jumlah Konsumen</th>
                                        <th class="px-3 py-2 text-center whitespace-nowrap">Frekuensi</th>
                                        <th class="px-3 py-2 text-center whitespace-nowrap">Total Item</th>
                                        <th class="px-3 py-2 text-right whitespace-nowrap">Total Belanja (Rp)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($peringkatRtRwRecap as $rec)
                                        <tr>
                                            <td class="px-3 py-1.5 font-mono font-bold text-sky-900 whitespace-nowrap">{{ $rec['label'] }}</td>
                                            <td class="px-3 py-1.5 whitespace-nowrap">{{ $rec['wilayah'] }}</td>
                                            <td class="px-3 py-1.5 text-center whitespace-nowrap">{{ $rec['konsumen'] }} org</td>
                                            <td class="px-3 py-1.5 text-center font-bold whitespace-nowrap">{{ $rec['frekuensi'] }}x</td>
                                            <td class="px-3 py-1.5 text-center whitespace-nowrap">{{ $rec['total_qty'] }}</td>
                                            <td class="px-3 py-1.5 text-right font-extrabold text-[#16A34A] whitespace-nowrap">{{ rupiah($rec['total_belanja']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2.5 text-center w-14 whitespace-nowrap">Rank</th>
                                <th class="px-3 py-2.5 text-left min-w-[170px]">Nama Konsumen / Anggota</th>
                                <th class="px-3 py-2.5 text-left whitespace-nowrap">RT / RW</th>
                                <th class="px-3 py-2.5 text-left whitespace-nowrap">Wilayah &amp; Status</th>
                                <th class="px-3 py-2.5 text-center whitespace-nowrap">Frekuensi</th>
                                <th class="px-3 py-2.5 text-center whitespace-nowrap">Total Item</th>
                                <th class="px-3 py-2.5 text-right whitespace-nowrap">Total Belanja (Rp)</th>
                                <th class="px-3 py-2.5 text-left min-w-[140px]">Komoditas Favorit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($rankingsPage as $rk)
                                @php
                                    $rankNo = $rk['rank'] ?? 0;
                                    $rankCls = match ($rankNo) {
                                        1 => 'bg-amber-100 text-amber-800 border-amber-300',
                                        2 => 'bg-slate-200 text-slate-800 border-slate-300',
                                        3 => 'bg-orange-100 text-orange-800 border-orange-300',
                                        default => 'bg-slate-50 text-slate-600 border-slate-200',
                                    };
                                @endphp
                                <tr>
                                    <td class="px-3 py-2 text-center whitespace-nowrap">
                                        <span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full border text-[11px] font-extrabold {{ $rankCls }}">#{{ $rankNo }}</span>
                                    </td>
                                    <td class="px-3 py-2 font-bold text-slate-800">{{ $rk['nama'] }}</td>
                                    <td class="px-3 py-2 font-mono text-[11px] font-bold text-sky-900 whitespace-nowrap">{{ $rk['rt_rw'] ?? '-' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <span>{{ $rk['wilayah'] }}</span>
                                        @if($rk['is_anggota'])<span class="ml-1 px-1.5 py-0.5 rounded bg-teal-50 text-[#134E5E] text-[10px] font-bold border border-teal-200">Anggota</span>@endif
                                        @if($rk['is_petani'])<span class="ml-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 text-[10px] font-bold border border-amber-200">Petani</span>@endif
                                    </td>
                                    <td class="px-3 py-2 text-center font-bold whitespace-nowrap">{{ $rk['frekuensi'] }}x</td>
                                    <td class="px-3 py-2 text-center whitespace-nowrap">{{ rtrim(rtrim(number_format((float) $rk['total_qty'], 2, ',', '.'), '0'), ',') ?: '0' }}</td>
                                    <td class="px-3 py-2 text-right font-extrabold text-[#16A34A] whitespace-nowrap">{{ rupiah($rk['total_belanja']) }}</td>
                                    <td class="px-3 py-2 max-w-[200px] truncate" title="{{ $rk['favorit'] }}">{{ $rk['favorit'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="py-8 text-center text-slate-400">Belum ada data peringkat konsumen sesuai filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $rankingsPage->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    @elseif($tab === 'stok')
        <!-- Summary Cards Stok Produk -->
        <div data-kdkmp-ajax-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Total SKU Aktif</div>
                <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($stokSummary['total_sku'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-slate-400">Sesuai filter aktif</div>
            </div>
            <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-sky-800">Total Stok Gudang</div>
                <div class="text-lg font-black text-sky-700 mt-1">{{ rtrim(rtrim(number_format($stokSummary['total_stok_gudang'] ?? 0, 2, ',', '.'), '0'), ',') ?: '0' }}</div>
                <div class="text-[10px] text-sky-700/80">Akumulasi satuan POS</div>
            </div>
            <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-emerald-800">Total Stok Jual / Etalase</div>
                <div class="text-lg font-black text-emerald-700 mt-1">{{ rtrim(rtrim(number_format($stokSummary['total_stok_jual'] ?? 0, 2, ',', '.'), '0'), ',') ?: '0' }}</div>
                <div class="text-[10px] text-emerald-700/80">Siap jual di kasir</div>
            </div>
            <div class="p-4 rounded-2xl bg-rose-50/70 border border-rose-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-rose-800">Stok Kritis / Minus</div>
                <div class="text-lg font-black text-rose-600 mt-1">{{ number_format($stokSummary['stok_kritis'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-rose-600/80">Stok jual &le; batas kritis</div>
            </div>
        </div>

        <div class="relative">
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/75 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <svg class="w-4 h-4 animate-spin text-[#134E5E]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <span>Memuat data...</span>
                </div>
            </div>

            <div data-kdkmp-ajax-swap="table" class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3 transition-opacity duration-150">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2.5 text-left min-w-[200px]">SKU &amp; Produk</th>
                                <th class="px-3 py-2.5 text-left whitespace-nowrap">Sumber</th>
                                <th class="px-3 py-2.5 text-right whitespace-nowrap">Stok Gudang</th>
                                <th class="px-3 py-2.5 text-right whitespace-nowrap">Stok Jual</th>
                                <th class="px-3 py-2.5 text-right whitespace-nowrap">Harga Jual</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($productsPage as $p)
                                @php
                                    $isKritis = (float) $p->stok_jual <= (float) ($p->stok_kritis ?? 0);
                                    $isSub = (bool) ($p->is_subsidi || $p->is_pupuk_subsidi);
                                @endphp
                                <tr>
                                    <td class="px-3 py-2">
                                        <div class="font-bold text-slate-800">{{ $p->nama }}</div>
                                        <div class="text-[10.5px] font-mono text-slate-500 mt-0.5">{{ $p->sku }} &bull; {{ $p->sumber_barang }}</div>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        @if($isSub)
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 text-[10px] font-bold">Subsidi</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">Non Subsidi</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">{{ $p->stok_gudang }} {{ $p->unit?->nama }}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap font-extrabold {{ $isKritis ? 'text-rose-600' : 'text-emerald-700' }}">
                                        {{ $p->stok_jual }} {{ $p->unit?->nama }}
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap font-semibold">{{ rupiah($p->harga_jual) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada produk aktif sesuai filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $productsPage->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    @elseif($tab === 'pupuk')
        <!-- Summary Cards Pupuk e-RDKK -->
        <div data-kdkmp-ajax-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Total Transaksi Pupuk</div>
                <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($pupukSummary['total_transaksi'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-slate-400">Sesuai filter aktif</div>
            </div>
            <div class="p-4 rounded-2xl bg-teal-50/70 border border-teal-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-teal-800">Jumlah Poktan</div>
                <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($pupukSummary['total_poktan'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-teal-700/80">Kelompok tani terlayani</div>
            </div>
            <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-sky-800">Total Qty Pupuk</div>
                <div class="text-lg font-black text-sky-700 mt-1">{{ rtrim(rtrim(number_format($pupukSummary['total_qty'] ?? 0, 2, ',', '.'), '0'), ',') ?: '0' }}</div>
                <div class="text-[10px] text-sky-700/80">Total satuan POS</div>
            </div>
            <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-emerald-800">Total Nilai Penyaluran</div>
                <div class="text-lg font-black text-[#16A34A] mt-1">{{ rupiah($pupukSummary['total_rp'] ?? 0) }}</div>
                <div class="text-[10px] text-emerald-700/80">Periode terpilih</div>
            </div>
        </div>

        <div class="relative">
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-2xl bg-white/75 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <svg class="w-4 h-4 animate-spin text-[#134E5E]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <span>Memuat data...</span>
                </div>
            </div>

            <div data-kdkmp-ajax-swap="table" class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3 transition-opacity duration-150">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2.5 text-left whitespace-nowrap">Tanggal</th>
                                <th class="px-3 py-2.5 text-left min-w-[180px]">Petani &amp; NIK (Tersamar)</th>
                                <th class="px-3 py-2.5 text-left whitespace-nowrap">Poktan</th>
                                <th class="px-3 py-2.5 text-left whitespace-nowrap">Musim &amp; Pengambilan</th>
                                <th class="px-3 py-2.5 text-right whitespace-nowrap">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($pupukSalesPage as $ps)
                                <tr>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ format_tanggal_id($ps->tanggal_transaksi, true) }}</td>
                                    <td class="px-3 py-2">
                                        <div class="font-bold text-slate-800">{{ $ps->customer?->nama_lengkap ?? '-' }}</div>
                                        <div class="text-[10.5px] font-mono text-slate-500">{{ $ps->customer?->nik_masked ?? '-' }}</div>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $ps->customer?->nama_poktan ?? '-' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $ps->musim_tanam }} ({{ $ps->status_pengambilan_pupuk }})</td>
                                    <td class="px-3 py-2 text-right font-bold text-[#134E5E] whitespace-nowrap">{{ rupiah($ps->total_grand) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada penyaluran pupuk bersubsidi sesuai filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $pupukSalesPage->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    @elseif($tab === 'sdm')
        <!-- Summary Cards SDM -->
        <div data-kdkmp-ajax-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
            <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
                <div class="text-[11px] font-semibold text-slate-500">Total Karyawan</div>
                <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($sdmSummary['total_karyawan'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-slate-400">Sesuai pencarian aktif</div>
            </div>
            <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-emerald-800">Total Hari Hadir</div>
                <div class="text-lg font-black text-emerald-700 mt-1">{{ number_format($sdmSummary['total_hadir'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-emerald-700/80">Cek In &amp; Cek Out lengkap</div>
            </div>
            <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-amber-900">Belum Cek Out</div>
                <div class="text-lg font-black text-amber-700 mt-1">{{ number_format($sdmSummary['total_cek_in_only'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-[10px] text-amber-700/80">Hari absen tidak lengkap</div>
            </div>
            <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200 shadow-2xs">
                <div class="text-[11px] font-semibold text-sky-800">Rata-rata Hadir</div>
                <div class="text-lg font-black text-sky-700 mt-1">{{ rtrim(rtrim(number_format($sdmSummary['avg_hadir'] ?? 0, 1, ',', '.'), '0'), ',') ?: '0' }} hr</div>
                <div class="text-[10px] text-sky-700/80">Per karyawan periode ini</div>
            </div>
        </div>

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
            class="relative"
        >
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-2xl bg-white/75 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <svg class="w-4 h-4 animate-spin text-[#134E5E]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <span>Memuat data...</span>
                </div>
            </div>

            <div data-kdkmp-ajax-swap="table" class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4 transition-opacity duration-150">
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
                            @forelse($attendanceRecapPage as $idx => $rec)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-3 py-2.5 text-center text-slate-500 font-semibold">{{ ($attendanceRecapPage->firstItem() ?? 1) + $idx }}</td>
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
                                    <td colspan="5" class="py-8 text-center text-slate-400">Belum ada data karyawan sesuai filter.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $attendanceRecapPage->links('vendor.pagination.simkopdes') }}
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

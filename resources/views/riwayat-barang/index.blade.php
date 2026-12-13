@extends('layouts.app')
@section('title', 'Riwayat Keluar Masuk Barang')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/select2-rack.css') }}">
@endpush

@section('content')
@php
    $productsSelectJson = $allProducts->map(fn ($p) => [
        'id' => (string) $p->id,
        'nama' => $p->nama,
        'sku' => $p->sku,
        'barcode' => $p->barcode ?? '',
        'kategori' => $p->kategori_display,
        'segment' => $p->segment_label,
        'is_subsidi' => (bool) ($p->is_subsidi || $p->is_pupuk_subsidi),
        'unit' => $p->unit?->nama ?? 'Pcs',
        'stok_gudang' => (float) $p->stok_gudang,
        'stok_jual' => (float) $p->stok_jual,
        'search_text' => mb_strtolower("{$p->nama} {$p->sku} {$p->barcode} {$p->kategori_display} {$p->segment_label}"),
    ])->values();

    $selectedProductObj = $filters['product_id']
        ? $allProducts->firstWhere('id', $filters['product_id'])
        : null;

    $exportParams = array_filter([
        'start_date' => $filters['start_date'],
        'end_date' => $filters['end_date'],
        'product_id' => $filters['product_id'],
        'subsidi' => $filters['subsidi'],
        'segmen_barang' => $filters['segmen_barang'],
        'kategori' => $filters['kategori'],
        'direction' => $filters['direction'],
        'supplier_id' => $filters['supplier_id'],
        'only_with_activity' => $filters['only_with_activity'] ? '1' : null,
        'q' => $filters['q'],
    ], fn ($v) => $v !== null && $v !== '');

    $pageConfig = [
        'products' => $productsSelectJson,
        'selectedProductId' => $filters['product_id'] ? (string) $filters['product_id'] : '',
        'selectedProductLabel' => $selectedProductObj
            ? "{$selectedProductObj->nama} ({$selectedProductObj->sku})"
            : 'Semua Barang',
        'startDate' => $filters['start_date'],
        'endDate' => $filters['end_date'],
        'initialDirection' => $filters['direction'],
        'supplierId' => $filters['supplier_id'] ? (string) $filters['supplier_id'] : '',
        'historyBaseUrl' => url('/riwayat-barang'),
    ];
@endphp

<div x-data="stockHistoryPage()" x-init="boot()" class="space-y-5">
    <!-- Header Halaman -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Riwayat Keluar Masuk Barang</h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Telusuri setiap pergerakan barang masuk (STB / QC Droping, Retur Pengganti, Batch Manual) maupun keluar (Penjualan POS lengkap dengan identitas pembeli, Retur ke Penyalur, Transfer Gudang → Etalase POS).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if(kdkmp_can('riwayat_barang', 'can_export'))
                    <a href="{{ route('riwayat-barang.export', $exportParams) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold shadow-2xs transition">
                        <span>📊 Export Excel (.xlsx)</span>
                    </a>
                @endif
            </div>
        </div>

        <!-- Filter Bar -->
        <form x-ref="filterForm" method="GET" action="{{ route('riwayat-barang.index') }}" class="mt-4 space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 items-end">
                <!-- Filter Barang (Select2 Searchable Dropdown) -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Filter Barang (Select2)</label>
                    <input type="hidden" name="product_id" :value="productId">
                    <div class="select2-kdkmp-container" @click.outside="prodDdOpen = false">
                        <button type="button"
                            @click="toggleProdDropdown()"
                            class="select2-kdkmp-selection"
                            :class="{ 'select2-kdkmp-selection--open': prodDdOpen, 'select2-kdkmp-selection--active': productId !== '' }">
                            <span class="truncate font-semibold" x-text="selectedProductLabel"></span>
                            <div class="flex items-center gap-1 shrink-0">
                                <span x-show="productId !== ''" @click.stop="selectFilterProduct('', 'Semua Barang', true)"
                                    class="px-1 text-slate-400 hover:text-rose-600 font-bold" title="Reset Barang">×</span>
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </div>
                        </button>

                        <div x-show="prodDdOpen" x-cloak class="select2-kdkmp-dropdown">
                            <input type="text" x-ref="prodSearchInput" x-model="prodSearch" @click.stop
                                placeholder="Ketik nama barang, SKU, atau barcode..."
                                class="select2-kdkmp-search">
                            <div class="select2-kdkmp-results">
                                <button type="button"
                                    @click="selectFilterProduct('', 'Semua Barang', true)"
                                    class="select2-kdkmp-option"
                                    :class="{ 'select2-kdkmp-option--selected': productId === '' }">
                                    <span>Semua Barang</span>
                                    <span class="text-[10px] opacity-75" x-text="`${products.length} item`"></span>
                                </button>
                                <template x-for="p in filteredDropdownProducts()" :key="p.id">
                                    <button type="button"
                                        @click="selectFilterProduct(p.id, `${p.nama} (${p.sku})`, true)"
                                        class="select2-kdkmp-option"
                                        :class="{ 'select2-kdkmp-option--selected': productId === p.id }">
                                        <div class="min-w-0">
                                            <div class="truncate font-semibold" x-text="p.nama"></div>
                                            <div class="text-[10px] opacity-75 truncate">
                                                <span class="font-mono" x-text="p.sku"></span>
                                                &bull; <span x-text="p.kategori"></span>
                                                <template x-if="p.is_subsidi"><span> &bull; Subsidi</span></template>
                                            </div>
                                        </div>
                                        <span class="text-[10px] font-bold shrink-0" x-text="`G:${p.stok_gudang} | P:${p.stok_jual}`"></span>
                                    </button>
                                </template>
                                <div x-show="filteredDropdownProducts().length === 0" class="px-3 py-4 text-center text-xs text-slate-400">
                                    Barang tidak ditemukan.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- DateRangePicker -->
                <div>
                    <x-daterangepicker :start-date="$filters['start_date']" :end-date="$filters['end_date']" label="Periode Keluar Masuk (DateRangePicker)" />
                </div>

                <!-- Filter Subsidi -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Subsidi / Komoditas</label>
                    <select name="subsidi" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700">
                        <option value="">Semua Barang (Subsidi &amp; Umum)</option>
                        <option value="subsidi" @selected($filters['subsidi'] === 'subsidi')>Hanya Barang Subsidi</option>
                        <option value="pupuk_subsidi" @selected($filters['subsidi'] === 'pupuk_subsidi')>Pupuk Subsidi (e-RDKK)</option>
                        <option value="gas_lpg" @selected($filters['subsidi'] === 'gas_lpg')>Gas LPG</option>
                        <option value="non_subsidi" @selected($filters['subsidi'] === 'non_subsidi')>Hanya Non-Subsidi</option>
                    </select>
                </div>

                <!-- Filter Segmen Barang -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen Barang</label>
                    <select name="segmen_barang" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700">
                        <option value="">Semua Segmen</option>
                        @foreach(\App\Models\Product::SEGMENTS as $segKey => $segLabel)
                            <option value="{{ $segKey }}" @selected($filters['segmen_barang'] === $segKey)>{{ $segLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3 items-end">
                <!-- Filter Kategori -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Kategori Produk</label>
                    <select name="kategori" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700">
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}" @selected($filters['kategori'] === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Filter Arah Pergerakan -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Pergerakan</label>
                    <select name="direction" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700">
                        <option value="">Semua Aktivitas</option>
                        <option value="in" @selected($filters['direction'] === 'in')>Barang Masuk (Lolos QC / Retur / Batch)</option>
                        <option value="pending_qc" @selected($filters['direction'] === 'pending_qc')>Penerimaan STB (Menunggu QC)</option>
                        <option value="out" @selected($filters['direction'] === 'out')>Barang Keluar (Penjualan / Retur)</option>
                        <option value="internal" @selected($filters['direction'] === 'internal')>Internal (Transfer Gudang → POS / Koreksi)</option>
                    </select>
                </div>

                <!-- Filter Penyalur -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Penyalur / Agen (Barang Masuk/Retur)</label>
                    <select name="supplier_id" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700">
                        <option value="">Semua Penyalur</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}" @selected((string) $filters['supplier_id'] === (string) $sup->id)>{{ $sup->nama }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Pencarian Cepat -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Nama / SKU / Nota / STB / Pembeli</label>
                    <input type="text" name="q" value="{{ $filters['q'] }}"
                        placeholder="Contoh: Beras, INV-, STB-, nama pembeli..."
                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                </div>

                <!-- Tombol Aksi & Tampilkan -->
                <div class="flex flex-wrap items-center gap-2">
                    <select name="per_page" onchange="this.form.submit()" class="rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold">
                        @foreach([10, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected($filters['per_page'] === $pp)>{{ $pp }}/hal</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-2xs cursor-pointer">
                        Terapkan
                    </button>
                    @if($filters['product_id'] || $filters['subsidi'] || $filters['segmen_barang'] || $filters['kategori'] || $filters['direction'] || $filters['supplier_id'] || $filters['q'] || $filters['only_with_activity'])
                        <a href="{{ route('riwayat-barang.index') }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                            Reset
                        </a>
                    @endif
                </div>
            </div>

            <div class="pt-1 flex flex-wrap items-center justify-between gap-2 text-xs">
                <label class="inline-flex items-center gap-2 text-slate-700 font-semibold cursor-pointer select-none">
                    <input type="checkbox" name="only_with_activity" value="1" onchange="this.form.submit()"
                        @checked($filters['only_with_activity']) class="accent-[#134E5E] rounded">
                    <span>Hanya tampilkan barang yang memiliki aktivitas keluar/masuk pada periode ini</span>
                </label>
                <div class="text-[11px] text-slate-500">
                    Periode aktif: <strong class="text-slate-700">{{ format_tanggal_id($filters['start_date']) }} — {{ format_tanggal_id($filters['end_date']) }}</strong>
                </div>
            </div>
        </form>
    </div>

    <!-- 4 KPI Ringkasan -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="text-slate-500 font-medium">Barang Ditampilkan</div>
            <div class="text-xl font-black text-[#134E5E] mt-1">{{ number_format($kpi['total_produk'], 0, ',', '.') }} Item</div>
            <div class="text-[11px] text-slate-400 mt-0.5">{{ number_format($kpi['total_aktivitas'], 0, ',', '.') }} aktivitas mutasi di periode</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
            <div class="text-emerald-800 font-semibold">Total Barang Masuk (Periode)</div>
            <div class="text-xl font-black text-emerald-700 mt-1">+{{ rtrim(rtrim(number_format($kpi['total_masuk'], 2, ',', '.'), '0'), ',') }}</div>
            <div class="text-[11px] text-emerald-700/80 mt-0.5">{{ number_format($kpi['count_masuk'], 0, ',', '.') }} kali pencatatan masuk</div>
        </div>
        <div class="p-4 rounded-2xl bg-rose-50/70 border border-rose-200 shadow-2xs">
            <div class="text-rose-800 font-semibold">Total Barang Keluar (Periode)</div>
            <div class="text-xl font-black text-rose-700 mt-1">-{{ rtrim(rtrim(number_format($kpi['total_keluar'], 2, ',', '.'), '0'), ',') }}</div>
            <div class="text-[11px] text-rose-700/80 mt-0.5">{{ number_format($kpi['count_keluar'], 0, ',', '.') }} kali pencatatan keluar</div>
        </div>
        <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200 shadow-2xs">
            <div class="text-sky-800 font-semibold">Stok Tersedia Saat Ini</div>
            <div class="text-xl font-black text-sky-800 mt-1">{{ rtrim(rtrim(number_format($kpi['total_stok_tersedia'], 2, ',', '.'), '0'), ',') }}</div>
            <div class="text-[11px] text-sky-700/80 mt-0.5">
                Gabungan Gudang + Etalase POS
                @if($kpi['total_pending_qc'] > 0)
                    &bull; {{ rtrim(rtrim(number_format($kpi['total_pending_qc'], 2, ',', '.'), '0'), ',') }} menunggu QC
                @endif
            </div>
        </div>
    </div>

    <!-- Tabel Utama: No, Nama Barang, Aksi (Riwayat) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-center w-14">No</th>
                        <th class="px-4 py-3 text-left">Nama Barang</th>
                        <th class="px-4 py-3 text-center w-44">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($rows as $idx => $row)
                        @php
                            /** @var \App\Models\Product $prod */
                            $prod = $row['product'];
                            $unitName = $prod->unit?->nama ?? 'Pcs';
                            $fmt = fn ($val) => rtrim(rtrim(number_format((float) $val, 2, ',', '.'), '0'), ',');
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-3.5 py-3 text-center font-semibold text-slate-500 align-top">
                                {{ $rows->firstItem() + $idx }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-start gap-3">
                                    @if($prod->thumbnail_url)
                                        <img src="{{ $prod->thumbnail_url }}" alt="{{ $prod->nama }}" class="w-11 h-11 rounded-xl object-cover border border-slate-200 shrink-0">
                                    @else
                                        <div class="w-11 h-11 rounded-xl bg-slate-100 border border-slate-200 flex items-center justify-center text-lg shrink-0">📦</div>
                                    @endif
                                    <div class="min-w-0 flex-1 space-y-1.5">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-extrabold text-sm text-slate-800">{{ $prod->nama }}</span>
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">{{ $prod->sku }}</span>
                                            @if($prod->barcode)
                                                <span class="px-2 py-0.5 rounded-md bg-slate-50 border border-slate-200 text-slate-500 font-mono text-[10px]">{{ $prod->barcode }}</span>
                                            @endif
                                            <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[10px] font-bold">{{ $prod->kategori_display }}</span>
                                            @if($prod->is_pupuk_subsidi)
                                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold">🌾 Pupuk Subsidi</span>
                                            @elseif($prod->is_subsidi)
                                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold">🏷️ Subsidi</span>
                                            @endif
                                            @if($prod->is_gas_lpg)
                                                <span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[10px] font-extrabold">🛢️ Gas LPG</span>
                                            @endif
                                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-semibold">{{ $prod->segment_label }}</span>
                                        </div>

                                        <!-- Ringkasan Mutasi Periode & Saldo Gudang/POS -->
                                        <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">
                                                ↓ Masuk: +{{ $fmt($row['qty_in']) }} {{ $unitName }} ({{ $row['count_in'] }}x)
                                            </span>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-bold">
                                                ↑ Keluar: -{{ $fmt($row['qty_out']) }} {{ $unitName }} ({{ $row['count_out'] }}x)
                                            </span>
                                            @if($row['count_pending_qc'] > 0)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 font-bold">
                                                    ⏳ Antrean QC: {{ $fmt($row['qty_pending_qc']) }} {{ $unitName }}
                                                </span>
                                            @endif
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 font-semibold">
                                                Stok Gudang: <strong class="text-slate-900">{{ $fmt($prod->stok_gudang) }}</strong>
                                                &bull;
                                                Etalase POS: <strong class="text-[#134E5E]">{{ $fmt($prod->stok_jual) }} {{ $unitName }}</strong>
                                            </span>
                                        </div>

                                        @if($row['last_activity_wib'])
                                            <div class="text-[11px] text-slate-500">
                                                Aktivitas terakhir: <strong class="text-slate-700">{{ $row['last_activity_label'] }}</strong> pada <span class="font-medium">{{ $row['last_activity_wib'] }}</span>
                                            </div>
                                        @else
                                            <div class="text-[11px] text-slate-400 italic">Belum ada pergerakan keluar/masuk pada periode terpilih.</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center align-middle">
                                <button type="button"
                                    @click="openHistoryModal({{ $prod->id }})"
                                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer">
                                    <span>📋 Riwayat</span>
                                    <span class="px-1.5 py-0.5 rounded-full bg-white/20 text-[10px] font-extrabold">{{ $row['total_events'] }}</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-4 py-10 text-center text-slate-400">
                                Tidak ada data barang yang sesuai dengan filter saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $rows->links('vendor.pagination.simkopdes') }}
        </div>
    </div>

    <!-- Modal Detail Riwayat Keluar Masuk Barang (dengan Paginasi & Filter di dalam Modal) -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs overflow-y-auto">
        <div @click.outside="closeHistoryModal()" class="bg-white rounded-3xl shadow-2xl max-w-6xl w-full p-5 sm:p-6 my-6 max-h-[92vh] overflow-y-auto border border-slate-200">
            <!-- Modal Header -->
            <div class="flex items-start justify-between gap-3 pb-3.5 border-b border-slate-100">
                <div class="flex items-start gap-3 min-w-0">
                    <template x-if="modalProduct?.thumb">
                        <img :src="modalProduct.thumb" class="w-12 h-12 rounded-xl object-cover border border-slate-200 shrink-0">
                    </template>
                    <template x-if="!modalProduct?.thumb">
                        <div class="w-12 h-12 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center text-xl shrink-0">📦</div>
                    </template>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base sm:text-lg font-extrabold text-[#134E5E] truncate" x-text="modalProduct?.nama || 'Memuat Riwayat...'"></h3>
                            <span x-show="modalProduct?.sku" class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono text-[10px] font-bold" x-text="modalProduct?.sku"></span>
                            <span x-show="modalProduct?.is_subsidi" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold">Subsidi</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Periode: <strong class="text-slate-700" x-text="modalPeriodLabel || '-'"></strong>
                            <span x-show="modalProduct"> &bull; Kategori: <strong x-text="modalProduct?.kategori"></strong> (<span x-text="modalProduct?.segment_label"></span>)</span>
                        </p>
                    </div>
                </div>
                <button type="button" @click="closeHistoryModal()" class="text-slate-400 hover:text-slate-700 font-bold text-lg px-1 cursor-pointer">✕</button>
            </div>

            <!-- Kartu Mini Ringkasan Barang di Modal -->
            <div x-show="modalProduct" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mt-4 text-xs">
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] text-slate-500">Stok Gudang Saat Ini</div>
                    <div class="text-base font-extrabold text-slate-800 mt-0.5" x-text="`${modalProduct?.stok_gudang_fmt || '0'} ${modalProduct?.unit || ''}`"></div>
                </div>
                <div class="p-3 rounded-2xl bg-teal-50 border border-teal-200">
                    <div class="text-[11px] text-[#134E5E] font-semibold">Stok Etalase POS Saat Ini</div>
                    <div class="text-base font-extrabold text-[#134E5E] mt-0.5" x-text="`${modalProduct?.stok_jual_fmt || '0'} ${modalProduct?.unit || ''}`"></div>
                </div>
                <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200">
                    <div class="text-[11px] text-emerald-700 font-semibold">Masuk di Periode</div>
                    <div class="text-base font-extrabold text-emerald-700 mt-0.5">
                        +<span x-text="`${modalSummary?.total_in_fmt || '0'} ${modalProduct?.unit || ''}`"></span>
                        <span class="text-[11px] font-semibold opacity-80" x-text="`(${modalSummary?.count_in || 0}x)`"></span>
                    </div>
                </div>
                <div class="p-3 rounded-2xl bg-rose-50 border border-rose-200">
                    <div class="text-[11px] text-rose-700 font-semibold">Keluar di Periode</div>
                    <div class="text-base font-extrabold text-rose-700 mt-0.5">
                        -<span x-text="`${modalSummary?.total_out_fmt || '0'} ${modalProduct?.unit || ''}`"></span>
                        <span class="text-[11px] font-semibold opacity-80" x-text="`(${modalSummary?.count_out || 0}x)`"></span>
                    </div>
                </div>
            </div>

            <!-- Filter Internal di Dalam Modal -->
            <div class="mt-4 p-3 rounded-2xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-2.5 text-xs">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" @click="changeModalDirection('')"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="modalDirection === '' ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-600 border-slate-200'">
                        Semua (<span x-text="modalSummary?.total_events ?? 0"></span>)
                    </button>
                    <button type="button" @click="changeModalDirection('in')"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="modalDirection === 'in' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-emerald-700 border-emerald-200'">
                        Masuk (<span x-text="modalSummary?.count_in ?? 0"></span>)
                    </button>
                    <button type="button" @click="changeModalDirection('out')"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="modalDirection === 'out' ? 'bg-rose-600 text-white border-rose-600' : 'bg-white text-rose-700 border-rose-200'">
                        Keluar (<span x-text="modalSummary?.count_out ?? 0"></span>)
                    </button>
                    <button type="button" @click="changeModalDirection('pending_qc')"
                        x-show="(modalSummary?.count_pending_qc ?? 0) > 0"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="modalDirection === 'pending_qc' ? 'bg-amber-600 text-white border-amber-600' : 'bg-white text-amber-800 border-amber-200'">
                        Menunggu QC (<span x-text="modalSummary?.count_pending_qc ?? 0"></span>)
                    </button>
                    <button type="button" @click="changeModalDirection('internal')"
                        x-show="(modalSummary?.count_internal ?? 0) > 0"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="modalDirection === 'internal' ? 'bg-sky-600 text-white border-sky-600' : 'bg-white text-sky-700 border-sky-200'">
                        Internal (<span x-text="modalSummary?.count_internal ?? 0"></span>)
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2 flex-1 sm:flex-initial justify-end">
                    <input type="text" x-model="modalQ" @input.debounce.350ms="fetchHistoryPage(1)"
                        placeholder="Cari pembeli, nota, STB, penyalur, NIK, Poktan..."
                        class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs min-w-[220px]">
                    <select x-model="modalSortOrder" @change="fetchHistoryPage(1)" class="rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold">
                        <option value="desc">Terbaru Dulu</option>
                        <option value="asc">Terlama Dulu</option>
                    </select>
                    <select x-model="modalPerPage" @change="fetchHistoryPage(1)" class="rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold">
                        <option value="10">10 / hal</option>
                        <option value="25">25 / hal</option>
                        <option value="50">50 / hal</option>
                    </select>
                </div>
            </div>

            <!-- Alert Error -->
            <div x-show="modalError" x-cloak class="mt-3 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold" x-text="modalError"></div>

            <!-- Loading State -->
            <div x-show="modalLoading" class="py-12 text-center text-xs text-slate-500 space-y-2">
                <div class="inline-block w-6 h-6 border-2 border-[#134E5E] border-t-transparent rounded-full animate-spin"></div>
                <div>Memuat riwayat detail keluar masuk barang...</div>
            </div>

            <!-- Tabel Riwayat Detail -->
            <div x-show="!modalLoading" class="mt-4 overflow-x-auto rounded-2xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-700 border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2.5 text-center w-10">No</th>
                            <th class="px-3 py-2.5 text-left whitespace-nowrap">Tanggal &amp; Jam (WIB)</th>
                            <th class="px-3 py-2.5 text-left">Jenis &amp; Sumber / Via</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Jumlah</th>
                            <th class="px-3 py-2.5 text-left">Detail Penyalur / Pembeli &amp; Referensi</th>
                            <th class="px-3 py-2.5 text-left">Petugas &amp; Dokumen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(item, idx) in modalItems" :key="item.id">
                            <tr class="hover:bg-slate-50/70 align-top">
                                <td class="px-3 py-3 text-center text-slate-400 font-semibold" x-text="((modalPagination.from || 1) + idx)"></td>
                                <td class="px-3 py-3 whitespace-nowrap font-semibold text-slate-700" x-text="item.tanggal_wib"></td>
                                <td class="px-3 py-3 space-y-1 min-w-[200px]">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold"
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': item.direction === 'in',
                                                'bg-rose-100 text-rose-800': item.direction === 'out',
                                                'bg-amber-100 text-amber-800': item.direction === 'pending_qc',
                                                'bg-sky-100 text-sky-800': item.direction === 'internal',
                                            }"
                                            x-text="item.direction_label"></span>
                                        <span class="font-mono text-[11px] font-bold text-[#134E5E]" x-text="item.reference_no"></span>
                                    </div>
                                    <div class="font-bold text-slate-800" x-text="item.via_label"></div>
                                    <div x-show="(item.sub_references || []).length > 0" class="flex flex-wrap gap-1 pt-0.5">
                                        <template x-for="sr in (item.sub_references || [])" :key="sr.label + sr.value">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px]">
                                                <span class="text-slate-400" x-text="sr.label + ':'"></span>
                                                <strong x-text="sr.value"></strong>
                                            </span>
                                        </template>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right whitespace-nowrap">
                                    <div class="text-sm font-black"
                                        :class="{
                                            'text-emerald-700': item.direction === 'in',
                                            'text-rose-700': item.direction === 'out',
                                            'text-amber-700': item.direction === 'pending_qc',
                                            'text-sky-700': item.direction === 'internal',
                                        }"
                                        x-text="`${item.qty_fmt} ${item.unit}`"></div>
                                    <div x-show="item.packaging_info" class="text-[10px] text-slate-500 mt-0.5 whitespace-normal max-w-[190px] ml-auto text-right" x-text="item.packaging_info"></div>
                                </td>
                                <td class="px-3 py-3 space-y-1.5 min-w-[260px]">
                                    <div>
                                        <span class="text-[10px] uppercase tracking-wider font-bold text-slate-400" x-text="item.party_role"></span>
                                        <div class="font-extrabold text-slate-800 text-xs" x-text="item.party_name"></div>
                                    </div>
                                    <div x-show="(item.party_badges || []).length > 0" class="flex flex-wrap gap-1">
                                        <template x-for="b in (item.party_badges || [])" :key="b">
                                            <span class="px-1.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[10px] font-bold" x-text="b"></span>
                                        </template>
                                    </div>
                                    <div x-show="(item.party_details || []).length > 0" class="grid sm:grid-cols-2 gap-x-3 gap-y-0.5 text-[11px] bg-slate-50/80 rounded-xl p-2 border border-slate-100">
                                        <template x-for="pd in (item.party_details || [])" :key="pd.label + pd.value">
                                            <div class="truncate" :title="`${pd.label}: ${pd.value}`">
                                                <span class="text-slate-400" x-text="pd.label + ':'"></span>
                                                <span class="font-semibold text-slate-700" x-text="pd.value"></span>
                                            </div>
                                        </template>
                                    </div>
                                    <div x-show="item.notes" class="text-[11px] text-slate-600 italic" x-text="`Catatan: ${item.notes}`"></div>
                                </td>
                                <td class="px-3 py-3 space-y-1.5 min-w-[150px]">
                                    <div class="text-[11px] text-slate-700 font-medium" x-text="item.actor_label"></div>
                                    <template x-if="item.doc_url">
                                        <a :href="item.doc_url" target="_blank"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-[#134E5E] text-[11px] font-bold transition">
                                            <span>📄</span>
                                            <span x-text="item.doc_label || 'Lihat Dokumen'"></span>
                                        </a>
                                    </template>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="!modalLoading && modalItems.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-slate-400">
                                Tidak ada riwayat keluar masuk barang pada filter/pencarian ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Footer Paginasi di dalam Modal -->
            <div x-show="!modalLoading && modalPagination.total > 0" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-xs pt-3 border-t border-slate-100">
                <div class="text-slate-500">
                    Menampilkan <strong class="text-slate-800" x-text="modalPagination.from"></strong>–<strong class="text-slate-800" x-text="modalPagination.to"></strong>
                    dari <strong class="text-slate-800" x-text="modalPagination.total"></strong> aktivitas
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button"
                        @click="fetchHistoryPage(modalPagination.current_page - 1)"
                        :disabled="modalPagination.current_page <= 1"
                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer">
                        « Prev
                    </button>
                    <template x-for="(pNum, pIdx) in modalPageNumbers()" :key="'pg-' + pIdx + '-' + pNum">
                        <button type="button"
                            @click="pNum !== '...' && fetchHistoryPage(pNum)"
                            :disabled="pNum === '...'"
                            class="px-2.5 py-1.5 rounded-lg border text-xs font-bold transition"
                            :class="pNum === modalPagination.current_page
                                ? 'bg-[#134E5E] text-white border-[#134E5E]'
                                : (pNum === '...' ? 'border-transparent text-slate-400 cursor-default' : 'border-slate-200 text-slate-700 hover:bg-slate-50 cursor-pointer')"
                            x-text="pNum"></button>
                    </template>
                    <button type="button"
                        @click="fetchHistoryPage(modalPagination.current_page + 1)"
                        :disabled="modalPagination.current_page >= modalPagination.last_page"
                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer">
                        Next »
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
const KDKMP_STOCK_HISTORY_CFG = @js($pageConfig);

document.addEventListener('alpine:init', () => {
    if (!window.Alpine) return;
    window.Alpine.data('stockHistoryPage', () => ({
        products: KDKMP_STOCK_HISTORY_CFG.products || [],
        productId: KDKMP_STOCK_HISTORY_CFG.selectedProductId || '',
        selectedProductLabel: KDKMP_STOCK_HISTORY_CFG.selectedProductLabel || 'Semua Barang',
        prodDdOpen: false,
        prodSearch: '',

        modalOpen: false,
        modalLoading: false,
        modalError: '',
        modalProductId: null,
        modalProduct: null,
        modalPeriodLabel: '',
        modalSummary: {},
        modalItems: [],
        modalDirection: KDKMP_STOCK_HISTORY_CFG.initialDirection || '',
        modalQ: '',
        modalSortOrder: 'desc',
        modalPerPage: 10,
        modalPagination: {
            current_page: 1,
            last_page: 1,
            per_page: 10,
            total: 0,
            from: 0,
            to: 0,
        },

        boot() {},

        toggleProdDropdown() {
            this.prodDdOpen = !this.prodDdOpen;
            if (this.prodDdOpen) {
                this.$nextTick(() => this.$refs.prodSearchInput?.focus());
            }
        },

        filteredDropdownProducts() {
            const q = (this.prodSearch || '').toLowerCase().trim();
            if (!q) return this.products;
            return this.products.filter(p => (p.search_text || '').includes(q));
        },

        selectFilterProduct(id, label, autoSubmit = false) {
            this.productId = id ? String(id) : '';
            this.selectedProductLabel = label || 'Semua Barang';
            this.prodDdOpen = false;
            this.prodSearch = '';
            if (autoSubmit) {
                this.$nextTick(() => this.$refs.filterForm?.submit());
            }
        },

        openHistoryModal(productId) {
            this.modalProductId = productId;
            this.modalDirection = KDKMP_STOCK_HISTORY_CFG.initialDirection || '';
            this.modalQ = '';
            this.modalSortOrder = 'desc';
            this.modalPerPage = 10;
            this.modalError = '';
            this.modalItems = [];
            this.modalProduct = null;
            this.modalOpen = true;
            this.fetchHistoryPage(1);
        },

        closeHistoryModal() {
            this.modalOpen = false;
        },

        changeModalDirection(dir) {
            this.modalDirection = dir;
            this.fetchHistoryPage(1);
        },

        async fetchHistoryPage(page = 1) {
            if (!this.modalProductId) return;
            this.modalLoading = true;
            this.modalError = '';

            const params = new URLSearchParams({
                start_date: KDKMP_STOCK_HISTORY_CFG.startDate,
                end_date: KDKMP_STOCK_HISTORY_CFG.endDate,
                supplier_id: KDKMP_STOCK_HISTORY_CFG.supplierId || '',
                modal_direction: this.modalDirection || '',
                modal_q: this.modalQ || '',
                sort_order: this.modalSortOrder || 'desc',
                modal_per_page: String(this.modalPerPage || 10),
                page: String(page || 1),
            });

            try {
                const res = await fetch(`${KDKMP_STOCK_HISTORY_CFG.historyBaseUrl}/${this.modalProductId}/history?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.modalError = json.message || 'Gagal memuat riwayat keluar masuk barang.';
                    return;
                }
                this.modalProduct = json.product;
                this.modalPeriodLabel = json.period_label;
                this.modalSummary = json.summary || {};
                this.modalItems = json.items || [];
                this.modalPagination = json.pagination || this.modalPagination;
            } catch (e) {
                this.modalError = 'Terjadi kesalahan jaringan saat mengambil riwayat barang.';
            } finally {
                this.modalLoading = false;
            }
        },

        modalPageNumbers() {
            const cur = Number(this.modalPagination.current_page || 1);
            const last = Number(this.modalPagination.last_page || 1);
            if (last <= 7) {
                return Array.from({ length: last }, (_, i) => i + 1);
            }
            const pages = [1];
            if (cur > 3) pages.push('...');
            for (let p = Math.max(2, cur - 1); p <= Math.min(last - 1, cur + 1); p++) {
                pages.push(p);
            }
            if (cur < last - 2) pages.push('...');
            pages.push(last);
            return pages;
        }
    }));
});
</script>
@endpush
@endsection

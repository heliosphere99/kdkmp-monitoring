@extends('layouts.app')

@section('title', 'Susunan Barang Display & Stock Opname')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/select2-rack.css') }}">
@endpush

@section('content')
@php
    $canCreate = kdkmp_can('rak', 'can_create');
    $canEdit = kdkmp_can('rak', 'can_edit');
    $canDelete = kdkmp_can('rak', 'can_delete');
    $canExport = kdkmp_can('rak', 'can_export');
    $hasFilter = $filters['rack_id'] || $filters['side'] !== '' || $filters['level_number'] || $filters['q'] !== '';

    $pageItemsJs = $rackItems->getCollection()->map(fn ($it) => [
        'id' => $it->id,
        'product_id' => $it->product_id,
        'stock' => (float) ($it->product?->stok_jual ?? 0),
    ])->values();

    $selectedRackPayload = $selectedRack ? [
        'id' => $selectedRack->id,
        'code' => $selectedRack->code,
        'name' => $selectedRack->name,
        'has_side_a' => (bool) $selectedRack->has_side_a,
        'has_side_b' => (bool) $selectedRack->has_side_b,
        'levels' => (int) $selectedRack->levels,
        'location_detail' => $selectedRack->location_detail,
        'is_active' => (bool) $selectedRack->is_active,
        'photo_path' => $selectedRack->photo_path,
        'update_url' => route('rak.update', $selectedRack),
    ] : null;

    $oldItemForm = ($errors->any() && old('form_type') === 'rack_item') ? [
        'edit_id' => old('rack_item_edit_id'),
        'update_url' => old('rack_item_update_url'),
        'rack_id' => (string) old('rack_id', ''),
        'product_id' => (string) old('product_id', ''),
        'product_ids' => array_map('strval', (array) old('product_ids', [])),
        'side' => old('side', 'A'),
        'level_number' => (int) old('level_number', 1),
        'sort_order' => old('sort_order'),
        'notes' => old('notes', ''),
    ] : null;
@endphp

<div
    x-data="rackDisplayManager({
        racks: @js($racksForFilter),
        products: @js(($activeTab ?? 'display') === 'display' ? $productsForSelect : []),
        initialFilter: {
            rack_id: @js($filters['rack_id'] ? (string) $filters['rack_id'] : ''),
            side: @js($filters['side'] ?? ''),
            level_number: @js($filters['level_number'] ? (string) $filters['level_number'] : ''),
            q: @js($filters['q'] ?? ''),
        },
        indexUrl: @js(route('rak.display.index')),
        printBaseUrl: @js(route('rak.display.print')),
        excelBaseUrl: @js(route('rak.display.excel')),
        storeUrl: @js(route('rak.display.store')),
        oldForm: @js($oldItemForm),
    })"
    class="space-y-4"
>
    <!-- ===================== HEADER ===================== -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-50 text-[#134E5E] text-[11px] font-bold mb-1.5">
                    <span class="w-2 h-2 rounded-full bg-[#16A34A]"></span>
                    Stock Opname Helper
                </div>
                <h1 class="text-xl font-extrabold text-[#134E5E]">Susunan Barang Display &amp; SO</h1>
                <p class="text-xs text-slate-500 mt-0.5">Atur barang di setiap rak, lalu cocokkan stok fisik dengan stok sistem langsung dari layar atau kertas kerja.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if(($activeTab ?? 'display') === 'display')
                    @if($canCreate)
                        <button type="button" @click="$dispatch('open-rack-modal')"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border-2 border-[#134E5E] text-[#134E5E] hover:bg-[#134E5E]/5 text-xs font-bold transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            Tambah Rak
                        </button>
                        <button type="button" @click="openCreateModal()" :disabled="racks.length === 0"
                            :title="racks.length === 0 ? 'Buat rak terlebih dahulu' : ''"
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold shadow-xs transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                            Susun Barang ke Rak
                        </button>
                    @endif
                    @if($canExport)
                        <div class="relative" x-data="{ openExport: false }" @click.outside="openExport = false">
                            <button type="button" @click="openExport = !openExport"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                                ⬇ Cetak / Export
                                <span class="text-[9px] text-slate-400">▼</span>
                            </button>
                            <div x-show="openExport" x-cloak x-transition
                                class="absolute right-0 mt-1.5 w-64 bg-white rounded-xl border border-slate-200 shadow-xl z-40 overflow-hidden text-xs">
                                <div class="px-3 py-2 bg-slate-50 border-b border-slate-100 text-[10px] text-slate-500">
                                    Mengikuti filter aktif: <strong class="text-slate-700">{{ $stats['total_items'] }} barang</strong>
                                </div>
                                @php $cleanDisplayQuery = array_filter(request()->except(['page', 'per_page', 'tab']), fn($v) => $v !== null && $v !== ''); @endphp
                                <a :href="exportPrintUrl()" target="_blank"
                                    class="flex items-start gap-2.5 px-3 py-2.5 hover:bg-amber-50">
                                    <span class="text-base">🖨</span>
                                    <span><strong class="block text-slate-800">Cetak PDF / Print A4</strong><span class="text-[10px] text-slate-500">Kertas kerja rak display</span></span>
                                </a>
                                <a :href="exportExcelUrl()"
                                    class="flex items-start gap-2.5 px-3 py-2.5 hover:bg-emerald-50 border-t border-slate-100">
                                    <span class="text-base">📊</span>
                                    <span><strong class="block text-slate-800">Export Excel (.xlsx)</strong><span class="text-[10px] text-slate-500">Mengikuti rak &amp; filter aktif</span></span>
                                </a>
                            </div>
                        </div>
                    @endif
                @endif
                <a href="{{ route('rak.index') }}" class="px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-100 text-xs font-bold transition">🗂 Master Rak</a>
            </div>
        </div>

        <!-- Navigasi 2 Tab: Display & Stock Opname -->
        <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap gap-2 text-xs font-bold">
            <a href="{{ route('rak.display.index', ['tab' => 'display']) }}"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border transition {{ ($activeTab ?? 'display') === 'display' ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                <span>🗄️ Display</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ ($activeTab ?? 'display') === 'display' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $stats['total_items'] }}</span>
            </a>
            <a href="{{ route('rak.display.index', ['tab' => 'stock-opname']) }}"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border transition {{ ($activeTab ?? 'display') === 'stock-opname' ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                <span>📋 Stock Opname</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ ($activeTab ?? 'display') === 'stock-opname' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800' }}">{{ $opnameStats['total_products'] ?? 0 }} Produk</span>
            </a>
        </div>
    </div>

    @if(($activeTab ?? 'display') === 'stock-opname')
        @include('rak.partials.stock-opname-tab')
    @else
        @include('rak.partials.display-tab')
    @endif

    <!-- ===================== MODAL SUSUN / EDIT BARANG ===================== -->
    <div x-show="modalOpen" x-cloak x-transition.opacity @click.self="modalOpen = false" @keydown.escape.window="modalOpen = false"
        class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="bg-white w-full sm:max-w-2xl rounded-t-3xl sm:rounded-2xl shadow-2xl border border-slate-200 max-h-[94vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 sticky top-0 bg-white z-20">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]" x-text="editMode ? 'Pindah / Edit Posisi Barang' : 'Susun Barang ke Rak'"></h3>
                    <p class="text-[11px] text-slate-500" x-text="editMode ? 'Ubah rak, sisi, atau tingkat barang ini.' : 'Tentukan posisi dulu, lalu centang satu atau banyak barang sekaligus.'"></p>
                </div>
                <button type="button" @click="modalOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold">✕</button>
            </div>

            <form :action="formAction" method="POST" class="p-5 space-y-5">
                @csrf
                <input type="hidden" name="form_type" value="rack_item">
                <template x-if="editMode">
                    <div>
                        <input type="hidden" name="_method" value="PUT">
                        <input type="hidden" name="rack_item_edit_id" :value="form.id">
                        <input type="hidden" name="rack_item_update_url" :value="formAction">
                    </div>
                </template>
                <input type="hidden" name="rack_id" :value="form.rack_id">
                <input type="hidden" name="side" :value="form.side">
                <input type="hidden" name="level_number" :value="form.level_number">

                <!-- Langkah 1: Posisi -->
                <section class="space-y-3">
                    <div class="flex items-center gap-2 text-xs font-extrabold text-slate-700">
                        <span class="w-5 h-5 rounded-full bg-[#134E5E] text-white text-[10px] flex items-center justify-center">1</span>
                        Posisi di Rak
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Rak <span class="text-rose-500">*</span></label>
                        <div class="select2-kdkmp-container" @click.outside="dd.mRack = false">
                            <button type="button" @click="toggleDd('mRack')" class="select2-kdkmp-selection" :class="{ 'select2-kdkmp-selection--open': dd.mRack }">
                                <span class="truncate font-semibold" x-text="modalRackLabel()"></span>
                                <span class="text-slate-400 text-[10px]">▼</span>
                            </button>
                            <div x-show="dd.mRack" x-cloak class="select2-kdkmp-dropdown">
                                <input type="text" x-model="search.mRack" x-ref="search_mRack" placeholder="Cari kode / nama rak..." class="select2-kdkmp-search">
                                <div class="select2-kdkmp-results">
                                    <template x-for="r in matchRacks(search.mRack)" :key="'mr' + r.id">
                                        <button type="button" @click="selectModalRack(r)" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': form.rack_id === String(r.id) }">
                                            <span class="truncate"><span class="font-mono text-[10px] opacity-70" x-text="r.code"></span> <span x-text="r.name"></span></span>
                                            <span class="text-[10px] opacity-75 flex-shrink-0" x-text="r.sides.length + ' sisi · ' + r.levels + ' tkt'"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid sm:grid-cols-5 gap-3" x-show="form.rack_id">
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Sisi <span class="text-rose-500">*</span></label>
                            <div class="flex gap-1.5">
                                <template x-for="s in sidesFor(form.rack_id)" :key="'ms' + s">
                                    <button type="button" @click="form.side = s"
                                        class="flex-1 py-2.5 rounded-xl border-2 text-sm font-extrabold transition"
                                        :class="form.side === s ? (s === 'A' ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-indigo-500 bg-indigo-50 text-indigo-800') : 'border-slate-200 text-slate-500 hover:border-slate-300'"
                                        x-text="'Sisi ' + s"></button>
                                </template>
                            </div>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tingkat <span class="text-rose-500">*</span> <span class="font-normal text-slate-400">(1 = paling bawah)</span></label>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="lvl in levelsFor(form.rack_id)" :key="'ml' + lvl">
                                    <button type="button" @click="form.level_number = lvl"
                                        class="w-10 h-10 rounded-xl border-2 text-sm font-extrabold transition"
                                        :class="Number(form.level_number) === lvl ? 'border-[#134E5E] bg-[#134E5E] text-white' : 'border-slate-200 text-slate-600 hover:border-[#134E5E]/50'"
                                        x-text="lvl"></button>
                                </template>
                            </div>
                        </div>
                    </div>
                    <div x-show="form.rack_id" class="text-[11px] px-3 py-2 rounded-lg bg-[#134E5E]/5 text-[#134E5E] font-semibold">
                        📍 Posisi: <span x-text="positionLabel()"></span>
                    </div>
                </section>

                <!-- Langkah 2: Barang -->
                <section class="space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs font-extrabold text-slate-700">
                            <span class="w-5 h-5 rounded-full bg-[#134E5E] text-white text-[10px] flex items-center justify-center">2</span>
                            <span x-text="editMode ? 'Barang' : 'Pilih Barang'"></span> <span class="text-rose-500">*</span>
                        </div>
                        <span x-show="!editMode && form.product_ids.length > 0" class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-[#16A34A] text-white" x-text="form.product_ids.length + ' dipilih'"></span>
                    </div>

                    <!-- Hidden inputs produk -->
                    <template x-if="editMode">
                        <input type="hidden" name="product_id" :value="form.product_id">
                    </template>
                    <template x-if="!editMode">
                        <div>
                            <template x-for="pid in form.product_ids" :key="'pid' + pid">
                                <input type="hidden" name="product_ids[]" :value="pid">
                            </template>
                        </div>
                    </template>

                    <div class="rounded-xl border border-slate-300 overflow-hidden">
                        <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-slate-50 pr-2">
                            <div class="relative flex-1 min-w-[180px]">
                                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
                                <input type="text" x-model="search.product" @input="productPage = 1" x-ref="productSearch" placeholder="Cari nama barang / barcode / SKU..."
                                    class="w-full bg-transparent pl-9 pr-7 py-2.5 text-xs focus:outline-none">
                                <button type="button" x-show="search.product" @click="search.product = ''; productPage = 1; $refs.productSearch?.focus()"
                                    class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs font-bold px-1">✕</button>
                            </div>
                            <button type="button" x-show="!editMode && matchProducts().length > 0" @click="toggleCurrentPageProducts()"
                                class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-[#134E5E]/5 text-[10px] font-bold text-[#134E5E] transition flex-shrink-0"
                                x-text="allCurrentPageChosen() ? 'Batal Halaman Ini' : 'Pilih Halaman Ini (' + matchProducts().length + ')'"></button>
                        </div>
                        <div class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                            <template x-for="p in matchProducts()" :key="'p' + p.id">
                                <button type="button" @click="toggleProduct(p)"
                                    class="w-full flex items-center gap-2.5 px-3 py-2 text-left transition"
                                    :class="isProductChosen(p) ? 'bg-emerald-50' : 'hover:bg-slate-50'">
                                    <span class="w-5 h-5 flex-shrink-0 border-2 flex items-center justify-center text-[11px] font-black"
                                        :class="[editMode ? 'rounded-full' : 'rounded-md', isProductChosen(p) ? 'bg-[#16A34A] border-[#16A34A] text-white' : 'border-slate-300 text-transparent']">✓</span>
                                    <template x-if="p.thumb"><img :src="p.thumb" class="w-8 h-8 rounded-md object-contain border border-slate-200 bg-white flex-shrink-0"></template>
                                    <template x-if="!p.thumb"><span class="w-8 h-8 rounded-md bg-slate-100 flex-shrink-0"></span></template>
                                    <span class="flex-1 min-w-0">
                                        <span class="block text-xs font-bold text-slate-800 truncate" x-text="p.nama"></span>
                                        <span class="block text-[10px] text-slate-500 truncate">
                                            <span class="font-mono" x-text="p.barcode"></span> · <span x-text="p.unit_name"></span> · Rp <span x-text="Number(p.harga_jual).toLocaleString('id-ID')"></span>
                                        </span>
                                    </span>
                                    <span class="text-[10px] font-bold flex-shrink-0 px-1.5 py-0.5 rounded"
                                        :class="Number(p.stok_jual) > 0 ? 'bg-slate-100 text-slate-600' : 'bg-rose-50 text-rose-600'"
                                        x-text="'Stok ' + Number(p.stok_jual).toLocaleString('id-ID')"></span>
                                </button>
                            </template>
                            <div x-show="matchProducts().length === 0" class="px-3 py-6 text-center text-[11px] text-slate-400">Barang tidak ditemukan</div>
                        </div>

                        <!-- Paginasi Daftar Barang di Modal -->
                        <div class="px-3 py-2 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-[11px] text-slate-600">
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="inline-flex items-center gap-1">
                                    <span>Tampilkan</span>
                                    <select x-model.number="productPerPage" @change="productPage = 1"
                                        class="rounded-md border border-slate-300 bg-white px-1.5 py-0.5 text-[11px] font-bold text-slate-700 focus:outline-none focus:border-[#134E5E]">
                                        <option value="10">10</option>
                                        <option value="25">25</option>
                                        <option value="50">50</option>
                                        <option value="100">100</option>
                                    </select>
                                </label>
                                <span>
                                    <strong class="text-slate-800" x-text="productFirstItem() + '–' + productLastItem()"></strong>
                                    dari <strong class="text-slate-800" x-text="filteredProductTotal()"></strong> barang
                                </span>
                            </div>

                            <div x-show="productTotalPages() > 1" class="flex items-center gap-1 flex-wrap">
                                <button type="button" @click="goProductPage(safeProductPage() - 1)" :disabled="safeProductPage() <= 1"
                                    class="px-2 py-1 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed font-bold">‹</button>
                                <template x-for="(pg, pgIdx) in productPaginationPages()" :key="'pg-' + pgIdx + '-' + pg">
                                    <span>
                                        <span x-show="pg === '...'" class="px-1.5 text-slate-400">…</span>
                                        <button type="button" x-show="pg !== '...'" @click="goProductPage(pg)"
                                            class="min-w-[26px] px-2 py-1 rounded-md border text-[11px] font-bold transition"
                                            :class="safeProductPage() === pg ? 'bg-[#134E5E] border-[#134E5E] text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100'"
                                            x-text="pg"></button>
                                    </span>
                                </template>
                                <button type="button" @click="goProductPage(safeProductPage() + 1)" :disabled="safeProductPage() >= productTotalPages()"
                                    class="px-2 py-1 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed font-bold">›</button>
                            </div>
                        </div>
                    </div>

                    <div x-show="!editMode && form.product_ids.length > 0" class="flex flex-wrap gap-1.5">
                        <template x-for="pid in form.product_ids" :key="'chip' + pid">
                            <span class="inline-flex items-center gap-1 pl-2 pr-1 py-0.5 rounded-full bg-[#134E5E]/10 text-[#134E5E] text-[10px] font-bold">
                                <span class="max-w-[160px] truncate" x-text="productName(pid)"></span>
                                <button type="button" @click="form.product_ids = form.product_ids.filter(x => x !== pid)" class="w-4 h-4 rounded-full hover:bg-[#134E5E]/20">✕</button>
                            </span>
                        </template>
                        <button type="button" @click="form.product_ids = []" class="text-[10px] font-bold text-rose-600 hover:underline px-1">Kosongkan</button>
                    </div>
                </section>

                <!-- Langkah 3: Opsional -->
                <details class="group rounded-xl border border-slate-200" :open="editMode || form.notes || form.sort_order">
                    <summary class="px-3 py-2.5 text-xs font-bold text-slate-600 cursor-pointer select-none flex items-center justify-between">
                        <span>Urutan susun &amp; catatan <span class="font-normal text-slate-400">(opsional)</span></span>
                        <span class="text-slate-400 group-open:rotate-180 transition">▼</span>
                    </summary>
                    <div class="px-3 pb-3 grid sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Urutan Susun</label>
                            <input type="number" name="sort_order" min="0" max="9999" x-model="form.sort_order" placeholder="Otomatis"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]">
                            <span class="text-[10px] text-slate-400">Kosong = taruh paling akhir</span>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Catatan Penataan / Label</label>
                            <input type="text" name="notes" maxlength="255" x-model="form.notes" placeholder="Contoh: Menghadap depan, sebelah kiri"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]">
                        </div>
                    </div>
                </details>

                <div class="pt-3 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 sticky bottom-0 bg-white pb-1">
                    <div class="text-[11px] text-rose-600 font-semibold" x-show="submitHint()" x-text="submitHint()"></div>
                    <div class="flex items-center justify-end gap-2 sm:ml-auto">
                        <button type="button" @click="modalOpen = false" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-600 text-xs font-bold hover:bg-slate-50">Batal</button>
                        <button type="submit" :disabled="!!submitHint()"
                            class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold shadow-xs"
                            x-text="editMode ? 'Simpan Perubahan' : (form.product_ids.length > 1 ? 'Susun ' + form.product_ids.length + ' Barang' : 'Simpan ke Rak')"></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @include('rak.partials.rack-form-modal', ['nextCode' => $nextRackCode, 'redirectTo' => 'display'])
</div>
@endsection

@push('scripts')
<script>
function rackDisplayManager(config) {
    let activeAbort = null;

    return {
        racks: config.racks || [],
        products: config.products || [],
        indexUrl: config.indexUrl,
        printBaseUrl: config.printBaseUrl,
        excelBaseUrl: config.excelBaseUrl,
        storeUrl: config.storeUrl,
        loadingRack: false,
        filter: {
            rack_id: config.initialFilter?.rack_id || '',
            side: config.initialFilter?.side || '',
            level_number: config.initialFilter?.level_number || '',
            q: config.initialFilter?.q || '',
        },
        dd: { fRack: false, fSide: false, fLevel: false, mRack: false },
        search: { fRack: '', mRack: '', product: '' },
        productPage: 1,
        productPerPage: 10,
        modalOpen: false,
        editMode: false,
        formAction: config.storeUrl,
        form: { id: null, rack_id: '', product_id: '', product_ids: [], side: 'A', level_number: 1, sort_order: '', notes: '' },

        init() {
            const old = config.oldForm;
            if (old) {
                this.$nextTick(() => {
                    if (old.edit_id && old.update_url) {
                        this.openEditModal({
                            id: old.edit_id, update_url: old.update_url, rack_id: old.rack_id,
                            product_id: old.product_id, side: old.side, level_number: old.level_number,
                            sort_order: old.sort_order, notes: old.notes,
                        });
                    } else {
                        this.openCreateModal({ rack_id: old.rack_id, side: old.side, level_number: old.level_number });
                        this.form.product_ids = old.product_ids || [];
                        this.form.notes = old.notes || '';
                        this.form.sort_order = old.sort_order ?? '';
                    }
                });
            }
        },

        // ---------- Helpers rak ----------
        findRack(id) { return this.racks.find(r => String(r.id) === String(id)) || null; },
        sidesFor(rackId) { const r = this.findRack(rackId); return r ? r.sides : ['A', 'B']; },
        levelsFor(rackId) {
            const r = this.findRack(rackId);
            const max = r ? Number(r.levels || 1) : 10;
            return Array.from({ length: max }, (_, i) => i + 1);
        },
        matchRacks(q) {
            q = (q || '').toLowerCase().trim();
            if (!q) return this.racks;
            return this.racks.filter(r => (r.code + ' ' + r.name).toLowerCase().includes(q));
        },
        toggleDd(key) {
            const next = !this.dd[key];
            Object.keys(this.dd).forEach(k => this.dd[k] = false);
            this.dd[key] = next;
            if (next) this.$nextTick(() => this.$refs['search_' + key]?.focus());
        },

        // ---------- URL & Export Sync ----------
        buildDisplayUrl(extra = {}) {
            const url = new URL(this.indexUrl, window.location.origin);
            url.searchParams.set('tab', 'display');
            if (this.filter.rack_id) url.searchParams.set('rack_id', this.filter.rack_id);
            if (this.filter.side) url.searchParams.set('side', this.filter.side);
            if (this.filter.level_number) url.searchParams.set('level_number', this.filter.level_number);
            if (this.filter.q && String(this.filter.q).trim() !== '') url.searchParams.set('q', String(this.filter.q).trim());
            Object.entries(extra).forEach(([k, v]) => {
                if (v !== '' && v !== null && v !== undefined) url.searchParams.set(k, String(v));
            });
            return url.toString();
        },
        buildExportUrl(base) {
            const url = new URL(base, window.location.origin);
            if (this.filter.rack_id) url.searchParams.set('rack_id', this.filter.rack_id);
            if (this.filter.side) url.searchParams.set('side', this.filter.side);
            if (this.filter.level_number) url.searchParams.set('level_number', this.filter.level_number);
            if (this.filter.q && String(this.filter.q).trim() !== '') url.searchParams.set('q', String(this.filter.q).trim());
            return url.toString();
        },
        exportPrintUrl() { return this.buildExportUrl(this.printBaseUrl); },
        exportExcelUrl() { return this.buildExportUrl(this.excelBaseUrl); },

        // ---------- Filter (AJAX tanpa reload) ----------
        filterRackLabel() {
            const r = this.findRack(this.filter.rack_id);
            return r ? (r.code + ' — ' + r.name) : '-- Pilih Rak Terlebih Dahulu --';
        },
        selectFilterRack(r) {
            const sides = r.sides || [];
            this.applyFilter({
                rack_id: String(r.id),
                side: sides.includes(this.filter.side) ? this.filter.side : '',
                level_number: (this.filter.level_number && Number(this.filter.level_number) <= Number(r.levels)) ? this.filter.level_number : '',
            });
        },
        resetDisplayFilter() {
            this.filter = { rack_id: '', side: '', level_number: '', q: '' };
            Object.keys(this.dd).forEach(k => this.dd[k] = false);
            this.fetchDisplayZone(this.buildDisplayUrl());
        },
        applyFilter(patch) {
            Object.assign(this.filter, patch);
            Object.keys(this.dd).forEach(k => this.dd[k] = false);
            this.fetchDisplayZone(this.buildDisplayUrl());
        },
        submitDisplaySearch() {
            if (!this.filter.rack_id) return;
            this.fetchDisplayZone(this.buildDisplayUrl());
        },
        handleDisplayPagination(ev) {
            const link = ev.target.closest('a[href]');
            if (!link) return;
            ev.preventDefault();
            this.fetchDisplayZone(link.href, true);
        },
        async fetchDisplayZone(urlString, scrollToZone = false) {
            const zone = document.getElementById('display-tab-dynamic');
            if (!zone) {
                window.location.href = urlString;
                return;
            }
            if (activeAbort) activeAbort.abort();
            activeAbort = new AbortController();
            this.loadingRack = true;
            try {
                const res = await fetch(urlString, {
                    method: 'GET',
                    credentials: 'same-origin',
                    signal: activeAbort.signal,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                    },
                });
                if (!res.ok) {
                    window.location.href = urlString;
                    return;
                }
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextZone = doc.getElementById('display-tab-dynamic');
                if (!nextZone) {
                    window.location.href = urlString;
                    return;
                }
                window.Alpine?.destroyTree?.(zone);
                zone.innerHTML = nextZone.innerHTML;
                window.Alpine?.initTree?.(zone);
                window.history.replaceState(null, '', urlString);
                if (scrollToZone) {
                    zone.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                window.showToast?.('error', 'Gagal memuat data rak display.');
            } finally {
                this.loadingRack = false;
            }
        },

        // ---------- Modal susun barang ----------
        openCreateModal(preset = {}) {
            if (this.racks.length === 0) {
                window.showToast && window.showToast('warning', 'Buat rak terlebih dahulu sebelum menyusun barang.');
                this.$dispatch('open-rack-modal');
                return;
            }
            const rackId = String(preset.rack_id || this.filter.rack_id || this.racks[0].id);
            const rack = this.findRack(rackId) || this.racks[0];
            const sides = rack.sides || ['A'];
            const wantSide = preset.side || this.filter.side;
            const wantLevel = Number(preset.level_number || this.filter.level_number || 1);

            this.editMode = false;
            this.formAction = this.storeUrl;
            this.form = {
                id: null,
                rack_id: String(rack.id),
                product_id: '',
                product_ids: [],
                side: sides.includes(wantSide) ? wantSide : sides[0],
                level_number: wantLevel <= Number(rack.levels) ? wantLevel : 1,
                sort_order: '',
                notes: '',
            };
            this.search.product = '';
            this.search.mRack = '';
            this.productPage = 1;
            this.modalOpen = true;
            this.$nextTick(() => this.$refs.productSearch?.focus());
        },
        openEditModal(item) {
            this.editMode = true;
            this.formAction = item.update_url;
            this.form = {
                id: item.id,
                rack_id: String(item.rack_id),
                product_id: String(item.product_id),
                product_ids: [],
                side: item.side,
                level_number: Number(item.level_number),
                sort_order: item.sort_order ?? '',
                notes: item.notes || '',
            };
            this.search.product = '';
            this.search.mRack = '';
            const idx = this.products.findIndex(p => String(p.id) === String(item.product_id));
            this.productPage = idx >= 0 ? Math.floor(idx / this.productPerPage) + 1 : 1;
            this.modalOpen = true;
        },
        modalRackLabel() {
            const r = this.findRack(this.form.rack_id);
            return r ? (r.code + ' — ' + r.name) : '-- Pilih Rak --';
        },
        selectModalRack(r) {
            this.form.rack_id = String(r.id);
            if (!r.sides.includes(this.form.side)) this.form.side = r.sides[0] || 'A';
            if (Number(this.form.level_number) > Number(r.levels)) this.form.level_number = 1;
            this.dd.mRack = false;
        },
        positionLabel() {
            const r = this.findRack(this.form.rack_id);
            return r ? `${r.name} · Sisi ${this.form.side} · Tingkat ${this.form.level_number}` : '-';
        },
        filteredProductsAll() {
            const q = (this.search.product || '').toLowerCase().trim();
            if (!q) return this.products;
            const terms = q.split(/\s+/);
            return this.products.filter(p => {
                const hay = (p.nama + ' ' + p.barcode + ' ' + p.sku).toLowerCase();
                return terms.every(t => hay.includes(t));
            });
        },
        filteredProductTotal() { return this.filteredProductsAll().length; },
        productTotalPages() {
            const total = this.filteredProductTotal();
            return Math.max(1, Math.ceil(total / Math.max(1, Number(this.productPerPage || 10))));
        },
        safeProductPage() {
            return Math.min(Math.max(1, Number(this.productPage || 1)), this.productTotalPages());
        },
        productFirstItem() {
            if (this.filteredProductTotal() === 0) return 0;
            return ((this.safeProductPage() - 1) * Number(this.productPerPage || 10)) + 1;
        },
        productLastItem() {
            const total = this.filteredProductTotal();
            if (total === 0) return 0;
            return Math.min(total, this.safeProductPage() * Number(this.productPerPage || 10));
        },
        goProductPage(page) {
            this.productPage = Math.min(Math.max(1, Number(page || 1)), this.productTotalPages());
        },
        productPaginationPages() {
            const total = this.productTotalPages();
            const current = this.safeProductPage();
            if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
            const pages = [1];
            if (current > 3) pages.push('...');
            const start = Math.max(2, current - 1);
            const end = Math.min(total - 1, current + 1);
            for (let i = start; i <= end; i++) pages.push(i);
            if (current < total - 2) pages.push('...');
            pages.push(total);
            return pages;
        },
        matchProducts() {
            const list = this.filteredProductsAll();
            const per = Math.max(1, Number(this.productPerPage || 10));
            const start = (this.safeProductPage() - 1) * per;
            return list.slice(start, start + per);
        },
        allCurrentPageChosen() {
            const visible = this.matchProducts();
            return visible.length > 0 && visible.every(p => this.form.product_ids.includes(String(p.id)));
        },
        toggleCurrentPageProducts() {
            const visibleIds = this.matchProducts().map(p => String(p.id));
            if (this.allCurrentPageChosen()) {
                this.form.product_ids = this.form.product_ids.filter(id => !visibleIds.includes(id));
            } else {
                const set = new Set([...this.form.product_ids, ...visibleIds]);
                this.form.product_ids = Array.from(set);
            }
        },
        isProductChosen(p) {
            const id = String(p.id);
            return this.editMode ? this.form.product_id === id : this.form.product_ids.includes(id);
        },
        toggleProduct(p) {
            const id = String(p.id);
            if (this.editMode) { this.form.product_id = id; return; }
            this.form.product_ids = this.form.product_ids.includes(id)
                ? this.form.product_ids.filter(x => x !== id)
                : [...this.form.product_ids, id];
        },
        productName(id) {
            const p = this.products.find(x => String(x.id) === String(id));
            return p ? p.nama : '#' + id;
        },
        submitHint() {
            if (!this.form.rack_id) return 'Pilih rak terlebih dahulu.';
            if (this.editMode && !this.form.product_id) return 'Pilih barang.';
            if (!this.editMode && this.form.product_ids.length === 0) return 'Centang minimal satu barang.';
            return '';
        },
    };
}
</script>
@endpush

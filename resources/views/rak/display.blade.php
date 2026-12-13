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
        products: @js($productsForSelect),
        pageItems: @js($pageItemsJs),
        productLocations: @js($productLocationsMap ?? []),
        initialFilter: {
            rack_id: @js($filters['rack_id'] ? (string) $filters['rack_id'] : ''),
            side: @js($filters['side'] ?? ''),
            level_number: @js($filters['level_number'] ? (string) $filters['level_number'] : ''),
        },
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
                            @php $cleanDisplayQuery = array_filter(request()->except(['page', 'per_page']), fn($v) => $v !== null && $v !== ''); @endphp
                            <a href="{{ route('rak.display.print', $cleanDisplayQuery) }}" target="_blank"
                                class="flex items-start gap-2.5 px-3 py-2.5 hover:bg-amber-50">
                                <span class="text-base">🖨</span>
                                <span><strong class="block text-slate-800">Cetak PDF / Print A4</strong><span class="text-[10px] text-slate-500">Kertas kerja SO untuk diisi pulpen</span></span>
                            </a>
                            <a href="{{ route('rak.display.excel', $cleanDisplayQuery) }}"
                                class="flex items-start gap-2.5 px-3 py-2.5 hover:bg-emerald-50 border-t border-slate-100">
                                <span class="text-base">📊</span>
                                <span><strong class="block text-slate-800">Export Excel (.xlsx)</strong><span class="text-[10px] text-slate-500">Rumus selisih otomatis</span></span>
                            </a>
                        </div>
                    </div>
                @endif
                <a href="{{ route('rak.index') }}" class="px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-100 text-xs font-bold transition">🗂 Master Rak</a>
            </div>
        </div>
    </div>

    @if($totalRacks === 0)
        <!-- ===================== ONBOARDING (BELUM ADA RAK) ===================== -->
        <div class="bg-white rounded-2xl border-2 border-dashed border-[#134E5E]/25 p-6 sm:p-10 text-center">
            <div class="text-4xl mb-2">🗄️</div>
            <h2 class="text-lg font-extrabold text-[#134E5E]">Belum ada rak terdaftar</h2>
            <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">Mulai dengan 3 langkah mudah agar stock opname di gerai lebih cepat dan rapi.</p>
            <div class="grid sm:grid-cols-3 gap-3 max-w-3xl mx-auto mt-6 text-left">
                <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                    <div class="w-7 h-7 rounded-full bg-[#134E5E] text-white text-xs font-black flex items-center justify-center mb-2">1</div>
                    <div class="text-sm font-extrabold text-slate-800">Buat Rak</div>
                    <div class="text-[11px] text-slate-600">Nama rak, sisi A/B, jumlah tingkat.</div>
                </div>
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="w-7 h-7 rounded-full bg-slate-400 text-white text-xs font-black flex items-center justify-center mb-2">2</div>
                    <div class="text-sm font-extrabold text-slate-800">Susun Barang</div>
                    <div class="text-[11px] text-slate-600">Pilih banyak barang sekaligus ke tiap tingkat.</div>
                </div>
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="w-7 h-7 rounded-full bg-slate-400 text-white text-xs font-black flex items-center justify-center mb-2">3</div>
                    <div class="text-sm font-extrabold text-slate-800">Lakukan SO</div>
                    <div class="text-[11px] text-slate-600">Isi stok fisik, selisih terhitung otomatis.</div>
                </div>
            </div>
            @if($canCreate)
                <button type="button" @click="$dispatch('open-rack-modal')" class="mt-6 inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white text-sm font-bold shadow-sm">
                    + Buat Rak Pertama
                </button>
            @endif
        </div>
    @else
        <!-- ===================== FILTER BAR (SELECT2) ===================== -->
        <form x-ref="filterForm" method="GET" action="{{ route('rak.display.index') }}" class="bg-white rounded-2xl border border-slate-200/80 p-3 sm:p-4 shadow-2xs">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <input type="hidden" name="rack_id" :value="filter.rack_id">
            <input type="hidden" name="side" :value="filter.side">
            <input type="hidden" name="level_number" :value="filter.level_number">

            <div class="grid grid-cols-2 md:grid-cols-12 gap-2.5 items-end">
                <!-- Rak -->
                <div class="col-span-2 md:col-span-4">
                    <label class="block text-[10px] font-bold uppercase tracking-wide text-slate-500 mb-1">Rak</label>
                    <div class="select2-kdkmp-container" @click.outside="dd.fRack = false">
                        <button type="button" @click="toggleDd('fRack')" class="select2-kdkmp-selection" :class="{ 'select2-kdkmp-selection--open': dd.fRack, 'select2-kdkmp-selection--active': filter.rack_id }">
                            <span class="truncate font-semibold" x-text="filterRackLabel()"></span>
                            <span class="text-slate-400 text-[10px]">▼</span>
                        </button>
                        <div x-show="dd.fRack" x-cloak class="select2-kdkmp-dropdown">
                            <input type="text" x-model="search.fRack" x-ref="search_fRack" placeholder="Cari kode / nama rak..." class="select2-kdkmp-search">
                            <div class="select2-kdkmp-results">
                                <button type="button" @click="applyFilter({ rack_id: '', side: '', level_number: '' })" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': filter.rack_id === '' }">
                                    <span>Semua Rak</span>
                                </button>
                                <template x-for="r in matchRacks(search.fRack)" :key="'fr' + r.id">
                                    <button type="button" @click="selectFilterRack(r)" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': filter.rack_id === String(r.id) }">
                                        <span class="truncate"><span class="font-mono text-[10px] opacity-70" x-text="r.code"></span> <span x-text="r.name"></span></span>
                                        <span class="text-[10px] opacity-75 flex-shrink-0" x-text="r.items_count + ' brg'"></span>
                                    </button>
                                </template>
                                <div x-show="matchRacks(search.fRack).length === 0" class="px-3 py-3 text-[11px] text-slate-400 text-center">Rak tidak ditemukan</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sisi -->
                <div class="col-span-1 md:col-span-2">
                    <label class="block text-[10px] font-bold uppercase tracking-wide text-slate-500 mb-1">Sisi</label>
                    <div class="select2-kdkmp-container" @click.outside="dd.fSide = false">
                        <button type="button" @click="toggleDd('fSide')" class="select2-kdkmp-selection" :class="{ 'select2-kdkmp-selection--open': dd.fSide, 'select2-kdkmp-selection--active': filter.side }">
                            <span class="truncate font-semibold" x-text="filter.side ? 'Sisi ' + filter.side : 'Semua Sisi'"></span>
                            <span class="text-slate-400 text-[10px]">▼</span>
                        </button>
                        <div x-show="dd.fSide" x-cloak class="select2-kdkmp-dropdown">
                            <div class="select2-kdkmp-results">
                                <button type="button" @click="applyFilter({ side: '' })" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': filter.side === '' }"><span>Semua Sisi</span></button>
                                <template x-for="s in sidesFor(filter.rack_id)" :key="'fs' + s">
                                    <button type="button" @click="applyFilter({ side: s })" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': filter.side === s }"><span x-text="'Sisi ' + s"></span></button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tingkat -->
                <div class="col-span-1 md:col-span-2">
                    <label class="block text-[10px] font-bold uppercase tracking-wide text-slate-500 mb-1">Tingkat</label>
                    <div class="select2-kdkmp-container" @click.outside="dd.fLevel = false">
                        <button type="button" @click="toggleDd('fLevel')" class="select2-kdkmp-selection" :class="{ 'select2-kdkmp-selection--open': dd.fLevel, 'select2-kdkmp-selection--active': filter.level_number }">
                            <span class="truncate font-semibold" x-text="filter.level_number ? 'Tingkat ' + filter.level_number : 'Semua Tingkat'"></span>
                            <span class="text-slate-400 text-[10px]">▼</span>
                        </button>
                        <div x-show="dd.fLevel" x-cloak class="select2-kdkmp-dropdown">
                            <div class="select2-kdkmp-results">
                                <button type="button" @click="applyFilter({ level_number: '' })" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': filter.level_number === '' }"><span>Semua Tingkat</span></button>
                                <template x-for="lvl in levelsFor(filter.rack_id)" :key="'fl' + lvl">
                                    <button type="button" @click="applyFilter({ level_number: String(lvl) })" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': filter.level_number === String(lvl) }"><span x-text="'Tingkat ' + lvl"></span></button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cari -->
                <div class="col-span-2 md:col-span-4">
                    <label class="block text-[10px] font-bold uppercase tracking-wide text-slate-500 mb-1">Cari Barang</label>
                    <div class="flex gap-2">
                        <div class="relative flex-1">
                            <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
                            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Nama / barcode / SKU lalu Enter"
                                class="w-full rounded-[0.625rem] border border-slate-300 pl-8 pr-3 py-2 text-xs min-h-[2.375rem] focus:border-[#134E5E] focus:ring-2 focus:ring-[#134E5E]/15">
                        </div>
                        <button type="submit" class="px-3.5 rounded-[0.625rem] bg-[#134E5E] text-white text-xs font-bold">Cari</button>
                    </div>
                </div>
            </div>

            @if($hasFilter)
                <div class="flex flex-wrap items-center gap-1.5 mt-3 pt-3 border-t border-slate-100 text-[11px]">
                    <span class="text-slate-400 font-semibold">Filter aktif:</span>
                    @if($selectedRack)
                        <span class="px-2 py-0.5 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold">{{ $selectedRack->code }} — {{ $selectedRack->name }}</span>
                    @endif
                    @if($filters['side'] !== '')
                        <span class="px-2 py-0.5 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold">Sisi {{ $filters['side'] }}</span>
                    @endif
                    @if($filters['level_number'])
                        <span class="px-2 py-0.5 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold">Tingkat {{ $filters['level_number'] }}</span>
                    @endif
                    @if($filters['q'] !== '')
                        <span class="px-2 py-0.5 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold">"{{ $filters['q'] }}"</span>
                    @endif
                    <a href="{{ route('rak.display.index') }}" class="ml-1 px-2 py-0.5 rounded-full text-rose-600 hover:bg-rose-50 font-bold">✕ Hapus semua filter</a>
                </div>
            @endif
        </form>

        @if($selectedRack)
            <!-- ===================== INFO RAK + DENAH INTERAKTIF ===================== -->
            <div class="grid lg:grid-cols-5 gap-4">
                <div class="lg:col-span-2 bg-gradient-to-br from-[#134E5E] to-[#1a6679] text-white rounded-2xl p-4 sm:p-5 shadow-sm flex flex-col">
                    <div class="flex items-start gap-3.5">
                        @if($selectedRack->photo_url)
                            <button type="button" @click="window.openLightbox(@js($selectedRack->photo_url), @js($selectedRack->code.' — '.$selectedRack->name))"
                                class="w-20 h-20 rounded-xl border-2 border-white/30 overflow-hidden bg-white flex-shrink-0 cursor-zoom-in">
                                <img src="{{ $selectedRack->photo_url }}" alt="{{ $selectedRack->name }}" class="w-full h-full object-cover">
                            </button>
                        @else
                            <div class="w-20 h-20 rounded-xl border border-dashed border-white/30 bg-white/10 flex flex-col items-center justify-center text-[10px] text-white/70 flex-shrink-0">
                                <span class="text-2xl">🗄️</span>Tanpa foto
                            </div>
                        @endif
                        <div class="min-w-0">
                            <span class="px-2 py-0.5 rounded-md bg-white/20 font-mono text-[11px] font-bold">{{ $selectedRack->code }}</span>
                            <h2 class="text-lg font-extrabold mt-1 leading-tight">{{ $selectedRack->name }}</h2>
                            <div class="flex flex-wrap gap-1.5 mt-1.5">
                                <span class="px-2 py-0.5 rounded-full bg-emerald-400/25 text-emerald-50 text-[10px] font-bold">{{ $selectedRack->sides_badge_label }}</span>
                                <span class="px-2 py-0.5 rounded-full bg-white/15 text-[10px] font-bold">{{ $selectedRack->levels }} Tingkat</span>
                                <span class="px-2 py-0.5 rounded-full bg-white/15 text-[10px] font-bold">{{ $selectedRack->items_count }} Barang</span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 text-xs text-white/85 flex items-start gap-1.5">
                        <span>📍</span>
                        <span>{{ $selectedRack->location_detail ?: 'Detail lokasi belum diisi' }}</span>
                    </div>
                    <div class="mt-auto pt-4 flex flex-wrap gap-2">
                        @if($canCreate)
                            <button type="button" @click="openCreateModal({ rack_id: '{{ $selectedRack->id }}' })" class="px-3 py-2 rounded-xl bg-white text-[#134E5E] text-xs font-extrabold hover:bg-emerald-50">+ Susun Barang di Rak Ini</button>
                        @endif
                        @if($canEdit)
                            <button type="button" @click="$dispatch('open-rack-modal', @js($selectedRackPayload))" class="px-3 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-bold">✎ Edit Rak</button>
                        @endif
                    </div>
                </div>

                <!-- Denah / Planogram -->
                <div class="lg:col-span-3 bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-800">Denah Rak</h3>
                            <p class="text-[11px] text-slate-500">Klik kotak untuk melihat barang di posisi itu{{ $canCreate ? ', atau tombol + untuk menambah barang' : '' }}.</p>
                        </div>
                        @if($filters['side'] !== '' || $filters['level_number'])
                            <button type="button" @click="applyFilter({ side: '', level_number: '' })" class="text-[11px] font-bold text-[#134E5E] hover:underline flex-shrink-0">Lihat semua posisi</button>
                        @endif
                    </div>
                    <div class="flex gap-3 overflow-x-auto pb-1">
                        @foreach($selectedRack->sides_list as $side)
                            <div class="flex-1 min-w-[180px]">
                                <button type="button" @click="applyFilter({ side: '{{ $side }}', level_number: '' })"
                                    class="w-full text-center text-[11px] font-black py-1 rounded-t-lg {{ $side === 'A' ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-indigo-100 text-indigo-800 hover:bg-indigo-200' }} {{ $filters['side'] === $side && !$filters['level_number'] ? 'ring-2 ring-offset-1 ring-[#134E5E]' : '' }}">
                                    SISI {{ $side }}
                                </button>
                                <div class="border-2 border-t-0 border-slate-300 rounded-b-lg divide-y-2 divide-slate-200 bg-slate-50">
                                    @for($lvl = $selectedRack->levels; $lvl >= 1; $lvl--)
                                        @php
                                            $count = $rackGrid[$side][$lvl] ?? 0;
                                            $isActiveCell = $filters['side'] === $side && (int) $filters['level_number'] === $lvl;
                                        @endphp
                                        <div class="flex items-stretch group {{ $isActiveCell ? 'bg-amber-100' : '' }}">
                                            <button type="button" @click="applyFilter({ side: '{{ $side }}', level_number: '{{ $lvl }}' })"
                                                class="flex-1 flex items-center justify-between gap-2 px-2.5 py-2 text-left hover:bg-white transition">
                                                <span class="text-[10px] font-bold text-slate-500 w-14">Tingkat {{ $lvl }}</span>
                                                @if($count > 0)
                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $isActiveCell ? 'bg-[#134E5E] text-white' : 'bg-[#134E5E]/10 text-[#134E5E]' }}">{{ $count }} barang</span>
                                                @else
                                                    <span class="text-[10px] text-slate-300 italic">kosong</span>
                                                @endif
                                            </button>
                                            @if($canCreate)
                                                <button type="button" title="Tambah barang ke Sisi {{ $side }} Tingkat {{ $lvl }}"
                                                    @click="openCreateModal({ rack_id: '{{ $selectedRack->id }}', side: '{{ $side }}', level_number: {{ $lvl }} })"
                                                    class="w-8 flex items-center justify-center text-slate-400 hover:text-white hover:bg-[#16A34A] font-black text-sm transition border-l border-slate-200">+</button>
                                            @endif
                                        </div>
                                    @endfor
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="text-[10px] text-slate-400 mt-2 text-center">▲ Tingkat atas &nbsp;·&nbsp; Tingkat 1 = paling bawah ▼</div>
                </div>
            </div>
        @elseif(!$hasFilter)
            <!-- ===================== PILIH RAK CEPAT ===================== -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-extrabold text-slate-800">Pilih Rak untuk Melihat Denah</h3>
                    <span class="text-[11px] text-slate-400">{{ count($racksForFilter) }} rak aktif</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 gap-2.5">
                    <template x-for="r in racks" :key="'card' + r.id">
                        <button type="button" @click="selectFilterRack(r)" class="text-left p-3 rounded-xl border border-slate-200 hover:border-[#134E5E] hover:shadow-sm bg-white transition group">
                            <div class="flex items-center gap-2">
                                <template x-if="r.photo_url">
                                    <img :src="r.photo_url" class="w-9 h-9 rounded-lg object-cover border border-slate-200 flex-shrink-0">
                                </template>
                                <template x-if="!r.photo_url">
                                    <div class="w-9 h-9 rounded-lg bg-slate-100 flex items-center justify-center text-base flex-shrink-0">🗄️</div>
                                </template>
                                <div class="min-w-0">
                                    <div class="text-[10px] font-mono font-bold text-slate-400" x-text="r.code"></div>
                                    <div class="text-xs font-extrabold text-slate-800 truncate group-hover:text-[#134E5E]" x-text="r.name"></div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between mt-2 text-[10px]">
                                <span class="font-bold text-slate-500" x-text="r.sides.length + ' sisi · ' + r.levels + ' tkt'"></span>
                                <span class="px-1.5 py-0.5 rounded-full font-bold" :class="r.items_count > 0 ? 'bg-[#134E5E]/10 text-[#134E5E]' : 'bg-slate-100 text-slate-400'" x-text="r.items_count + ' brg'"></span>
                            </div>
                        </button>
                    </template>
                </div>
            </div>
        @endif

        <!-- ===================== STATISTIK + PROGRES SO ===================== -->
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2.5">
            <div class="bg-white rounded-xl border border-slate-200/80 p-3">
                <div class="text-[10px] font-bold text-slate-500 uppercase">Penempatan</div>
                <div class="text-lg font-extrabold text-slate-800">{{ number_format($stats['total_items']) }}</div>
                <div class="text-[10px] text-slate-400">{{ number_format($stats['total_products']) }} produk unik</div>
            </div>
            <div class="bg-white rounded-xl border border-amber-200 p-3">
                <div class="text-[10px] font-bold text-amber-700 uppercase">Mendekati Exp</div>
                <div class="text-lg font-extrabold text-amber-700">{{ number_format($stats['near_expiry']) }}</div>
                <div class="text-[10px] text-slate-400">cek fisik tanggal</div>
            </div>
            <div class="bg-white rounded-xl border border-rose-200 p-3">
                <div class="text-[10px] font-bold text-rose-700 uppercase">Kedaluwarsa</div>
                <div class="text-lg font-extrabold text-rose-700">{{ number_format($stats['expired']) }}</div>
                <div class="text-[10px] text-slate-400">tarik dari rak</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200/80 p-3">
                <div class="text-[10px] font-bold text-slate-500 uppercase">Stok Sistem 0</div>
                <div class="text-lg font-extrabold text-slate-700">{{ number_format($stats['empty_stock']) }}</div>
                <div class="text-[10px] text-slate-400">perlu isi ulang</div>
            </div>
            <div class="col-span-2 bg-[#134E5E]/[0.04] rounded-xl border border-[#134E5E]/20 p-3">
                <div class="flex items-center justify-between">
                    <div class="text-[10px] font-bold text-[#134E5E] uppercase">Progres SO (halaman ini)</div>
                    <button type="button" @click="clearCounts()" x-show="checkedCount() > 0" class="text-[10px] font-bold text-rose-600 hover:underline">Reset input</button>
                </div>
                <div class="flex items-baseline gap-2 mt-0.5">
                    <span class="text-lg font-extrabold text-[#134E5E]" x-text="checkedCount() + ' / ' + pageItems.length"></span>
                    <span class="text-[10px] text-slate-500">lokasi diisi ·</span>
                    <span class="text-[11px] font-bold text-rose-600" x-show="mismatchCount() > 0" x-text="mismatchCount() + ' produk selisih'"></span>
                    <span class="text-[11px] font-bold text-emerald-600" x-show="checkedCount() > 0 && mismatchCount() === 0">semua cocok ✓</span>
                </div>
                <div class="h-1.5 rounded-full bg-slate-200 mt-1.5 overflow-hidden">
                    <div class="h-full bg-[#16A34A] transition-all" :style="'width:' + (pageItems.length ? Math.round(checkedCount() / pageItems.length * 100) : 0) + '%'"></div>
                </div>
            </div>
        </div>

        <!-- ===================== TABEL BARANG DISPLAY ===================== -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                <div class="text-xs font-bold text-slate-700">Daftar Barang Display <span class="text-slate-400 font-normal">· urut sesuai jalur rak → sisi → tingkat</span></div>
                <div class="text-[10px] text-slate-500">💡 Isi stok fisik lalu tekan <kbd class="px-1 rounded bg-white border border-slate-300 font-mono">Enter</kbd> untuk lanjut ke baris berikutnya. Input tersimpan otomatis di perangkat ini.</div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase text-[10px] tracking-wide border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2.5 text-center w-10">No</th>
                            <th class="px-3 py-2.5">Lokasi Rak</th>
                            <th class="px-3 py-2.5 min-w-[220px]">Identitas &amp; Foto Barang</th>
                            <th class="px-3 py-2.5">Kemasan &amp; Harga Jual</th>
                            <th class="px-3 py-2.5 text-right">Stok Sistem</th>
                            <th class="px-3 py-2.5">Exp. Terdekat (FEFO)</th>
                            <th class="px-3 py-2.5 min-w-[170px] bg-amber-50/80 text-amber-800">Cek Fisik SO</th>
                            <th class="px-3 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $prevGroup = null; @endphp
                        @forelse($rackItems as $index => $entry)
                            @php
                                $rowNo = ($rackItems->firstItem() ?? 1) + $index;
                                $product = $entry->product;
                                $rack = $entry->rack;
                                $fefo = $product ? ($fefoMap[$product->id] ?? null) : null;
                                $systemStock = (float) ($product?->stok_jual ?? 0);
                                $unitName = $product?->unit?->nama ?? 'Pcs';
                                $locs = $product ? ($productLocationsMap[$product->id] ?? []) : [];
                                $isMultiLoc = count($locs) > 1;
                                $groupKey = $entry->rack_id.'-'.$entry->side.'-'.$entry->level_number;
                                $editPayload = [
                                    'id' => $entry->id,
                                    'rack_id' => (string) $entry->rack_id,
                                    'product_id' => (string) $entry->product_id,
                                    'side' => $entry->side,
                                    'level_number' => (int) $entry->level_number,
                                    'sort_order' => (int) $entry->sort_order,
                                    'notes' => $entry->notes ?? '',
                                    'update_url' => route('rak.display.update', $entry),
                                ];
                            @endphp
                            @if($groupKey !== $prevGroup)
                                <tr class="bg-slate-100/80 border-y border-slate-200">
                                    <td colspan="8" class="px-3 py-1.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-1.5 text-[11px] font-extrabold text-slate-700">
                                                <span>📍</span>
                                                <span>{{ $rack?->name ?? '-' }}</span>
                                                <span class="px-1.5 py-0.5 rounded font-black text-[9px] {{ $entry->side === 'A' ? 'bg-emerald-200 text-emerald-900' : 'bg-indigo-200 text-indigo-900' }}">SISI {{ $entry->side }}</span>
                                                <span class="px-1.5 py-0.5 rounded bg-white border border-slate-300 font-black text-[9px] text-slate-600">TINGKAT {{ $entry->level_number }}</span>
                                            </div>
                                            @if($canCreate)
                                                <button type="button" @click="openCreateModal({ rack_id: '{{ $entry->rack_id }}', side: '{{ $entry->side }}', level_number: {{ $entry->level_number }} })"
                                                    class="text-[10px] font-bold text-[#16A34A] hover:underline">+ tambah di sini</button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @php $prevGroup = $groupKey; @endphp
                            @endif
                            <tr class="border-b border-slate-100 align-top transition" :class="rowClass({{ $entry->product_id }}, {{ $systemStock }})">
                                <td class="px-3 py-3 text-center font-semibold text-slate-400">{{ $rowNo }}</td>
                                <td class="px-3 py-3 whitespace-nowrap">
                                    <div class="font-bold text-slate-700 text-[11px]">{{ $rack?->name ?? '-' }}</div>
                                    <div class="flex items-center gap-1 mt-1">
                                        <span class="px-1.5 py-0.5 rounded font-bold text-[10px] {{ $entry->side === 'A' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800' }}">Sisi {{ $entry->side }}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px]">Tingkat {{ $entry->level_number }}</span>
                                    </div>
                                    @if($entry->notes)
                                        <div class="text-[10px] text-slate-500 mt-1 italic max-w-[160px] whitespace-normal">“{{ $entry->notes }}”</div>
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    <div class="flex items-start gap-2.5">
                                        @if($product?->thumbnail_url)
                                            <button type="button" @click="window.openLightbox(@js($product->thumbnail_url), @js(strtoupper($product->nama)))"
                                                class="w-11 h-11 rounded-lg border border-slate-200 overflow-hidden bg-white flex-shrink-0 cursor-zoom-in">
                                                <img src="{{ $product->thumbnail_url }}" alt="{{ $product->nama }}" class="w-full h-full object-contain">
                                            </button>
                                        @else
                                            <div class="w-11 h-11 rounded-lg bg-slate-100 flex items-center justify-center text-slate-300 flex-shrink-0">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                            </div>
                                        @endif
                                        <div class="min-w-0">
                                            <div class="font-extrabold text-slate-800 leading-snug">{{ strtoupper((string) ($product?->nama ?? '-')) }}</div>
                                            <div class="text-[11px] font-mono text-slate-500 mt-0.5">{{ $product?->barcode ?: ($product?->sku ?: '-') }}</div>
                                            @if($isMultiLoc)
                                                <a
                                                    href="{{ route('rak.display.index', ['q' => $product?->barcode ?: ($product?->sku ?: $product?->nama)]) }}"
                                                    title="Klik untuk tampilkan seluruh {{ count($locs) }} lokasi barang ini: {{ collect($locs)->pluck('label')->implode(', ') }}"
                                                    class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 text-[10px] font-bold transition"
                                                >
                                                    <span>📍 {{ count($locs) }} lokasi rak</span>
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="font-semibold text-slate-700">{{ $unitName }}</div>
                                    @if(!empty($product?->keterangan_kemasan))
                                        <div class="text-[10px] text-slate-500">{{ $product->keterangan_kemasan }}</div>
                                    @endif
                                    <div class="font-extrabold text-[#134E5E] mt-1 whitespace-nowrap">Rp {{ number_format((float) ($product?->harga_jual ?? 0), 0, ',', '.') }}</div>
                                </td>
                                <td class="px-3 py-3 text-right whitespace-nowrap">
                                    <div class="font-extrabold text-sm {{ $systemStock <= 0 ? 'text-rose-600' : 'text-slate-800' }}">
                                        {{ number_format($systemStock, fmod($systemStock, 1) !== 0.0 ? 2 : 0, ',', '.') }}
                                    </div>
                                    <div class="text-[10px] text-slate-500">{{ $unitName }}</div>
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap">
                                    @if($product?->tanpa_kadaluarsa)
                                        <span class="inline-block px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-semibold">Tanpa Exp</span>
                                    @elseif($fefo)
                                        <div class="font-bold text-slate-800">{{ $fefo['date_formatted'] }}</div>
                                        <span class="inline-block mt-1 px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $fefo['badge_class'] }}">{{ $fefo['status_text'] }}</span>
                                        <div class="text-[9px] font-mono text-slate-400 mt-0.5">{{ $fefo['batch_code'] }}</div>
                                    @else
                                        <span class="text-[10px] text-slate-400">Belum ada batch</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 bg-amber-50/40">
                                    <div class="flex items-center gap-1.5">
                                        <input type="number" step="0.01" min="0" inputmode="decimal" placeholder="{{ $isMultiLoc ? 'Lok. ini' : 'Fisik' }}"
                                            data-so-input
                                            :value="counts[{{ $entry->id }}] ?? ''"
                                            @input="setCount({{ $entry->id }}, $event.target.value)"
                                            @keydown.enter.prevent="focusNext($event.target)"
                                            class="w-20 rounded-lg border border-slate-300 px-2 py-1.5 text-sm font-bold text-right focus:border-[#134E5E] focus:ring-2 focus:ring-[#134E5E]/15 bg-white">
                                        <button type="button"
                                            :title="{{ $isMultiLoc ? "'Isi sisa stok sistem setelah dikurangi lokasi lain'" : "'Sama dengan sistem'" }}"
                                            @click="fillRemaining({{ $entry->id }}, {{ $entry->product_id }}, {{ $systemStock }})"
                                            class="px-1.5 py-1 rounded-md border border-emerald-200 text-emerald-700 hover:bg-emerald-50 text-[10px] font-bold whitespace-nowrap"
                                            x-text="'= ' + remainingLabel({{ $entry->id }}, {{ $entry->product_id }}, {{ $systemStock }})"></button>
                                    </div>
                                    @if($isMultiLoc)
                                        <div class="text-[10px] mt-1.5 text-slate-600 space-y-0.5">
                                            <div>
                                                Total ({{ count($locs) }} lok):
                                                <strong class="text-[#134E5E]" x-text="formatProductTotal({{ $entry->product_id }}, @js($unitName))"></strong>
                                            </div>
                                            <div x-show="otherLocationsTotal({{ $entry->id }}, {{ $entry->product_id }}) > 0" class="text-[9.5px] text-indigo-700">
                                                + <span x-text="otherLocationsTotal({{ $entry->id }}, {{ $entry->product_id }}).toLocaleString('id-ID')"></span> dari lokasi lain
                                            </div>
                                        </div>
                                    @endif
                                    <div class="text-[11px] mt-1 flex items-center gap-1">
                                        <span class="text-slate-500">{{ $isMultiLoc ? 'Selisih Total:' : 'Selisih:' }}</span>
                                        <span class="font-extrabold px-1.5 py-0.5 rounded" :class="diffBadgeClass({{ $entry->product_id }}, {{ $systemStock }})" x-text="formatDiff({{ $entry->product_id }}, {{ $systemStock }})"></span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        @if($canEdit)
                                            <button type="button" title="Pindah posisi / edit" @click="openEditModal(@js($editPayload))"
                                                class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 inline-flex items-center justify-center">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        @endif
                                        @if($canDelete)
                                            <form action="{{ route('rak.display.destroy', $entry) }}" method="POST" class="inline"
                                                data-confirm="Keluarkan {{ strtoupper((string) ($product?->nama ?? 'barang ini')) }} dari {{ $rack?->name }} · Sisi {{ $entry->side }} · Tingkat {{ $entry->level_number }}? (Data produk & stok tidak terhapus)"
                                                data-confirm-title="Hapus dari Rak">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" title="Hapus dari rak" class="w-8 h-8 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 inline-flex items-center justify-center">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-12 text-center">
                                    <div class="text-3xl mb-2">📦</div>
                                    @if($hasFilter)
                                        <div class="text-sm font-bold text-slate-600">Tidak ada barang pada filter ini</div>
                                        <div class="text-xs text-slate-400 mt-1">Coba ubah filter atau susun barang baru ke posisi ini.</div>
                                    @else
                                        <div class="text-sm font-bold text-slate-600">Belum ada barang yang disusun ke rak</div>
                                        <div class="text-xs text-slate-400 mt-1">Pilih rak di atas lalu klik tombol + pada denah, atau gunakan tombol di bawah.</div>
                                    @endif
                                    @if($canCreate)
                                        <button type="button" @click="openCreateModal()" class="mt-4 px-4 py-2.5 rounded-xl bg-[#134E5E] text-white text-xs font-bold">+ Susun Barang ke Rak</button>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-slate-100">
                {{ $rackItems->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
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
    const STORAGE_KEY = 'kdkmp-rak-so-counts';
    const loadCounts = () => {
        try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}') || {}; } catch (e) { return {}; }
    };

    return {
        racks: config.racks || [],
        products: config.products || [],
        pageItems: config.pageItems || [],
        productLocations: config.productLocations || {},
        storeUrl: config.storeUrl,
        filter: {
            rack_id: config.initialFilter?.rack_id || '',
            side: config.initialFilter?.side || '',
            level_number: config.initialFilter?.level_number || '',
        },
        dd: { fRack: false, fSide: false, fLevel: false, mRack: false },
        search: { fRack: '', mRack: '', product: '' },
        productPage: 1,
        productPerPage: 10,
        counts: loadCounts(),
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

        // ---------- Filter ----------
        filterRackLabel() {
            const r = this.findRack(this.filter.rack_id);
            return r ? (r.code + ' — ' + r.name) : 'Semua Rak';
        },
        selectFilterRack(r) {
            const sides = r.sides || [];
            this.applyFilter({
                rack_id: String(r.id),
                side: sides.includes(this.filter.side) ? this.filter.side : '',
                level_number: (this.filter.level_number && Number(this.filter.level_number) <= Number(r.levels)) ? this.filter.level_number : '',
            });
        },
        applyFilter(patch) {
            Object.assign(this.filter, patch);
            Object.keys(this.dd).forEach(k => this.dd[k] = false);
            this.$nextTick(() => this.$refs.filterForm?.submit());
        },

        // ---------- Cek fisik SO ----------
        setCount(id, value) {
            if (value === '' || value === null || value === undefined) {
                delete this.counts[id];
            } else {
                this.counts[id] = value;
            }
            this.counts = { ...this.counts };
            try { localStorage.setItem(STORAGE_KEY, JSON.stringify(this.counts)); } catch (e) {}
        },
        clearCounts() {
            this.pageItems.forEach(it => delete this.counts[it.id]);
            this.counts = { ...this.counts };
            try { localStorage.setItem(STORAGE_KEY, JSON.stringify(this.counts)); } catch (e) {}
        },
        productSlots(productId) {
            return this.productLocations[productId] || [];
        },
        productTotal(productId) {
            const slots = this.productSlots(productId);
            let sum = 0;
            let hasAny = false;
            for (const s of slots) {
                const raw = this.counts[s.id];
                if (raw !== undefined && raw !== null && raw !== '') {
                    const num = Number(raw);
                    if (!Number.isNaN(num)) {
                        sum += num;
                        hasAny = true;
                    }
                }
            }
            return hasAny ? Math.round(sum * 100) / 100 : null;
        },
        otherLocationsTotal(entryId, productId) {
            const slots = this.productSlots(productId);
            let sum = 0;
            for (const s of slots) {
                if (String(s.id) === String(entryId)) continue;
                const raw = this.counts[s.id];
                if (raw !== undefined && raw !== null && raw !== '') {
                    const num = Number(raw);
                    if (!Number.isNaN(num)) sum += num;
                }
            }
            return Math.round(sum * 100) / 100;
        },
        remainingLabel(entryId, productId, stock) {
            const rem = Math.max(0, Math.round((Number(stock || 0) - this.otherLocationsTotal(entryId, productId)) * 100) / 100);
            return rem.toLocaleString('id-ID');
        },
        fillRemaining(entryId, productId, stock) {
            const rem = Math.max(0, Math.round((Number(stock || 0) - this.otherLocationsTotal(entryId, productId)) * 100) / 100);
            this.setCount(entryId, rem);
        },
        formatProductTotal(productId, unitName) {
            const tot = this.productTotal(productId);
            if (tot === null) return '—';
            return tot.toLocaleString('id-ID') + (unitName ? (' ' + unitName) : '');
        },
        diffOfProduct(productId, stock) {
            const total = this.productTotal(productId);
            if (total === null) return null;
            return Math.round((total - Number(stock || 0)) * 100) / 100;
        },
        formatDiff(productId, stock) {
            const d = this.diffOfProduct(productId, stock);
            if (d === null) return '—';
            if (d === 0) return '0 ✓ Cocok';
            return (d > 0 ? '+' : '') + d.toLocaleString('id-ID') + (d > 0 ? ' Lebih' : ' Kurang');
        },
        diffBadgeClass(productId, stock) {
            const d = this.diffOfProduct(productId, stock);
            if (d === null) return 'text-slate-300';
            if (d === 0) return 'bg-emerald-100 text-emerald-700';
            return d > 0 ? 'bg-sky-100 text-sky-700' : 'bg-rose-100 text-rose-700';
        },
        rowClass(productId, stock) {
            const d = this.diffOfProduct(productId, stock);
            if (d === null) return 'hover:bg-slate-50/70';
            return d === 0 ? 'bg-emerald-50/40' : 'bg-rose-50/40';
        },
        checkedCount() {
            return this.pageItems.filter(it => {
                const raw = this.counts[it.id];
                return raw !== undefined && raw !== null && raw !== '';
            }).length;
        },
        mismatchCount() {
            const seen = new Set();
            let count = 0;
            for (const it of this.pageItems) {
                if (seen.has(it.product_id)) continue;
                seen.add(it.product_id);
                const d = this.diffOfProduct(it.product_id, it.stock);
                if (d !== null && d !== 0) count++;
            }
            return count;
        },
        focusNext(el) {
            const inputs = Array.from(document.querySelectorAll('[data-so-input]'));
            const idx = inputs.indexOf(el);
            if (idx > -1 && inputs[idx + 1]) { inputs[idx + 1].focus(); inputs[idx + 1].select(); }
            else el.blur();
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

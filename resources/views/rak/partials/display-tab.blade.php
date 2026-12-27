@if($totalRacks === 0)
    <!-- ===================== ONBOARDING (BELUM ADA RAK) ===================== -->
    <div class="bg-white rounded-2xl border-2 border-dashed border-[#134E5E]/25 p-6 sm:p-10 text-center">
        <div class="text-4xl mb-2">🗄️</div>
        <h2 class="text-lg font-extrabold text-[#134E5E]">Belum ada rak terdaftar</h2>
        <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">Mulai dengan 2 langkah mudah agar penataan barang di gerai lebih rapi.</p>
        <div class="grid sm:grid-cols-2 gap-3 max-w-xl mx-auto mt-6 text-left">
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
        </div>
        @if($canCreate)
            <button type="button" @click="$dispatch('open-rack-modal')" class="mt-6 inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white text-sm font-bold shadow-sm cursor-pointer">
                + Buat Rak Pertama
            </button>
        @endif
    </div>
@else
    <!-- ===================== FILTER BAR (SELECT2 + AJAX) ===================== -->
    <form x-ref="filterForm" method="GET" action="{{ route('rak.display.index') }}" @submit.prevent="submitDisplaySearch()" class="bg-white rounded-2xl border border-slate-200/80 p-3 sm:p-4 shadow-2xs">
        <input type="hidden" name="tab" value="display">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <input type="hidden" name="rack_id" :value="filter.rack_id">
        <input type="hidden" name="side" :value="filter.side">
        <input type="hidden" name="level_number" :value="filter.level_number">

        <div class="grid grid-cols-2 md:grid-cols-12 gap-2.5 items-end">
            <!-- Rak (Wajib Pilih) -->
            <div class="col-span-2 md:col-span-4">
                <label class="block text-[10px] font-bold uppercase tracking-wide text-slate-500 mb-1">Pilih Rak</label>
                <div class="select2-kdkmp-container" @click.outside="dd.fRack = false">
                    <button type="button" @click="toggleDd('fRack')" class="select2-kdkmp-selection" :class="{ 'select2-kdkmp-selection--open': dd.fRack, 'select2-kdkmp-selection--active': filter.rack_id }">
                        <span class="truncate font-semibold" x-text="filterRackLabel()"></span>
                        <span class="text-slate-400 text-[10px]">▼</span>
                    </button>
                    <div x-show="dd.fRack" x-cloak class="select2-kdkmp-dropdown">
                        <input type="text" x-model="search.fRack" x-ref="search_fRack" placeholder="Cari kode / nama rak..." class="select2-kdkmp-search">
                        <div class="select2-kdkmp-results">
                            <button type="button" @click="applyFilter({ rack_id: '', side: '', level_number: '' })" class="select2-kdkmp-option" :class="{ 'select2-kdkmp-option--selected': filter.rack_id === '' }">
                                <span>— Belum memilih rak —</span>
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
                    <button type="button" :disabled="!filter.rack_id" @click="if (filter.rack_id) toggleDd('fSide')" class="select2-kdkmp-selection disabled:opacity-50 disabled:cursor-not-allowed" :class="{ 'select2-kdkmp-selection--open': dd.fSide, 'select2-kdkmp-selection--active': filter.side }">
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
                    <button type="button" :disabled="!filter.rack_id" @click="if (filter.rack_id) toggleDd('fLevel')" class="select2-kdkmp-selection disabled:opacity-50 disabled:cursor-not-allowed" :class="{ 'select2-kdkmp-selection--open': dd.fLevel, 'select2-kdkmp-selection--active': filter.level_number }">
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
                        <input type="text" name="q" x-model="filter.q" :disabled="!filter.rack_id" @input.debounce.350ms="if (filter.rack_id) submitDisplaySearch()" placeholder="Nama / barcode / SKU..."
                            class="w-full rounded-[0.625rem] border border-slate-300 pl-8 pr-3 py-2 text-xs min-h-[2.375rem] disabled:bg-slate-50 disabled:text-slate-400 focus:border-[#134E5E] focus:ring-2 focus:ring-[#134E5E]/15">
                    </div>
                    <button type="submit" :disabled="!filter.rack_id" class="px-3.5 rounded-[0.625rem] bg-[#134E5E] disabled:opacity-40 text-white text-xs font-bold cursor-pointer">Cari</button>
                    <button type="button" x-show="filter.rack_id" @click="resetDisplayFilter()" class="px-3 rounded-[0.625rem] border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-bold cursor-pointer">Reset</button>
                </div>
            </div>
        </div>
    </form>

    <!-- ===================== AREA DINAMIS TAB DISPLAY (AJAX + LOADING) ===================== -->
    <div class="relative min-h-[220px]">
        <div x-show="loadingRack" x-cloak class="absolute inset-0 z-20 flex items-start justify-center pt-16 rounded-2xl bg-white/70 backdrop-blur-[1px]">
            <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                Memuat data...
            </div>
        </div>

        <div id="display-tab-dynamic" class="space-y-4">
            @if(!$selectedRack)
                <!-- Empty State Wajib Pilih Rak -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-6 sm:p-8 shadow-2xs space-y-5">
                    <div class="text-center max-w-lg mx-auto space-y-1.5">
                        <div class="w-12 h-12 rounded-2xl bg-teal-50 border border-teal-200 text-[#134E5E] text-2xl flex items-center justify-center mx-auto">🗄️</div>
                        <h2 class="text-base font-extrabold text-[#134E5E]">Pilih Rak Terlebih Dahulu</h2>
                        <p class="text-xs text-slate-500">Pilih rak terlebih dahulu untuk melihat dan menata susunan barang di rak display.</p>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-2.5">
                        <template x-for="r in racks" :key="'card' + r.id">
                            <button type="button" @click="selectFilterRack(r)" class="text-left p-3 rounded-xl border border-slate-200 hover:border-[#134E5E] hover:shadow-sm bg-white transition group cursor-pointer">
                                <div class="flex items-center gap-2.5">
                                    <template x-if="r.photo_url">
                                        <img :src="r.photo_url" class="w-10 h-10 rounded-lg object-cover border border-slate-200 flex-shrink-0">
                                    </template>
                                    <template x-if="!r.photo_url">
                                        <div class="w-10 h-10 rounded-lg bg-slate-100 flex items-center justify-center text-base flex-shrink-0">🗄️</div>
                                    </template>
                                    <div class="min-w-0">
                                        <div class="text-[10px] font-mono font-bold text-slate-400" x-text="r.code"></div>
                                        <div class="text-xs font-extrabold text-slate-800 truncate group-hover:text-[#134E5E]" x-text="r.name"></div>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between mt-2.5 text-[10px]">
                                    <span class="font-bold text-slate-500" x-text="r.sides.length + ' sisi · ' + r.levels + ' tkt'"></span>
                                    <span class="px-1.5 py-0.5 rounded-full font-bold" :class="r.items_count > 0 ? 'bg-[#134E5E]/10 text-[#134E5E]' : 'bg-slate-100 text-slate-400'" x-text="r.items_count + ' brg'"></span>
                                </div>
                            </button>
                        </template>
                    </div>
                </div>
            @else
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
                                <button type="button" @click="openCreateModal({ rack_id: '{{ $selectedRack->id }}' })" class="px-3 py-2 rounded-xl bg-white text-[#134E5E] text-xs font-extrabold hover:bg-emerald-50 cursor-pointer">+ Susun Barang di Rak Ini</button>
                            @endif
                            @if($canEdit)
                                <button type="button" @click="$dispatch('open-rack-modal', @js($selectedRackPayload))" class="px-3 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-bold cursor-pointer">✎ Edit Rak</button>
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
                                <button type="button" @click="applyFilter({ side: '', level_number: '' })" class="text-[11px] font-bold text-[#134E5E] hover:underline flex-shrink-0 cursor-pointer">Lihat semua posisi</button>
                            @endif
                        </div>
                        <div class="flex gap-3 overflow-x-auto pb-1">
                            @foreach($selectedRack->sides_list as $side)
                                <div class="flex-1 min-w-[180px]">
                                    <button type="button" @click="applyFilter({ side: '{{ $side }}', level_number: '' })"
                                        class="w-full text-center text-[11px] font-black py-1 rounded-t-lg cursor-pointer {{ $side === 'A' ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-indigo-100 text-indigo-800 hover:bg-indigo-200' }} {{ $filters['side'] === $side && !$filters['level_number'] ? 'ring-2 ring-offset-1 ring-[#134E5E]' : '' }}">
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
                                                    class="flex-1 flex items-center justify-between gap-2 px-2.5 py-2 text-left hover:bg-white transition cursor-pointer">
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
                                                        class="w-8 flex items-center justify-center text-slate-400 hover:text-white hover:bg-[#16A34A] font-black text-sm transition border-l border-slate-200 cursor-pointer">+</button>
                                                @endif
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- ===================== STATISTIK RINGKAS RAK ===================== -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5">
                    <div class="bg-white rounded-xl border border-slate-200/80 p-3">
                        <div class="text-[10px] font-bold text-slate-500 uppercase">Penempatan di Rak</div>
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
                        <div class="text-[10px] font-bold text-slate-500 uppercase">Stok Jual &le; 0</div>
                        <div class="text-lg font-extrabold text-slate-700">{{ number_format($stats['empty_stock']) }}</div>
                        <div class="text-[10px] text-slate-400">perlu isi ulang</div>
                    </div>
                </div>

                <!-- ===================== TABEL BARANG DISPLAY (RINGKAS 7 KOLOM) ===================== -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                    <div class="px-4 py-2.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                        <div class="text-xs font-bold text-slate-700">
                            Daftar Barang pada <strong>{{ $selectedRack->name }}</strong>
                            <span class="text-slate-400 font-normal">&middot; urut sisi &rarr; tingkat</span>
                        </div>
                        <a href="{{ route('rak.display.index', ['tab' => 'stock-opname', 'rack_id' => $selectedRack->id]) }}"
                           class="text-[11px] font-bold text-[#134E5E] hover:underline">
                            Lakukan Stock Opname Rak Ini &rarr;
                        </a>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left simkop-table">
                            <thead>
                                <tr>
                                    <th class="px-3 py-3 text-center w-10">No</th>
                                    <th class="px-3 py-3 whitespace-nowrap">Posisi</th>
                                    <th class="px-3 py-3 min-w-[220px]">Identitas &amp; Foto Barang</th>
                                    <th class="px-3 py-3">Kemasan &amp; Harga Jual</th>
                                    <th class="px-3 py-3 text-right">Stok Sistem</th>
                                    <th class="px-3 py-3">Exp. Terdekat (FEFO)</th>
                                    <th class="px-3 py-3 text-center w-24">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($rackItems as $index => $entry)
                                    @php
                                        $rowNo = ($rackItems->firstItem() ?? 1) + $index;
                                        $product = $entry->product;
                                        $rack = $entry->rack;
                                        $fefo = $product ? ($fefoMap[$product->id] ?? null) : null;
                                        $systemStock = (float) ($product?->stok_jual ?? 0);
                                        $gudangStock = (float) ($product?->stok_gudang ?? 0);
                                        $unitName = $product?->unit?->nama ?? 'Pcs';
                                        $locs = $product ? ($productLocationsMap[$product->id] ?? []) : [];
                                        $isMultiLoc = count($locs) > 1;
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
                                    <tr class="hover:bg-slate-50/70 align-top transition">
                                        <td class="px-3 py-3 text-center font-semibold text-slate-400">{{ $rowNo }}</td>
                                        <td class="px-3 py-3 whitespace-nowrap">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-bold text-[10.5px] {{ $entry->side === 'A' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800' }}">
                                                Sisi {{ $entry->side }} &bull; T{{ $entry->level_number }}
                                            </span>
                                            @if($entry->notes)
                                                <div class="text-[10px] text-slate-500 mt-1 italic max-w-[150px] whitespace-normal">&ldquo;{{ $entry->notes }}&rdquo;</div>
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
                                                        <span title="{{ collect($locs)->pluck('label')->implode(', ') }}"
                                                            class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">
                                                            <span>📍 {{ count($locs) }} lokasi rak</span>
                                                        </span>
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
                                            <div class="text-[10px] text-slate-400 mt-0.5">Gudang: {{ number_format($gudangStock, fmod($gudangStock, 1) !== 0.0 ? 2 : 0, ',', '.') }}</div>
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
                                        <td class="px-3 py-3 text-center whitespace-nowrap">
                                            <div class="inline-flex items-center justify-center gap-1">
                                                @if($canEdit)
                                                    <button type="button" title="Pindah posisi / edit" @click="openEditModal(@js($editPayload))"
                                                        class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 inline-flex items-center justify-center cursor-pointer">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                                    </button>
                                                @endif
                                                @if($canDelete)
                                                    <form action="{{ route('rak.display.destroy', $entry) }}" method="POST" class="inline"
                                                        data-confirm="Keluarkan {{ strtoupper((string) ($product?->nama ?? 'barang ini')) }} dari {{ $rack?->name }} · Sisi {{ $entry->side }} · Tingkat {{ $entry->level_number }}? (Data produk & stok tidak terhapus)"
                                                        data-confirm-title="Hapus dari Rak">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" title="Hapus dari rak" class="w-8 h-8 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 inline-flex items-center justify-center cursor-pointer">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-12 text-center">
                                            <div class="text-3xl mb-2">📦</div>
                                            <div class="text-sm font-bold text-slate-600">Tidak ada barang pada posisi/filter ini</div>
                                            <div class="text-xs text-slate-400 mt-1">Coba ubah filter sisi/tingkat atau susun barang baru ke rak ini.</div>
                                            @if($canCreate)
                                                <button type="button" @click="openCreateModal({ rack_id: '{{ $selectedRack->id }}' })" class="mt-4 px-4 py-2.5 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">+ Susun Barang ke Rak Ini</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if(method_exists($rackItems, 'links'))
                        <div class="px-4 py-3 border-t border-slate-100" @click="handleDisplayPagination($event)">
                            {{ $rackItems->links('vendor.pagination.simkopdes') }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endif

@extends('layouts.app')
@section('title', 'Penerimaan Barang / STB')

@section('content')
@php
    $suppliersList = $suppliers->map(fn($s) => [
        'id' => (string) $s->id,
        'kode' => $s->kode ?? '',
        'nama' => $s->nama,
        'kategori' => $s->kategori,
        'pic' => $s->pic_nama ?? '',
    ])->values();
    $suppliersMap = $suppliers->mapWithKeys(fn($s) => [
        (string) $s->id => [
            'id' => (string) $s->id,
            'kode' => $s->kode ?? '',
            'nama' => $s->nama,
            'kategori' => $s->kategori,
            'pic' => $s->pic_nama ?? '',
        ]
    ]);
    $productsList = $products->map(fn($p) => [
        'id' => (string) $p->id,
        'nama' => $p->nama,
        'sku' => $p->sku,
        'barcode' => $p->barcode ?? '',
        'sumber' => $p->sumber_barang,
        'is_subsidi' => (bool) $p->is_subsidi,
        'tanpa_kadaluarsa' => (bool) $p->tanpa_kadaluarsa,
        'satuan' => $p->unit?->nama ?? '',
        'is_gas' => (bool) $p->is_gas_lpg,
        'harga_beli' => $p->harga_beli !== null ? (float) $p->harga_beli : '',
        'thumb' => $p->thumbnail_url,
    ])->values();
    $productsMap = $products->mapWithKeys(fn($p) => [
        (string) $p->id => [
            'id' => (string) $p->id,
            'nama' => $p->nama,
            'sku' => $p->sku,
            'barcode' => $p->barcode ?? '',
            'sumber' => $p->sumber_barang,
            'is_subsidi' => (bool) $p->is_subsidi,
            'satuan' => $p->unit?->nama ?? '',
            'is_gas' => (bool) $p->is_gas_lpg,
            'harga_beli' => $p->harga_beli !== null ? (float) $p->harga_beli : '',
            'thumb' => $p->thumbnail_url,
        ]
    ]);
    $templatesJson = $waTemplates->map(fn($t) => ['id' => $t->id, 'nama' => $t->nama, 'isi' => $t->isi_template]);
@endphp

<div
    x-data="{
        modalOpen: false,
        detailOpen: false,
        detailData: {},
        detailPage: 1,
        detailPerPage: 5,
        detailItemSearch: '',
        get filteredDetailItems() {
            const items = this.detailData.items || [];
            const q = (this.detailItemSearch || '').toLowerCase().trim();
            if (!q) return items;
            return items.filter(it =>
                ((it.nama || '') + ' ' + (it.sku || '') + ' ' + (it.satuan || '')).toLowerCase().includes(q)
            );
        },
        get detailTotalPages() {
            return Math.max(1, Math.ceil(this.filteredDetailItems.length / Number(this.detailPerPage)));
        },
        get paginatedDetailItems() {
            const start = (this.detailPage - 1) * Number(this.detailPerPage);
            return this.filteredDetailItems.slice(start, start + Number(this.detailPerPage));
        },
        editMode: false,
        waOpen: false,
        supOpen: false,
        supSearch: '',
        filterSupplierId: '{{ (string) request('supplier_id', '') }}',
        filterSupOpen: false,
        filterSupSearch: '',
        nextRowUid: 1,
        suppliersList: @js($suppliersList),
        suppliersMap: @js($suppliersMap),
        productsList: @js($productsList),
        productsMap: @js($productsMap),
        waTemplates: @js($templatesJson),
        selectedTemplateId: '{{ $waTemplates->first()?->id ?? '' }}',
        waData: {},
        waPreview: '',
        waPhone: '',
        actionUrl: '{{ route('stb.store') }}',
        form: {
            no_stb: '{{ $nextNoStb }}',
            no_do: '',
            no_po: '',
            tanggal_terima: '{{ now()->format('Y-m-d\TH:i') }}',
            supplier_id: '{{ $suppliers->first()?->id ?? '' }}',
            catatan: '',
            photos: [],
            items: [{ uid: 1, product_id: '{{ $products->first()?->id ?? '' }}', qty_diterima: 1, harga_beli_satuan: @js($products->first()?->harga_beli !== null ? (float) $products->first()?->harga_beli : ''), expired_date: '', kode_batch: '', kondisi_gas: 'Tabung Isi', prodOpen: false, prodSearch: '' }]
        },
        filteredSuppliers() {
            const q = (this.supSearch || '').toLowerCase().trim();
            if (!q) return this.suppliersList;
            return this.suppliersList.filter(s =>
                (s.nama + ' ' + s.kode + ' ' + s.kategori + ' ' + s.pic).toLowerCase().includes(q)
            );
        },
        selectSupplier(s) {
            this.form.supplier_id = String(s.id);
            this.supOpen = false;
            this.supSearch = '';
        },
        filteredFilterSuppliers() {
            const q = (this.filterSupSearch || '').toLowerCase().trim();
            if (!q) return this.suppliersList;
            return this.suppliersList.filter(s =>
                (s.nama + ' ' + s.kode + ' ' + s.kategori + ' ' + s.pic).toLowerCase().includes(q)
            );
        },
        selectFilterSupplier(supId) {
            this.filterSupplierId = supId ? String(supId) : '';
            this.filterSupOpen = false;
            this.filterSupSearch = '';
            this.$nextTick(() => this.$refs.filterForm?.submit());
        },
        openDetail(d) {
            this.detailData = d;
            this.detailPage = 1;
            this.detailItemSearch = '';
            this.detailOpen = true;
        },
        filteredProducts(search) {
            const q = (search || '').toLowerCase().trim();
            if (!q) return this.productsList;
            return this.productsList.filter(p =>
                (p.nama + ' ' + p.sku + ' ' + p.barcode + ' ' + p.sumber + ' ' + p.satuan).toLowerCase().includes(q)
            );
        },
        selectProduct(row, p) {
            row.product_id = String(p.id);
            row.harga_beli_satuan = p.harga_beli ?? '';
            row.prodOpen = false;
            row.prodSearch = '';
        },
        openAdd() {
            this.editMode = false;
            this.supOpen = false;
            this.supSearch = '';
            this.actionUrl = '{{ route('stb.store') }}';
            const firstId = '{{ $products->first()?->id ?? '' }}';
            this.form = {
                no_stb: '{{ $nextNoStb }}', no_do: '', no_po: '',
                tanggal_terima: '{{ now()->format('Y-m-d\TH:i') }}',
                supplier_id: '{{ $suppliers->first()?->id ?? '' }}', catatan: '', photos: [],
                items: [{ uid: ++this.nextRowUid, product_id: firstId, qty_diterima: 1, harga_beli_satuan: this.productsMap[firstId]?.harga_beli ?? '', expired_date: '', kode_batch: '', kondisi_gas: 'Tabung Isi', prodOpen: false, prodSearch: '' }]
            };
            this.modalOpen = true;
        },
        openEdit(s) {
            this.editMode = true;
            this.supOpen = false;
            this.supSearch = '';
            this.actionUrl = window.appUrl(`/stb/${s.id}`);
            this.form = {
                no_stb: s.no_stb,
                no_do: s.no_do || '',
                no_po: s.no_po || '',
                tanggal_terima: s.tanggal_terima ? String(s.tanggal_terima).slice(0, 16) : '',
                supplier_id: s.supplier_id ? String(s.supplier_id) : '',
                catatan: s.catatan || '',
                photos: s.photos || [],
                items: []
            };
            this.modalOpen = true;
        },
        addRow() {
            const firstId = '{{ $products->first()?->id ?? '' }}';
            this.form.items.push({ uid: ++this.nextRowUid, product_id: firstId, qty_diterima: 1, harga_beli_satuan: this.productsMap[firstId]?.harga_beli ?? '', expired_date: '', kode_batch: '', kondisi_gas: 'Tabung Isi', prodOpen: false, prodSearch: '' });
        },
        onProductChange(row) {
            const p = this.productsMap[row.product_id];
            if (p) row.harga_beli_satuan = p.harga_beli ?? '';
        },
        openWaModal(data) {
            this.waData = data;
            this.waPhone = (data.supplier_wa || '').replace(/[^0-9]/g, '');
            this.renderWaPreview();
            this.waOpen = true;
        },
        renderWaPreview() {
            const tpl = this.waTemplates.find(t => String(t.id) === String(this.selectedTemplateId)) || this.waTemplates[0];
            if (!tpl) { this.waPreview = ''; return; }
            let txt = tpl.isi;
            const rep = {
                '{NAMA_KDKMP}': @js(kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan')),
                '{NO_DO}': this.waData.no_do || '-',
                '{NO_PO}': this.waData.no_po || '-',
                '{TANGGAL}': this.waData.tanggal || '-',
                '{JAM_WIB}': this.waData.jam || '-',
                '{PENYALUR}': this.waData.penyalur || '-',
                '{PENERIMA}': this.waData.penerima || '-',
                '{DAFTAR_BARANG}': this.waData.daftar_barang || '-',
                '{JUMLAH_FOTO}': String(this.waData.jumlah_foto || 0),
                '{CATATAN}': this.waData.catatan || '-'
            };
            Object.entries(rep).forEach(([k, v]) => { txt = txt.split(k).join(v); });
            this.waPreview = txt;
        },
        async copyWa() {
            try {
                await navigator.clipboard.writeText(this.waPreview);
                window.showToast('success', 'Teks laporan WA disalin ke clipboard!');
            } catch (e) { window.showToast('error', 'Gagal menyalin teks.'); }
        },
        sendWa() {
            const encoded = encodeURIComponent(this.waPreview);
            const url = this.waPhone ? `https://wa.me/${this.waPhone}?text=${encoded}` : `https://wa.me/?text=${encoded}`;
            window.open(url, '_blank');
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Penerimaan Barang / Surat Terima Barang (STB)</h1>
            <p class="text-xs text-slate-500">Catat kedatangan barang (DO/PO), kondisi tabung Gas LPG, foto bukti (maks. 5), PDF A4, & Resume Chat WA.</p>
        </div>
        @if(kdkmp_can('stb', 'can_create'))
            <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer">
                + Catat Penerimaan / STB
            </button>
        @endif
    </div>

    <!-- Search & Filter -->
    <form x-ref="filterForm" method="GET" action="{{ route('stb.index') }}" class="grid sm:grid-cols-2 lg:grid-cols-12 gap-2.5 mb-4 items-end">
        <div class="lg:col-span-3">
            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Kata Kunci</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari No. STB, DO, atau PO..." class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
        </div>
        <div class="lg:col-span-3">
            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Filter Penyalur / Agen</label>
            <input type="hidden" name="supplier_id" :value="filterSupplierId">
            <div class="relative" @click.outside="filterSupOpen = false">
                <button type="button" @click="filterSupOpen = !filterSupOpen; if(filterSupOpen) $nextTick(() => $refs.filterSupInput?.focus())"
                    class="w-full flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-left hover:border-[#134E5E] focus:outline-none">
                    <span class="truncate" :class="filterSupplierId ? 'text-slate-800 font-semibold' : 'text-slate-500'"
                        x-text="suppliersMap[filterSupplierId] ? suppliersMap[filterSupplierId].nama : 'Semua Penyalur'"></span>
                    <div class="flex items-center gap-1 shrink-0">
                        <span x-show="filterSupplierId" @click.stop="selectFilterSupplier('')" class="px-1 text-slate-400 hover:text-rose-600 font-bold" title="Reset Penyalur">×</span>
                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                </button>
                <div x-show="filterSupOpen" x-cloak class="absolute left-0 right-0 z-30 mt-1 rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden min-w-[240px]">
                    <div class="p-2 border-b border-slate-100 bg-slate-50">
                        <input type="text" x-ref="filterSupInput" x-model="filterSupSearch" @click.stop
                            placeholder="Cari nama / kode penyalur..."
                            class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                    </div>
                    <div class="max-h-52 overflow-y-auto divide-y divide-slate-100">
                        <button type="button" @click="selectFilterSupplier('')"
                            class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between"
                            :class="!filterSupplierId ? 'bg-teal-50 font-bold text-[#134E5E]' : 'text-slate-600'">
                            <span>Semua Penyalur</span>
                            <span x-show="!filterSupplierId" class="text-[#16A34A] font-bold">✓</span>
                        </button>
                        <template x-for="sup in filteredFilterSuppliers()" :key="sup.id">
                            <button type="button" @click="selectFilterSupplier(sup.id)"
                                class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2"
                                :class="filterSupplierId === String(sup.id) ? 'bg-teal-50 font-bold text-[#134E5E]' : 'text-slate-700'">
                                <div class="min-w-0">
                                    <div class="truncate" x-text="sup.nama"></div>
                                    <div class="text-[10px] text-slate-400 truncate" x-text="sup.kategori + (sup.kode ? ' • ' + sup.kode : '')"></div>
                                </div>
                                <span x-show="filterSupplierId === String(sup.id)" class="text-[#16A34A] font-bold shrink-0">✓</span>
                            </button>
                        </template>
                        <div x-show="filteredFilterSuppliers().length === 0" class="px-3 py-3 text-center text-xs text-slate-400">Penyalur tidak ditemukan.</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Dari Tanggal</label>
            <input type="date" name="tanggal_dari" value="{{ request('tanggal_dari') }}" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Sampai Tanggal</label>
            <input type="date" name="tanggal_sampai" value="{{ request('tanggal_sampai') }}" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div class="lg:col-span-2 flex gap-1.5 items-end">
            <div class="flex-1">
                <label class="block text-[11px] font-semibold text-slate-500 mb-1">Status QC</label>
                <select name="qc_status" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 text-xs">
                    <option value="">Semua QC</option>
                    <option value="pending" @selected(request('qc_status') === 'pending')>Menunggu QC</option>
                    <option value="completed" @selected(request('qc_status') === 'completed')>Selesai QC</option>
                </select>
            </div>
            @if(request('q') || request('supplier_id') || request('qc_status') || request('tanggal_dari') || request('tanggal_sampai'))
                <a href="{{ route('stb.index') }}" class="px-2.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 shrink-0" title="Reset Filter">Reset</a>
            @endif
        </div>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-3 text-center w-10">No</th>
                    <x-sort-th column="no_stb" label="No. STB / DO / PO" />
                    <x-sort-th column="tanggal_terima" label="Waktu Terima" />
                    <th class="px-3.5 py-3 text-left">Penyalur</th>
                    <th class="px-3.5 py-3 text-center">Jumlah Item</th>
                    <th class="px-3.5 py-3 text-center">Bukti Foto</th>
                    <x-sort-th column="qc_status" label="Status QC" />
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($stbs as $i => $s)
                    @php
                        $daftarLines = $s->items->map(function($it) {
                            $gas = $it->kondisi_gas ? " [{$it->kondisi_gas}]" : '';
                            return "• {$it->product?->nama}: " . rtrim(rtrim(number_format($it->qty_diterima, 2, ',', '.'), '0'), ',') . " {$it->product?->unit?->nama}{$gas}";
                        })->implode("\n");
                        $waPayload = [
                            'no_do' => $s->no_do ?: '-',
                            'no_po' => $s->no_po ?: '-',
                            'tanggal' => format_tanggal_id($s->tanggal_terima),
                            'jam' => $s->tanggal_terima?->setTimezone(kdkmp_setting('timezone', 'Asia/Jakarta'))->format('H:i') . ' ' . kdkmp_tz_label(),
                            'penyalur' => $s->supplier?->nama ?? '-',
                            'supplier_wa' => $s->supplier?->no_whatsapp ?? '',
                            'penerima' => $s->receiver?->name ?? '-',
                            'daftar_barang' => $daftarLines,
                            'jumlah_foto' => count($s->photos ?? []),
                            'catatan' => $s->catatan ?: '-',
                        ];
                        $stbDetail = [
                            'no_stb' => $s->no_stb,
                            'no_do' => $s->no_do ?: '-',
                            'no_po' => $s->no_po ?: '-',
                            'waktu_terima' => format_tanggal_id($s->tanggal_terima, true),
                            'penerima' => $s->receiver?->name ?? '-',
                            'penyalur' => $s->supplier?->nama ?? '-',
                            'penyalur_kategori' => $s->supplier?->kategori ?? '-',
                            'penyalur_pic' => $s->supplier?->pic_nama ?: '-',
                            'qc_status' => $s->qc_status,
                            'catatan' => $s->catatan ?: '-',
                            'pdf_url' => route('stb.pdf', $s),
                            'wa' => $waPayload,
                            'items' => $s->items->map(fn($it) => [
                                'nama' => $it->product?->nama ?? '-',
                                'sku' => $it->product?->sku ?? '-',
                                'satuan' => $it->product?->unit?->nama ?? '-',
                                'qty' => rtrim(rtrim(number_format($it->qty_diterima, 2, ',', '.'), '0'), ','),
                                'harga_beli' => $it->harga_beli_satuan !== null ? rupiah($it->harga_beli_satuan) : 'Opsional / -',
                                'subtotal' => $it->harga_beli_satuan !== null ? rupiah((float) $it->harga_beli_satuan * (float) $it->qty_diterima) : '-',
                                'kondisi_gas' => $it->kondisi_gas ?: '',
                                'expired_date' => $it->expired_date ? format_tanggal_id($it->expired_date) : '-',
                                'thumb' => $it->product?->thumbnail_url ?: '',
                                'is_subsidi' => (bool) ($it->product?->is_subsidi ?? false),
                            ])->values()->all(),
                            'photos' => collect($s->photos ?? [])->map(fn($ph) => asset(is_array($ph) ? ($ph['local_path'] ?? '') : $ph))->filter()->values()->all(),
                        ];
                    @endphp
                    <tr>
                        <td class="px-3 py-2.5 text-center">{{ $stbs->firstItem() + $i }}</td>
                        <td class="px-3.5 py-2.5 font-mono">
                            <div class="font-bold text-[#134E5E]">{{ $s->no_stb }}</div>
                            <div class="text-[11px] text-slate-500">DO: {{ $s->no_do ?: '-' }} | PO: {{ $s->no_po ?: '-' }}</div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div>{{ format_tanggal_id($s->tanggal_terima, true) }}</div>
                            <div class="text-[11px] text-slate-500">Oleh: {{ $s->receiver?->name }}</div>
                        </td>
                        <td class="px-3.5 py-2.5 font-semibold">{{ $s->supplier?->nama }}</td>
                        <td class="px-3.5 py-2.5 text-center">
                            <button type="button" @click='openDetail(@json($stbDetail))'
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-teal-50 hover:bg-teal-100 border border-teal-200 text-[#134E5E] text-xs font-extrabold transition cursor-pointer"
                                    title="Klik untuk melihat rincian item di modal detail">
                                <span>{{ $s->items->count() }} Item</span>
                            </button>
                            <div class="text-[10px] text-slate-400 mt-0.5">
                                Total Qty: {{ rtrim(rtrim(number_format($s->items->sum('qty_diterima'), 2, ',', '.'), '0'), ',') }}
                            </div>
                        </td>
                        <td class="px-3.5 py-2.5 text-center">
                            @if(!empty($s->photos))
                                <div class="flex justify-center gap-1">
                                    @foreach(array_slice($s->photos, 0, 3) as $ph)
                                        @php $path = is_array($ph) ? ($ph['local_path'] ?? '') : $ph; @endphp
                                        @if($path)
                                            <img src="{{ asset($path) }}" @click="window.openLightbox('{{ asset($path) }}', '{{ $s->no_stb }}')" class="w-8 h-8 rounded-lg object-cover border cursor-zoom-in">
                                        @endif
                                    @endforeach
                                    @if(count($s->photos) > 3)
                                        <span class="px-1.5 py-1 rounded bg-slate-100 text-[10px] font-bold">+{{ count($s->photos) - 3 }}</span>
                                    @endif
                                </div>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $s->qc_status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                {{ $s->qc_status === 'completed' ? 'Selesai QC' : 'Menunggu QC' }}
                            </span>
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center justify-center gap-1">
                                <button type="button" @click='openDetail(@json($stbDetail))' title="Detail STB" aria-label="Detail STB" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 transition cursor-pointer"><x-action-icon name="detail" /></button>
                                <button type="button" @click='openWaModal(@json($waPayload))' title="Kirim Resume WA" aria-label="Kirim Resume WA" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white transition cursor-pointer"><x-action-icon name="wa" /></button>
                                <a href="{{ route('stb.pdf', $s) }}" target="_blank" title="Cetak PDF A4" aria-label="Cetak PDF A4" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition"><x-action-icon name="pdf" /></a>
                                <button type="button" @click='openEdit(@json($s))' title="Edit STB" aria-label="Edit STB" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                @if($s->qc_status !== 'completed')
                                    <form action="{{ route('stb.destroy', $s) }}" method="POST" data-confirm="Hapus STB {{ $s->no_stb }}?">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Hapus STB" aria-label="Hapus STB" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada data penerimaan barang (STB).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $stbs->links('vendor.pagination.simkopdes') }}

    <!-- Modal Add / Edit STB -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-4xl w-full p-6 my-8 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Bukti & Info STB' : 'Catat Penerimaan Barang (STB)'"></h3>
                <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <form :action="actionUrl" method="POST" @submit="if (!form.supplier_id) { $event.preventDefault(); supOpen = true; return; } if (!editMode && form.items.some(i => !i.product_id)) { $event.preventDefault(); alert('Pilih Produk / Komoditas pada semua baris barang.'); }" class="mt-4 space-y-4">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">No. STB *</label>
                        <input type="text" name="no_stb" x-model="form.no_stb" :readonly="editMode" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">No. DO (Delivery Order)</label>
                        <input type="text" name="no_do" x-model="form.no_do" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">No. PO (Purchase Order)</label>
                        <input type="text" name="no_po" x-model="form.no_po" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Tanggal & Jam Terima ({{ kdkmp_tz_label() }}) *</label>
                        <input type="datetime-local" name="tanggal_terima" x-model="form.tanggal_terima" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Penyalur / Agen *</label>
                        <input type="hidden" name="supplier_id" :value="form.supplier_id">
                        <div class="relative" @click.outside="supOpen = false">
                            <button type="button" @click="supOpen = !supOpen; if(supOpen) $nextTick(() => $refs.supSearchInput?.focus())"
                                class="w-full flex items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-left hover:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                                <span class="truncate" :class="form.supplier_id ? 'text-slate-800 font-medium' : 'text-slate-400'"
                                    x-text="suppliersMap[String(form.supplier_id)] ? (suppliersMap[String(form.supplier_id)].nama + ' (' + suppliersMap[String(form.supplier_id)].kategori + ')') : '-- Cari & Pilih Penyalur / Agen --'"></span>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span x-show="form.supplier_id" @click.stop="form.supplier_id = ''; supSearch = ''; supOpen = true"
                                        class="px-1 text-slate-400 hover:text-rose-600 font-bold" title="Ganti Penyalur">×</span>
                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </div>
                            </button>

                            <div x-show="supOpen" x-cloak
                                class="absolute left-0 right-0 z-30 mt-1 rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden">
                                <div class="p-2 border-b border-slate-100 bg-slate-50">
                                    <input type="text" x-ref="supSearchInput" x-model="supSearch" @click.stop
                                        placeholder="Ketik nama penyalur, kode, kategori, atau PIC..."
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                                </div>
                                <div class="max-h-52 overflow-y-auto divide-y divide-slate-100">
                                    <template x-for="sup in filteredSuppliers()" :key="sup.id">
                                        <button type="button" @click="selectSupplier(sup)"
                                            class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2 transition-colors"
                                            :class="String(form.supplier_id) === String(sup.id) ? 'bg-teal-50 font-bold text-[#134E5E]' : 'text-slate-700'">
                                            <div class="min-w-0">
                                                <div class="truncate" x-text="sup.nama"></div>
                                                <div class="text-[10px] text-slate-400 truncate">
                                                    <span x-text="sup.kategori"></span>
                                                    <template x-if="sup.kode"><span> • <span class="font-mono" x-text="sup.kode"></span></span></template>
                                                    <template x-if="sup.pic"><span> • PIC: <span x-text="sup.pic"></span></span></template>
                                                </div>
                                            </div>
                                            <span x-show="String(form.supplier_id) === String(sup.id)" class="text-[#16A34A] font-bold shrink-0">✓</span>
                                        </button>
                                    </template>
                                    <div x-show="filteredSuppliers().length === 0" class="px-3 py-4 text-center text-xs text-slate-400">
                                        Penyalur / Agen tidak ditemukan.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Dynamic Items (on Create) -->
                <div x-show="!editMode" class="space-y-2.5 pt-2 border-t border-slate-100">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-bold text-slate-700">Daftar Barang Diterima *</label>
                        <button type="button" @click="addRow()" class="px-3 py-1 rounded-lg bg-[#134E5E]/10 text-[#134E5E] text-xs font-bold">+ Tambah Baris</button>
                    </div>

                    <template x-for="(row, rIdx) in form.items" :key="row.uid">
                        <div class="p-3 rounded-2xl border border-slate-200 bg-slate-50/70 grid sm:grid-cols-12 gap-2.5 items-end">
                            <div class="sm:col-span-4">
                                <label class="block text-[11px] font-bold mb-1">Produk / Komoditas</label>
                                <input type="hidden" :name="`items[${rIdx}][product_id]`" :value="row.product_id">
                                <div class="relative" @click.outside="row.prodOpen = false">
                                    <button type="button" @click="row.prodOpen = !row.prodOpen"
                                        class="w-full flex items-center justify-between gap-1.5 rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs text-left hover:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                                        <span class="truncate" :class="row.product_id ? 'text-slate-800 font-medium' : 'text-slate-400'"
                                            x-text="productsMap[String(row.product_id)] ? (productsMap[String(row.product_id)].nama + ' (' + productsMap[String(row.product_id)].satuan + ')') : '-- Cari & Pilih Produk --'"></span>
                                        <div class="flex items-center gap-1 shrink-0">
                                            <span x-show="row.product_id" @click.stop="row.product_id = ''; row.harga_beli_satuan = ''; row.prodSearch = ''; row.prodOpen = true"
                                                class="px-0.5 text-slate-400 hover:text-rose-600 font-bold" title="Ganti Produk">×</span>
                                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                        </div>
                                    </button>

                                    <div x-show="row.prodOpen" x-cloak
                                        class="absolute left-0 right-0 sm:min-w-[320px] z-30 mt-1 rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden">
                                        <div class="p-2 border-b border-slate-100 bg-slate-50">
                                            <input type="text" x-model="row.prodSearch" @click.stop
                                                placeholder="Ketik nama produk, SKU, barcode..."
                                                class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                                        </div>
                                        <div class="max-h-56 overflow-y-auto divide-y divide-slate-100">
                                            <template x-for="p in filteredProducts(row.prodSearch)" :key="p.id">
                                                <button type="button" @click="selectProduct(row, p)"
                                                    class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2 transition-colors"
                                                    :class="String(row.product_id) === String(p.id) ? 'bg-teal-50 font-bold text-[#134E5E]' : 'text-slate-700'">
                                                    <div class="flex items-center gap-2 min-w-0">
                                                        <template x-if="p.thumb">
                                                            <img :src="p.thumb" :alt="p.nama" class="w-7 h-7 rounded-md object-cover border border-slate-200 shrink-0">
                                                        </template>
                                                        <template x-if="!p.thumb">
                                                            <div class="w-7 h-7 rounded-md bg-slate-100 text-slate-400 flex items-center justify-center text-[9px] shrink-0">BRG</div>
                                                        </template>
                                                        <div class="min-w-0">
                                                            <div class="truncate" x-text="p.nama"></div>
                                                            <div class="text-[10px] text-slate-400 truncate">
                                                                <span class="font-mono" x-text="p.sku"></span>
                                                                • <span x-text="p.satuan"></span>
                                                                • <span x-text="p.sumber"></span>
                                                                <template x-if="p.is_subsidi">
                                                                    <span class="ml-1 px-1 py-0.5 rounded bg-green-100 text-green-800 font-bold">Subsidi</span>
                                                                </template>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <span x-show="String(row.product_id) === String(p.id)" class="text-[#16A34A] font-bold shrink-0">✓</span>
                                                </button>
                                            </template>
                                            <div x-show="filteredProducts(row.prodSearch).length === 0" class="px-3 py-4 text-center text-xs text-slate-400">
                                                Produk / Komoditas tidak ditemukan.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold mb-1">Qty</label>
                                <input type="number" step="0.01" min="0.01" :name="`items[${rIdx}][qty_diterima]`" x-model="row.qty_diterima" required class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold mb-1">Harga Beli <span class="font-normal text-slate-400">(Opsional)</span></label>
                                <input type="number" step="0.01" min="0" :name="`items[${rIdx}][harga_beli_satuan]`" x-model="row.harga_beli_satuan" placeholder="Opsional" class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs">
                            </div>
                            <div class="sm:col-span-3">
                                <template x-if="productsMap[row.product_id]?.is_gas">
                                    <div>
                                        <label class="block text-[11px] font-bold text-sky-700 mb-1">Kondisi Tabung Gas LPG *</label>
                                        <select :name="`items[${rIdx}][kondisi_gas]`" x-model="row.kondisi_gas" class="w-full rounded-xl border border-sky-300 bg-sky-50 px-2.5 py-2 text-xs font-semibold text-sky-900">
                                            <option value="Tabung Isi">Tabung Isi</option>
                                            <option value="Tabung Kosong">Tabung Kosong</option>
                                            <option value="Tabung Isi Rusak">Tabung Isi Rusak</option>
                                            <option value="Tabung Kosong Rusak">Tabung Kosong Rusak</option>
                                        </select>
                                    </div>
                                </template>
                                <template x-if="!productsMap[row.product_id]?.is_gas">
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <div x-show="!productsMap[row.product_id]?.tanpa_kadaluarsa">
                                            <label class="block text-[11px] font-bold mb-1">Expired (Ops.)</label>
                                            <input type="date" :name="`items[${rIdx}][expired_date]`" x-model="row.expired_date" class="w-full rounded-xl border border-slate-300 bg-white px-2 py-2 text-xs">
                                        </div>
                                        <div x-show="productsMap[row.product_id]?.tanpa_kadaluarsa" class="flex items-end pb-1">
                                            <span class="px-2 py-2 rounded-xl bg-slate-100 text-slate-600 text-[10px] font-semibold w-full text-center">∞ Tanpa Expired</span>
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-bold mb-1">Kode Batch</label>
                                            <input type="text" :name="`items[${rIdx}][kode_batch]`" x-model="row.kode_batch" placeholder="Auto BCH" class="w-full rounded-xl border border-slate-300 bg-white px-2 py-2 text-xs font-mono uppercase">
                                        </div>
                                    </div>
                                </template>
                            </div>
                            <div class="sm:col-span-1 text-right">
                                <button type="button" x-show="form.items.length > 1" @click="form.items.splice(rIdx, 1)" class="p-2 rounded-lg text-rose-600 hover:bg-rose-50 font-bold">✕</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div>
                    <label class="block text-xs font-bold mb-1">Catatan Penerimaan</label>
                    <textarea name="catatan" x-model="form.catatan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                </div>

                <!-- Photos max 5 with 90-deg rotation -->
                <template x-if="modalOpen">
                    <div class="pt-2 border-t border-slate-100" x-data="photoUploader({ name: 'photos', maxFiles: 5, initial: form.photos })">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-700">Foto Bukti Penerimaan STB (Maks. 5 Foto — Rotasi 90°)</label>
                            <span class="text-xs text-slate-500" x-text="`(${items.length}/5)`"></span>
                        </div>
                        <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-dashed border-[#134E5E]/50 bg-[#134E5E]/5 text-[#134E5E] text-xs font-semibold cursor-pointer">
                            <span>+ Pilih Foto Bukti</span>
                            <input type="file" accept="image/*" multiple @change="handleFiles($event)" class="hidden">
                        </label>
                        <div x-show="items.length > 0" class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 mt-3">
                            <template x-for="(item, idx) in items" :key="item.uid">
                                <div class="rounded-xl border border-slate-200 overflow-hidden bg-white">
                                    <img :src="item.previewUrl" class="aspect-square w-full object-cover">
                                    <input type="hidden" :name="`photos[${idx}][data_url]`" :value="item.data_url">
                                    <input type="hidden" :name="`photos[${idx}][local_path]`" :value="item.local_path">
                                    <input type="hidden" :name="`photos[${idx}][telegram_file_id]`" :value="item.telegram_file_id">
                                    <input type="hidden" :name="`photos[${idx}][name]`" :value="item.name">
                                    <div class="flex justify-between p-1 bg-slate-50">
                                        <div class="flex gap-1">
                                            <button type="button" @click="rotateItem(idx, -90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px]">↺90°</button>
                                            <button type="button" @click="rotateItem(idx, 90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px]">↻90°</button>
                                        </div>
                                        <button type="button" @click="removeItem(idx)" class="text-rose-600 text-xs font-bold px-1">✕</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="pt-3 flex justify-end gap-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan STB</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail STB -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-3xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="font-extrabold text-base text-[#134E5E] font-mono" x-text="detailData.no_stb"></h3>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                            :class="detailData.qc_status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'"
                            x-text="detailData.qc_status === 'completed' ? 'Selesai QC' : 'Menunggu QC'"></span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">
                        DO: <strong x-text="detailData.no_do"></strong> &bull;
                        PO: <strong x-text="detailData.no_po"></strong>
                    </p>
                </div>
                <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <div class="mt-4 space-y-4 text-xs">
                <div class="grid sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                    <div>
                        <div class="text-slate-400 text-[11px]">Waktu Terima</div>
                        <div class="font-bold text-slate-800" x-text="detailData.waktu_terima"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Petugas Penerima</div>
                        <div class="font-semibold text-slate-700" x-text="detailData.penerima"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Penyalur / Agen</div>
                        <div class="font-bold text-slate-800"><span x-text="detailData.penyalur"></span> (<span x-text="detailData.penyalur_kategori"></span>)</div>
                        <div class="text-[11px] text-slate-500">PIC: <span x-text="detailData.penyalur_pic"></span></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Catatan Penerimaan</div>
                        <div class="font-medium text-slate-700" x-text="detailData.catatan"></div>
                    </div>
                </div>

                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div class="font-bold text-slate-700 flex items-center gap-2">
                            <span>Daftar Barang Diterima</span>
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold" x-text="(detailData.items || []).length + ' item'"></span>
                        </div>
                        <input
                            type="text"
                            x-show="(detailData.items || []).length > 5"
                            x-model="detailItemSearch"
                            @input="detailPage = 1"
                            placeholder="Cari barang / SKU di STB..."
                            class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs focus:border-[#134E5E] focus:outline-none"
                        >
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="px-3 py-2 text-center w-8">No</th>
                                    <th class="px-3 py-2 text-left">Produk / Komoditas</th>
                                    <th class="px-3 py-2 text-right">Qty</th>
                                    <th class="px-3 py-2 text-right">Harga Beli</th>
                                    <th class="px-3 py-2 text-right">Subtotal</th>
                                    <th class="px-3 py-2 text-left">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in paginatedDetailItems" :key="((detailPage - 1) * Number(detailPerPage)) + idx">
                                    <tr>
                                        <td class="px-3 py-2 text-center text-slate-400" x-text="((detailPage - 1) * Number(detailPerPage)) + idx + 1"></td>
                                        <td class="px-3 py-2">
                                            <div class="flex items-center gap-2">
                                                <template x-if="it.thumb">
                                                    <img :src="it.thumb" class="w-7 h-7 rounded object-cover border shrink-0">
                                                </template>
                                                <div>
                                                    <div class="font-bold text-slate-800" x-text="it.nama"></div>
                                                    <div class="text-[10px] text-slate-400 font-mono">
                                                        <span x-text="it.sku"></span>
                                                        <template x-if="it.is_subsidi">
                                                            <span class="ml-1 px-1 py-0.5 rounded bg-green-100 text-green-800 font-sans font-bold">✓ Subsidi</span>
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2 text-right font-bold text-[#134E5E]"><span x-text="it.qty"></span> <span x-text="it.satuan"></span></td>
                                        <td class="px-3 py-2 text-right text-slate-600" x-text="it.harga_beli"></td>
                                        <td class="px-3 py-2 text-right font-semibold text-slate-800" x-text="it.subtotal"></td>
                                        <td class="px-3 py-2">
                                            <template x-if="it.kondisi_gas">
                                                <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 font-semibold text-[10px]" x-text="it.kondisi_gas"></span>
                                            </template>
                                            <template x-if="!it.kondisi_gas">
                                                <span class="text-slate-500">Exp: <span x-text="it.expired_date"></span></span>
                                            </template>
                                        </td>
                                    </tr>
                                </template>
                                <tr x-show="filteredDetailItems.length === 0">
                                    <td colspan="6" class="px-3 py-5 text-center text-slate-400">Barang tidak ditemukan.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Paginasi Daftar Barang Detail STB -->
                    <div x-show="filteredDetailItems.length > 0" class="mt-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                        <div class="flex items-center gap-2">
                            <select x-model.number="detailPerPage" @change="detailPage = 1" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold">
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="25">25</option>
                                <option value="50">50</option>
                            </select>
                            <span>
                                Menampilkan
                                <strong x-text="((detailPage - 1) * Number(detailPerPage)) + 1"></strong>–<strong x-text="Math.min(detailPage * Number(detailPerPage), filteredDetailItems.length)"></strong>
                                dari <strong x-text="filteredDetailItems.length"></strong> barang
                            </span>
                        </div>
                        <div class="flex items-center gap-1" x-show="detailTotalPages > 1">
                            <button type="button" @click="detailPage = Math.max(1, detailPage - 1)" :disabled="detailPage <= 1" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 hover:bg-slate-50 cursor-pointer">‹</button>
                            <template x-for="p in detailTotalPages" :key="p">
                                <button
                                    type="button"
                                    @click="detailPage = p"
                                    class="px-2.5 py-1 rounded-lg text-xs font-semibold transition cursor-pointer"
                                    :class="detailPage === p ? 'bg-[#134E5E] text-white' : 'border border-slate-200 text-slate-700 hover:bg-slate-50'"
                                    x-text="p"
                                ></button>
                            </template>
                            <button type="button" @click="detailPage = Math.min(detailTotalPages, detailPage + 1)" :disabled="detailPage >= detailTotalPages" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40 hover:bg-slate-50 cursor-pointer">›</button>
                        </div>
                    </div>
                </div>

                <div x-show="(detailData.photos || []).length > 0">
                    <div class="font-bold text-slate-700 mb-2">Foto Bukti Penerimaan (Klik untuk perbesar)</div>
                    <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                        <template x-for="(url, pIdx) in (detailData.photos || [])" :key="pIdx">
                            <img :src="url" @click="window.openLightbox(url, detailData.no_stb)" class="aspect-square w-full rounded-xl object-cover border border-slate-200 cursor-zoom-in">
                        </template>
                    </div>
                </div>
            </div>

            <div class="mt-5 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                <div class="flex gap-2">
                    <button type="button" @click="detailOpen=false; openWaModal(detailData.wa)" class="px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 hover:bg-emerald-600 hover:text-white text-xs font-bold transition">💬 Resume WA</button>
                    <a :href="detailData.pdf_url" target="_blank" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">🖨️ PDF A4</a>
                </div>
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Resume Chat WA -->
    <div x-show="waOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="waOpen=false" class="bg-white rounded-3xl max-w-xl w-full p-6">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]">Resume Chat WhatsApp STB</h3>
                <button type="button" @click="waOpen=false" class="text-slate-400">✕</button>
            </div>
            <div class="mt-4 space-y-3">
                <div>
                    <label class="block text-xs font-bold mb-1">Pilih Template WA</label>
                    <select x-model="selectedTemplateId" @change="renderWaPreview()" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        <template x-for="t in waTemplates" :key="t.id">
                            <option :value="t.id" x-text="t.nama"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Live Preview Pesan (Dapat Diedit)</label>
                    <textarea x-model="waPreview" rows="9" class="w-full rounded-xl border border-emerald-200 bg-emerald-50/40 p-3 text-xs font-sans leading-relaxed"></textarea>
                </div>
                <div class="flex flex-wrap justify-end gap-2 pt-2">
                    <button type="button" @click="copyWa()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">📋 Salin Teks</button>
                    <button type="button" @click="sendWa()" class="px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold">💬 Kirim via wa.me</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

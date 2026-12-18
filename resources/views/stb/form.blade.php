@extends('layouts.app')
@section('title', $mode === 'edit' ? "Edit STB {$stb->no_stb}" : 'Catat Penerimaan Barang (STB)')

@section('content')
@php
    $isEdit = $mode === 'edit' && $stb !== null;
    $isCompletedQc = $isEdit && $stb->qc_status === 'completed';
    $canEditItems = ! $isCompletedQc;

    $suppliersList = $suppliers->map(fn ($s) => [
        'id' => (string) $s->id,
        'kode' => $s->kode ?? '',
        'nama' => $s->nama,
        'kategori' => $s->kategori,
        'pic' => $s->pic_nama ?? '',
    ])->values();
    $suppliersMap = $suppliers->mapWithKeys(fn ($s) => [
        (string) $s->id => [
            'id' => (string) $s->id,
            'kode' => $s->kode ?? '',
            'nama' => $s->nama,
            'kategori' => $s->kategori,
            'pic' => $s->pic_nama ?? '',
        ],
    ]);

    $productsList = $products->map(fn ($p) => [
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
        'stok_gudang' => (float) ($p->stok_gudang ?? 0),
        'stok_jual' => (float) ($p->stok_jual ?? 0),
        'thumb' => $p->thumbnail_url,
    ])->values();
    $productsMap = $products->mapWithKeys(fn ($p) => [
        (string) $p->id => [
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
            'stok_gudang' => (float) ($p->stok_gudang ?? 0),
            'stok_jual' => (float) ($p->stok_jual ?? 0),
            'thumb' => $p->thumbnail_url,
        ],
    ]);

    $initialNoStb = old('no_stb', $isEdit ? $stb->no_stb : $nextNoStb);
    $initialNoDo = old('no_do', $isEdit ? ($stb->no_do ?? '') : '');
    $initialNoPo = old('no_po', $isEdit ? ($stb->no_po ?? '') : '');
    $initialTanggal = old('tanggal_terima', $isEdit && $stb->tanggal_terima ? $stb->tanggal_terima->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i'));
    $initialSupplierId = (string) old('supplier_id', $isEdit ? ($stb->supplier_id ?? '') : ($suppliers->first()?->id ?? ''));
    $initialCatatan = old('catatan', $isEdit ? ($baseCatatan ?? '') : '');
    $initialPhotos = $isEdit ? ($stb->photos ?? []) : [];
    $initialItems = old('items', $existingItems ?? []);
    if (empty($initialItems) && $canEditItems) {
        $initialItems = [[
            'product_id' => (string) ($products->first()?->id ?? ''),
            'qty_diterima' => 1,
            'harga_beli_satuan' => $products->first()?->harga_beli !== null ? (float) $products->first()->harga_beli : '',
            'expired_date' => '',
            'kode_batch' => '',
            'kondisi_gas' => 'Tabung Isi',
            'kondisi_item' => 'Baik',
            'catatan_konversi' => '',
            'conv_preset' => null,
        ]];
    }
@endphp

<div
    x-data="stbFullFormPage({
        isEdit: @js($isEdit),
        canEditItems: @js($canEditItems),
        actionUrl: @js($isEdit ? route('stb.update', $stb) : route('stb.store')),
        suppliersList: @js($suppliersList),
        suppliersMap: @js($suppliersMap),
        productsList: @js($productsList),
        productsMap: @js($productsMap),
        lastConversions: @js($lastConversions ?? []),
        initialForm: {
            no_stb: @js($initialNoStb),
            no_do: @js($initialNoDo),
            no_po: @js($initialNoPo),
            tanggal_terima: @js($initialTanggal),
            supplier_id: @js($initialSupplierId),
            catatan: @js($initialCatatan),
            photos: @js($initialPhotos),
            items: @js(array_values($initialItems)),
        },
        defaultProductId: @js((string) ($products->first()?->id ?? '')),
    })"
    class="max-w-6xl mx-auto space-y-5"
>
    <!-- Header Navigasi Halaman Penuh -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('stb.index') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                    <span>&larr; Kembali ke Rekap STB</span>
                </a>
                @if($isEdit)
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $isCompletedQc ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-amber-100 text-amber-800 border border-amber-200' }}">
                        {{ $isCompletedQc ? '✓ Selesai QC (Header & Foto Editable)' : '⏳ Menunggu QC (Semua Kolom Editable)' }}
                    </span>
                @else
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-teal-50 text-[#134E5E] border border-teal-200">
                        Halaman Input Penuh Anti-Tertutup
                    </span>
                @endif
            </div>
            <h1 class="text-lg sm:text-xl font-extrabold text-[#134E5E]">
                {{ $isEdit ? "Edit Surat Terima Barang (STB): {$stb->no_stb}" : 'Catat Penerimaan Barang Baru (STB)' }}
            </h1>
            <p class="text-xs text-slate-500">
                Isian lengkap dokumen DO/PO, penyalur, multi-item dengan kalkulator konversi bertingkat, serta unggah hingga 5 foto bukti penerimaan.
            </p>
        </div>

        @if($isEdit)
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('stb.pdf', $stb) }}" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-bold transition">
                    🖨️ Cetak PDF A4
                </a>
            </div>
        @endif
    </div>

    @if($errors->any())
        <div class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs text-rose-900 space-y-1 shadow-2xs">
            <div class="font-extrabold text-rose-800">⚠️ Data STB belum tersimpan. Periksa kembali isian berikut:</div>
            <ul class="list-disc pl-5 space-y-0.5 font-medium">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form x-ref="stbForm" :action="actionUrl" method="POST" @input="isDirty = true" @change="isDirty = true" @submit="handleStbFormSubmit($event)" class="space-y-5">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        @if($canEditItems)
            <!-- Papan Informasi Acuan Satuan POS & Konversi -->
            <div class="rounded-2xl border border-amber-300 bg-amber-50/90 p-4 text-xs text-amber-950 shadow-2xs">
                <div class="flex items-start gap-2.5">
                    <span class="text-lg leading-none shrink-0 mt-0.5">⚠️</span>
                    <div class="space-y-1.5">
                        <div class="font-extrabold text-amber-900">Panduan Wajib Penerimaan Barang & Acuan Satuan POS</div>
                        <ul class="space-y-1 list-disc pl-4 text-[11px] leading-relaxed text-amber-900/90">
                            <li>
                                <strong>Acuan Satuan Terkecil POS:</strong> Seluruh kuantitas akhir barang masuk <strong>wajib mengacu pada satuan jual terkecil di menu POS / Kasir</strong> (contoh: <span class="font-mono bg-amber-100 px-1 rounded">Pcs</span>, <span class="font-mono bg-amber-100 px-1 rounded">Sachet</span>, <span class="font-mono bg-amber-100 px-1 rounded">Kg</span>, <span class="font-mono bg-amber-100 px-1 rounded">Sak 5 Kg</span>, <span class="font-mono bg-amber-100 px-1 rounded">Tabung</span>).
                            </li>
                            <li>
                                <strong>Gunakan Konversi Kemasan:</strong> Jika surat jalan/faktur menggunakan satuan besar atau bertingkat (misal: <span class="font-mono bg-amber-100 px-1 rounded">1 Dus = 12 Renceng = 10 Pcs/Renceng</span>), aktifkan tombol <strong>Konversi Satuan</strong> di baris barang agar sistem menghitung otomatis ke satuan POS.
                            </li>
                            <li>
                                <strong>Cek Fisik &amp; Alur QC Droping:</strong> Pastikan jumlah fisik sesuai bersama pengirim/sopir sebelum menekan simpan. Data STB masuk ke antrean <strong>QC Droping &amp; Gudang</strong>, lalu menambah <strong>Stok Gudang</strong> setelah lolos QC dan dapat dipindahkan ke <strong>Etalase POS</strong>.
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        @else
            <div class="rounded-2xl border border-emerald-300 bg-emerald-50/90 p-4 text-xs text-emerald-950 shadow-2xs">
                <div class="font-extrabold text-emerald-900">🔒 Mode Edit Terbatas (STB Sudah Selesai QC)</div>
                <p class="mt-1 text-[11px] leading-relaxed">
                    Dokumen STB ini sudah melalui pemeriksaan <strong>QC Droping</strong> dan sudah masuk ke saldo Stok Gudang / Batch / Retur. Demi menjaga keakuratan stok, rincian barang di bawah ditampilkan sebagai referensi <em>read-only</em>, sedangkan <strong>No. DO/PO, Tanggal, Penyalur, Catatan, dan Foto Bukti</strong> tetap dapat diperbarui.
                </p>
            </div>
        @endif

        <!-- Kartu 1: Informasi Header STB -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
            <h2 class="text-sm font-extrabold text-[#134E5E] border-b border-slate-100 pb-2">
                1. Informasi Header Dokumen &amp; Penyalur
            </h2>

            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold mb-1">No. STB *</label>
                    <input type="text" name="no_stb" x-model="form.no_stb" {{ $isEdit ? 'readonly' : 'required' }}
                        class="w-full rounded-xl border border-slate-300 {{ $isEdit ? 'bg-slate-50 text-slate-600' : 'bg-white' }} px-3 py-2 text-sm font-mono uppercase">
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
                    <label class="block text-xs font-bold mb-1">Tanggal &amp; Jam Terima ({{ kdkmp_tz_label() }}) *</label>
                    <input type="datetime-local" name="tanggal_terima" x-model="form.tanggal_terima" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1">Penyalur / Agen *</label>
                    <input type="hidden" name="supplier_id" :value="form.supplier_id">
                    <div class="relative" @click.outside="supOpen = false">
                        <button type="button" @click="supOpen = !supOpen; if(supOpen) $nextTick(() => $refs.supSearchInput?.focus())"
                            class="w-full flex items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-left hover:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20 cursor-pointer">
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
                            <div class="max-h-56 overflow-y-auto divide-y divide-slate-100">
                                <template x-for="sup in filteredSuppliers()" :key="sup.id">
                                    <button type="button" @click="selectSupplier(sup)"
                                        class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2 transition-colors cursor-pointer"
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
        </div>

        <!-- Kartu 2: Daftar Barang Diterima -->
        @if($canEditItems)
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#134E5E]">2. Daftar Barang Diterima *</h2>
                        <p class="text-[11px] text-slate-500">Total <strong x-text="form.items.length"></strong> baris item akan masuk antrean QC Droping.</p>
                    </div>
                    <button type="button" @click="addRow()" class="px-3.5 py-2 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition cursor-pointer">
                        + Tambah Baris Barang
                    </button>
                </div>

                <div class="space-y-3">
                    <template x-for="(row, rIdx) in form.items" :key="row.uid">
                        <div class="p-3.5 sm:p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
                            <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200/70">
                                <span class="text-[11px] font-extrabold text-[#134E5E]">Baris #<span x-text="rIdx + 1"></span></span>
                                <button type="button" x-show="form.items.length > 1" @click="form.items.splice(rIdx, 1); isDirty = true"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white text-[11px] font-bold transition cursor-pointer">
                                    ✕ Hapus Baris
                                </button>
                            </div>

                            <div class="grid sm:grid-cols-12 gap-3 items-start">
                                <div class="sm:col-span-4">
                                    <label class="block text-[11px] font-bold mb-1">Produk / Komoditas *</label>
                                    <input type="hidden" :name="`items[${rIdx}][product_id]`" :value="row.product_id">
                                    <div class="relative" @click.outside="row.prodOpen = false">
                                        <button type="button" @click="row.prodOpen = !row.prodOpen"
                                            class="w-full flex items-center justify-between gap-1.5 rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs text-left hover:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20 cursor-pointer">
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
                                                        class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2 transition-colors cursor-pointer"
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
                                                                        <span class="ml-1 px-1 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">Subsidi</span>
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

                                <div class="sm:col-span-4">
                                    <div class="flex items-center justify-between gap-1 mb-1">
                                        <label class="block text-[11px] font-bold">Jumlah Masuk *</label>
                                        <span x-show="row.product_id" class="px-1.5 py-0.5 rounded-md bg-teal-100 text-[#134E5E] text-[10px] font-extrabold" x-text="`Satuan POS: ${posUnit(row.product_id)}`"></span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <input type="number" step="0.01" min="0.01" :name="`items[${rIdx}][qty_diterima]`" x-model="row.qty_diterima" @input="onManualQtyInput(row)" required class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-bold text-[#134E5E]">
                                        <button type="button" @click="row.convOpen = !row.convOpen"
                                            class="shrink-0 px-2.5 py-2 rounded-xl border text-[11px] font-bold transition cursor-pointer"
                                            :class="row.convOpen ? 'border-[#134E5E] bg-[#134E5E] text-white' : 'border-teal-600 bg-teal-50 text-teal-800 hover:bg-teal-100'"
                                            title="Buka Kalkulator Konversi Kemasan Bertingkat">
                                            🧮 Konversi Satuan
                                        </button>
                                    </div>
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="block text-[11px] font-bold mb-1">Harga Beli <span class="font-normal text-slate-400">(Opsional)</span></label>
                                    <input type="number" step="0.01" min="0" :name="`items[${rIdx}][harga_beli_satuan]`" x-model="row.harga_beli_satuan" placeholder="Opsional" class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs">
                                </div>

                                <div class="sm:col-span-2">
                                    <template x-if="productsMap[row.product_id]?.is_gas">
                                        <div>
                                            <label class="block text-[11px] font-bold text-sky-700 mb-1">Kondisi Gas LPG *</label>
                                            <select :name="`items[${rIdx}][kondisi_gas]`" x-model="row.kondisi_gas" class="w-full rounded-xl border border-sky-300 bg-sky-50 px-2 py-2 text-xs font-semibold text-sky-900">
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
                                                <label class="block text-[11px] font-bold mb-1">Expired</label>
                                                <input type="date" :name="`items[${rIdx}][expired_date]`" x-model="row.expired_date" class="w-full rounded-xl border border-slate-300 bg-white px-2 py-2 text-[11px]">
                                            </div>
                                            <div x-show="productsMap[row.product_id]?.tanpa_kadaluarsa" class="flex items-end pb-1">
                                                <span class="px-1.5 py-2 rounded-xl bg-slate-100 text-slate-600 text-[10px] font-semibold w-full text-center">∞ Non-Exp</span>
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-bold mb-1">Batch</label>
                                                <input type="text" :name="`items[${rIdx}][kode_batch]`" x-model="row.kode_batch" placeholder="Auto" class="w-full rounded-xl border border-slate-300 bg-white px-2 py-2 text-xs font-mono uppercase">
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Pratinjau Saldo Stok Gudang & POS + Auto-Saran Rasio Terakhir -->
                            <div x-show="row.product_id" class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-600">
                                    <span>📦</span>
                                    <span>
                                        Stok Gudang: <strong class="text-slate-800" x-text="formatNum(currentWarehouseStock(row.product_id))"></strong>
                                        → via QC menjadi
                                        <strong class="text-emerald-700" x-text="`${formatNum(projectedWarehouseStock(row))} ${posUnit(row.product_id)}`"></strong>
                                        <span class="text-slate-400 mx-1">&bull;</span>
                                        <span class="text-slate-500">Etalase POS: <strong class="text-slate-700" x-text="`${formatNum(currentPosStock(row.product_id))} ${posUnit(row.product_id)}`"></strong></span>
                                    </span>
                                </div>

                                <button type="button"
                                    x-show="getLastConversion(row.product_id)"
                                    @click="applyLastConversion(row, `conv-qty-${row.uid}`)"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 text-indigo-800 font-bold transition cursor-pointer">
                                    <span>⚡</span>
                                    <span x-text="formatSuggestionLabel(row.product_id)"></span>
                                </button>
                            </div>

                            <!-- Kalkulator Konversi Kemasan Bertingkat (2 & 3 Tingkat) -->
                            <div x-show="row.convOpen" x-cloak class="rounded-xl border border-teal-200 bg-teal-50/70 p-3 space-y-2.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 text-xs font-bold text-[#134E5E]">
                                        <span>🧮 Kalkulator Konversi Kemasan ke <span x-text="posUnit(row.product_id)"></span></span>
                                    </div>
                                    <div class="inline-flex rounded-lg bg-white border border-teal-200 p-0.5 text-[11px] font-bold">
                                        <button type="button" @click="row.convLevel = 2; recalcConversion(row)"
                                            :class="Number(row.convLevel) === 2 ? 'bg-[#134E5E] text-white' : 'text-slate-600 hover:bg-slate-50'"
                                            class="px-2.5 py-1 rounded-md transition cursor-pointer">
                                            2 Tingkat (Dus → POS)
                                        </button>
                                        <button type="button" @click="row.convLevel = 3; recalcConversion(row)"
                                            :class="Number(row.convLevel) === 3 ? 'bg-[#134E5E] text-white' : 'text-slate-600 hover:bg-slate-50'"
                                            class="px-2.5 py-1 rounded-md transition cursor-pointer">
                                            3 Tingkat (Dus → Menengah → POS)
                                        </button>
                                    </div>
                                </div>

                                <div class="grid sm:grid-cols-12 gap-2 items-end text-[11px]">
                                    <div class="sm:col-span-2">
                                        <label class="block font-bold text-slate-700 mb-1">Satuan Besar</label>
                                        <select x-model="row.convUnitBesar" @change="recalcConversion(row)" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                            <option value="Karton">Karton</option>
                                            <option value="Dus">Dus</option>
                                            <option value="Bal">Bal</option>
                                            <option value="Karung">Karung</option>
                                            <option value="Koli">Koli</option>
                                            <option value="Box">Box</option>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block font-bold text-slate-700 mb-1" x-text="`Jml ${row.convUnitBesar}`"></label>
                                        <input type="number" step="0.01" min="0" :id="`conv-qty-${row.uid}`" x-model="row.convQtyBesar" @input="recalcConversion(row)" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-bold">
                                    </div>

                                    <template x-if="Number(row.convLevel) === 3">
                                        <div class="sm:col-span-2">
                                            <label class="block font-bold text-slate-700 mb-1">Satuan Menengah</label>
                                            <select x-model="row.convUnitMenengah" @change="recalcConversion(row)" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                                <option value="Renceng">Renceng</option>
                                                <option value="Pak">Pak</option>
                                                <option value="Box">Box</option>
                                                <option value="Ikat">Ikat</option>
                                                <option value="Slop">Slop</option>
                                            </select>
                                        </div>
                                    </template>
                                    <template x-if="Number(row.convLevel) === 3">
                                        <div class="sm:col-span-2">
                                            <label class="block font-bold text-slate-700 mb-1" x-text="`Isi ${row.convUnitMenengah}/${row.convUnitBesar}`"></label>
                                            <input type="number" step="0.01" min="0" x-model="row.convIsiMenengah" @input="recalcConversion(row)" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-bold">
                                        </div>
                                    </template>

                                    <div :class="Number(row.convLevel) === 3 ? 'sm:col-span-2' : 'sm:col-span-4'">
                                        <label class="block font-bold text-slate-700 mb-1"
                                            x-text="Number(row.convLevel) === 3 ? `Isi ${posUnit(row.product_id)}/${row.convUnitMenengah}` : `Isi ${posUnit(row.product_id)}/${row.convUnitBesar}`"></label>
                                        <input type="number" step="0.01" min="0" x-model="row.convIsiKecil" @input="recalcConversion(row)" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-bold">
                                    </div>

                                    <div :class="Number(row.convLevel) === 3 ? 'sm:col-span-2' : 'sm:col-span-4'">
                                        <div class="p-2 rounded-lg bg-white border border-teal-200 text-right">
                                            <div class="text-[10px] text-slate-500">Total Masuk POS</div>
                                            <div class="text-xs font-extrabold text-[#134E5E]" x-text="`${formatNum(row.qty_diterima)} ${posUnit(row.product_id)}`"></div>
                                        </div>
                                    </div>
                                </div>

                                <template x-if="row.convOpen || row.catatan_konversi">
                                    <div>
                                        <input type="hidden" :name="`items[${rIdx}][conv_preset][level]`" :value="row.convLevel">
                                        <input type="hidden" :name="`items[${rIdx}][conv_preset][unit_besar]`" :value="row.convUnitBesar">
                                        <input type="hidden" :name="`items[${rIdx}][conv_preset][qty_besar]`" :value="row.convQtyBesar">
                                        <input type="hidden" :name="`items[${rIdx}][conv_preset][isi_menengah]`" :value="row.convIsiMenengah">
                                        <input type="hidden" :name="`items[${rIdx}][conv_preset][unit_menengah]`" :value="row.convUnitMenengah">
                                        <input type="hidden" :name="`items[${rIdx}][conv_preset][isi_kecil]`" :value="row.convIsiKecil">
                                    </div>
                                </template>
                            </div>

                            <!-- Kondisi & Jejak Catatan/Keterangan Konversi Item -->
                            <div class="grid sm:grid-cols-12 gap-2 items-end">
                                <div class="sm:col-span-3" x-show="!productsMap[row.product_id]?.is_gas">
                                    <label class="block text-[10px] font-semibold text-slate-500 mb-1">Kondisi Barang</label>
                                    <select :name="`items[${rIdx}][kondisi_item]`" x-model="row.kondisi_item" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] text-slate-700 font-semibold">
                                        <option value="Baik">Baik</option>
                                        <option value="Segel Utuh">Segel Utuh</option>
                                        <option value="Kemasan Penyok">Kemasan Penyok</option>
                                        <option value="Rusak Sebagian">Rusak Sebagian</option>
                                    </select>
                                </div>
                                <div :class="productsMap[row.product_id]?.is_gas ? 'sm:col-span-12' : 'sm:col-span-9'">
                                    <label class="block text-[10px] font-semibold text-slate-500 mb-1">Keterangan / Jejak Konversi Item (otomatis terisi dari kalkulator, opsional)</label>
                                    <input type="text" :name="`items[${rIdx}][catatan_konversi]`" x-model="row.catatan_konversi"
                                        placeholder="Contoh: Konversi: 2 Karton × 12 Renceng × 10 Pcs = 240 Pcs"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] text-slate-700">
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        @else
            <!-- Referensi Read-Only Barang (STB Selesai QC) -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-3">
                <h2 class="text-sm font-extrabold text-[#134E5E] border-b border-slate-100 pb-2">
                    2. Daftar Barang Diterima (Read-Only — Selesai QC)
                </h2>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2 text-center w-10">No</th>
                                <th class="px-3 py-2 text-left">Produk</th>
                                <th class="px-3 py-2 text-right">Qty Terima</th>
                                <th class="px-3 py-2 text-right">Qty Baik</th>
                                <th class="px-3 py-2 text-right">Qty Rusak</th>
                                <th class="px-3 py-2 text-left">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($stb->items as $idx => $it)
                                <tr>
                                    <td class="px-3 py-2 text-center text-slate-500">{{ $idx + 1 }}</td>
                                    <td class="px-3 py-2 font-semibold text-slate-800">
                                        {{ $it->product?->nama ?? '-' }}
                                        <span class="block text-[10px] font-mono text-slate-400">{{ $it->product?->sku ?? '' }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-right font-bold text-[#134E5E]">{{ number_format((float) $it->qty_diterima, 2, ',', '.') }} {{ $it->product?->unit?->nama ?? '' }}</td>
                                    <td class="px-3 py-2 text-right font-semibold text-emerald-700">{{ number_format((float) $it->qty_baik, 2, ',', '.') }}</td>
                                    <td class="px-3 py-2 text-right font-semibold text-rose-600">{{ number_format((float) $it->qty_rusak, 2, ',', '.') }}</td>
                                    <td class="px-3 py-2 text-slate-600">{{ $it->kondisi_gas ?: ($it->kode_batch ? "Batch: {$it->kode_batch}" : '-') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Kartu 3: Catatan & Foto Bukti Penerimaan -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
            <h2 class="text-sm font-extrabold text-[#134E5E] border-b border-slate-100 pb-2">
                3. Catatan &amp; Foto Bukti Penerimaan (Maks. 5 Foto)
            </h2>

            <div>
                <label class="block text-xs font-bold mb-1">Catatan Penerimaan</label>
                <textarea name="catatan" x-model="form.catatan" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" placeholder="Catatan kondisi pengiriman, nama ekspedisi/sopir, atau selisih kemasan..."></textarea>
            </div>

            <div class="pt-2 border-t border-slate-100" x-data="photoUploader({ name: 'photos', maxFiles: 5, initial: form.photos })">
                <div class="flex items-center justify-between mb-2">
                    <label class="text-xs font-bold text-slate-700">Foto Bukti Penerimaan STB (Maks. 5 Foto — Rotasi 90°)</label>
                    <span class="text-xs text-slate-500" x-text="`(${items.length}/5)`"></span>
                </div>
                <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-dashed border-[#134E5E]/50 bg-[#134E5E]/5 text-[#134E5E] text-xs font-semibold cursor-pointer hover:bg-[#134E5E]/10 transition">
                    <span>+ Pilih Foto Bukti</span>
                    <input type="file" accept="image/*" multiple @change="handleFiles($event); isDirty = true" class="hidden">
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
                                    <button type="button" @click="rotateItem(idx, -90); isDirty = true" class="px-1.5 py-0.5 rounded bg-white border text-[10px] cursor-pointer">↺90°</button>
                                    <button type="button" @click="rotateItem(idx, 90); isDirty = true" class="px-1.5 py-0.5 rounded bg-white border text-[10px] cursor-pointer">↻90°</button>
                                </div>
                                <button type="button" @click="removeItem(idx); isDirty = true" class="text-rose-600 text-xs font-bold px-1 cursor-pointer">✕</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Bar Aksi Simpan Bawah -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('stb.index') }}" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold transition">
                &larr; Kembali ke Rekap STB
            </a>
            <button type="submit" :disabled="submitting" class="px-6 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-60 text-white text-xs font-bold shadow-xs cursor-pointer transition">
                <span x-show="!submitting">{{ $isEdit ? '💾 Simpan Perubahan STB' : '💾 Simpan Penerimaan STB' }}</span>
                <span x-show="submitting" x-cloak>Menyimpan STB...</span>
            </button>
        </div>
    </form>

    <!-- Dialog Konfirmasi Akhir Sebelum Simpan STB -->
    <div x-show="confirmOpen" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto">
        <div class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full p-6 border border-slate-200 space-y-4">
            <div class="flex items-start gap-3 pb-3 border-b border-slate-100">
                <div class="w-11 h-11 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center text-xl shrink-0">⚠️</div>
                <div>
                    <h3 class="font-extrabold text-base text-slate-900">Konfirmasi Akhir Penerimaan Barang (STB)</h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        No. STB: <strong class="font-mono text-[#134E5E]" x-text="form.no_stb"></strong> &bull;
                        Penyalur: <strong x-text="suppliersMap[String(form.supplier_id)]?.nama || '-'"></strong>
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200 max-h-72">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-700">
                        <tr>
                            <th class="px-3 py-2 text-center w-8">No</th>
                            <th class="px-3 py-2 text-left">Produk</th>
                            <th class="px-3 py-2 text-left">Rincian Konversi</th>
                            <th class="px-3 py-2 text-right">Qty Masuk (POS)</th>
                            <th class="px-3 py-2 text-right">Pratinjau Stok Gudang (via QC)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(item, idx) in form.items" :key="item.uid">
                            <tr>
                                <td class="px-3 py-2 text-center text-slate-400" x-text="idx + 1"></td>
                                <td class="px-3 py-2 font-bold text-slate-800" x-text="productsMap[String(item.product_id)]?.nama || '-'"></td>
                                <td class="px-3 py-2 text-[11px] text-slate-600" x-text="item.catatan_konversi || '-'"></td>
                                <td class="px-3 py-2 text-right font-extrabold text-[#134E5E]" x-text="`${formatNum(item.qty_diterima)} ${posUnit(item.product_id)}`"></td>
                                <td class="px-3 py-2 text-right text-[11px] text-emerald-700 font-semibold"
                                    x-text="`${formatNum(currentWarehouseStock(item.product_id))} → ${formatNum(projectedWarehouseStock(item))} ${posUnit(item.product_id)} (POS: ${formatNum(currentPosStock(item.product_id))})`"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900">
                Pastikan jumlah fisik sudah sesuai bersama pengirim/sopir. Data STB yang tersimpan masuk ke antrean <strong>QC Droping &amp; Gudang</strong> untuk diverifikasi ke Stok Gudang sebelum dipindahkan ke Etalase POS.
            </div>

            <div class="flex flex-wrap justify-end gap-2 pt-2">
                <button type="button" @click="confirmOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold cursor-pointer">
                    Periksa Ulang
                </button>
                <button type="button" @click="confirmAndSubmitStb()" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer">
                    Ya, Sudah Sesuai & Simpan
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function stbFullFormPage(cfg) {
    let uidCounter = 0;

    const makeRow = (src = {}, defaultProductId = '', productsMap = {}) => {
        const pid = String(src.product_id || defaultProductId || '');
        const p = productsMap[pid];
        const preset = src.conv_preset || null;
        return {
            uid: ++uidCounter,
            product_id: pid,
            qty_diterima: src.qty_diterima ?? 1,
            harga_beli_satuan: (src.harga_beli_satuan !== undefined && src.harga_beli_satuan !== null) ? src.harga_beli_satuan : (p?.harga_beli ?? ''),
            expired_date: src.expired_date || '',
            kode_batch: src.kode_batch || '',
            kondisi_gas: src.kondisi_gas || 'Tabung Isi',
            kondisi_item: src.kondisi_item || 'Baik',
            catatan_konversi: src.catatan_konversi || '',
            prodOpen: false,
            prodSearch: '',
            convOpen: !!preset,
            convLevel: Number(preset?.level || 2) === 3 ? 3 : 2,
            convUnitBesar: preset?.unit_besar || 'Dus',
            convQtyBesar: preset?.qty_besar ?? 1,
            convUnitMenengah: preset?.unit_menengah || 'Renceng',
            convIsiMenengah: preset?.isi_menengah ?? 12,
            convIsiKecil: preset?.isi_kecil ?? 10,
        };
    };

    return {
        isEdit: !!cfg.isEdit,
        canEditItems: !!cfg.canEditItems,
        actionUrl: cfg.actionUrl,
        suppliersList: cfg.suppliersList || [],
        suppliersMap: cfg.suppliersMap || {},
        productsList: cfg.productsList || [],
        productsMap: cfg.productsMap || {},
        lastConversions: cfg.lastConversions || {},
        supOpen: false,
        supSearch: '',
        confirmOpen: false,
        submitting: false,
        isDirty: false,
        form: {
            no_stb: cfg.initialForm?.no_stb || '',
            no_do: cfg.initialForm?.no_do || '',
            no_po: cfg.initialForm?.no_po || '',
            tanggal_terima: cfg.initialForm?.tanggal_terima || '',
            supplier_id: String(cfg.initialForm?.supplier_id || ''),
            catatan: cfg.initialForm?.catatan || '',
            photos: cfg.initialForm?.photos || [],
            items: (cfg.initialForm?.items || []).map(it => makeRow(it, cfg.defaultProductId, cfg.productsMap || {})),
        },
        init() {
            try {
                const stored = JSON.parse(localStorage.getItem('kdkmp_stb_last_conversions') || '{}');
                this.lastConversions = { ...stored, ...(this.lastConversions || {}) };
            } catch (e) {}

            window.addEventListener('beforeunload', (e) => {
                if (this.isDirty && !this.submitting) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        },
        addRow() {
            this.form.items.push(makeRow({}, cfg.defaultProductId, this.productsMap));
            this.isDirty = true;
        },
        formatNum(val) {
            const num = Number(val || 0);
            if (!Number.isFinite(num)) return '0';
            return Number.isInteger(num)
                ? num.toLocaleString('id-ID')
                : num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
        },
        posUnit(productId) {
            return this.productsMap[String(productId)]?.satuan || 'Satuan POS';
        },
        currentWarehouseStock(productId) {
            return Number(this.productsMap[String(productId)]?.stok_gudang ?? 0);
        },
        projectedWarehouseStock(row) {
            const cur = this.currentWarehouseStock(row.product_id);
            const qty = Math.max(0, Number(row.qty_diterima || 0));
            return Math.round((cur + qty) * 100) / 100;
        },
        currentPosStock(productId) {
            return Number(this.productsMap[String(productId)]?.stok_jual ?? 0);
        },
        onManualQtyInput(row) {
            if (String(row.catatan_konversi || '').startsWith('Konversi:')) {
                row.catatan_konversi = '';
            }
            row.convOpen = false;
        },
        getLastConversion(productId) {
            const pid = String(productId || '');
            return pid ? (this.lastConversions[pid] || null) : null;
        },
        formatSuggestionLabel(productId) {
            const c = this.getLastConversion(productId);
            if (!c) return '';
            const pos = this.posUnit(productId);
            if (Number(c.level) === 3) {
                return `Gunakan rasio terakhir: 1 ${c.unit_besar} × ${this.formatNum(c.isi_menengah)} ${c.unit_menengah} × ${this.formatNum(c.isi_kecil)} ${pos}`;
            }
            return `Gunakan rasio terakhir: 1 ${c.unit_besar} × ${this.formatNum(c.isi_kecil)} ${pos}`;
        },
        applyLastConversion(row, focusInputId = null) {
            const c = this.getLastConversion(row.product_id);
            if (!c) return;
            row.convLevel = Number(c.level) === 3 ? 3 : 2;
            row.convUnitBesar = c.unit_besar || 'Dus';
            row.convIsiMenengah = Number(c.isi_menengah || 12);
            row.convUnitMenengah = c.unit_menengah || 'Renceng';
            row.convIsiKecil = Number(c.isi_kecil || 10);
            if (!row.convQtyBesar || Number(row.convQtyBesar) <= 0) {
                row.convQtyBesar = 1;
            }
            row.convOpen = true;
            this.recalcConversion(row);
            if (focusInputId) {
                this.$nextTick(() => document.getElementById(focusInputId)?.focus());
            }
        },
        recalcConversion(row) {
            const qtyBesar = Math.max(0, Number(row.convQtyBesar || 0));
            const isiKecil = Math.max(0, Number(row.convIsiKecil || 0));
            const pos = this.posUnit(row.product_id);
            let total = 0;
            let trace = '';

            if (Number(row.convLevel) === 3) {
                const isiMenengah = Math.max(0, Number(row.convIsiMenengah || 0));
                total = Math.round((qtyBesar * isiMenengah * isiKecil) * 100) / 100;
                trace = `Konversi: ${this.formatNum(qtyBesar)} ${row.convUnitBesar || 'Dus'} × ${this.formatNum(isiMenengah)} ${row.convUnitMenengah || 'Renceng'} × ${this.formatNum(isiKecil)} ${pos} = ${this.formatNum(total)} ${pos}`;
            } else {
                total = Math.round((qtyBesar * isiKecil) * 100) / 100;
                trace = `Konversi: ${this.formatNum(qtyBesar)} ${row.convUnitBesar || 'Dus'} × ${this.formatNum(isiKecil)} ${pos} = ${this.formatNum(total)} ${pos}`;
            }

            if (total > 0) {
                row.qty_diterima = total;
                row.catatan_konversi = trace;
            }
        },
        saveLocalConversions() {
            try {
                const merged = { ...(this.lastConversions || {}) };
                (this.form.items || []).forEach(row => {
                    if (!row.product_id || (!row.convOpen && !row.catatan_konversi)) return;
                    merged[String(row.product_id)] = Number(row.convLevel) === 3
                        ? {
                            level: 3,
                            unit_besar: row.convUnitBesar || 'Dus',
                            isi_menengah: Number(row.convIsiMenengah || 1),
                            unit_menengah: row.convUnitMenengah || 'Renceng',
                            isi_kecil: Number(row.convIsiKecil || 1),
                        }
                        : {
                            level: 2,
                            unit_besar: row.convUnitBesar || 'Dus',
                            isi_kecil: Number(row.convIsiKecil || 1),
                        };
                });
                this.lastConversions = merged;
                localStorage.setItem('kdkmp_stb_last_conversions', JSON.stringify(merged));
            } catch (e) {}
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
            this.isDirty = true;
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
            this.isDirty = true;
            if (row.convOpen) {
                this.recalcConversion(row);
            }
        },
        handleStbFormSubmit(event) {
            if (!this.form.supplier_id) {
                event.preventDefault();
                this.supOpen = true;
                window.showToast?.('warning', 'Pilih Penyalur / Agen terlebih dahulu.');
                return;
            }
            if (this.canEditItems) {
                if (!this.form.items.length || this.form.items.some(i => !i.product_id)) {
                    event.preventDefault();
                    window.showToast?.('warning', 'Pilih Produk / Komoditas pada semua baris barang.');
                    return;
                }
                if (this.form.items.some(i => !i.qty_diterima || Number(i.qty_diterima) <= 0)) {
                    event.preventDefault();
                    window.showToast?.('warning', 'Pastikan jumlah masuk seluruh barang lebih dari 0.');
                    return;
                }
                if (this.$refs.stbForm && !this.$refs.stbForm.reportValidity()) {
                    event.preventDefault();
                    return;
                }
                if (!this.confirmOpen && !this.submitting) {
                    event.preventDefault();
                    this.confirmOpen = true;
                    return;
                }
            }
            this.submitting = true;
            this.isDirty = false;
        },
        confirmAndSubmitStb() {
            this.saveLocalConversions();
            this.submitting = true;
            this.isDirty = false;
            this.confirmOpen = false;
            this.$refs.stbForm?.submit();
        },
    };
}
</script>
@endpush

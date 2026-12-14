@extends('layouts.app')
@section('title', 'Cetak Label Harga Rak A4')

@section('content')
@php
    $storageInitItems = collect($pageProductsData)->filter(fn ($item) => (int) ($selectedQuantities[$item['id']] ?? 0) > 0)
        ->mapWithKeys(fn ($item) => [
            (string) $item['id'] => array_merge($item, ['qty' => min(60, (int) ($selectedQuantities[$item['id']] ?? 0))]),
        ])
        ->all();
    $selectedAttrs = [
        'nama' => in_array('nama', $attrs, true),
        'harga' => in_array('harga', $attrs, true),
        'satuan' => in_array('satuan', $attrs, true),
        'kemasan' => in_array('kemasan', $attrs, true),
        'barcode' => in_array('barcode', $attrs, true) || in_array('qr', $attrs, true),
    ];
@endphp

<div
    x-data="{
        pageProducts: @js($pageProductsData),
        urlItems: @js($storageInitItems),
        selectedItems: {},
        attrs: @js($selectedAttrs),
        previewModalOpen: false,
        storageKey: 'kdkmp_label_rak_v1',

        init() {
            try {
                const raw = localStorage.getItem(this.storageKey);
                if (raw) {
                    const parsed = JSON.parse(raw);
                    if (parsed && typeof parsed === 'object') {
                        this.selectedItems = parsed;
                    }
                }
            } catch (e) {}

            // Jika ada parameter ?qty[...] dari URL, sinkronkan ke pilihan aktif
            if (Object.keys(this.urlItems).length > 0) {
                Object.entries(this.urlItems).forEach(([id, item]) => {
                    this.selectedItems[id] = item;
                });
            }

            // Segarkan metadata & barcode_uri produk halaman saat ini
            Object.entries(this.pageProducts).forEach(([id, p]) => {
                if (this.selectedItems[id]) {
                    const existingQty = this.selectedItems[id].qty || 0;
                    if (existingQty > 0) {
                        this.selectedItems[id] = { ...p, qty: existingQty };
                    } else {
                        delete this.selectedItems[id];
                    }
                }
            });
            this.persist();
        },
        persist() {
            try {
                localStorage.setItem(this.storageKey, JSON.stringify(this.selectedItems));
            } catch (e) {}
        },
        getQty(id) {
            return Number(this.selectedItems[String(id)]?.qty || 0);
        },
        setQty(id, qty) {
            const key = String(id);
            const cleanQty = Math.max(0, Math.min(60, parseInt(qty || 0, 10) || 0));
            const meta = this.pageProducts[key] || this.selectedItems[key];
            if (!meta) return;

            if (cleanQty <= 0) {
                delete this.selectedItems[key];
            } else {
                this.selectedItems[key] = { ...meta, qty: cleanQty };
            }
            this.selectedItems = { ...this.selectedItems };
            this.persist();
        },
        stepQty(id, delta) {
            this.setQty(id, this.getQty(id) + delta);
        },
        selectAllPage() {
            Object.entries(this.pageProducts).forEach(([id, meta]) => {
                if (!this.selectedItems[id] || this.selectedItems[id].qty <= 0) {
                    this.selectedItems[id] = { ...meta, qty: 1 };
                }
            });
            this.selectedItems = { ...this.selectedItems };
            this.persist();
        },
        clearAll() {
            this.selectedItems = {};
            this.persist();
        },
        get selectedList() {
            return Object.values(this.selectedItems).filter(it => Number(it.qty) > 0);
        },
        get selectedProductCount() {
            return this.selectedList.length;
        },
        get totalLabels() {
            return this.selectedList.reduce((acc, it) => acc + Number(it.qty || 0), 0);
        },
        get previewCards() {
            const cards = [];
            for (const item of this.selectedList) {
                const count = Math.min(60, Number(item.qty || 0));
                for (let i = 0; i < count; i++) {
                    cards.push(item);
                }
            }
            return cards;
        }
    }"
    class="space-y-5"
>
    <!-- Header & Aksi Cetak Utama -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Custom Label Harga Rak Kertas A4 (Barcode 1D)</h1>
                <p class="text-xs text-slate-500">Pilih barang di daftar (pilihan tersimpan otomatis lintas halaman), atur jumlah label, cek live preview, lalu cetak PDF kertas A4.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('master.index', ['tab' => 'produk']) }}" class="px-3.5 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-xs font-semibold text-slate-700">
                    ← Kembali ke Produk
                </a>
                <button
                    type="button"
                    @click="previewModalOpen = true"
                    :disabled="totalLabels === 0"
                    class="px-3.5 py-2 rounded-xl border border-[#134E5E] text-[#134E5E] hover:bg-teal-50 disabled:opacity-40 disabled:cursor-not-allowed text-xs font-bold cursor-pointer transition"
                >
                    👁️ Live Preview (<span x-text="totalLabels"></span> Label)
                </button>

                <form method="POST" action="{{ route('master.produk.label-rak') }}" target="_blank" class="inline">
                    @csrf
                    <input type="hidden" name="pdf" value="1">
                    <template x-if="attrs.nama"><input type="hidden" name="attrs[]" value="nama"></template>
                    <template x-if="attrs.harga"><input type="hidden" name="attrs[]" value="harga"></template>
                    <template x-if="attrs.satuan"><input type="hidden" name="attrs[]" value="satuan"></template>
                    <template x-if="attrs.kemasan"><input type="hidden" name="attrs[]" value="kemasan"></template>
                    <template x-if="attrs.barcode"><input type="hidden" name="attrs[]" value="barcode"></template>
                    <template x-for="item in selectedList" :key="'f-' + item.id">
                        <input type="hidden" :name="`qty[${item.id}]`" :value="item.qty">
                    </template>
                    <button
                        type="submit"
                        :disabled="totalLabels === 0"
                        class="px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-extrabold shadow-xs cursor-pointer transition"
                    >
                        🖨️ Cetak PDF Kertas A4 (<span x-text="totalLabels"></span>)
                    </button>
                </form>
            </div>
        </div>

        <!-- Pengaturan Atribut Label & Ringkasan Pilihan -->
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 p-4 rounded-2xl bg-slate-50 border border-slate-200">
            <div>
                <div class="text-xs font-bold text-[#134E5E] mb-2">Atribut yang Ditampilkan pada Label:</div>
                <div class="flex flex-wrap gap-3 text-xs">
                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-semibold cursor-pointer has-[:checked]:border-[#134E5E] has-[:checked]:bg-teal-50/50">
                        <input type="checkbox" x-model="attrs.nama" class="rounded border-slate-300 text-[#134E5E]">
                        <span>Nama Barang</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-semibold cursor-pointer has-[:checked]:border-[#134E5E] has-[:checked]:bg-teal-50/50">
                        <input type="checkbox" x-model="attrs.harga" class="rounded border-slate-300 text-[#134E5E]">
                        <span>Harga Jual</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-semibold cursor-pointer has-[:checked]:border-[#134E5E] has-[:checked]:bg-teal-50/50">
                        <input type="checkbox" x-model="attrs.satuan" class="rounded border-slate-300 text-[#134E5E]">
                        <span>Satuan Utama</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-semibold cursor-pointer has-[:checked]:border-[#134E5E] has-[:checked]:bg-teal-50/50">
                        <input type="checkbox" x-model="attrs.kemasan" class="rounded border-slate-300 text-[#134E5E]">
                        <span>Keterangan Kemasan</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 font-semibold cursor-pointer has-[:checked]:border-[#134E5E] has-[:checked]:bg-teal-50/50">
                        <input type="checkbox" x-model="attrs.barcode" class="rounded border-slate-300 text-[#134E5E]">
                        <span>Barcode 1D (Garis-Garis)</span>
                    </label>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <div class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 font-semibold text-slate-700">
                    Terpilih: <strong class="text-[#134E5E]" x-text="selectedProductCount"></strong> produk &bull;
                    <strong class="text-[#16A34A]" x-text="totalLabels"></strong> label
                </div>
                <button type="button" @click="selectAllPage()" class="px-3 py-2 rounded-xl bg-teal-50 hover:bg-teal-100 border border-teal-200 text-[#134E5E] font-bold cursor-pointer transition">
                    +1 Semua di Halaman Ini
                </button>
                <button type="button" @click="clearAll()" x-show="selectedProductCount > 0" class="px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 font-bold cursor-pointer transition">
                    Kosongkan Pilihan
                </button>
            </div>
        </div>

        <!-- Bar Filter & Pencarian Produk -->
        <form method="GET" action="{{ route('master.produk.label-rak') }}" class="flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[220px]">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Barang (Nama / SKU / Barcode)</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Ketik nama produk, SKU, atau nomor barcode..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Kategori</label>
                <select name="kategori" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Kategori</option>
                    @foreach($categories as $kat)
                        <option value="{{ $kat }}" @selected(request('kategori') === $kat)>{{ $kat }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Sumber Barang</label>
                <select name="sumber_barang" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Sumber</option>
                    <option value="AGRINAS" @selected(request('sumber_barang') === 'AGRINAS')>AGRINAS</option>
                    <option value="UMKM" @selected(request('sumber_barang') === 'UMKM')>UMKM</option>
                </select>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Filter</button>
            @if(request('q') || request('kategori') || request('sumber_barang'))
                <a href="{{ route('master.produk.label-rak') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
            @endif
        </form>

        <!-- Tabel Daftar Barang Lebar & Berpaginasi -->
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-center w-12">No</th>
                        <x-sort-th column="nama" label="Produk & SKU" />
                        <x-sort-th column="kategori" label="Kategori & Sumber" />
                        <th class="px-3.5 py-3 text-left w-48">Barcode 1D (Code 128)</th>
                        <x-sort-th column="harga_jual" label="Harga & Satuan" align="right" />
                        <th class="px-3.5 py-3 text-center w-64">Jumlah Label (Klik - / +)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($products as $idx => $p)
                        @php $pData = $pageProductsData[(string) $p->id] ?? null; @endphp
                        <tr class="transition" :class="getQty({{ $p->id }}) > 0 ? 'bg-emerald-50/45' : 'hover:bg-slate-50/70'">
                            <td class="px-3.5 py-2.5 text-center font-semibold text-slate-500">
                                {{ $products->firstItem() + $idx }}
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-slate-800">{{ $p->nama }}</div>
                                <div class="text-[11px] text-slate-500">
                                    SKU: <span class="font-mono">{{ $p->sku }}</span>
                                    @if($p->keterangan_kemasan)
                                        &bull; {{ $p->keterangan_kemasan }}
                                    @endif
                                </div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-semibold text-slate-700">{{ $p->kategori_display }}</div>
                                <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $p->sumber_barang === 'AGRINAS' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $p->sumber_barang }}
                                </span>
                            </td>
                            <td class="px-3.5 py-2.5">
                                @if($pData && !empty($pData['barcode_uri']))
                                    <img src="{{ $pData['barcode_uri'] }}" alt="Barcode {{ $pData['barcode_code'] }}" class="h-10 w-auto max-w-[170px] bg-white border border-slate-200 rounded px-1 py-0.5">
                                @else
                                    <span class="font-mono text-slate-500">{{ $p->barcode ?: $p->sku }}</span>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 text-right whitespace-nowrap">
                                <div class="font-extrabold text-[#134E5E]">{{ rupiah($p->harga_jual) }}</div>
                                <div class="text-[10px] text-slate-500">/ {{ $p->unit?->nama ?? '-' }}</div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button type="button" @click="stepQty({{ $p->id }}, -1)" class="w-7 h-7 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 font-bold text-slate-700 cursor-pointer">-</button>
                                    <input
                                        type="number"
                                        min="0"
                                        max="60"
                                        :value="getQty({{ $p->id }})"
                                        @input="setQty({{ $p->id }}, $event.target.value)"
                                        class="w-16 rounded-lg border border-slate-300 bg-white px-2 py-1 text-center text-xs font-extrabold text-[#134E5E]"
                                    >
                                    <button type="button" @click="stepQty({{ $p->id }}, 1)" class="w-7 h-7 rounded-lg border border-[#134E5E] bg-[#134E5E] hover:bg-[#0F3D4C] font-bold text-white cursor-pointer">+</button>
                                    <button type="button" @click="stepQty({{ $p->id }}, 5)" class="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[10px] font-bold cursor-pointer">+5</button>
                                    <button type="button" x-show="getQty({{ $p->id }}) > 0" @click="setQty({{ $p->id }}, 0)" title="Hapus pilihan produk ini" class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[10px] font-bold cursor-pointer">&times;</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">Tidak ada produk yang cocok dengan filter pencarian.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $products->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Live Preview Grid 3 Kolom (Realtime Tanpa Reload) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-[#134E5E]">Live Preview Label Harga Rak (Simulasi Grid 3 Kolom A4)</h2>
                <p class="text-[11px] text-slate-500">Perubahan jumlah label dan centang atribut langsung tampil secara real-time di bawah ini.</p>
            </div>
            <span class="px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
                Total Siap Cetak: <span x-text="totalLabels"></span> Label (<span x-text="selectedProductCount"></span> Produk)
            </span>
        </div>

        <template x-if="previewCards.length === 0">
            <div class="py-10 rounded-2xl border border-dashed border-slate-300 bg-slate-50 text-center text-xs text-slate-500">
                Belum ada label yang dipilih. Klik tombol <strong>+</strong> atau isi angka jumlah label pada tabel barang di atas.
            </div>
        </template>

        <div x-show="previewCards.length > 0" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 bg-slate-100/70 p-4 rounded-2xl border border-slate-200 max-h-[520px] overflow-y-auto">
            <template x-for="(card, ci) in previewCards.slice(0, 30)" :key="'pv-' + ci + '-' + card.id">
                <div class="bg-white border-2 border-[#134E5E] rounded-xl p-3 flex flex-col justify-between gap-2 shadow-2xs">
                    <div>
                        <div x-show="attrs.nama" class="font-extrabold text-xs text-slate-900 leading-tight" x-text="card.nama"></div>
                        <div x-show="attrs.kemasan && card.kemasan" class="text-[10px] text-slate-500 mt-0.5" x-text="card.kemasan"></div>
                        <div x-show="attrs.harga" class="mt-1.5 text-lg font-black text-[#134E5E] leading-none">
                            <span x-text="card.harga_rp"></span>
                            <span x-show="attrs.satuan && card.satuan" class="text-[10px] font-semibold text-slate-500" x-text="'/ ' + card.satuan"></span>
                        </div>
                    </div>
                    <div x-show="attrs.barcode && card.barcode_uri" class="pt-1.5 border-t border-slate-100">
                        <img :src="card.barcode_uri" :alt="'Barcode ' + card.barcode_code" class="w-full h-11 object-contain">
                    </div>
                </div>
            </template>
        </div>
        <div x-show="previewCards.length > 30" class="text-[11px] text-slate-500 text-center">
            Menampilkan 30 dari <span x-text="previewCards.length"></span> label di live preview. Semua label tetap ikut tercetak saat klik <strong>Cetak PDF Kertas A4</strong>.
        </div>
    </div>

    <!-- Modal Live Preview Cepat -->
    <div
        x-show="previewModalOpen"
        x-cloak
        @keydown.escape.window="previewModalOpen = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-4"
    >
        <div @click.outside="previewModalOpen = false" class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-4xl max-h-[88vh] flex flex-col overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <div>
                    <h3 class="text-sm font-extrabold text-[#134E5E]">Preview Cepat Label Harga Rak (<span x-text="totalLabels"></span> Label)</h3>
                    <p class="text-[11px] text-slate-500">Siap dicetak ke kertas A4 Portrait 3 kolom dengan Barcode 1D (Code 128).</p>
                </div>
                <button type="button" @click="previewModalOpen = false" class="p-1.5 rounded-lg hover:bg-slate-200 text-slate-500 font-bold cursor-pointer">&times;</button>
            </div>
            <div class="p-5 overflow-y-auto grid sm:grid-cols-2 md:grid-cols-3 gap-3 bg-slate-100">
                <template x-for="(card, mi) in previewCards" :key="'mpv-' + mi + '-' + card.id">
                    <div class="bg-white border-2 border-[#134E5E] rounded-xl p-3 flex flex-col justify-between gap-2">
                        <div>
                            <div x-show="attrs.nama" class="font-extrabold text-xs text-slate-900 leading-tight" x-text="card.nama"></div>
                            <div x-show="attrs.kemasan && card.kemasan" class="text-[10px] text-slate-500 mt-0.5" x-text="card.kemasan"></div>
                            <div x-show="attrs.harga" class="mt-1.5 text-lg font-black text-[#134E5E] leading-none">
                                <span x-text="card.harga_rp"></span>
                                <span x-show="attrs.satuan && card.satuan" class="text-[10px] font-semibold text-slate-500" x-text="'/ ' + card.satuan"></span>
                            </div>
                        </div>
                        <div x-show="attrs.barcode && card.barcode_uri" class="pt-1.5 border-t border-slate-100">
                            <img :src="card.barcode_uri" :alt="'Barcode ' + card.barcode_code" class="w-full h-11 object-contain">
                        </div>
                    </div>
                </template>
            </div>
            <div class="px-5 py-3 border-t border-slate-100 bg-white flex items-center justify-end gap-2">
                <button type="button" @click="previewModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700 cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection

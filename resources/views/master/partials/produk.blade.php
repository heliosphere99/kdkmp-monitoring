<div data-kdkmp-partial-zone="master-produk">
<div
    @kdkmp-auto-table-swapped.window="selectedIds = [];"
    x-data="{
        modalOpen: false,
        selectedIds: [],
        pageIds: @js($products->pluck('id')->map(fn($id) => (int) $id)->values()->all()),
        get allSelected() {
            return this.pageIds.length > 0 && this.pageIds.every(id => this.selectedIds.includes(id));
        },
        toggleSelectAll() {
            if (this.allSelected) {
                this.selectedIds = this.selectedIds.filter(id => !this.pageIds.includes(id));
            } else {
                this.selectedIds = Array.from(new Set([...this.selectedIds, ...this.pageIds]));
            }
        },
        submitBulkDelete() {
            if (this.selectedIds.length === 0) return;
            const runSubmit = () => this.$refs.bulkDeleteForm.submit();
            if (window.Swal) {
                Swal.fire({
                    title: `Hapus ${this.selectedIds.length} produk terpilih?`,
                    text: 'Produk yang masih terhubung dengan Penjualan POS, STB, Retur, Batch, Kartu Stok, Rak Gudang, atau Tabung Gas otomatis dilindungi & dilewati.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Hapus Terpilih',
                    cancelButtonText: 'Batal',
                }).then(res => { if (res.isConfirmed) runSubmit(); });
            } else if (confirm(`Hapus ${this.selectedIds.length} produk terpilih?`)) {
                runSubmit();
            }
        },
        stockModalOpen: false,
        stockActionUrl: '',
        stockForm: { nama: '', sku: '', satuan: '', old_jual: 0, old_gudang: 0, stok_jual: 0, stok_gudang: 0, catatan_koreksi: '' },
        catManagerOpen: false,
        catEditMode: false,
        catActionUrl: '{{ route('master.kategori-produk.store') }}',
        catForm: { id: '', nama: '', keterangan: '', sort_order: {{ ($productCategories ?? collect())->count() + 1 }}, is_active: true },
        detailOpen: false,
        detailData: {},
        scannerOpen: false,
        historyOpen: false,
        historyItems: [],
        historyTitle: '',
        historyPage: 1,
        historyPerPage: 5,
        get historyTotalPages() {
            return Math.max(1, Math.ceil(this.historyItems.length / this.historyPerPage));
        },
        get paginatedHistory() {
            const start = (this.historyPage - 1) * this.historyPerPage;
            return this.historyItems.slice(start, start + Number(this.historyPerPage));
        },
        editMode: false,
        actionUrl: '{{ route('master.produk.store') }}',
        supplierOptions: @js($suppliersForProduct ?? []),
        form: {
            id: '',
            sku: '',
            barcode: '',
            nama: '',
            sumber_barang: 'AGRINAS',
            supplier_id: '',
            supplier_label: '',
            kategori: 'Sembako',
            is_subsidi: false,
            tanpa_kadaluarsa: false,
            unit_id: '{{ $units->first()?->id ?? '' }}',
            keterangan_kemasan: '',
            isi_konversi: 1,
            satuan_kecil_info: '',
            is_gas_lpg: false,
            ukuran_gas: '3 kg',
            is_pupuk_subsidi: false,
            harga_beli: '',
            harga_jual: 0,
            stok_gudang: 0,
            stok_jual: 0,
            stok_kritis: {{ (float) kdkmp_setting('stok_kritis_default', 5) }},
            alasan_harga: '',
            catatan_stok: '',
            photos: []
        },
        openAdd() {
            this.editMode = false;
            this.actionUrl = '{{ route('master.produk.store') }}';
            this.form = {
                id: '', sku: '', barcode: '', nama: '', sumber_barang: 'AGRINAS', supplier_id: '', supplier_label: '', kategori: 'Sembako', is_subsidi: false, tanpa_kadaluarsa: false,
                unit_id: '{{ $units->first()?->id ?? '' }}', keterangan_kemasan: '',
                isi_konversi: 1, satuan_kecil_info: '', is_gas_lpg: false, ukuran_gas: '3 kg',
                is_pupuk_subsidi: false, harga_beli: '', harga_jual: 0, stok_gudang: 0, stok_jual: 0,
                stok_kritis: {{ (float) kdkmp_setting('stok_kritis_default', 5) }}, alasan_harga: '', catatan_stok: '', photos: []
            };
            this.modalOpen = true;
        },
        openStockAdjust(p) {
            this.stockActionUrl = window.appUrl(`/master/produk/${p.id}/koreksi-stok`);
            this.stockForm = {
                nama: p.nama,
                sku: p.sku,
                satuan: p.unit?.nama || '',
                old_jual: Number(p.stok_jual || 0),
                old_gudang: Number(p.stok_gudang || 0),
                stok_jual: Number(p.stok_jual || 0),
                stok_gudang: Number(p.stok_gudang || 0),
                catatan_koreksi: ''
            };
            this.stockModalOpen = true;
        },
        openAddCategory() {
            this.catEditMode = false;
            this.catActionUrl = '{{ route('master.kategori-produk.store') }}';
            this.catForm = { id: '', nama: '', keterangan: '', sort_order: {{ ($productCategories ?? collect())->count() + 1 }}, is_active: true };
        },
        openEditCategory(c) {
            this.catEditMode = true;
            this.catActionUrl = window.appUrl(`/master/kategori-produk/${c.id}`);
            this.catForm = {
                id: c.id,
                nama: c.nama || '',
                keterangan: c.keterangan || '',
                sort_order: c.sort_order ?? 0,
                is_active: !!c.is_active
            };
        },
        openEdit(p) {
            this.editMode = true;
            this.actionUrl = window.appUrl(`/master/produk/${p.id}`);
            const supOpt = p.supplier_id ? this.supplierOptions.find(s => String(s.code) === String(p.supplier_id)) : null;
            this.form = {
                id: p.id,
                sku: p.sku,
                barcode: p.barcode || '',
                nama: p.nama,
                sumber_barang: p.sumber_barang,
                supplier_id: p.supplier_id ? String(p.supplier_id) : '',
                supplier_label: p.supplier?.nama || (supOpt ? supOpt.name : ''),
                kategori: p.category?.nama || p.kategori || '{{ ($activeProductCategories ?? [])[0] ?? 'Sembako' }}',
                is_subsidi: !!p.is_subsidi,
                tanpa_kadaluarsa: !!p.tanpa_kadaluarsa,
                unit_id: p.unit_id,
                keterangan_kemasan: p.keterangan_kemasan || '',
                isi_konversi: p.isi_konversi || 1,
                satuan_kecil_info: p.satuan_kecil_info || '',
                is_gas_lpg: !!p.is_gas_lpg,
                ukuran_gas: p.ukuran_gas || '3 kg',
                is_pupuk_subsidi: !!p.is_pupuk_subsidi,
                harga_beli: p.harga_beli !== null && p.harga_beli !== '' ? p.harga_beli : '',
                harga_jual: p.harga_jual,
                stok_gudang: p.stok_gudang,
                stok_jual: p.stok_jual,
                stok_kritis: p.stok_kritis,
                alasan_harga: '',
                catatan_stok: '',
                photos: p.photos || []
            };
            this.modalOpen = true;
        },
        openDetail(d) {
            this.detailData = d;
            this.detailOpen = true;
        },
        openHistory(title, items) {
            this.historyTitle = title;
            this.historyItems = items || [];
            this.historyPage = 1;
            this.historyOpen = true;
        },
        startScanner() {
            this.scannerOpen = true;
            this.$nextTick(() => {
                if (!window.Quagga) {
                    window.showToast('error', 'Library Quagga2 tidak termuat.');
                    return;
                }
                window.Quagga.init({
                    inputStream: {
                        type: 'LiveStream',
                        target: document.getElementById('quagga-viewport'),
                        constraints: { facingMode: 'environment' }
                    },
                    decoder: { readers: ['ean_reader', 'ean_8_reader', 'code_128_reader', 'upc_reader'] }
                }, (err) => {
                    if (err) {
                        window.showToast('error', 'Kamera tidak tersedia: ' + err.message);
                        this.stopScanner();
                        return;
                    }
                    window.Quagga.start();
                });
                window.Quagga.onDetected((res) => {
                    if (res && res.codeResult && res.codeResult.code) {
                        this.form.barcode = res.codeResult.code;
                        window.showToast('success', 'Barcode terbaca: ' + res.codeResult.code);
                        this.stopScanner();
                    }
                });
            });
        },
        stopScanner() {
            try { window.Quagga && window.Quagga.stop(); } catch (e) {}
            this.scannerOpen = false;
        },
        onSupplierPicked() {
            if (!this.form.supplier_id) return;
            const sup = this.supplierOptions.find(s => String(s.code) === String(this.form.supplier_id));
            if (!sup) return;
            if (sup.is_umkm) {
                this.form.sumber_barang = 'UMKM';
            } else if (sup.kategori === 'AGRINAS') {
                this.form.sumber_barang = 'AGRINAS';
            }
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5"
>
    <!-- Header & CTA -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Daftar Produk / Komoditas</h1>
            <p class="text-xs text-slate-500">Kelola produk Agrinas & UMKM, 1 satuan utama, konversi view, foto barang (maks. 5), barcode/QR, & label rak A4.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(kdkmp_can('master', 'can_export'))
                <a href="{{ route('master.export', array_merge(['type' => 'barang'], array_filter(request()->only(['q', 'sumber_barang', 'segmen_barang', 'kategori', 'khusus']), fn($v) => $v !== null && $v !== ''))) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition">
                    📊 Export .xlsx
                </a>
            @endif
            <a href="{{ route('master.template', ['type' => 'barang']) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold transition">
                📥 Template
            </a>
            @if(kdkmp_can('master', 'can_create'))
                @if(kdkmp_ai_enabled())
                    <button type="button" @click="$dispatch('open-ai-product-scan')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-amber-500 bg-amber-50 text-amber-900 hover:bg-amber-100 text-xs font-bold transition cursor-pointer">
                        <span>📸 Scan Foto Daftar Barang POS (AI)</span>
                        <span class="px-1.5 py-0.5 rounded bg-amber-200/80 text-amber-950 font-mono text-[10px] font-bold">{{ kdkmp_ai_model() }}</span>
                    </button>
                @endif
                <button type="button" @click="$dispatch('open-excel-import-barang')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-teal-600 text-teal-800 hover:bg-teal-50 text-xs font-bold transition cursor-pointer">
                    📤 Import Excel
                </button>
            @endif
            <a href="{{ route('master.produk.label-rak') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-[#134E5E] text-[#134E5E] hover:bg-[#134E5E]/5 text-xs font-bold transition">
                🏷️ Cetak Label Rak A4
            </a>
            <button type="button" @click="openAddCategory(); catManagerOpen = true" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-indigo-600 text-indigo-700 hover:bg-indigo-50 text-xs font-bold transition cursor-pointer">
                🗂️ Kelola Kategori ({{ ($productCategories ?? collect())->count() }})
            </button>
            @if(kdkmp_can('master', 'can_create'))
                <button type="button" @click="openAdd()" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer">
                    + Tambah Produk
                </button>
            @endif
        </div>
    </div>

    <!-- Search & Filter Bar -->
    <form method="GET" action="{{ route('master.index') }}" class="grid sm:grid-cols-5 gap-3 mb-4">
        <input type="hidden" name="tab" value="produk">
        <div class="sm:col-span-2 relative">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari SKU, Barcode, atau Nama Produk..." class="w-full rounded-xl border border-slate-200 pl-3.5 pr-10 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
            <button type="submit" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-[#134E5E]">🔍</button>
        </div>
        <select name="segmen_barang" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold focus:border-[#134E5E]">
            <option value="">Semua Segmen Barang</option>
            @foreach(\App\Models\Product::SEGMENTS as $segK => $segL)
                <option value="{{ $segK }}" @selected(request('segmen_barang') === $segK)>{{ $segL }}</option>
            @endforeach
        </select>
        <select name="sumber_barang" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#134E5E]">
            <option value="">Semua Sumber Barang</option>
            <option value="AGRINAS" @selected(request('sumber_barang') === 'AGRINAS')>AGRINAS / Subsidi</option>
            <option value="UMKM" @selected(request('sumber_barang') === 'UMKM')>UMKM Mitra</option>
        </select>
        <select name="kategori" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#134E5E]">
            <option value="">Semua Jenis/Kategori</option>
            @foreach($filterProductCategories ?? \App\Models\Product::categoryNames(false) as $cat)
                <option value="{{ $cat }}" @selected(request('kategori') === $cat)>{{ $cat }}</option>
            @endforeach
        </select>
        <select name="khusus" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#134E5E]">
            <option value="">Semua Kategori Khusus</option>
            <option value="subsidi" @selected(request('khusus') === 'subsidi')>Barang Bersubsidi</option>
            <option value="non_expired" @selected(request('khusus') === 'non_expired')>Tanpa Kedaluwarsa (Non-Expired)</option>
            <option value="gas" @selected(request('khusus') === 'gas')>Produk Gas LPG</option>
            <option value="pupuk" @selected(request('khusus') === 'pupuk')>Pupuk Bersubsidi</option>
            <option value="kritis" @selected(request('khusus') === 'kritis')>Stok Kritis / Menipis</option>
        </select>
        <select name="supplier_id" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#134E5E]">
            <option value="">Semua Penyalur / Mitra</option>
            @foreach($suppliersForProduct ?? [] as $spOpt)
                <option value="{{ $spOpt['code'] }}" @selected((string) request('supplier_id') === (string) $spOpt['code'])>{{ $spOpt['name'] }}</option>
            @endforeach
        </select>
    </form>

    <!-- Bulk Delete Report & Action Bar -->
    @if(session('bulk_delete_report.module') === 'produk')
        @php $rep = session('bulk_delete_report'); @endphp
        <div class="mb-4 rounded-xl border {{ ($rep['skipped_count'] ?? 0) > 0 ? 'border-amber-300 bg-amber-50/90 text-amber-950' : 'border-emerald-300 bg-emerald-50 text-emerald-950' }} p-3.5 text-xs space-y-1.5">
            <div class="font-extrabold">
                Ringkasan Hapus Massal Produk: {{ $rep['deleted_count'] ?? 0 }} berhasil dihapus, {{ $rep['skipped_count'] ?? 0 }} dilewati (dilindungi).
            </div>
            @if(!empty($rep['skipped']))
                <ul class="list-disc pl-5 space-y-0.5 text-[11px] font-medium">
                    @foreach($rep['skipped'] as $skipReason)
                        <li>{{ $skipReason }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if(kdkmp_can('master', 'can_delete'))
        <form x-ref="bulkDeleteForm" action="{{ route('master.produk.bulk-destroy') }}" method="POST" class="hidden">
            @csrf
            <template x-for="id in selectedIds" :key="'bulk-p-' + id">
                <input type="hidden" name="ids[]" :value="id">
            </template>
        </form>
        <div x-show="selectedIds.length > 0" x-cloak class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs">
            <div class="font-bold text-rose-900">
                <span x-text="selectedIds.length"></span> produk dipilih
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="selectedIds = []" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 font-semibold cursor-pointer">
                    Batal Pilih
                </button>
                <button type="button" @click="submitBulkDelete()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold shadow-xs cursor-pointer">
                    🗑️ Hapus Terpilih (<span x-text="selectedIds.length"></span>)
                </button>
            </div>
        </div>
    @endif

    <!-- Data Table -->
    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    @if(kdkmp_can('master', 'can_delete'))
                        <th class="px-3 py-3 text-center w-9">
                            <input type="checkbox" :checked="allSelected" @change="toggleSelectAll()" title="Pilih Semua" aria-label="Pilih Semua Produk" class="rounded border-slate-300 text-[#134E5E] focus:ring-[#134E5E] cursor-pointer">
                        </th>
                    @endif
                    <th class="px-3 py-3 text-center w-10">No</th>
                    <th class="px-3 py-3 text-center">Foto</th>
                    <x-sort-th column="sku" label="SKU / Kode" />
                    <x-sort-th column="is_subsidi" label="Sumber" />
                    <x-sort-th column="nama" label="Nama Produk & Kemasan" />
                    <th class="px-3.5 py-3 text-left">Satuan & Konversi</th>
                    <x-sort-th column="harga_jual" label="Harga Jual" />
                    <x-sort-th column="stok_jual" label="Stok (Jual / Gudang)" />
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($products as $i => $p)
                    @php
                        $isKritis = (float) $p->stok_jual <= (float) $p->stok_kritis;
                        $thumb = $p->thumbnail_url;
                        $historyRows = $p->priceHistories->map(fn($h) => [
                            'tgl' => format_tanggal_id($h->created_at, true),
                            'beli_lama' => $h->harga_beli_lama !== null ? rupiah($h->harga_beli_lama) : '-',
                            'beli_baru' => $h->harga_beli_baru !== null ? rupiah($h->harga_beli_baru) : '-',
                            'jual_lama' => rupiah($h->harga_jual_lama),
                            'jual_baru' => rupiah($h->harga_jual_baru),
                            'user' => $h->user?->name ?? '-',
                            'catatan' => $h->catatan,
                        ])->values();
                        $pDetail = [
                            'nama' => $p->nama,
                            'sku' => $p->sku,
                            'barcode' => $p->barcode ?: '-',
                            'qr_payload' => $p->qr_payload ?: "KDKMP|{$p->sku}",
                            'sumber_barang' => $p->sumber_barang,
                            'supplier_nama' => $p->supplier?->nama ?: '-',
                            'is_subsidi' => (bool) $p->is_subsidi,
                            'is_gas_lpg' => (bool) $p->is_gas_lpg,
                            'ukuran_gas' => $p->ukuran_gas ?: '-',
                            'is_pupuk_subsidi' => (bool) $p->is_pupuk_subsidi,
                            'satuan' => $p->unit?->nama ?? '-',
                            'keterangan_kemasan' => $p->keterangan_kemasan ?: '-',
                            'isi_konversi' => (float) $p->isi_konversi > 1 ? (rtrim(rtrim(number_format($p->isi_konversi, 2, ',', '.'), '0'), ',') . ' ' . ($p->satuan_kecil_info ?: '')) : '-',
                            'ekuivalen_stok' => ((float) $p->isi_konversi > 1 && $p->satuan_kecil_info) ? (number_format($p->ekuivalen_stok_jual, 0, ',', '.') . ' ' . $p->satuan_kecil_info) : '-',
                            'harga_beli' => ($p->harga_beli !== null && (float) $p->harga_beli > 0) ? rupiah($p->harga_beli) : 'Opsional / Tidak Diisi',
                            'harga_jual' => rupiah($p->harga_jual),
                            'stok_jual' => rtrim(rtrim(number_format($p->stok_jual, 2, ',', '.'), '0'), ','),
                            'stok_gudang' => rtrim(rtrim(number_format($p->stok_gudang, 2, ',', '.'), '0'), ','),
                            'stok_kritis' => rtrim(rtrim(number_format($p->stok_kritis, 2, ',', '.'), '0'), ','),
                            'is_kritis' => $isKritis,
                            'thumb' => $thumb ?: '',
                            'history' => $historyRows,
                        ];
                    @endphp
                    <tr>
                        @if(kdkmp_can('master', 'can_delete'))
                            <td class="px-3 py-2.5 text-center">
                                <input type="checkbox" :value="{{ (int) $p->id }}" x-model.number="selectedIds" aria-label="Pilih produk {{ $p->nama }}" class="rounded border-slate-300 text-[#134E5E] focus:ring-[#134E5E] cursor-pointer">
                            </td>
                        @endif
                        <td class="px-3 py-2.5 text-center text-slate-500">{{ $products->firstItem() + $i }}</td>
                        <td class="px-3 py-2.5 text-center">
                            @if($thumb)
                                <img src="{{ $thumb }}" alt="{{ $p->nama }}" @click="window.openLightbox('{{ $thumb }}', '{{ $p->nama }}')" class="w-10 h-10 rounded-lg object-cover mx-auto border border-slate-200 cursor-zoom-in">
                            @else
                                <div class="w-10 h-10 rounded-lg bg-slate-100 text-slate-400 flex items-center justify-center mx-auto text-[10px]">No Foto</div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5 font-mono">
                            <div class="font-bold text-slate-800">{{ $p->sku }}</div>
                            @if($p->barcode)
                                <div class="text-[10px] text-slate-500">Bar: {{ $p->barcode }}</div>
                            @else
                                <span class="inline-block px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px]">Auto QR</span>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5">
                            @if($p->is_subsidi)
                                <span class="inline-block px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-extrabold">Subsidi</span>
                            @else
                                <span class="inline-block px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-bold">Non Subsidi</span>
                            @endif
                            @if($p->tanpa_kadaluarsa)
                                <div class="mt-1 inline-block px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-300 text-[10px] font-semibold">∞ Tanpa Expired</div>
                            @endif
                            @if($p->is_gas_lpg)
                                <div class="mt-1 inline-block px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 text-[10px] font-semibold">LPG {{ $p->ukuran_gas }}</div>
                            @endif
                            @if($p->is_pupuk_subsidi)
                                <div class="mt-1 inline-block px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">Pupuk Subsidi</div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-bold text-slate-800">{{ $p->nama }}</div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-1">
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $p->sumber_barang === 'AGRINAS' ? 'bg-teal-50 text-[#134E5E] border border-teal-200' : 'bg-indigo-50 text-indigo-800 border border-indigo-200' }}">
                                    {{ $p->sumber_barang }}
                                </span>
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-semibold">{{ $p->kategori_display }}</span>
                            </div>
                            @if($p->supplier)
                                <div class="text-[10px] font-semibold text-indigo-700 mt-0.5">
                                    Penyalur: {{ $p->supplier->nama }}
                                    @if($p->supplier->umkm)
                                        <span class="px-1 rounded bg-indigo-50 border border-indigo-200">UMKM</span>
                                    @endif
                                </div>
                            @endif
                            @if($p->keterangan_kemasan)
                                <div class="text-[11px] text-slate-500">{{ $p->keterangan_kemasan }}</div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5">
                            <span class="font-semibold text-slate-700">{{ $p->unit?->nama ?? '-' }}</span>
                            @if((float) $p->isi_konversi > 1 && $p->satuan_kecil_info)
                                <div class="text-[10px] text-emerald-700 font-medium">
                                    ≈ {{ number_format($p->ekuivalen_stok_jual, 0, ',', '.') }} {{ $p->satuan_kecil_info }}
                                </div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-bold text-[#134E5E]">{{ rupiah($p->harga_jual) }}</div>
                            @if($p->harga_beli !== null && (float) $p->harga_beli > 0)
                                <div class="text-[11px] text-slate-500">Beli: {{ rupiah($p->harga_beli) }}</div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="flex items-center gap-1.5">
                                <span class="font-bold {{ $isKritis ? 'text-rose-600' : 'text-slate-800' }}">
                                    {{ rtrim(rtrim(number_format($p->stok_jual, 2, ',', '.'), '0'), ',') }}
                                </span>
                                <span class="text-slate-400">/</span>
                                <span class="text-slate-600">{{ rtrim(rtrim(number_format($p->stok_gudang, 2, ',', '.'), '0'), ',') }}</span>
                            </div>
                            @if((float) $p->stok_jual < 0)
                                <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 border border-rose-300 text-[10px] font-extrabold">Stok Minus</span>
                            @elseif($isKritis)
                                <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-rose-50 text-rose-600 text-[10px] font-bold">Stok Kritis</span>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center justify-center gap-1">
                                <button
                                    type="button"
                                    @click='openDetail(@json($pDetail))'
                                    title="Detail Barang"
                                    aria-label="Detail Barang"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 transition cursor-pointer"
                                ><x-action-icon name="detail" /></button>
                                @if(kdkmp_can('master', 'can_edit'))
                                    <button type="button" @click='openStockAdjust(@json($p))' title="Koreksi Stok &amp; Catatan" aria-label="Koreksi Stok" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-amber-50 hover:bg-amber-500 text-amber-800 hover:text-white border border-amber-200 transition cursor-pointer text-xs font-bold">⚖️</button>
                                    <button type="button" @click='openEdit(@json($p))' title="Edit Barang" aria-label="Edit Barang" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                @endif
                                <x-action-menu width="w-48">
                                    <button
                                        type="button"
                                        @click='openHistory(@json($p->nama), @json($historyRows))'
                                        class="w-full px-3 py-2 flex items-center gap-2 hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer"
                                    >
                                        <span>📈</span> Riwayat Harga
                                    </button>
                                    @if(kdkmp_can('master', 'can_delete'))
                                        <div class="my-1 border-t border-slate-100"></div>
                                        <form action="{{ route('master.produk.destroy', $p) }}" method="POST" data-confirm="Hapus produk {{ $p->nama }}?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="w-full px-3 py-2 flex items-center gap-2 hover:bg-rose-50 text-rose-600 font-semibold cursor-pointer">
                                                <span>🗑️</span> Hapus Barang
                                            </button>
                                        </form>
                                    @endif
                                </x-action-menu>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ kdkmp_can('master', 'can_delete') ? 10 : 9 }}" class="py-10 text-center text-slate-400">Belum ada data produk.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $products->links('vendor.pagination.simkopdes') }}

    <!-- Modal Add / Edit Product -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs overflow-y-auto">
        <div @click.outside="modalOpen = false" class="bg-white rounded-3xl shadow-2xl max-w-3xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="text-base font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Produk / Komoditas' : 'Tambah Produk Baru'"></h3>
                <button type="button" @click="modalOpen = false" class="text-slate-400 hover:text-slate-700 p-1">✕</button>
            </div>

            <form :action="actionUrl" method="POST" class="mt-4 space-y-4">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">SKU / Kode Produk *</label>
                        <input type="text" name="sku" x-model="form.sku" required placeholder="AGR-SPHP-5KG" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Barcode Pabrik (Opsional — Auto QR jika kosong)</label>
                        <div class="flex gap-2">
                            <input type="text" name="barcode" x-model="form.barcode" placeholder="Scan atau ketik barcode" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <button type="button" @click="startScanner()" class="px-3 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-semibold hover:bg-[#0F3D4C]">📷 Scan</button>
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1">Nama Produk *</label>
                        <input type="text" name="nama" x-model="form.nama" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Sumber Barang *</label>
                        <select name="sumber_barang" x-model="form.sumber_barang" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="AGRINAS">AGRINAS / Komoditas Subsidi</option>
                            <option value="UMKM">UMKM / Non-POS</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Penyalur / Pemasok UMKM (Select2)</label>
                        <x-select2-wilayah
                            codeModel="form.supplier_id"
                            nameModel="form.supplier_label"
                            codeInput="supplier_id"
                            nameInput=""
                            optionsExpr="supplierOptions"
                            placeholder="-- Cari & Pilih Penyalur / UMKM --"
                            onChange="onSupplierPicked()"
                        />
                    </div>
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <label class="block text-xs font-bold text-slate-700">Jenis / Kategori Barang</label>
                            <button type="button" @click="modalOpen = false; openAddCategory(); catManagerOpen = true" class="text-[11px] font-bold text-indigo-700 hover:underline cursor-pointer">+ Kelola Kategori</button>
                        </div>
                        <select name="kategori" x-model="form.kategori" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @foreach($activeProductCategories ?? \App\Models\Product::categoryNames(true) as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                            @foreach(collect($filterProductCategories ?? [])->diff($activeProductCategories ?? []) as $inactiveCat)
                                <option value="{{ $inactiveCat }}">{{ $inactiveCat }} (Nonaktif)</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">1 Satuan Utama (1:1 POS Agrinas) *</label>
                        <select name="unit_id" x-model="form.unit_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @foreach($units as $u)
                                <option value="{{ $u->id }}">{{ $u->nama }} ({{ $u->kode }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Keterangan Kemasan</label>
                        <input type="text" name="keterangan_kemasan" x-model="form.keterangan_kemasan" placeholder="Contoh: 1 Sak = 50 Kg" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Isi Konversi (View)</label>
                            <input type="number" step="0.01" min="0.01" name="isi_konversi" x-model="form.isi_konversi" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Satuan Kecil Info</label>
                            <input type="text" name="satuan_kecil_info" x-model="form.satuan_kecil_info" placeholder="Kg / Pcs / Liter" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                    </div>

                    <!-- Read-Only Conversion Calculator Preview -->
                    <div class="sm:col-span-2 p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 text-xs text-emerald-800 flex items-center justify-between">
                        <span>Kalkulator Konversi Tampilan (Read-Only):</span>
                        <strong x-text="`1 Satuan Utama = ${form.isi_konversi || 1} ${form.satuan_kecil_info || 'unit'} | Ekuivalen Stok Jual: ${((form.stok_jual || 0) * (form.isi_konversi || 1)).toLocaleString('id-ID')} ${form.satuan_kecil_info || ''}`"></strong>
                    </div>

                    <!-- Special Product Flags -->
                    <div class="sm:col-span-2 flex flex-wrap items-center gap-6 p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-emerald-800 cursor-pointer">
                            <input type="checkbox" name="is_subsidi" value="1" x-model="form.is_subsidi" class="rounded border-emerald-400 text-[#16A34A] focus:ring-[#16A34A]">
                            <span>Barang Bersubsidi</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            <input type="checkbox" name="tanpa_kadaluarsa" value="1" x-model="form.tanpa_kadaluarsa" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Tanpa Kedaluwarsa (Non-Expired)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            <input type="checkbox" name="is_gas_lpg" value="1" x-model="form.is_gas_lpg" @change="if(form.is_gas_lpg) form.tanpa_kadaluarsa = true" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Produk Gas LPG</span>
                        </label>
                        <div x-show="form.is_gas_lpg" class="flex items-center gap-2">
                            <span class="text-xs text-slate-500">Ukuran Tabung:</span>
                            <select name="ukuran_gas" x-model="form.ukuran_gas" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs">
                                <option value="3 kg">3 kg</option>
                                <option value="5,5 kg">5,5 kg</option>
                                <option value="12 kg">12 kg</option>
                                <option value="50 kg">50 kg</option>
                            </select>
                        </div>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            <input type="checkbox" name="is_pupuk_subsidi" value="1" x-model="form.is_pupuk_subsidi" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Pupuk Bersubsidi (e-RDKK)</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Harga Beli (Rp) <span class="font-normal text-slate-400">(Opsional)</span></label>
                        <input type="number" step="0.01" min="0" name="harga_beli" x-model="form.harga_beli" placeholder="Kosongkan jika tidak diisi" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Harga Jual (Rp) *</label>
                        <input type="number" step="0.01" min="0" name="harga_jual" x-model="form.harga_jual" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>

                    <div class="sm:col-span-2 grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Stok Gudang</label>
                            <input type="number" step="0.01" name="stok_gudang" x-model="form.stok_gudang" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Stok Jual (Display)</label>
                            <input type="number" step="0.01" name="stok_jual" x-model="form.stok_jual" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Batas Stok Kritis</label>
                            <input type="number" step="0.01" min="0" name="stok_kritis" x-model="form.stok_kritis" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div x-show="editMode" class="sm:col-span-2 grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Perubahan Harga (Opsional)</label>
                            <input type="text" name="alasan_harga" x-model="form.alasan_harga" placeholder="Misal: Penyesuaian HET terbaru" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Koreksi Stok (Opsional)</label>
                            <input type="text" name="catatan_stok" x-model="form.catatan_stok" placeholder="Misal: Samakan dengan stok real POS Agrinas" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                    </div>
                </div>

                <!-- Photo Uploader: 1 foto barang maks. 500 KB, simpan di hosting lokal -->
                <template x-if="modalOpen">
                    <div class="pt-2 border-t border-slate-100" x-data="photoUploader({ name: 'photos', maxFiles: 1, maxKb: 500, initial: form.photos })">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <label class="text-xs font-bold text-slate-700">Foto Barang (1 Foto, Rekomendasi 800 × 600 px [4:3] atau 800 × 800 px [1:1], Maks. 500 KB — Hosting)</label>
                            <span class="text-xs text-slate-500" x-text="`(${items.length}/1)`"></span>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-dashed border-[#134E5E]/50 bg-[#134E5E]/5 text-[#134E5E] text-xs font-semibold cursor-pointer" :class="{'opacity-50 pointer-events-none': items.length >= 1}">
                                <span>+ Pilih Foto Barang</span>
                                <input type="file" accept="image/*" @change="handleFiles($event)" class="hidden" :disabled="items.length >= 1">
                            </label>
                            <span class="text-[11px] text-slate-500">Otomatis dikompresi &le; 500 KB, mendukung rotasi 90°.</span>
                        </div>
                        <div x-show="items.length > 0" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mt-3">
                            <template x-for="(item, idx) in items" :key="item.uid">
                                <div class="rounded-xl border border-slate-200 overflow-hidden bg-white">
                                    <img :src="item.previewUrl" @click="window.openLightbox(item.previewUrl, item.name)" class="aspect-square w-full object-cover cursor-zoom-in">
                                    <input type="hidden" :name="`photos[${idx}][data_url]`" :value="item.data_url">
                                    <input type="hidden" :name="`photos[${idx}][local_path]`" :value="item.local_path">
                                    <input type="hidden" :name="`photos[${idx}][telegram_file_id]`" :value="item.telegram_file_id">
                                    <input type="hidden" :name="`photos[${idx}][name]`" :value="item.name">
                                    <div class="flex items-center justify-between p-1 bg-slate-50">
                                        <div class="flex gap-1">
                                            <button type="button" @click="rotateItem(idx, -90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px] font-bold">↺90°</button>
                                            <button type="button" @click="rotateItem(idx, 90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px] font-bold">↻90°</button>
                                        </div>
                                        <button type="button" @click="removeItem(idx)" class="text-rose-600 text-xs font-bold px-1">✕</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="pt-4 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold">Simpan Produk</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Koreksi Stok & Catatan (Penyelarasan POS / Fisik Real) -->
    <div x-show="stockModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="stockModalOpen = false" class="bg-white rounded-3xl max-w-lg w-full p-6 my-8 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]">⚖️ Koreksi Stok &amp; Catatan Audit</h3>
                    <p class="text-xs text-slate-500 mt-0.5"><strong x-text="stockForm.nama"></strong> (<span class="font-mono" x-text="stockForm.sku"></span>)</p>
                </div>
                <button type="button" @click="stockModalOpen = false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>

            <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-[11px] text-amber-900">
                Gunakan form ini untuk menyamakan saldo stok webapp dengan stok aplikasi <strong>POS Agrinas</strong> atau hasil <strong>hitung fisik real</strong> gerai, lengkap dengan catatan alasannya untuk Riwayat Barang.
            </div>

            <form :action="stockActionUrl" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[11px] text-slate-500 font-semibold">Stok Jual Saat Ini</div>
                        <div class="text-base font-extrabold mt-0.5" :class="stockForm.old_jual < 0 ? 'text-rose-600' : 'text-slate-800'" x-text="stockForm.old_jual + ' ' + stockForm.satuan"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[11px] text-slate-500 font-semibold">Stok Gudang Saat Ini</div>
                        <div class="text-base font-extrabold mt-0.5 text-slate-800" x-text="stockForm.old_gudang + ' ' + stockForm.satuan"></div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Stok Jual Real Baru *</label>
                        <input type="number" step="0.01" name="stok_jual" x-model.number="stockForm.stok_jual" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold">
                        <div class="text-[10px] font-semibold mt-0.5" :class="(Number(stockForm.stok_jual) - Number(stockForm.old_jual)) >= 0 ? 'text-emerald-700' : 'text-rose-600'"
                             x-text="'Selisih: ' + ((Number(stockForm.stok_jual) - Number(stockForm.old_jual)) >= 0 ? '+' : '') + (Number(stockForm.stok_jual) - Number(stockForm.old_jual)).toFixed(2).replace(/\.00$/, '')"></div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Stok Gudang Real Baru</label>
                        <input type="number" step="0.01" name="stok_gudang" x-model.number="stockForm.stok_gudang" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold">
                        <div class="text-[10px] font-semibold mt-0.5" :class="(Number(stockForm.stok_gudang) - Number(stockForm.old_gudang)) >= 0 ? 'text-emerald-700' : 'text-rose-600'"
                             x-text="'Selisih: ' + ((Number(stockForm.stok_gudang) - Number(stockForm.old_gudang)) >= 0 ? '+' : '') + (Number(stockForm.stok_gudang) - Number(stockForm.old_gudang)).toFixed(2).replace(/\.00$/, '')"></div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Catatan / Alasan Koreksi *</label>
                    <textarea name="catatan_koreksi" x-model="stockForm.catatan_koreksi" rows="2" required placeholder="Misal: Penyesuaian stok real fisik & POS Agrinas setelah input STB susulan..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                </div>

                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="stockModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">Simpan Koreksi &amp; Catatan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail Produk / Barang -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen = false" class="bg-white rounded-3xl max-w-xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]">Detail Produk / Barang</h3>
                    <p class="text-xs text-slate-500" x-text="detailData.sku"></p>
                </div>
                <button type="button" @click="detailOpen = false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <div class="mt-4 space-y-4 text-xs">
                <div class="flex items-start gap-4">
                    <template x-if="detailData.thumb">
                        <img :src="detailData.thumb" @click="window.openLightbox(detailData.thumb, detailData.nama)" class="w-24 h-24 rounded-2xl object-cover border border-slate-200 cursor-zoom-in shrink-0">
                    </template>
                    <template x-if="!detailData.thumb">
                        <div class="w-24 h-24 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center text-[11px] shrink-0">Tanpa Foto</div>
                    </template>
                    <div class="min-w-0 space-y-1.5">
                        <div class="text-base font-extrabold text-slate-800" x-text="detailData.nama"></div>
                        <div class="flex flex-wrap gap-1.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                :class="detailData.sumber_barang === 'AGRINAS' ? 'bg-teal-50 text-[#134E5E]' : 'bg-amber-50 text-amber-700'"
                                x-text="detailData.sumber_barang"></span>
                            <span x-show="detailData.is_subsidi" class="px-2 py-0.5 rounded bg-green-100 text-green-800 border border-green-300 text-[10px] font-bold">✓ Barang Bersubsidi</span>
                            <span x-show="detailData.is_gas_lpg" class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 text-[10px] font-semibold" x-text="'Gas LPG ' + detailData.ukuran_gas"></span>
                            <span x-show="detailData.is_pupuk_subsidi" class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">Pupuk e-RDKK</span>
                            <span x-show="detailData.is_kritis" class="px-2 py-0.5 rounded bg-rose-50 text-rose-600 text-[10px] font-bold">Stok Kritis</span>
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono">
                            Barcode: <strong class="text-slate-700" x-text="detailData.barcode"></strong> &bull;
                            QR: <strong class="text-slate-700" x-text="detailData.qr_payload"></strong>
                        </div>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                    <div>
                        <div class="text-slate-400 text-[11px]">Penyalur / Pemasok</div>
                        <div class="font-bold text-indigo-700" x-text="detailData.supplier_nama || '-'"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Satuan Utama</div>
                        <div class="font-bold text-slate-800" x-text="detailData.satuan"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Keterangan Kemasan</div>
                        <div class="font-semibold text-slate-700" x-text="detailData.keterangan_kemasan"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Konversi Isi</div>
                        <div class="font-semibold text-slate-700" x-text="detailData.isi_konversi"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Ekuivalen Stok Jual</div>
                        <div class="font-semibold text-emerald-700" x-text="detailData.ekuivalen_stok"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Harga Jual</div>
                        <div class="font-extrabold text-[#134E5E] text-sm" x-text="detailData.harga_jual"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Harga Beli</div>
                        <div class="font-semibold text-slate-700" x-text="detailData.harga_beli"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Stok Jual / Stok Gudang</div>
                        <div class="font-bold text-slate-800"><span x-text="detailData.stok_jual"></span> / <span x-text="detailData.stok_gudang"></span> <span x-text="detailData.satuan"></span></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Batas Stok Kritis</div>
                        <div class="font-semibold text-slate-700"><span x-text="detailData.stok_kritis"></span> <span x-text="detailData.satuan"></span></div>
                    </div>
                </div>
            </div>

            <div class="mt-5 flex justify-between items-center gap-2">
                <button type="button" @click="detailOpen = false; openHistory(detailData.nama, detailData.history)" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    📈 Riwayat Perubahan Harga
                </button>
                <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Quagga2 Live Camera Barcode Scanner Modal -->
    <div x-show="scannerOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/70">
        <div class="bg-white rounded-2xl max-w-md w-full p-5">
            <div class="flex items-center justify-between mb-3">
                <h4 class="font-bold text-sm text-slate-800">Pindai Barcode Kamera (Quagga2)</h4>
                <button type="button" @click="stopScanner()" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>
            <div id="quagga-viewport" class="w-full h-64 bg-black rounded-xl overflow-hidden relative"></div>
            <p class="text-[11px] text-slate-500 mt-2 text-center">Arahkan kamera ke barcode kemasan produk.</p>
        </div>
    </div>

    <!-- Price History Modal (Paginated) -->
    <div x-show="historyOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="historyOpen = false" class="bg-white rounded-2xl max-w-2xl w-full p-5">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h4 class="font-bold text-sm text-[#134E5E]">Riwayat Perubahan Harga: <span x-text="historyTitle"></span></h4>
                <button type="button" @click="historyOpen = false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="p-2 text-left">Tanggal</th>
                            <th class="p-2 text-left">Harga Beli</th>
                            <th class="p-2 text-left">Harga Jual</th>
                            <th class="p-2 text-left">Petugas & Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(h, i) in paginatedHistory" :key="i">
                            <tr>
                                <td class="p-2" x-text="h.tgl"></td>
                                <td class="p-2"><span class="line-through text-slate-400" x-text="h.beli_lama"></span> → <strong x-text="h.beli_baru"></strong></td>
                                <td class="p-2"><span class="line-through text-slate-400" x-text="h.jual_lama"></span> → <strong class="text-[#134E5E]" x-text="h.jual_baru"></strong></td>
                                <td class="p-2"><div class="font-semibold" x-text="h.user"></div><div class="text-slate-500" x-text="h.catatan"></div></td>
                            </tr>
                        </template>
                        <tr x-show="historyItems.length === 0">
                            <td colspan="4" class="p-6 text-center text-slate-400">Belum ada riwayat perubahan harga.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginasi Riwayat Harga -->
            <div x-show="historyItems.length > 0" class="mt-3 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                <div class="flex items-center gap-2">
                    <select x-model.number="historyPerPage" @change="historyPage = 1" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold">
                        <option value="5">5</option>
                        <option value="10">10</option>
                        <option value="25">25</option>
                    </select>
                    <span>
                        Menampilkan
                        <strong x-text="((historyPage - 1) * historyPerPage) + 1"></strong>–<strong x-text="Math.min(historyPage * historyPerPage, historyItems.length)"></strong>
                        dari <strong x-text="historyItems.length"></strong> riwayat
                    </span>
                </div>
                <div class="flex items-center gap-1">
                    <button type="button" @click="historyPage = Math.max(1, historyPage - 1)" :disabled="historyPage <= 1" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40">‹</button>
                    <template x-for="p in historyTotalPages" :key="p">
                        <button
                            type="button"
                            @click="historyPage = p"
                            class="px-2.5 py-1 rounded-lg text-xs font-semibold transition"
                            :class="historyPage === p ? 'bg-[#134E5E] text-white' : 'border border-slate-200 text-slate-700 hover:bg-slate-50'"
                            x-text="p"
                        ></button>
                    </template>
                    <button type="button" @click="historyPage = Math.min(historyTotalPages, historyPage + 1)" :disabled="historyPage >= historyTotalPages" class="px-2.5 py-1 rounded-lg border border-slate-200 disabled:opacity-40">›</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Kelola Kategori Produk (CRUD) -->
    <div x-show="catManagerOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div @click.outside="catManagerOpen = false" class="bg-white rounded-2xl max-w-4xl w-full p-6 shadow-xl max-h-[90vh] overflow-y-auto space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]">Kelola Kategori Produk</h3>
                    <p class="text-xs text-slate-500">Tambah kategori baru (mis. Obat-obatan, Sembako, Pupuk), ubah nama (otomatis sinkron ke produk &amp; portal publik), atau nonaktifkan.</p>
                </div>
                <button type="button" @click="catManagerOpen = false" class="text-slate-400 hover:text-slate-600 text-xl">&times;</button>
            </div>

            @if(kdkmp_can('master', 'can_create') || kdkmp_can('master', 'can_edit'))
                <form :action="catActionUrl" method="POST" class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                    @csrf
                    <template x-if="catEditMode"><input type="hidden" name="_method" value="PUT"></template>
                    <input type="hidden" name="redirect_tab" value="produk">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-extrabold text-[#134E5E]" x-text="catEditMode ? 'Edit Kategori Produk' : '+ Tambah Kategori Produk Baru'"></span>
                        <button type="button" x-show="catEditMode" @click="openAddCategory()" class="text-[11px] font-bold text-slate-600 hover:text-[#134E5E] underline cursor-pointer">Batal Edit (Mode Tambah)</button>
                    </div>
                    <div class="grid sm:grid-cols-12 gap-3 items-end">
                        <div class="sm:col-span-4">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Nama Kategori *</label>
                            <input type="text" name="nama" x-model="catForm.nama" required placeholder="Misal: Obat-obatan / Apotek" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                        <div class="sm:col-span-4">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Keterangan (Opsional)</label>
                            <input type="text" name="keterangan" x-model="catForm.keterangan" placeholder="Deskripsi singkat kategori..." class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Urutan</label>
                            <input type="number" min="0" name="sort_order" x-model="catForm.sort_order" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                        <div class="sm:col-span-2 flex items-center gap-2 pb-1.5">
                            <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 cursor-pointer">
                                <input type="checkbox" name="is_active" value="1" x-model="catForm.is_active" class="rounded border-slate-300">
                                <span>Aktif</span>
                            </label>
                        </div>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer" x-text="catEditMode ? 'Simpan Perubahan Kategori' : 'Simpan Kategori Baru'"></button>
                    </div>
                </form>
            @endif

            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs simkop-table">
                    <thead>
                        <tr>
                            <th class="px-3 py-2.5 text-center w-12">Urut</th>
                            <th class="px-3 py-2.5 text-left">Nama Kategori</th>
                            <th class="px-3 py-2.5 text-left">Keterangan</th>
                            <th class="px-3 py-2.5 text-center">Produk</th>
                            <th class="px-3 py-2.5 text-center">Status</th>
                            <th class="px-3 py-2.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($productCategories ?? [] as $pc)
                            @php
                                $pcPayload = [
                                    'id' => $pc->id,
                                    'nama' => $pc->nama,
                                    'keterangan' => $pc->keterangan,
                                    'sort_order' => $pc->sort_order,
                                    'is_active' => $pc->is_active,
                                ];
                            @endphp
                            <tr>
                                <td class="px-3 py-2 text-center font-mono text-slate-500">{{ $pc->sort_order }}</td>
                                <td class="px-3 py-2 font-bold text-slate-800">{{ $pc->nama }}</td>
                                <td class="px-3 py-2 text-slate-500">{{ $pc->keterangan ?: '-' }}</td>
                                <td class="px-3 py-2 text-center">
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-bold text-[11px]">{{ $pc->products_count }}</span>
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $pc->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                        {{ $pc->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-2.5 py-2 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        @if(kdkmp_can('master', 'can_edit'))
                                            <button type="button" @click='openEditCategory(@json($pcPayload))' title="Edit Kategori" aria-label="Edit Kategori" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                        @endif
                                        @if(kdkmp_can('master', 'can_delete'))
                                            <form action="{{ route('master.kategori-produk.destroy', $pc) }}" method="POST" data-confirm="Hapus kategori {{ $pc->nama }}?">
                                                @csrf @method('DELETE')
                                                <input type="hidden" name="redirect_tab" value="produk">
                                                <button type="submit" title="Hapus Kategori" aria-label="Hapus Kategori" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6 text-center text-slate-400">Belum ada kategori produk.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</div>
@if(kdkmp_can('master', 'can_create'))
    @include('master.partials.excel_import_modal', ['type' => 'barang'])
    @if(kdkmp_ai_enabled())
        @include('master.partials.ai_product_scan_modal')
    @endif
@endif

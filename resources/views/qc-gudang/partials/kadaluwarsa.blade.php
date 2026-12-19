@php
    $batchProductsList = $allProducts->map(fn($p) => [
        'id' => (string) $p->id,
        'nama' => $p->nama,
        'sku' => $p->sku,
        'barcode' => $p->barcode ?? '',
        'kategori' => $p->kategori_display,
        'satuan' => $p->unit?->nama ?? '',
        'tanpa_kadaluarsa' => (bool) $p->tanpa_kadaluarsa,
    ])->values();
    $batchProductsMap = $batchProductsList->keyBy('id');

    $batchSuppliersList = $suppliers->map(fn($s) => [
        'id' => (string) $s->id,
        'nama' => $s->nama,
        'kode' => $s->kode ?? '',
        'kategori' => $s->kategori,
    ])->values();
    $batchSuppliersMap = $batchSuppliersList->keyBy('id');
@endphp

<div
    data-kdkmp-partial-zone="qc-gudang-kadaluwarsa"
    x-data="{
        modalOpen: false,
        editMode: false,
        returOpen: false,
        prodOpen: false,
        prodSearch: '',
        supOpen: false,
        supSearch: '',
        productsList: @js($batchProductsList),
        productsMap: @js($batchProductsMap),
        suppliersList: @js($batchSuppliersList),
        suppliersMap: @js($batchSuppliersMap),
        actionUrl: '{{ route('qc.batches.store') }}',
        returActionUrl: '',
        returInfo: {},
        form: {
            product_id: '{{ $allProducts->first()?->id ?? '' }}',
            supplier_id: '',
            kode_batch: '',
            qty: 1,
            qty_sisa: 1,
            tanpa_kadaluarsa: false,
            expired_date: '{{ now()->addDays(30)->toDateString() }}',
            notes: ''
        },
        filteredProducts() {
            const q = (this.prodSearch || '').toLowerCase().trim();
            if (!q) return this.productsList;
            return this.productsList.filter(p =>
                (p.nama + ' ' + p.sku + ' ' + p.barcode + ' ' + p.kategori + ' ' + p.satuan).toLowerCase().includes(q)
            );
        },
        selectProduct(p) {
            this.form.product_id = String(p.id);
            this.form.tanpa_kadaluarsa = !!p.tanpa_kadaluarsa;
            this.prodOpen = false;
            this.prodSearch = '';
        },
        filteredSuppliers() {
            const q = (this.supSearch || '').toLowerCase().trim();
            if (!q) return this.suppliersList;
            return this.suppliersList.filter(s =>
                (s.nama + ' ' + s.kode + ' ' + s.kategori).toLowerCase().includes(q)
            );
        },
        selectSupplier(s) {
            this.form.supplier_id = s ? String(s.id) : '';
            this.supOpen = false;
            this.supSearch = '';
        },
        openAdd() {
            this.editMode = false;
            this.prodOpen = false;
            this.supOpen = false;
            this.actionUrl = '{{ route('qc.batches.store') }}';
            const firstProdId = '{{ $allProducts->first()?->id ?? '' }}';
            const firstProd = this.productsMap[String(firstProdId)];
            this.form = {
                product_id: firstProdId,
                supplier_id: '',
                kode_batch: '',
                qty: 1,
                qty_sisa: 1,
                tanpa_kadaluarsa: !!(firstProd && firstProd.tanpa_kadaluarsa),
                expired_date: '{{ now()->addDays(30)->toDateString() }}',
                notes: ''
            };
            this.modalOpen = true;
        },
        openEdit(b) {
            this.editMode = true;
            this.prodOpen = false;
            this.supOpen = false;
            this.actionUrl = window.appUrl(`/qc-gudang/batches/${b.id}`);
            this.form = {
                product_id: String(b.product_id),
                supplier_id: b.supplier_id ? String(b.supplier_id) : '',
                kode_batch: b.kode_batch || '',
                qty: Math.round(Number(b.qty_awal || 1)),
                qty_sisa: Math.round(Number(b.qty_sisa || 0)),
                tanpa_kadaluarsa: !b.expired_date,
                expired_date: b.expired_date ? String(b.expired_date).slice(0, 10) : '{{ now()->addDays(30)->toDateString() }}',
                notes: b.notes || ''
            };
            this.modalOpen = true;
        },
        openQuickRetur(info) {
            this.returInfo = info;
            this.returActionUrl = window.appUrl(`/qc-gudang/batches/${info.id}/retur`);
            this.returOpen = true;
        }
    }"
    class="space-y-5"
>
    <!-- 3 Kartu Statistik Batch & Kedaluwarsa -->
    <div class="grid sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="text-xs font-semibold text-slate-500">Total Batch Aktif (Sisa &gt; 0)</div>
            <div class="text-2xl font-black text-[#134E5E] mt-1">{{ $batchStats['total_aktif'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Batch memiliki stok & tanggal kedaluwarsa</div>
        </div>
        <div class="bg-white rounded-2xl border {{ $batchStats['mendekati'] > 0 ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200/80' }} p-5 shadow-2xs">
            <div class="text-xs font-semibold text-amber-800">Mendekati Kedaluwarsa (&le; {{ $thresholdDays }} Hari)</div>
            <div class="text-2xl font-black {{ $batchStats['mendekati'] > 0 ? 'text-amber-700' : 'text-slate-800' }} mt-1">{{ $batchStats['mendekati'] }}</div>
            <div class="text-[11px] text-amber-700/80 mt-1">Prioritas jual segera (FEFO)</div>
        </div>
        <div class="bg-white rounded-2xl border {{ $batchStats['kadaluwarsa'] > 0 ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200/80' }} p-5 shadow-2xs">
            <div class="text-xs font-semibold text-rose-700">Sudah Kedaluwarsa (Expired)</div>
            <div class="text-2xl font-black {{ $batchStats['kadaluwarsa'] > 0 ? 'text-rose-600' : 'text-slate-800' }} mt-1">{{ $batchStats['kadaluwarsa'] }}</div>
            <div class="text-[11px] text-rose-600/80 mt-1">Segera pisahkan atau ajukan retur penyalur</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
        <!-- Header & CTA -->
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Monitoring Batch & Tanggal Kedaluwarsa (FEFO)</h1>
                <p class="text-xs text-slate-500">Catat batch mandiri maupun otomatis dari STB/QC Droping, filter penyalur/kategori/status, & ekspor Excel berfilter.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if(kdkmp_can('qc_gudang', 'can_export'))
                    <a href="{{ route('qc.batches.export', request()->query()) }}"
                        class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition">
                        📊 Export Excel (.xlsx)
                    </a>
                @endif
                @if(kdkmp_can('qc_gudang', 'can_create'))
                    <button type="button" @click="openAdd()"
                        class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        + Catat Batch Kedaluwarsa
                    </button>
                @endif
            </div>
        </div>

        <!-- Panel Filter Lengkap -->
        <form method="GET" action="{{ route('qc.index') }}" class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200 space-y-3">
            <input type="hidden" name="tab" value="kadaluwarsa">
            <div class="grid sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Barang / Barcode / Kode Batch</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama barang, SKU, barcode, kode batch..."
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Penyalur / Supplier</label>
                    <select name="supplier_id" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs">
                        <option value="">Semua Penyalur</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}" @selected((string) request('supplier_id') === (string) $sup->id)>{{ $sup->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis / Kategori Barang</label>
                    <select name="kategori" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs">
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}" @selected(request('kategori') === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Sumber Barang</label>
                    <select name="sumber_barang" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs">
                        <option value="">Semua Sumber</option>
                        <option value="AGRINAS" @selected(request('sumber_barang') === 'AGRINAS')>AGRINAS</option>
                        <option value="UMKM" @selected(request('sumber_barang') === 'UMKM')>UMKM</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Kedaluwarsa</label>
                    <select name="expiry_status" class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs">
                        <option value="">Semua Status</option>
                        <option value="aman" @selected(request('expiry_status') === 'aman')>Aman (&gt; {{ $thresholdDays }}h)</option>
                        <option value="mendekati" @selected(request('expiry_status') === 'mendekati')>Mendekati Kedaluwarsa</option>
                        <option value="kadaluwarsa" @selected(request('expiry_status') === 'kadaluwarsa')>Sudah Kedaluwarsa</option>
                        <option value="non_expired" @selected(request('expiry_status') === 'non_expired')>Tanpa Kedaluwarsa</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-3 pt-1">
                <div class="flex flex-wrap items-end gap-2.5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Expired Dari Tanggal</label>
                        <input type="date" name="expired_from" value="{{ request('expired_from') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Expired Sampai Tanggal</label>
                        <input type="date" name="expired_to" value="{{ request('expired_to') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    @if(request('q') || request('supplier_id') || request('kategori') || request('sumber_barang') || request('expiry_status') || request('expired_from') || request('expired_to'))
                        <a href="{{ route('qc.index', ['tab' => 'kadaluwarsa']) }}" class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-100">
                            Reset
                        </a>
                    @endif
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">
                        Terapkan Filter
                    </button>
                </div>
            </div>
        </form>

        <!-- Tabel Data Batch -->
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-center w-10">No</th>
                        <th class="px-3.5 py-3 text-left">Barang &amp; Kategori</th>
                        <th class="px-3.5 py-3 text-left">Penyalur &amp; Asal</th>
                        <x-sort-th column="kode_batch" label="Kode Batch" />
                        <x-sort-th column="expired_date" label="Tanggal Kedaluwarsa" />
                        <x-sort-th column="qty_sisa" label="Stok (Sisa / Awal)" />
                        <th class="px-3.5 py-3 text-center">Status</th>
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($batches as $i => $b)
                        @php
                            $daysLeft = $b->remainingDays($timezone);
                            $statusKey = $b->expiryStatus($thresholdDays, $timezone);
                            $statusLabel = $b->expiryStatusLabel($thresholdDays, $timezone);
                            $badgeClass = match ($statusKey) {
                                'non_expired' => 'bg-slate-100 text-slate-700 border border-slate-300',
                                'kadaluwarsa' => 'bg-rose-100 text-rose-800 border border-rose-300',
                                'mendekati' => 'bg-amber-100 text-amber-800 border border-amber-300',
                                default => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
                            };
                            $sisaText = $daysLeft === null ? 'Non-Expired' : ($daysLeft < 0 ? 'Terlewat ' . abs($daysLeft) . ' hari' : ($daysLeft === 0 ? 'Hari ini (0 hari)' : $daysLeft . ' hari lagi'));
                            $supplierObj = $b->supplier ?? $b->stb?->supplier;
                            $returPayload = [
                                'id' => $b->id,
                                'kode_batch' => $b->kode_batch,
                                'product_nama' => $b->product?->nama ?? '-',
                                'satuan' => $b->product?->unit?->nama ?? '',
                                'supplier_nama' => $supplierObj?->nama ?? 'Belum ada penyalur',
                                'has_supplier' => (bool) $supplierObj,
                                'qty_sisa' => max(1, (int) round((float) $b->qty_sisa)),
                                'status_label' => $statusLabel,
                                'expired_date' => $b->expired_date?->format('d/m/Y') ?? '-',
                            ];
                        @endphp
                        <tr>
                            <td class="px-3 py-2.5 text-center">{{ $batches->firstItem() + $i }}</td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-slate-800">{{ $b->product?->nama ?? '-' }}</div>
                                <div class="text-[10px] text-slate-500 font-mono">
                                    {{ $b->product?->barcode ?: ($b->product?->sku ?? '-') }}
                                    &bull; <span class="font-sans px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{{ $b->product?->kategori_display ?? '-' }}</span>
                                    <span class="font-sans px-1.5 py-0.5 rounded {{ $b->product?->sumber_barang === 'AGRINAS' ? 'bg-teal-50 text-[#134E5E]' : 'bg-amber-50 text-amber-700' }} font-bold">{{ $b->product?->sumber_barang ?? '-' }}</span>
                                </div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-semibold text-slate-700">{{ $supplierObj?->nama ?? 'Pencatatan Mandiri' }}</div>
                                <div class="text-[10px] text-slate-400">
                                    {{ $b->stb ? 'Dari STB: ' . $b->stb->no_stb : 'Input Mandiri Gudang' }}
                                </div>
                                @if($b->notes)
                                    <div class="text-[10px] text-slate-500 truncate max-w-[200px]" title="{{ $b->notes }}">{{ $b->notes }}</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 font-mono font-bold text-[#134E5E]">{{ $b->kode_batch }}</td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-slate-800">{{ $b->expired_date?->format('d/m/Y') ?? 'Tanpa Kedaluwarsa' }}</div>
                                <div class="text-[11px] {{ $statusKey === 'kadaluwarsa' ? 'text-rose-600 font-bold' : ($statusKey === 'mendekati' ? 'text-amber-700 font-semibold' : 'text-slate-500') }}">
                                    {{ $sisaText }}
                                </div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <span class="font-extrabold text-[#134E5E]">{{ number_format((int) round((float) $b->qty_sisa), 0, ',', '.') }}</span>
                                <span class="text-slate-400">/</span>
                                <span class="text-slate-600">{{ number_format((int) round((float) $b->qty_awal), 0, ',', '.') }}</span>
                                <span class="text-slate-500">{{ $b->product?->unit?->nama ?? '' }}</span>
                            </td>
                            <td class="px-3.5 py-2.5 text-center">
                                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold {{ $badgeClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    @if(kdkmp_can('qc_gudang', 'can_create') && (float) $b->qty_sisa > 0)
                                        <button type="button" @click='openQuickRetur(@json($returPayload))'
                                            title="Ajukan Retur ke Penyalur" aria-label="Ajukan Retur ke Penyalur"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-amber-50 hover:bg-amber-600 text-amber-800 hover:text-white transition cursor-pointer">
                                            <x-action-icon name="setor" />
                                        </button>
                                    @endif
                                    @if(kdkmp_can('qc_gudang', 'can_edit'))
                                        <button type="button" @click='openEdit(@json($b))'
                                            title="Edit Batch" aria-label="Edit Batch"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer">
                                            <x-action-icon name="edit" />
                                        </button>
                                    @endif
                                    @if(kdkmp_can('qc_gudang', 'can_delete'))
                                        <form action="{{ route('qc.batches.destroy', $b) }}" method="POST" data-confirm="Hapus data batch {{ $b->kode_batch }} ({{ $b->product?->nama }})?">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Hapus Batch" aria-label="Hapus Batch"
                                                class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer">
                                                <x-action-icon name="delete" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-slate-400">Tidak ada batch kedaluwarsa sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $batches->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Add / Edit Batch Kedaluwarsa -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-xl w-full p-6 my-8">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Batch Kedaluwarsa' : 'Catat Batch Kedaluwarsa Mandiri'"></h3>
                <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <form :action="actionUrl" method="POST" class="mt-4 space-y-4">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-3">
                    <!-- Select2 Produk -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Produk / Barang *</label>
                        <input type="hidden" name="product_id" :value="form.product_id">
                        <div class="relative" @click.outside="prodOpen=false">
                            <button type="button" @click="prodOpen = !prodOpen; if(prodOpen) $nextTick(() => $refs.batchProdSearch?.focus())"
                                class="w-full flex items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-left hover:border-[#134E5E] focus:outline-none">
                                <span class="truncate" :class="form.product_id ? 'text-slate-800 font-semibold' : 'text-slate-400'"
                                    x-text="productsMap[String(form.product_id)] ? (productsMap[String(form.product_id)].nama + ' (' + productsMap[String(form.product_id)].satuan + ')') : '-- Cari & Pilih Produk --'"></span>
                                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="prodOpen" x-cloak class="absolute left-0 right-0 z-30 mt-1 rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden">
                                <div class="p-2 border-b border-slate-100 bg-slate-50">
                                    <input type="text" x-ref="batchProdSearch" x-model="prodSearch" @click.stop
                                        placeholder="Ketik nama barang, SKU, barcode, kategori..."
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                                </div>
                                <div class="max-h-52 overflow-y-auto divide-y divide-slate-100">
                                    <template x-for="p in filteredProducts()" :key="p.id">
                                        <button type="button" @click="selectProduct(p)"
                                            class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2"
                                            :class="String(form.product_id) === String(p.id) ? 'bg-teal-50 font-bold text-[#134E5E]' : 'text-slate-700'">
                                            <div class="min-w-0">
                                                <div class="truncate" x-text="p.nama"></div>
                                                <div class="text-[10px] text-slate-400"><span class="font-mono" x-text="p.sku"></span> &bull; <span x-text="p.kategori"></span> &bull; Satuan: <span x-text="p.satuan"></span></div>
                                            </div>
                                            <span x-show="String(form.product_id) === String(p.id)" class="text-[#16A34A] font-bold">✓</span>
                                        </button>
                                    </template>
                                    <div x-show="filteredProducts().length === 0" class="px-3 py-3 text-center text-xs text-slate-400">Produk tidak ditemukan.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Select2 Penyalur -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Penyalur / Supplier (Opsional)</label>
                        <input type="hidden" name="supplier_id" :value="form.supplier_id">
                        <div class="relative" @click.outside="supOpen=false">
                            <button type="button" @click="supOpen = !supOpen; if(supOpen) $nextTick(() => $refs.batchSupSearch?.focus())"
                                class="w-full flex items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-left hover:border-[#134E5E] focus:outline-none">
                                <span class="truncate" :class="form.supplier_id ? 'text-slate-800 font-medium' : 'text-slate-400'"
                                    x-text="suppliersMap[String(form.supplier_id)] ? (suppliersMap[String(form.supplier_id)].nama + ' (' + suppliersMap[String(form.supplier_id)].kategori + ')') : '-- Pilih Penyalur / Pencatatan Mandiri --'"></span>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span x-show="form.supplier_id" @click.stop="selectSupplier(null)" class="px-1 text-slate-400 hover:text-rose-600 font-bold" title="Kosongkan">×</span>
                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </div>
                            </button>
                            <div x-show="supOpen" x-cloak class="absolute left-0 right-0 z-30 mt-1 rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden">
                                <div class="p-2 border-b border-slate-100 bg-slate-50">
                                    <input type="text" x-ref="batchSupSearch" x-model="supSearch" @click.stop
                                        placeholder="Cari nama atau kode penyalur..."
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                                </div>
                                <div class="max-h-48 overflow-y-auto divide-y divide-slate-100">
                                    <button type="button" @click="selectSupplier(null)" class="w-full px-3 py-2 text-left text-xs text-slate-500 hover:bg-slate-50">
                                        Tanpa Penyalur (Pencatatan Mandiri)
                                    </button>
                                    <template x-for="sup in filteredSuppliers()" :key="sup.id">
                                        <button type="button" @click="selectSupplier(sup)"
                                            class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2"
                                            :class="String(form.supplier_id) === String(sup.id) ? 'bg-teal-50 font-bold text-[#134E5E]' : 'text-slate-700'">
                                            <div class="min-w-0 truncate" x-text="sup.nama + ' (' + sup.kategori + ')'"></div>
                                            <span x-show="String(form.supplier_id) === String(sup.id)" class="text-[#16A34A] font-bold">✓</span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold mb-1">Kode Batch / Lot <span class="font-normal text-slate-400">(Opsional)</span></label>
                        <input type="text" name="kode_batch" x-model="form.kode_batch" placeholder="Auto: {{ $nextBatchCode }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Opsi Kedaluwarsa</label>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer p-2.5 rounded-xl bg-slate-50 border border-slate-200 w-full">
                            <input type="checkbox" name="tanpa_kadaluarsa" value="1" x-model="form.tanpa_kadaluarsa" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Tanpa Kedaluwarsa (mis. LPG / Alat)</span>
                        </label>
                    </div>
                    <div x-show="!form.tanpa_kadaluarsa" class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Tanggal Kedaluwarsa *</label>
                        <input type="date" name="expired_date" x-model="form.expired_date" :required="!form.tanpa_kadaluarsa" :disabled="form.tanpa_kadaluarsa" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">
                            Jumlah Stok Awal (<span x-text="productsMap[String(form.product_id)]?.satuan || 'Satuan'"></span>) *
                        </label>
                        <input type="number" step="1" min="1" name="qty" x-model.number="form.qty" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div x-show="editMode">
                        <label class="block text-xs font-bold mb-1">
                            Sisa Stok Batch (<span x-text="productsMap[String(form.product_id)]?.satuan || 'Satuan'"></span>) *
                        </label>
                        <input type="number" step="1" min="0" name="qty_sisa" x-model.number="form.qty_sisa" :required="editMode" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Keterangan / Lokasi Penyimpanan</label>
                        <textarea name="notes" x-model="form.notes" rows="2" placeholder="Rak A-02, kondisi kemasan..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Simpan Batch</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Quick Ajukan Retur dari Batch -->
    <div x-show="returOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="returOpen=false" class="bg-white rounded-3xl max-w-md w-full p-6">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-amber-800">Ajukan Retur Cepat ke Penyalur</h3>
                <button type="button" @click="returOpen=false" class="text-slate-400">✕</button>
            </div>
            <form :action="returActionUrl" method="POST" class="mt-4 space-y-3 text-xs">
                @csrf
                <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200 space-y-1">
                    <div>Barang: <strong x-text="returInfo.product_nama"></strong></div>
                    <div>Kode Batch: <strong class="font-mono" x-text="returInfo.kode_batch"></strong> (<span x-text="returInfo.status_label"></span>, Exp: <span x-text="returInfo.expired_date"></span>)</div>
                    <div>Penyalur Tujuan: <strong x-text="returInfo.supplier_nama"></strong></div>
                </div>
                <div x-show="!returInfo.has_supplier" class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                    Batch ini belum memiliki Penyalur. Edit batch terlebih dahulu untuk memilih penyalur sebelum mengajukan retur.
                </div>
                <div>
                    <label class="block font-bold mb-1">Jumlah Diretur (<span x-text="returInfo.satuan"></span>)</label>
                    <input type="number" step="1" min="1" :max="returInfo.qty_sisa" name="qty" :value="returInfo.qty_sisa" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block font-bold mb-1">Alasan Retur</label>
                    <textarea name="alasan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                        :placeholder="`Retur batch ${returInfo.kode_batch} (${returInfo.status_label})`"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="returOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" :disabled="!returInfo.has_supplier" class="px-4 py-2 rounded-xl bg-amber-600 disabled:opacity-40 text-white text-xs font-bold cursor-pointer">
                        Buat Antrean Retur
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

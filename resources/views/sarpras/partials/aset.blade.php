@php
    $vehicleCatIds = $categories->where('is_vehicle', true)->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    $assetFormDefaults = [
        'kode_aset' => $nextAssetCode,
        'category_id' => (string) ($activeCategories->first()?->id ?? ''),
        'nama_aset' => '',
        'tipe_aset' => 'unit',
        'qty' => 1,
        'merk_tipe' => '',
        'nomor_seri_atau_plat' => '',
        'plat_nomor_list' => [''],
        'plat_belum_ada' => [false],
        'lokasi_penempatan' => '',
        'penanggung_jawab' => auth()->user()->name,
        'sumber_perolehan' => 'Agrinas',
        'tanggal_perolehan' => now($tz)->format('Y-m-d'),
        'nilai_perolehan' => '',
        'kondisi_saat_ini' => 'Baik',
        'photos' => [],
        'catatan' => '',
    ];
@endphp

<div
    x-data="{
        assetModalOpen: false,
        assetEditMode: false,
        assetActionUrl: '{{ route('sarpras.aset.store') }}',
        assetFormKey: 1,
        assetForm: @js($assetFormDefaults),
        vehicleCatIds: @js($vehicleCatIds),
        get isVehicleSelected() {
            return this.vehicleCatIds.includes(String(this.assetForm.category_id || ''));
        },
        get effectivePlateCount() {
            if (this.assetForm.tipe_aset === 'unit') return 1;
            const n = parseInt(this.assetForm.qty, 10);
            return Number.isFinite(n) && n >= 1 ? Math.min(n, 50) : 1;
        },
        normalizePlateClient(raw) {
            const clean = String(raw || '').toUpperCase().replace(/\s+/g, ' ').trim();
            if (!clean) return '';
            if (clean === 'BELUM ADA PLAT' || clean.includes('BELUM ADA PLAT')) return 'BELUM ADA PLAT';
            const compact = clean.replace(/\s+/g, '');
            const m = compact.match(/^([A-Z]{1,2})(\d{1,4})([A-Z]{0,3})$/);
            if (m) {
                return (m[1] + ' ' + m[2] + (m[3] ? ' ' + m[3] : '')).trim();
            }
            return clean.slice(0, 30);
        },
        syncPlateSlots() {
            const target = this.effectivePlateCount;
            const curPlates = Array.isArray(this.assetForm.plat_nomor_list) ? [...this.assetForm.plat_nomor_list] : [];
            const curFlags = Array.isArray(this.assetForm.plat_belum_ada) ? [...this.assetForm.plat_belum_ada] : [];
            while (curPlates.length < target) curPlates.push('');
            while (curFlags.length < target) curFlags.push(false);
            this.assetForm.plat_nomor_list = curPlates.slice(0, target);
            this.assetForm.plat_belum_ada = curFlags.slice(0, target);
        },
        toggleBelumAdaPlat(idx) {
            if (this.assetForm.plat_belum_ada[idx]) {
                this.assetForm.plat_nomor_list[idx] = 'BELUM ADA PLAT';
            } else if (this.assetForm.plat_nomor_list[idx] === 'BELUM ADA PLAT') {
                this.assetForm.plat_nomor_list[idx] = '';
            }
        },
        get duplicatePlateWarning() {
            if (!this.isVehicleSelected) return '';
            const seen = {};
            const list = this.assetForm.plat_nomor_list || [];
            for (let i = 0; i < list.length; i++) {
                if (this.assetForm.plat_belum_ada?.[i]) continue;
                const val = this.normalizePlateClient(list[i]);
                if (!val || val === 'BELUM ADA PLAT') continue;
                if (seen[val] !== undefined) {
                    return 'Plat ' + val + ' duplikat antara Unit ' + (seen[val] + 1) + ' dan Unit ' + (i + 1) + '.';
                }
                seen[val] = i;
            }
            return '';
        },
        init() {
            this.$watch('assetForm.qty', () => { if (this.isVehicleSelected) this.syncPlateSlots(); });
            this.$watch('assetForm.tipe_aset', () => { if (this.isVehicleSelected) this.syncPlateSlots(); });
            this.$watch('assetForm.category_id', () => { if (this.isVehicleSelected) this.syncPlateSlots(); });
        },
        detailOpen: false,
        detailData: {},
        catModalOpen: false,
        catEditMode: false,
        catActionUrl: '{{ route('sarpras.kategori.store') }}',
        catForm: { nama: '', is_vehicle: false, is_active: true },
        importOpen: false,
        importLoading: false,
        importError: '',
        importPreview: null,
        importFilter: 'all',
        importSkipErrors: true,
        importCommitResult: null,
        openImportModal() {
            this.importError = '';
            this.importPreview = null;
            this.importCommitResult = null;
            this.importFilter = 'all';
            this.importSkipErrors = true;
            if (this.$refs.importFileInput) this.$refs.importFileInput.value = '';
            this.importOpen = true;
        },
        closeImportModal() {
            this.importOpen = false;
        },
        get filteredImportRows() {
            const rows = this.importPreview?.rows || [];
            if (this.importFilter === 'new') return rows.filter(r => r.status === 'new');
            if (this.importFilter === 'update') return rows.filter(r => r.status === 'update');
            if (this.importFilter === 'error') return rows.filter(r => r.status === 'error');
            return rows;
        },
        async runImportPreview() {
            const fileEl = this.$refs.importFileInput;
            if (!fileEl || !fileEl.files || !fileEl.files[0]) {
                this.importError = 'Pilih file Excel (.xlsx) terlebih dahulu.';
                return;
            }
            this.importLoading = true;
            this.importError = '';
            this.importPreview = null;
            this.importCommitResult = null;
            try {
                const fd = new FormData();
                fd.append('file', fileEl.files[0]);
                const res = await fetch('{{ route('sarpras.aset.import.preview') }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: fd
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.importError = json.message || 'Gagal membaca & memvalidasi file Excel.';
                } else {
                    this.importPreview = json;
                }
            } catch (e) {
                this.importError = 'Terjadi kesalahan jaringan saat memproses preview Excel.';
            } finally {
                this.importLoading = false;
            }
        },
        async commitImport() {
            if (!this.importPreview?.token) return;
            this.importLoading = true;
            this.importError = '';
            try {
                const res = await fetch('{{ route('sarpras.aset.import.commit') }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: JSON.stringify({
                        token: this.importPreview.token,
                        skip_errors: this.importSkipErrors
                    })
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.importError = json.message || 'Gagal menyimpan data aset ke database.';
                } else {
                    this.importCommitResult = json;
                    window.showToast?.('success', json.message || 'Import data aset selesai.');
                    if (json.log_url) {
                        const a = document.createElement('a');
                        a.href = json.log_url;
                        a.download = json.log_filename || 'import_sarpras_log.txt';
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                    }
                    await window.sarprasAjax?.refreshCurrent?.();
                }
            } catch (e) {
                this.importError = 'Terjadi kesalahan jaringan saat menyimpan ke database.';
            } finally {
                this.importLoading = false;
            }
        },
        openAddAsset() {
            this.assetEditMode = false;
            this.assetActionUrl = '{{ route('sarpras.aset.store') }}';
            this.assetForm = @js($assetFormDefaults);
            this.assetFormKey++;
            this.assetModalOpen = true;
        },
        openEditAsset(a) {
            this.assetEditMode = true;
            this.assetActionUrl = window.appUrl(`/sarpras/aset/${a.id}`);
            this.assetForm = {
                kode_aset: a.kode_aset || '',
                category_id: String(a.category_id || ''),
                nama_aset: a.nama_aset || '',
                tipe_aset: a.tipe_aset || 'unit',
                qty: a.qty || 1,
                merk_tipe: a.merk_tipe || '',
                nomor_seri_atau_plat: a.nomor_seri_atau_plat || '',
                plat_nomor_list: Array.isArray(a.plat_nomor_list) && a.plat_nomor_list.length > 0 ? [...a.plat_nomor_list] : [''],
                plat_belum_ada: Array.isArray(a.plat_nomor_list) && a.plat_nomor_list.length > 0
                    ? a.plat_nomor_list.map(p => String(p || '').toUpperCase().includes('BELUM ADA PLAT'))
                    : [false],
                lokasi_penempatan: a.lokasi_penempatan || '',
                penanggung_jawab: a.penanggung_jawab || '',
                sumber_perolehan: a.sumber_perolehan || 'Agrinas',
                tanggal_perolehan: a.tanggal_perolehan || '',
                nilai_perolehan: a.nilai_perolehan_raw ?? '',
                kondisi_saat_ini: a.kondisi_saat_ini || 'Baik',
                photos: a.photos_raw || [],
                catatan: a.catatan || '',
            };
            this.syncPlateSlots();
            this.assetFormKey++;
            this.assetModalOpen = true;
        },
        openDetail(d) {
            this.detailData = d;
            this.detailOpen = true;
        },
        openCatModal() {
            this.resetCatForm();
            this.catModalOpen = true;
        },
        editCat(c) {
            this.catEditMode = true;
            this.catActionUrl = window.appUrl(`/sarpras/kategori/${c.id}`);
            this.catForm = {
                nama: c.nama || '',
                is_vehicle: Boolean(c.is_vehicle),
                is_active: Boolean(c.is_active),
            };
        },
        resetCatForm() {
            this.catEditMode = false;
            this.catActionUrl = '{{ route('sarpras.kategori.store') }}';
            this.catForm = { nama: '', is_vehicle: false, is_active: true };
        },
        @if(kdkmp_can('sarpras', 'can_delete'))
        selectedIds: [],
        pageIds: @js($assets->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
        bulkDeleting: false,
        get allSelected() {
            return this.pageIds.length > 0 && this.pageIds.every(id => this.selectedIds.includes(id));
        },
        get someSelected() {
            return this.selectedIds.length > 0 && !this.allSelected;
        },
        toggleRow(id) {
            const numId = Number(id);
            if (this.selectedIds.includes(numId)) {
                this.selectedIds = this.selectedIds.filter(x => x !== numId);
            } else {
                this.selectedIds = [...this.selectedIds, numId];
            }
        },
        toggleSelectAll() {
            if (this.allSelected) {
                this.selectedIds = this.selectedIds.filter(id => !this.pageIds.includes(id));
            } else {
                this.selectedIds = Array.from(new Set([...this.selectedIds, ...this.pageIds]));
            }
        },
        clearSelection() {
            this.selectedIds = [];
        },
        async submitBulkDelete() {
            if (this.selectedIds.length === 0 || this.bulkDeleting) return;
            this.bulkDeleting = true;
            try {
                const done = await window.sarprasAjax.bulkDeleteAssets(this.selectedIds, '{{ route('sarpras.aset.bulk-destroy') }}');
                if (done) {
                    this.selectedIds = [];
                    await window.sarprasAjax.refreshCurrent();
                }
            } finally {
                this.bulkDeleting = false;
            }
        }
        @else
        selectedIds: [],
        pageIds: [],
        @endif
    }"
    @sarpras-page-ids-replace.window="pageIds = Array.isArray($event.detail) ? $event.detail.map(Number) : []; selectedIds = [];"
    class="space-y-4"
>
    <!-- Summary Cards Tab 1 -->
    <div data-sarpras-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-slate-500">Total Item Aset</span>
                <span class="text-sm">📦</span>
            </div>
            <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($assetSummary['total_item'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-slate-400">Sesuai filter aktif</div>
        </div>
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-slate-500">Total Kuantitas (Qty)</span>
                <span class="text-sm">🧮</span>
            </div>
            <div class="text-lg font-black text-slate-800 mt-1">{{ number_format($assetSummary['total_qty'] ?? 0, 0, ',', '.') }} Unit</div>
            <div class="text-[10px] text-slate-400">Akumulasi seluruh unit &amp; massal</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-emerald-800">Kondisi Baik</span>
                <span class="text-sm">✅</span>
            </div>
            <div class="text-lg font-black text-emerald-700 mt-1">{{ number_format($assetSummary['kondisi_baik'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-emerald-700/80">Siap operasional</div>
        </div>
        <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-amber-900">Perlu Perhatian</span>
                <span class="text-sm">⚠️</span>
            </div>
            <div class="text-lg font-black text-amber-800 mt-1">{{ number_format($assetSummary['perlu_perhatian'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-amber-800/80">Rusak / Perbaikan / Hilang</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <!-- Header & Aksi -->
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Buku Induk Aset SARPRAS &amp; Kategori</h1>
                <p class="text-xs text-slate-500">Kelola aset unit/massal, kode aset fleksibel (SRP / Agrinas), export/import XLSX, &amp; kategori kendaraan BBM.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if(kdkmp_can('sarpras', 'can_export'))
                    <a href="{{ route('sarpras.aset.export', request()->only(['q', 'category_id', 'kondisi', 'sumber'])) }}"
                       data-sarpras-export-link
                       data-base-url="{{ route('sarpras.aset.export') }}"
                       class="px-3 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition">
                        📤 Export Data SARPRAS (.xlsx)
                    </a>
                @endif
                @if(kdkmp_can('sarpras', 'can_create'))
                    <a href="{{ route('sarpras.aset.template') }}"
                       class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-bold transition">
                        📄 Template Kosong (.xlsx)
                    </a>
                    <a href="{{ route('sarpras.aset.template-kemenkop') }}"
                       class="px-3 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs font-bold transition">
                        📋 Template Verval Kemenkop — 70 Sub-Item (.xlsx)
                    </a>
                    <button type="button" @click="openImportModal()"
                            class="px-3 py-2 rounded-xl border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-800 text-xs font-bold cursor-pointer transition">
                        📥 Import XLSX
                    </button>
                @endif
                @if(kdkmp_can('sarpras', 'can_create') || kdkmp_can('sarpras', 'can_edit'))
                    <button type="button" @click="openCatModal()"
                            class="px-3 py-2 rounded-xl border border-teal-200 bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-xs font-bold cursor-pointer transition">
                        🏷️ Kelola Kategori ({{ $categories->count() }})
                    </button>
                @endif
                @if(kdkmp_can('sarpras', 'can_create'))
                    <button type="button" @click="openAddAsset()"
                            class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer transition">
                        + Tambah Aset SARPRAS
                    </button>
                @endif
            </div>
        </div>

        <!-- Filter Bar (AJAX Live Search + Dropdown) -->
        <form method="GET" action="{{ route('sarpras.index') }}" data-sarpras-filter class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
            <input type="hidden" name="tab" value="aset">
            <div class="lg:col-span-4 relative">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari kode, nama aset, plat/SN, lokasi, PJ..."
                       class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-8 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
            </div>
            <select name="category_id" class="lg:col-span-3 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Kategori</option>
                @foreach($categories as $c)
                    <option value="{{ $c->id }}" @selected((string) request('category_id') === (string) $c->id)>{{ $c->nama }} @if($c->is_vehicle) (Kendaraan) @endif</option>
                @endforeach
            </select>
            <select name="kondisi" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Kondisi</option>
                @foreach(\App\Models\SarprasAsset::CONDITIONS as $cond)
                    <option value="{{ $cond }}" @selected(request('kondisi') === $cond)>{{ $cond }}</option>
                @endforeach
            </select>
            <div class="lg:col-span-3 flex gap-1.5">
                <select name="sumber" class="flex-1 min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                    <option value="">Semua Sumber</option>
                    @foreach(\App\Models\SarprasAsset::SOURCES as $src)
                        <option value="{{ $src }}" @selected(request('sumber') === $src)>{{ $src }}</option>
                    @endforeach
                </select>
                <a href="{{ route('sarpras.index', ['tab' => 'aset']) }}" data-sarpras-reset
                   class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-100 shrink-0 {{ request()->anyFilled(['q', 'category_id', 'kondisi', 'sumber']) ? '' : 'hidden' }}">
                    Reset
                </a>
            </div>
        </form>

        <!-- Bulk Action Bar (Muncul saat >= 1 aset dicentang) -->
        @if(kdkmp_can('sarpras', 'can_delete'))
            <div x-show="selectedIds.length > 0" x-cloak x-transition
                 class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs">
                <div class="flex items-center gap-2 font-bold text-rose-900">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-rose-600 text-white text-[11px] font-extrabold" x-text="selectedIds.length"></span>
                    <span>aset dipilih</span>
                    <button type="button" @click="clearSelection()" class="ml-1 text-[11px] underline text-slate-600 hover:text-slate-900 cursor-pointer">
                        Batal Pilih
                    </button>
                </div>
                <button type="button" @click="submitBulkDelete()" :disabled="bulkDeleting"
                        class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 disabled:opacity-60 text-white font-bold shadow-2xs cursor-pointer transition inline-flex items-center gap-1.5">
                    <span x-show="!bulkDeleting">🗑️ Hapus Terpilih</span>
                    <span x-show="bulkDeleting" x-cloak class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-full border-2 border-white border-t-transparent animate-spin"></span>
                        Menghapus...
                    </span>
                </button>
            </div>
        @endif

        <!-- Tabel Aset (AJAX Swap Area) -->
        <div class="relative">
            <div data-sarpras-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>
            <div data-sarpras-swap="table" class="space-y-3 transition-opacity duration-150">
                <script type="application/json" data-sarpras-page-ids>@json($assets->pluck('id')->map(fn ($id) => (int) $id)->values()->all())</script>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    @if(kdkmp_can('sarpras', 'can_delete'))
                        <th class="px-3 py-3 text-center w-9">
                            <input type="checkbox"
                                   :checked="allSelected"
                                   x-effect="$el.indeterminate = someSelected"
                                   @change="toggleSelectAll()"
                                   title="Pilih semua aset di halaman ini"
                                   class="rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer">
                        </th>
                    @endif
                    <th class="px-3 py-3 text-center w-10">No</th>
                    <th class="px-3.5 py-3 text-left">Kode &amp; Nama Aset</th>
                    <th class="px-3.5 py-3 text-left">Kategori &amp; Tipe</th>
                    <th class="px-3.5 py-3 text-left">No. Seri / Plat &amp; Lokasi</th>
                    <th class="px-3.5 py-3 text-left">Perolehan</th>
                    <th class="px-3.5 py-3 text-center">Kondisi</th>
                    <th class="px-3.5 py-3 text-center">Foto</th>
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($assets as $idx => $a)
                    @php
                        $condBadge = match ($a->kondisi_saat_ini) {
                            'Baik' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'Rusak Ringan' => 'bg-amber-50 text-amber-800 border-amber-200',
                            'Dalam Perbaikan' => 'bg-sky-50 text-sky-800 border-sky-200',
                            'Rusak Berat', 'Hilang' => 'bg-rose-100 text-rose-800 border-rose-300',
                            default => 'bg-slate-100 text-slate-600 border-slate-200',
                        };
                        $aPayload = [
                            'id' => $a->id,
                            'kode_aset' => $a->kode_aset,
                            'category_id' => $a->category_id,
                            'kategori_nama' => $a->category?->nama ?? '-',
                            'is_vehicle' => (bool) $a->category?->is_vehicle,
                            'nama_aset' => $a->nama_aset,
                            'tipe_aset' => $a->tipe_aset,
                            'qty' => $a->qty,
                            'merk_tipe' => $a->merk_tipe ?: '',
                            'nomor_seri_atau_plat' => $a->nomor_seri_atau_plat ?: '',
                            'plat_nomor_list' => $a->category?->is_vehicle ? $a->effectivePlates() : [],
                            'is_vehicle' => (bool) ($a->category?->is_vehicle),
                            'lokasi_penempatan' => $a->lokasi_penempatan ?: '',
                            'penanggung_jawab' => $a->penanggung_jawab ?: '',
                            'sumber_perolehan' => $a->sumber_perolehan,
                            'tanggal_perolehan' => $a->tanggal_perolehan ? $a->tanggal_perolehan->format('Y-m-d') : '',
                            'tanggal_perolehan_label' => $a->tanggal_perolehan ? format_tanggal_id($a->tanggal_perolehan) : '-',
                            'nilai_perolehan_raw' => $a->nilai_perolehan !== null ? (float) $a->nilai_perolehan : '',
                            'nilai_perolehan_rp' => $a->nilai_perolehan !== null ? rupiah($a->nilai_perolehan) : '-',
                            'kondisi_saat_ini' => $a->kondisi_saat_ini,
                            'catatan' => $a->catatan ?: '',
                            'photos_raw' => $a->photos ?? [],
                            'photos' => collect($a->photos ?? [])->map(fn ($ph) => ! empty($ph['local_path']) ? asset($ph['local_path']) : '')->filter()->values()->all(),
                        ];
                    @endphp
                    <tr :class="selectedIds.includes({{ $a->id }}) ? 'bg-rose-50/40' : ''">
                        @if(kdkmp_can('sarpras', 'can_delete'))
                            <td class="px-3 py-2.5 text-center">
                                <input type="checkbox"
                                       :checked="selectedIds.includes({{ $a->id }})"
                                       @change="toggleRow({{ $a->id }})"
                                       aria-label="Pilih {{ $a->kode_aset }}"
                                       class="rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer">
                            </td>
                        @endif
                        <td class="px-3 py-2.5 text-center text-slate-500">{{ ($assets->firstItem() ?? 1) + $idx }}</td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-mono font-extrabold text-[#134E5E]">{{ $a->kode_aset }}</div>
                            <div class="font-bold text-slate-800">{{ $a->nama_aset }}</div>
                            @if($a->merk_tipe)
                                <div class="text-[11px] text-slate-500">{{ $a->merk_tipe }}</div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-semibold text-slate-800">
                                {{ $a->category?->nama ?? '-' }}
                                @if($a->category?->is_vehicle)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 text-[10px] font-bold">🚗 BBM</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500">
                                {{ $a->tipe_aset === 'massal' ? "Massal (Qty: {$a->qty})" : 'Unit Utama (1 Unit)' }}
                            </div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            @if($a->category?->is_vehicle && ! empty($a->effectivePlates()))
                                <div class="flex flex-wrap gap-1 mb-0.5">
                                    @foreach($a->effectivePlates() as $pl)
                                        <span class="px-1.5 py-0.5 rounded border text-[10px] font-mono font-bold {{ $pl === \App\Models\SarprasAsset::NO_PLATE_LABEL ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-sky-50 border-sky-200 text-sky-900' }}">{{ $pl }}</span>
                                    @endforeach
                                </div>
                            @else
                                <div class="font-mono text-slate-800 font-semibold">{{ $a->nomor_seri_atau_plat ?: '-' }}</div>
                            @endif
                            <div class="text-[11px] text-slate-500">{{ $a->lokasi_penempatan ?: '-' }} &bull; PJ: {{ $a->penanggung_jawab ?: '-' }}</div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-semibold text-slate-700">{{ $a->sumber_perolehan }}</div>
                            <div class="text-[11px] text-slate-500">
                                {{ $a->tanggal_perolehan ? format_tanggal_id($a->tanggal_perolehan) : '-' }}
                                @if($a->nilai_perolehan !== null) &bull; {{ rupiah($a->nilai_perolehan) }} @endif
                            </div>
                        </td>
                        <td class="px-3.5 py-2.5 text-center">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full border text-[10px] font-extrabold {{ $condBadge }}">
                                {{ $a->kondisi_saat_ini }}
                            </span>
                        </td>
                        <td class="px-3.5 py-2.5 text-center">
                            @if(!empty($a->photos))
                                <div class="flex justify-center gap-1">
                                    @foreach(array_slice($a->photos, 0, 2) as $ph)
                                        @if(!empty($ph['local_path']))
                                            <img src="{{ asset($ph['local_path']) }}" @click="window.openLightbox('{{ asset($ph['local_path']) }}', '{{ $a->nama_aset }}')" class="w-8 h-8 rounded-lg object-cover border cursor-zoom-in">
                                        @endif
                                    @endforeach
                                </div>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" @click='openDetail(@json($aPayload))' title="Detail Aset" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 cursor-pointer"><x-action-icon name="detail" /></button>
                                @if(kdkmp_can('sarpras', 'can_edit'))
                                    <button type="button" @click='openEditAsset(@json($aPayload))' title="Edit Aset" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white cursor-pointer transition"><x-action-icon name="edit" /></button>
                                @endif
                                @if(kdkmp_can('sarpras', 'can_delete'))
                                    <form action="{{ route('sarpras.aset.destroy', $a) }}" method="POST" data-sarpras-delete-confirm="Hapus aset {{ $a->kode_aset }} ({{ $a->nama_aset }})?">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Hapus Aset" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white cursor-pointer transition"><x-action-icon name="delete" /></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ kdkmp_can('sarpras', 'can_delete') ? 9 : 8 }}" class="py-10 text-center text-slate-400">Belum ada aset SARPRAS tercatat.</td></tr>
                @endforelse
                    </tbody>
                </table>
                </div>
                {{ $assets->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Detail Aset -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="detailData.nama_aset"></h3>
                    <p class="text-xs font-mono text-slate-500" x-text="detailData.kode_aset"></p>
                </div>
                <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>
            <div class="grid sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-4 rounded-2xl border border-slate-200">
                <div><span class="text-slate-500">Kategori:</span> <strong x-text="detailData.kategori_nama"></strong></div>
                <div><span class="text-slate-500">Tipe / Qty:</span> <strong x-text="detailData.tipe_aset === 'massal' ? 'Massal (' + detailData.qty + ')' : 'Unit (1)'"></strong></div>
                <div><span class="text-slate-500">Merk / Tipe:</span> <strong x-text="detailData.merk_tipe || '-'"></strong></div>
                <div>
                    <span class="text-slate-500" x-text="detailData.is_vehicle ? 'Plat Nomor Unit:' : 'No. Seri / Plat:'"></span>
                    <template x-if="detailData.is_vehicle && (detailData.plat_nomor_list || []).length > 0">
                        <div class="flex flex-wrap gap-1 mt-1">
                            <template x-for="(pl, pi) in detailData.plat_nomor_list" :key="pi">
                                <span class="px-1.5 py-0.5 rounded border bg-sky-50 border-sky-200 text-sky-900 font-mono font-bold text-[10.5px]" x-text="'Unit ' + (pi + 1) + ': ' + pl"></span>
                            </template>
                        </div>
                    </template>
                    <template x-if="!detailData.is_vehicle || (detailData.plat_nomor_list || []).length === 0">
                        <strong x-text="detailData.nomor_seri_atau_plat || '-'"></strong>
                    </template>
                </div>
                <div><span class="text-slate-500">Lokasi:</span> <strong x-text="detailData.lokasi_penempatan || '-'"></strong></div>
                <div><span class="text-slate-500">Penanggung Jawab:</span> <strong x-text="detailData.penanggung_jawab || '-'"></strong></div>
                <div><span class="text-slate-500">Sumber Perolehan:</span> <strong x-text="detailData.sumber_perolehan"></strong></div>
                <div><span class="text-slate-500">Tanggal / Nilai:</span> <strong x-text="(detailData.tanggal_perolehan_label || '-') + ' • ' + (detailData.nilai_perolehan_rp || '-')"></strong></div>
                <div class="sm:col-span-2"><span class="text-slate-500">Kondisi Saat Ini:</span> <strong x-text="detailData.kondisi_saat_ini"></strong></div>
                <div class="sm:col-span-2"><span class="text-slate-500">Catatan:</span> <div class="mt-0.5 whitespace-pre-line text-slate-700" x-text="detailData.catatan || '-'"></div></div>
            </div>
            <div x-show="(detailData.photos || []).length > 0">
                <div class="font-bold text-xs text-slate-700 mb-2">Foto Aset (Klik untuk Zoom)</div>
                <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                    <template x-for="(u, i) in (detailData.photos || [])" :key="i">
                        <img :src="u" @click="window.openLightbox(u, detailData.nama_aset)" class="aspect-square w-full rounded-xl object-cover border cursor-zoom-in">
                    </template>
                </div>
            </div>
            <div class="flex justify-end pt-2">
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Aset SARPRAS -->
    <div x-show="assetModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="assetModalOpen=false" class="bg-white rounded-3xl max-w-3xl w-full p-5 sm:p-6 my-8 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="assetEditMode ? 'Edit Data Aset SARPRAS' : 'Tambah Aset SARPRAS Baru'"></h3>
                <button type="button" @click="assetModalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>
            <form :action="assetActionUrl" method="POST" class="mt-4 space-y-3.5 text-xs">
                @csrf
                <template x-if="assetEditMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Kode Aset * <span class="font-normal text-slate-400">(Bebas edit / SRP / Agrinas)</span></label>
                        <input type="text" name="kode_aset" x-model="assetForm.kode_aset" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono uppercase">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Kategori *</label>
                        <select name="category_id" x-model="assetForm.category_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($activeCategories as $c)
                                <option value="{{ $c->id }}">{{ $c->nama }} @if($c->is_vehicle) (Kendaraan BBM) @endif</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Nama Aset *</label>
                        <input type="text" name="nama_aset" x-model="assetForm.nama_aset" required placeholder="Contoh: Freezer Box 200L / Pick-Up" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="grid sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Tipe Aset *</label>
                        <select name="tipe_aset" x-model="assetForm.tipe_aset" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="unit">Unit Utama (1 Unit)</option>
                            <option value="massal">Massal (Pakai Qty)</option>
                        </select>
                    </div>
                    <div x-show="assetForm.tipe_aset === 'massal'">
                        <label class="block font-bold mb-1">Jumlah (Qty) *</label>
                        <input type="number" min="1" name="qty" x-model.number="assetForm.qty" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Merk / Tipe</label>
                        <input type="text" name="merk_tipe" x-model="assetForm.merk_tipe" placeholder="Mis. Sharp / Daihatsu GranMax" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div x-show="!isVehicleSelected" :class="assetForm.tipe_aset === 'unit' ? 'sm:col-span-2' : ''">
                        <label class="block font-bold mb-1">No. Seri / Identitas</label>
                        <input type="text" name="nomor_seri_atau_plat" :disabled="isVehicleSelected" x-model="assetForm.nomor_seri_atau_plat" placeholder="Mis. SN123456..." class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                    </div>
                </div>

                <!-- Input Dinamis Plat Nomor Per Unit (khusus kategori is_vehicle = true) -->
                <div x-show="isVehicleSelected" x-cloak class="p-3.5 rounded-2xl bg-sky-50/70 border border-sky-200 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-bold text-sky-900">
                            🚗 Plat Nomor per Unit Kendaraan (<span x-text="effectivePlateCount"></span> unit) *
                        </div>
                        <div class="text-[10.5px] text-sky-700">Auto-format: <code class="font-mono font-bold">g5678bb</code> &rarr; <code class="font-mono font-bold">G 5678 BB</code></div>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-2.5">
                        <template x-for="(pl, idx) in assetForm.plat_nomor_list" :key="idx">
                            <div class="flex flex-col gap-1 bg-white p-2.5 rounded-xl border border-sky-200/80">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="text-[11px] font-extrabold text-slate-700" x-text="'Unit ' + (idx + 1) + ' *'"></label>
                                    <label class="inline-flex items-center gap-1 text-[10.5px] text-slate-600 cursor-pointer">
                                        <input type="hidden" :name="`plat_belum_ada[${idx}]`" value="0">
                                        <input type="checkbox" :name="`plat_belum_ada[${idx}]`" value="1" x-model="assetForm.plat_belum_ada[idx]" @change="toggleBelumAdaPlat(idx)" class="rounded border-slate-300 text-amber-600">
                                        <span>Belum ada plat</span>
                                    </label>
                                </div>
                                <input type="text"
                                       :name="`plat_nomor_list[${idx}]`"
                                       x-model="assetForm.plat_nomor_list[idx]"
                                       :readonly="Boolean(assetForm.plat_belum_ada[idx])"
                                       @blur="if (!assetForm.plat_belum_ada[idx]) assetForm.plat_nomor_list[idx] = normalizePlateClient(assetForm.plat_nomor_list[idx])"
                                       :required="isVehicleSelected && !assetForm.plat_belum_ada[idx]"
                                       placeholder="Contoh: G 5678 BB"
                                       class="w-full rounded-lg border px-2.5 py-1.5 font-mono font-bold uppercase text-xs"
                                       :class="assetForm.plat_belum_ada[idx] ? 'border-amber-300 bg-amber-50 text-amber-800 cursor-not-allowed' : 'border-slate-300 bg-white text-slate-900'">
                            </div>
                        </template>
                    </div>
                    <div x-show="duplicatePlateWarning" x-cloak class="text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-1.5" x-text="'⚠️ ' + duplicatePlateWarning"></div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Lokasi Penempatan</label>
                        <input type="text" name="lokasi_penempatan" x-model="assetForm.lokasi_penempatan" placeholder="Mis. Area Kasir / Gudang / Garasi" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Penanggung Jawab</label>
                        <input type="text" name="penanggung_jawab" x-model="assetForm.penanggung_jawab" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Kondisi Saat Ini *</label>
                        <select name="kondisi_saat_ini" x-model="assetForm.kondisi_saat_ini" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            @foreach(\App\Models\SarprasAsset::CONDITIONS as $cond)
                                <option value="{{ $cond }}">{{ $cond }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Sumber Perolehan *</label>
                        <select name="sumber_perolehan" x-model="assetForm.sumber_perolehan" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\SarprasAsset::SOURCES as $src)
                                <option value="{{ $src }}">{{ $src }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Tanggal Perolehan</label>
                        <input type="date" name="tanggal_perolehan" x-model="assetForm.tanggal_perolehan" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Nilai Perolehan (Rp)</label>
                        <input type="number" step="1" min="0" name="nilai_perolehan" x-model="assetForm.nilai_perolehan" placeholder="Opsional" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold mb-1">Catatan Aset</label>
                    <textarea name="catatan" x-model="assetForm.catatan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>

                <template x-if="assetModalOpen && assetFormKey > 0">
                    <x-photo-uploader name="photos" :max-files="5" initial-expr="assetForm.photos" label="Foto Aset SARPRAS (Maks. 5 Foto — Telegram Cloud)" />
                </template>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="assetModalOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">Simpan Aset</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Kelola Kategori SARPRAS (Jadi Satu di Tab 1) -->
    <div x-show="catModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="catModalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-6 my-8 max-h-[92vh] overflow-y-auto space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]">Kelola Kategori Aset SARPRAS</h3>
                    <p class="text-[11px] text-slate-500">Centang <strong>Kendaraan BBM</strong> agar aset pada kategori ini otomatis muncul di Tab 4: BBM Kendaraan.</p>
                </div>
                <button type="button" @click="catModalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>

            <!-- Form Tambah / Edit Kategori -->
            <form :action="catActionUrl" method="POST" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-3 text-xs">
                @csrf
                <template x-if="catEditMode"><input type="hidden" name="_method" value="PUT"></template>
                <div class="grid sm:grid-cols-12 gap-2.5 items-end">
                    <div class="sm:col-span-5">
                        <label class="block font-bold mb-1" x-text="catEditMode ? 'Edit Nama Kategori *' : 'Nama Kategori Baru *'"></label>
                        <input type="text" name="nama" x-model="catForm.nama" required placeholder="Contoh: Alat Berat / Genset" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div class="sm:col-span-4 flex flex-col gap-1.5">
                        <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                            <input type="hidden" name="is_vehicle" value="0">
                            <input type="checkbox" name="is_vehicle" value="1" x-model="catForm.is_vehicle" class="rounded border-slate-300 text-[#134E5E]">
                            <span>🚗 Kendaraan (Tab BBM)</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="catForm.is_active" class="rounded border-slate-300 text-[#16A34A]">
                            <span>Status Aktif</span>
                        </label>
                    </div>
                    <div class="sm:col-span-3 flex gap-1.5 justify-end">
                        <button x-show="catEditMode" type="button" @click="resetCatForm()" class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-600 font-bold cursor-pointer">Batal</button>
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer" x-text="catEditMode ? 'Update' : '+ Tambah'"></button>
                    </div>
                </div>
            </form>

            <!-- Daftar Kategori -->
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-slate-100 text-slate-700">
                        <tr>
                            <th class="px-3 py-2 text-left">Kategori</th>
                            <th class="px-3 py-2 text-center">Kendaraan BBM</th>
                            <th class="px-3 py-2 text-center">Aset</th>
                            <th class="px-3 py-2 text-center">Status</th>
                            <th class="px-3 py-2 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($categories as $c)
                            @php
                                $catRow = ['id' => $c->id, 'nama' => $c->nama, 'is_vehicle' => (bool) $c->is_vehicle, 'is_active' => (bool) $c->is_active];
                            @endphp
                            <tr>
                                <td class="px-3 py-2 font-bold text-slate-800">{{ $c->nama }}</td>
                                <td class="px-3 py-2 text-center">
                                    @if($c->is_vehicle)
                                        <span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[10px] font-bold">Ya (Kendaraan)</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-center font-mono font-bold">{{ $c->assets_count }}</td>
                                <td class="px-3 py-2 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $c->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $c->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                <td class="px-3 py-2 text-center whitespace-nowrap">
                                    <div class="inline-flex gap-1">
                                        <button type="button" @click='editCat(@json($catRow))' class="px-2 py-1 rounded bg-[#134E5E]/10 text-[#134E5E] text-[10px] font-bold cursor-pointer">Edit</button>
                                        <form action="{{ route('sarpras.kategori.destroy', $c) }}" method="POST" data-sarpras-delete-confirm="Hapus kategori {{ $c->nama }}?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="px-2 py-1 rounded bg-rose-50 text-rose-600 text-[10px] font-bold cursor-pointer">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Import Excel (.xlsx) 2 Tahap -->
    <div x-show="importOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/55 backdrop-blur-xs overflow-y-auto" @keydown.escape.window="closeImportModal()">
        <div @click.outside="closeImportModal()" class="bg-white rounded-3xl max-w-4xl w-full p-5 sm:p-6 my-8 max-h-[92vh] overflow-y-auto space-y-4 text-xs">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]">Import Data Aset SARPRAS (.xlsx)</h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Tahap 1: Preview &amp; validasi kolom (<code class="font-mono">nama_aset</code> &amp; <code class="font-mono">qty</code> wajib).
                        Tahap 2: Simpan ke database &amp; unduh otomatis file log <code class="font-mono">.txt</code>.
                    </p>
                </div>
                <button type="button" @click="closeImportModal()" class="text-slate-400 hover:text-slate-700 cursor-pointer text-base">&times;</button>
            </div>

            <!-- Upload Bar -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center gap-3">
                <div class="flex-1">
                    <label class="block font-bold text-slate-700 mb-1">Pilih File Excel (.xlsx)</label>
                    <input type="file" accept=".xlsx" x-ref="importFileInput" class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-teal-100 file:text-[#134E5E] file:font-bold">
                </div>
                <button type="button" @click="runImportPreview()" :disabled="importLoading"
                        class="px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-60 text-white font-bold cursor-pointer shrink-0 transition"
                        x-text="importLoading ? 'Memproses...' : '🔍 Preview & Validasi'"></button>
            </div>

            <div x-show="importError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold" x-text="importError"></div>

            <!-- Hasil Commit & Unduh Log .txt -->
            <div x-show="importCommitResult" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-300 space-y-2.5">
                <div class="font-extrabold text-sm text-emerald-900" x-text="importCommitResult?.message"></div>
                <div class="flex flex-wrap items-center gap-2">
                    <a :href="importCommitResult?.log_url" :download="importCommitResult?.log_filename"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold transition">
                        📄 Unduh Ulang Log Import (.txt)
                    </a>
                    <span class="text-[11px] text-emerald-800 font-mono" x-text="importCommitResult?.log_filename"></span>
                </div>
            </div>

            <!-- Tabel Preview -->
            <template x-if="importPreview">
                <div class="space-y-3">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <div class="p-2.5 rounded-xl bg-slate-100"><div class="text-slate-500">Total Baris</div><strong class="text-base" x-text="importPreview.summary.total"></strong></div>
                        <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-800"><div>🟢 Baru</div><strong class="text-base" x-text="importPreview.summary.new"></strong></div>
                        <div class="p-2.5 rounded-xl bg-sky-50 text-sky-800"><div>🔵 Update</div><strong class="text-base" x-text="importPreview.summary.update"></strong></div>
                        <div class="p-2.5 rounded-xl bg-rose-50 text-rose-800"><div>🔴 Error / Dilewati</div><strong class="text-base" x-text="importPreview.summary.error"></strong></div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="inline-flex gap-1 p-1 rounded-xl bg-slate-100 font-bold">
                            <button type="button" @click="importFilter = 'all'" :class="importFilter === 'all' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg cursor-pointer">Semua</button>
                            <button type="button" @click="importFilter = 'new'" :class="importFilter === 'new' ? 'bg-emerald-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg cursor-pointer">Baru</button>
                            <button type="button" @click="importFilter = 'update'" :class="importFilter === 'update' ? 'bg-sky-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg cursor-pointer">Update</button>
                            <button type="button" @click="importFilter = 'error'" :class="importFilter === 'error' ? 'bg-rose-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg cursor-pointer">Error</button>
                        </div>
                        <label x-show="importPreview.summary.error > 0" class="inline-flex items-center gap-2 font-semibold text-slate-700 cursor-pointer">
                            <input type="checkbox" x-model="importSkipErrors" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Lewati baris error &amp; simpan baris yang valid saja</span>
                        </label>
                    </div>

                    <div class="overflow-x-auto max-h-72 rounded-xl border border-slate-200">
                        <table class="w-full text-[11px]">
                            <thead class="bg-slate-100 text-slate-700 sticky top-0">
                                <tr>
                                    <th class="px-2.5 py-2 text-center">Baris</th>
                                    <th class="px-2.5 py-2 text-left">Kode Aset</th>
                                    <th class="px-2.5 py-2 text-left">Nama Aset</th>
                                    <th class="px-2.5 py-2 text-left">Kategori</th>
                                    <th class="px-2.5 py-2 text-center">Qty</th>
                                    <th class="px-2.5 py-2 text-center">Status</th>
                                    <th class="px-2.5 py-2 text-left">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="row in filteredImportRows" :key="row.row_number">
                                    <tr :class="row.status === 'error' ? 'bg-rose-50/60' : (row.status === 'update' ? 'bg-sky-50/40' : '')">
                                        <td class="px-2.5 py-1.5 text-center font-mono text-slate-500" x-text="row.row_number"></td>
                                        <td class="px-2.5 py-1.5 font-mono font-bold text-[#134E5E]" x-text="row.kode_aset || '(Auto SRP)'"></td>
                                        <td class="px-2.5 py-1.5 font-semibold text-slate-800" x-text="row.nama_aset || '-'"></td>
                                        <td class="px-2.5 py-1.5 text-slate-600" x-text="row.kategori_resolved"></td>
                                        <td class="px-2.5 py-1.5 text-center font-mono font-bold" x-text="row.qty_raw !== '' ? row.qty_raw : row.qty"></td>
                                        <td class="px-2.5 py-1.5 text-center whitespace-nowrap">
                                            <span x-show="row.status === 'new'" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">🟢 Baru</span>
                                            <span x-show="row.status === 'update'" class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-bold">🔵 Update</span>
                                            <span x-show="row.status === 'error'" class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold">🔴 Error</span>
                                        </td>
                                        <td class="px-2.5 py-1.5 text-slate-600" x-text="row.message"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" @click="closeImportModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 font-bold text-slate-700 cursor-pointer" x-text="importCommitResult ? 'Tutup' : 'Batal'"></button>
                <button type="button" x-show="importPreview && !importCommitResult && (importPreview.summary.new + importPreview.summary.update) > 0"
                        @click="commitImport()" :disabled="importLoading"
                        class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-60 text-white font-bold cursor-pointer transition">
                    ✅ Konfirmasi &amp; Simpan ke Database
                </button>
            </div>
        </div>
    </div>
</div>

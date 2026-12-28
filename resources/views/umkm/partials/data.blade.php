@php
    $canCreate = kdkmp_can('umkm', 'can_create');
    $canEdit = kdkmp_can('umkm', 'can_edit');
    $canDelete = kdkmp_can('umkm', 'can_delete');
    $canExport = kdkmp_can('umkm', 'can_export');

    $legalBadge = static function (string $status, string $label): string {
        return match ($status) {
            'punya' => '<span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">'.$label.': Punya</span>',
            'proses' => '<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">'.$label.': Proses</span>',
            default => '<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px] font-semibold">'.$label.': Belum</span>',
        };
    };

    $umkmJsMap = $umkms->getCollection()->mapWithKeys(function ($u) {
        $photos = collect((array) ($u->photos ?? []))
            ->filter(fn ($p) => is_array($p) && ! empty($p['file_id']))
            ->map(fn ($p) => [
                'id' => (string) ($p['id'] ?? $p['file_id']),
                'file_id' => $p['file_id'],
                'original_name' => $p['original_name'] ?? 'foto.jpg',
                'file_size' => (int) ($p['file_size'] ?? 0),
                'url' => route('umkm.foto', ['fileId' => $p['file_id']]),
            ])->values()->all();

        return [$u->id => [
            'id' => $u->id,
            'customer_id' => $u->customer_id,
            'business_name' => $u->business_name,
            'owner_name' => $u->owner_name,
            'nik' => $u->nik ?? '',
            'nik_masked' => $u->nik_masked,
            'whatsapp' => $u->whatsapp ?? '',
            'whatsapp_url' => $u->whatsapp_url,
            'classification_id' => $u->classification_id,
            'classification_name' => $u->classification?->name ?? '-',
            'partnership_type_id' => $u->partnership_type_id,
            'partnership_name' => $u->partnershipType?->name ?? '-',
            'challenge_id' => $u->challenge_id,
            'challenge_name' => $u->challenge?->name ?? '-',
            'main_products' => $u->main_products,
            'production_capacity' => $u->production_capacity ?? '',
            'established_year' => $u->established_year ?? '',
            'employees_count' => $u->employees_count ?? 1,
            'province_code' => $u->province_code ?? '',
            'province_name' => $u->province_name ?? '',
            'regency_code' => $u->regency_code ?? '',
            'regency_name' => $u->regency_name ?? '',
            'district_code' => $u->district_code ?? '',
            'district_name' => $u->district_name ?? '',
            'village_code' => $u->village_code ?? '',
            'village_name' => $u->village_name ?? '',
            'full_region' => $u->full_region_label,
            'address_detail' => $u->address_detail,
            'maps_url' => $u->maps_url ?? '',
            'nib_status' => $u->nib_status ?? 'belum',
            'nib_number' => $u->nib_number ?? '',
            'halal_status' => $u->halal_status ?? 'belum',
            'halal_number' => $u->halal_number ?? '',
            'pirt_bpom_status' => $u->pirt_bpom_status ?? 'belum',
            'pirt_bpom_number' => $u->pirt_bpom_number ?? '',
            'has_npwp' => (bool) $u->has_npwp,
            'is_active' => (bool) $u->is_active,
            'notes' => $u->notes ?? '',
            'supplier_kode' => $u->supplier?->kode,
            'supplier_nama' => $u->supplier?->nama,
            'photos' => $photos,
        ]];
    })->all();
@endphp

<div data-kdkmp-partial-zone="umkm-data">
<script type="application/json" data-kdkmp-json-sync="KDKMP_UMKM_MAP">@json($umkmJsMap)</script>
<script type="application/json" data-kdkmp-json-sync="KDKMP_UMKM_CUSTOMERS">@json($customersQuickPick)</script>
<div x-data="kdkmpUmkmPage()" class="space-y-5">
    <!-- KPI Ringkasan -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
            <div class="text-slate-500 font-semibold">Total UMKM Terdata</div>
            <div class="text-2xl font-black text-[#134E5E] mt-1">{{ number_format($stats['total']) }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Pelaku usaha terdaftar internal</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-2xs">
            <div class="text-emerald-700 font-semibold">Memiliki NIB</div>
            <div class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($stats['nib_punya']) }}</div>
            <div class="text-[11px] text-emerald-600/80 mt-0.5">Nomor Induk Berusaha aktif</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-sky-200 shadow-2xs">
            <div class="text-sky-800 font-semibold">Bersertifikat Halal</div>
            <div class="text-2xl font-black text-sky-700 mt-1">{{ number_format($stats['halal_punya']) }}</div>
            <div class="text-[11px] text-sky-600/80 mt-0.5">Produk tersertifikasi Halal</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-2xs">
            <div class="text-amber-800 font-semibold">Mitra Koperasi / KDKMP</div>
            <div class="text-2xl font-black text-amber-700 mt-1">{{ number_format($stats['mitra_aktif']) }}</div>
            <div class="text-[11px] text-amber-700/80 mt-0.5">Konsinyasi, pemasok &amp; mitra rutin</div>
        </div>
    </div>

    <!-- Header & Toolbar -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between lg:gap-6">
            <div class="min-w-0 flex-1 space-y-1">
                <h1 class="text-lg sm:text-xl font-bold text-slate-800 leading-snug">Pendataan &amp; Kemitraan UMKM Desa</h1>
                <p class="text-xs sm:text-sm text-slate-600 max-w-2xl leading-relaxed">
                    Database internal pelaku UMKM binaan &amp; mitra KDKMP, wilayah administrasi Indonesia, legalitas (NIB/Halal/PIRT), serta galeri foto di Telegram Cloud (maks. 5 foto, &le; 1 MB).
                </p>
            </div>

            <div class="w-full lg:w-auto shrink-0 flex flex-wrap items-center gap-2 lg:justify-end">
                <!-- Dropdown Cetak & Ekspor (Sekunder) -->
                <div class="relative" x-data="{ exportMenuOpen: false }" @click.outside="exportMenuOpen = false" @keydown.escape.window="exportMenuOpen = false">
                    <button
                        type="button"
                        @click="exportMenuOpen = !exportMenuOpen"
                        aria-haspopup="menu"
                        :aria-expanded="exportMenuOpen ? 'true' : 'false'"
                        class="h-9 px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer"
                    >
                        <svg class="w-4 h-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659"/>
                        </svg>
                        <span>Cetak &amp; Ekspor</span>
                        <svg class="w-3.5 h-3.5 shrink-0 text-slate-400 transition-transform" :class="{ 'rotate-180': exportMenuOpen }" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <div
                        x-show="exportMenuOpen"
                        x-cloak
                        x-transition.opacity.duration.150ms
                        role="menu"
                        class="absolute left-0 lg:left-auto lg:right-0 mt-1.5 w-52 rounded-xl border border-slate-200 bg-white shadow-lg py-1.5 z-40"
                    >
                        <a href="{{ route('umkm.blangko.pdf') }}"
                           target="_blank"
                           role="menuitem"
                           @click="exportMenuOpen = false"
                           class="w-full px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 flex items-center gap-2 whitespace-nowrap transition">
                            <svg class="w-4 h-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                            </svg>
                            <span>Blangko PDF</span>
                        </a>
                        <a href="{{ route('umkm.template') }}"
                           role="menuitem"
                           @click="exportMenuOpen = false"
                           class="w-full px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 flex items-center gap-2 whitespace-nowrap transition">
                            <svg class="w-4 h-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                            </svg>
                            <span>Template .xlsx</span>
                        </a>
                        @if($canExport)
                            <a href="{{ route('umkm.export', request()->only(['q', 'classification_id', 'partnership_type_id', 'nib_status', 'halal_status', 'verification_status'])) }}"
                               role="menuitem"
                               @click="exportMenuOpen = false"
                               class="w-full px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 flex items-center gap-2 whitespace-nowrap transition">
                                <svg class="w-4 h-4 shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                                </svg>
                                <span>Export Excel</span>
                            </a>
                            <a href="{{ route('umkm.pdf', request()->only(['q', 'classification_id', 'partnership_type_id', 'nib_status', 'halal_status', 'verification_status'])) }}"
                               target="_blank"
                               role="menuitem"
                               title="Preview &amp; Cetak A4 (Kop Surat)"
                               @click="exportMenuOpen = false"
                               class="w-full px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 flex items-center gap-2 whitespace-nowrap transition">
                                <svg class="w-4 h-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659"/>
                                </svg>
                                <span>Cetak A4</span>
                            </a>
                        @endif
                        @if($canCreate)
                            <div class="my-1 border-t border-slate-100"></div>
                            <button type="button"
                                    role="menuitem"
                                    @click="exportMenuOpen = false; openImportModal()"
                                    class="w-full px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 flex items-center gap-2 whitespace-nowrap cursor-pointer transition">
                                <svg class="w-4 h-4 shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                                </svg>
                                <span>Import Excel</span>
                            </button>
                        @endif
                    </div>
                </div>

                @if($canCreate || $canEdit)
                    <button type="button" @click="inviteOpen = true"
                            class="h-9 px-3 rounded-lg border border-[#134E5E] bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-xs font-medium inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244"/>
                        </svg>
                        <span>Link Publik</span>
                    </button>
                @endif

                @if($canCreate)
                    <button type="button" @click="openCreateModal()"
                            class="h-9 px-3.5 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap shadow-xs transition cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                        </svg>
                        <span>Tambah UMKM</span>
                    </button>
                @endif
            </div>
        </div>

        @if(($pendingCount ?? 0) > 0)
            <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-amber-950">
                <div>
                    Ada <strong>{{ $pendingCount }}</strong> pendaftaran UMKM mandiri yang <strong>Menunggu Verifikasi</strong>. Data tidak aktif sampai Anda menyetujuinya.
                </div>
                <a href="{{ route('umkm.index', ['tab' => 'data', 'verification_status' => 'pending']) }}"
                   class="px-3 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] transition">
                    Tampilkan Pending
                </a>
            </div>
        @endif

        <!-- Filter Bar -->
        <form method="GET" action="{{ route('umkm.index') }}" class="flex flex-wrap items-end gap-2.5 pt-3 border-t border-slate-100">
            <input type="hidden" name="tab" value="data">
            <div class="flex-1 min-w-[200px]">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari UMKM / Pemilik / Produk</label>
                <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama usaha, pemilik, produk, NIK, desa..."
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Klasifikasi Usaha</label>
                <select name="classification_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Sektor</option>
                    @foreach($classifications as $cls)
                        <option value="{{ $cls->id }}" @selected((int) ($filters['classification_id'] ?? 0) === $cls->id)>{{ $cls->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Kemitraan</label>
                <select name="partnership_type_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Kemitraan</option>
                    @foreach($partnershipTypes as $pt)
                        <option value="{{ $pt->id }}" @selected((int) ($filters['partnership_type_id'] ?? 0) === $pt->id)>{{ $pt->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Status NIB</label>
                <select name="nib_status" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua NIB</option>
                    <option value="punya" @selected(($filters['nib_status'] ?? '') === 'punya')>Punya NIB</option>
                    <option value="proses" @selected(($filters['nib_status'] ?? '') === 'proses')>Proses NIB</option>
                    <option value="belum" @selected(($filters['nib_status'] ?? '') === 'belum')>Belum Punya NIB</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Sertifikat Halal</label>
                <select name="halal_status" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Halal</option>
                    <option value="punya" @selected(($filters['halal_status'] ?? '') === 'punya')>Punya Halal</option>
                    <option value="proses" @selected(($filters['halal_status'] ?? '') === 'proses')>Proses Halal</option>
                    <option value="belum" @selected(($filters['halal_status'] ?? '') === 'belum')>Belum Halal</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Verifikasi</label>
                <select name="verification_status" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Status</option>
                    <option value="pending" @selected(($filters['verification_status'] ?? '') === 'pending')>Menunggu Verifikasi</option>
                    <option value="approved" @selected(($filters['verification_status'] ?? '') === 'approved')>Disetujui</option>
                    <option value="rejected" @selected(($filters['verification_status'] ?? '') === 'rejected')>Ditolak</option>
                </select>
            </div>

            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Filter</button>
            @if(array_filter($filters))
                <a href="{{ route('umkm.index', ['tab' => 'data']) }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
            @endif
        </form>

        <!-- Rows per page -->
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs pt-1">
            <div class="text-slate-500">Menampilkan <strong>{{ $umkms->total() }}</strong> pelaku UMKM terdata.</div>
            <form method="GET" action="{{ route('umkm.index') }}" class="flex items-center gap-2">
                @foreach(request()->except('per_page', 'page') as $k => $v)
                    @if($v !== null && $v !== '')
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                <span class="text-slate-500">Baris:</span>
                <select name="per_page" onchange="this.form.submit()" class="rounded-lg border border-slate-200 px-2 py-1 text-xs font-semibold">
                    @foreach([12, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" @selected((int) ($perPage ?? 12) === $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-2.5 text-center w-10">No</th>
                        <th class="px-3 py-2.5 text-left">Usaha &amp; Pemilik</th>
                        <th class="px-3 py-2.5 text-left">Klasifikasi &amp; Kemitraan</th>
                        <th class="px-3 py-2.5 text-left">Produk Utama</th>
                        <th class="px-3 py-2.5 text-left">Desa / Alamat</th>
                        <th class="px-3 py-2.5 text-left">Legalitas</th>
                        <th class="px-3 py-2.5 text-center w-24">Foto</th>
                        <th class="px-3 py-2.5 text-center w-44">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($umkms as $idx => $u)
                        @php $photoCount = count((array) ($u->photos ?? [])); @endphp
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-3 py-2.5 text-center font-semibold text-slate-600">{{ $umkms->firstItem() + $idx }}</td>
                            <td class="px-3 py-2.5">
                                <div class="font-extrabold text-slate-800 flex flex-wrap items-center gap-1.5">
                                    <span>{{ $u->business_name }}</span>
                                    @if(($u->verification_status ?? 'approved') === 'pending')
                                        <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 text-[9.5px] font-extrabold">Menunggu Verifikasi</span>
                                    @elseif(($u->verification_status ?? 'approved') === 'rejected')
                                        <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 border border-rose-200 text-[9.5px] font-bold">Ditolak</span>
                                    @elseif(! $u->is_active)
                                        <span class="px-1.5 py-0.5 rounded bg-slate-200 text-slate-600 text-[9px] font-bold">Non-Aktif</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-600">Pemilik: <strong>{{ $u->owner_name }}</strong></div>
                                <div class="text-[10px] text-slate-400">
                                    @if($u->nik) NIK: <span class="font-mono">{{ $u->nik_masked }}</span> @endif
                                    @if($u->whatsapp) &bull; WA: {{ $u->whatsapp }} @endif
                                </div>
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="inline-block px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[10px] font-bold">
                                    {{ $u->classification?->name ?? '-' }}
                                </span>
                                <div class="text-[11px] text-slate-700 font-semibold mt-1">{{ $u->partnershipType?->name ?? 'Belum diatur' }}</div>
                                @if($u->challenge)
                                    <div class="text-[10px] text-amber-700 mt-0.5">Kendala: {{ $u->challenge->name }}</div>
                                @endif
                                @if($u->supplier)
                                    <a href="{{ route('master.index', ['tab' => 'penyalur', 'q' => $u->supplier->kode]) }}"
                                       class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold hover:bg-indigo-100">
                                        ✓ Penyalur: {{ $u->supplier->kode }}
                                    </a>
                                @elseif($canCreate)
                                    <form method="POST" action="{{ route('umkm.sync-supplier', $u) }}" class="mt-1">
                                        @csrf
                                        <button type="submit"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 hover:bg-emerald-100 text-slate-700 hover:text-emerald-800 border border-slate-200 text-[10px] font-bold cursor-pointer transition">
                                            + Jadikan Penyalur
                                        </button>
                                    </form>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 max-w-[230px]">
                                <div class="text-slate-700 line-clamp-2">{{ $u->main_products }}</div>
                                <div class="text-[10px] text-slate-400 mt-0.5">
                                    @if($u->production_capacity) Kapasitas: {{ $u->production_capacity }} &bull; @endif
                                    {{ $u->employees_count }} TK
                                </div>
                            </td>
                            <td class="px-3 py-2.5 max-w-[210px]">
                                <div class="font-semibold text-slate-700">{{ $u->short_region_label }}</div>
                                <div class="text-[11px] text-slate-500 line-clamp-2">{{ $u->address_detail }}</div>
                                @if($u->maps_url)
                                    <a href="{{ $u->maps_url }}" target="_blank" rel="noopener"
                                       class="inline-flex items-center gap-1 mt-1 text-[10px] font-bold text-sky-700 hover:underline">
                                        📍 Buka Peta Maps
                                    </a>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="flex flex-wrap gap-1">
                                    {!! $legalBadge($u->nib_status, 'NIB') !!}
                                    {!! $legalBadge($u->halal_status, 'Halal') !!}
                                    {!! $legalBadge($u->pirt_bpom_status, 'PIRT') !!}
                                    @if($u->has_npwp)
                                        <span class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[10px] font-bold">NPWP</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <button type="button" @click="openDetailModal({{ $u->id }})"
                                        class="px-2 py-1 rounded-full text-[10px] font-bold cursor-pointer {{ $photoCount > 0 ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-100 text-slate-500 hover:bg-slate-200' }}">
                                    📷 {{ $photoCount }}/5 Foto
                                </button>
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1">
                                    @if($u->whatsapp_url)
                                        <a href="{{ $u->whatsapp_url }}" target="_blank" rel="noopener" title="Chat WhatsApp"
                                           class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white text-xs">
                                            💬
                                        </a>
                                    @endif
                                    <button type="button" @click="openDetailModal({{ $u->id }})" title="Detail & Galeri Foto"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer">
                                        <x-action-icon name="detail" />
                                    </button>
                                    <a href="{{ route('umkm.cetak.pdf', $u) }}"
                                       target="_blank"
                                       title="Cetak Profil &amp; Foto UMKM (A4)"
                                       aria-label="Cetak profil dan foto {{ $u->business_name }}"
                                       class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white hover:border-[#134E5E] hover:bg-teal-50 text-slate-700 hover:text-[#134E5E] whitespace-nowrap transition">
                                        <x-action-icon name="pdf" />
                                    </a>
                                    @if($canEdit)
                                        <button type="button" @click="openEditModal({{ $u->id }})" title="Edit UMKM"
                                                class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 cursor-pointer">
                                            <x-action-icon name="edit" />
                                        </button>
                                    @endif
                                    @if($canEdit && ($u->verification_status ?? 'approved') === 'pending')
                                        <form method="POST" action="{{ route('umkm.verify', $u) }}" class="inline-flex">
                                            @csrf
                                            <input type="hidden" name="decision" value="approved">
                                            <button type="submit" title="Setujui Pendaftaran" aria-label="Setujui {{ $u->business_name }}"
                                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 cursor-pointer transition">
                                                <x-action-icon name="check" />
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('umkm.verify', $u) }}" class="inline-flex" data-confirm="Tolak pendaftaran UMKM {{ $u->business_name }}?">
                                            @csrf
                                            <input type="hidden" name="decision" value="rejected">
                                            <button type="submit" title="Tolak Pendaftaran" aria-label="Tolak {{ $u->business_name }}"
                                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 cursor-pointer transition text-xs font-bold">
                                                &times;
                                            </button>
                                        </form>
                                    @endif
                                    @if($canDelete)
                                        <x-action-menu width="w-44">
                                            <form method="POST" action="{{ route('umkm.destroy', $u) }}" @submit.prevent="confirmDeleteUmkm($el, @js($u->business_name))">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="w-full px-3 py-2 flex items-center gap-2 hover:bg-rose-50 text-rose-600 font-semibold cursor-pointer">
                                                    <span>🗑️</span> Hapus UMKM
                                                </button>
                                            </form>
                                        </x-action-menu>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-slate-400">
                                Belum ada data pelaku UMKM desa pada filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Mobile Cards -->
        <div class="md:hidden space-y-3">
            @forelse($umkms as $u)
                @php $photoCount = count((array) ($u->photos ?? [])); @endphp
                <div class="rounded-2xl border border-slate-200 p-3.5 space-y-2.5 text-xs bg-white">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-extrabold text-slate-800 text-sm flex flex-wrap items-center gap-1.5">
                                <span>{{ $u->business_name }}</span>
                                @if(($u->verification_status ?? 'approved') === 'pending')
                                    <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 text-[9.5px] font-extrabold">Menunggu Verifikasi</span>
                                @elseif(($u->verification_status ?? 'approved') === 'rejected')
                                    <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 border border-rose-200 text-[9.5px] font-bold">Ditolak</span>
                                @endif
                            </div>
                            <div class="text-slate-600">Pemilik: <strong>{{ $u->owner_name }}</strong></div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold shrink-0">
                            {{ $u->classification?->name ?? '-' }}
                        </span>
                    </div>
                    <div class="text-slate-700"><strong>Produk:</strong> {{ $u->main_products }}</div>
                    <div class="text-[11px] text-slate-500">{{ $u->address_detail }} ({{ $u->short_region_label }})</div>
                    <div class="flex flex-wrap gap-1">
                        {!! $legalBadge($u->nib_status, 'NIB') !!}
                        {!! $legalBadge($u->halal_status, 'Halal') !!}
                        {!! $legalBadge($u->pirt_bpom_status, 'PIRT') !!}
                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">{{ $photoCount }}/5 Foto</span>
                        @if($u->supplier)
                            <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-bold">✓ Penyalur: {{ $u->supplier->kode }}</span>
                        @endif
                    </div>
                    <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            @if($u->whatsapp_url)
                                <a href="{{ $u->whatsapp_url }}" target="_blank" class="px-2.5 py-1 rounded-lg bg-emerald-500 text-white text-[11px] font-bold">💬 WA</a>
                            @endif
                            @if($u->maps_url)
                                <a href="{{ $u->maps_url }}" target="_blank" class="px-2.5 py-1 rounded-lg bg-sky-100 text-sky-800 text-[11px] font-bold">📍 Maps</a>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="openDetailModal({{ $u->id }})" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer">Detail</button>
                            @if($canEdit)
                                <button type="button" @click="openEditModal({{ $u->id }})" class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-800 text-[11px] font-bold cursor-pointer">Edit</button>
                            @endif
                            @if($canDelete)
                                <form method="POST" action="{{ route('umkm.destroy', $u) }}" @submit.prevent="confirmDeleteUmkm($el, @js($u->business_name))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer">Hapus</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-8 text-center text-xs text-slate-400">Belum ada data UMKM.</div>
            @endforelse
        </div>

        {{ $umkms->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Tambah / Edit UMKM -->
    <div x-show="formOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-3 sm:p-4" @keydown.escape.window="formOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-4xl max-h-[92vh] flex flex-col overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <div>
                    <h3 class="text-sm sm:text-base font-extrabold text-[#134E5E]" x-text="formMode === 'edit' ? 'Edit Profil UMKM Desa' : 'Tambah Data UMKM Desa'"></h3>
                    <p class="text-[11px] text-slate-500">Lengkapi profil usaha, alamat bertingkat, legalitas, dan foto (maks. 5 foto otomatis &le; 1 MB ke Telegram Cloud).</p>
                </div>
                <button type="button" @click="formOpen = false" class="p-1.5 rounded-lg hover:bg-slate-200 text-slate-500 cursor-pointer">&times;</button>
            </div>

            <form method="POST" :action="formAction()" enctype="multipart/form-data" class="flex-1 overflow-y-auto p-5 space-y-5 text-xs">
                @csrf
                <template x-if="formMode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <!-- Quick Pick Master Warga (Select2) + Scan KTP/KK AI -->
                <div class="rounded-xl border border-teal-200 bg-teal-50/60 p-3.5 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="font-extrabold text-[#134E5E]">Ambil Data Pemilik dari Master Warga (Opsional • Select2)</label>
                        <div class="flex flex-wrap items-center gap-2">
                            @if(kdkmp_ai_enabled())
                                <button type="button" @click="openAiKtpKkForUmkm()" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-amber-400 bg-amber-50 hover:bg-amber-100 text-amber-900 text-[11px] font-bold cursor-pointer">
                                    <span>🪪 Scan KTP / KK (AI)</span>
                                    <span class="px-1 py-0.5 rounded bg-amber-200/80 text-amber-950 font-mono text-[9px] font-bold">{{ kdkmp_ai_model() }}</span>
                                </button>
                            @endif
                            <button type="button" x-show="form.customer_id" @click="clearCustomerPick()" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Lepas Tautan Warga</button>
                        </div>
                    </div>
                    <x-select2-wilayah
                        codeModel="form.customer_id"
                        nameModel="form.customer_label"
                        codeInput="customer_id"
                        nameInput=""
                        optionsExpr="customersQuickPick"
                        placeholder="-- Cari & Pilih Warga Desa / Pemilik (Opsional) --"
                        onChange="applyCustomerPick()"
                    />
                </div>

                <!-- Identitas Usaha & Klasifikasi -->
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama Usaha / Brand <span class="text-rose-500">*</span></label>
                        <input type="text" name="business_name" x-model="form.business_name" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold" placeholder="Contoh: Keripik Tempe Berkah">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama Pemilik <span class="text-rose-500">*</span></label>
                        <input type="text" name="owner_name" x-model="form.owner_name" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold" placeholder="Nama lengkap pemilik">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">NIK Pemilik (16 Digit)</label>
                        <input type="text" name="nik" x-model="form.nik" maxlength="16" pattern="\d{16}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono" placeholder="3328xxxxxxxxxxxx">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nomor HP / WhatsApp</label>
                        <input type="text" name="whatsapp" x-model="form.whatsapp" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="08xxxxxxxxxx">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Klasifikasi / Sektor Usaha <span class="text-rose-500">*</span></label>
                        <select name="classification_id" x-model="form.classification_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                            <option value="">-- Pilih Sektor Usaha --</option>
                            @foreach($activeClassifications as $cls)
                                <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Jenis Kemitraan KDKMP</label>
                        <select name="partnership_type_id" x-model="form.partnership_type_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                            <option value="">-- Pilih Jenis Kemitraan --</option>
                            @foreach($activePartnerships as $pt)
                                <option value="{{ $pt->id }}">{{ $pt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Kendala / Kebutuhan Pembinaan</label>
                        <select name="challenge_id" x-model="form.challenge_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                            <option value="">-- Pilih Kendala Utama --</option>
                            @foreach($activeChallenges as $ch)
                                <option value="{{ $ch->id }}">{{ $ch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Kapasitas Produksi</label>
                        <input type="text" name="production_capacity" x-model="form.production_capacity" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="Contoh: 100 bungkus / minggu">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Thn Berdiri</label>
                            <input type="number" name="established_year" x-model="form.established_year" min="1945" max="{{ date('Y') + 1 }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="2020">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tenaga Kerja</label>
                            <input type="number" name="employees_count" x-model="form.employees_count" min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Daftar Produk Utama, Satuan &amp; Kisaran Harga <span class="text-rose-500">*</span></label>
                    <textarea name="main_products" x-model="form.main_products" required rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="Contoh: Keripik Singkong Balado 150gr (Rp 10.000/bks), Tape Ketan (Rp 15.000/pack)"></textarea>
                </div>

                <!-- Alamat Bertingkat API Wilayah Indonesia (Select2 seperti Data SDM) -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-extrabold text-slate-800 flex flex-wrap items-center gap-2">
                                <span>Alamat Wilayah (Select2 &bull; API `api.kodewilayah.web.id`)</span>
                                <template x-if="wilayahAiNote && wilayahAiNote.short_badge">
                                    <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold border"
                                          :class="wilayahAiNote.matched ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-900 border-amber-200'"
                                          x-text="wilayahAiNote.short_badge"></span>
                                </template>
                            </div>
                            <div class="text-[11px] text-slate-500">Cari &amp; pilih Provinsi &rarr; Kab/Kota &rarr; Kecamatan &rarr; Desa/Kelurahan (atau aktifkan input manual bila offline).</div>
                        </div>
                        <button type="button" @click="manualRegionMode = !manualRegionMode"
                                class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white text-[11px] font-bold text-slate-700 cursor-pointer"
                                x-text="manualRegionMode ? 'Gunakan Select2 Wilayah API' : 'Input Wilayah Manual (Offline)'"></button>
                    </div>

                    <template x-if="!manualRegionMode">
                        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                            <x-select2-wilayah
                                label="Provinsi"
                                codeModel="form.province_code"
                                nameModel="form.province_name"
                                codeInput="province_code"
                                nameInput="province_name"
                                optionsExpr="provinces"
                                placeholder="-- Pilih Provinsi --"
                                onChange="onProvinceChange()"
                            />
                            <x-select2-wilayah
                                label="Kabupaten / Kota"
                                codeModel="form.regency_code"
                                nameModel="form.regency_name"
                                codeInput="regency_code"
                                nameInput="regency_name"
                                optionsExpr="regencies"
                                placeholder="-- Pilih Kab/Kota --"
                                disabledExpr="!form.province_code"
                                onChange="onRegencyChange()"
                            />
                            <x-select2-wilayah
                                label="Kecamatan"
                                codeModel="form.district_code"
                                nameModel="form.district_name"
                                codeInput="district_code"
                                nameInput="district_name"
                                optionsExpr="districts"
                                placeholder="-- Pilih Kecamatan --"
                                disabledExpr="!form.regency_code"
                                onChange="onDistrictChange()"
                            />
                            <x-select2-wilayah
                                label="Desa / Kelurahan"
                                codeModel="form.village_code"
                                nameModel="form.village_name"
                                codeInput="village_code"
                                nameInput="village_name"
                                optionsExpr="villages"
                                placeholder="-- Pilih Desa/Kel --"
                                disabledExpr="!form.district_code"
                            />
                        </div>
                    </template>

                    <template x-if="manualRegionMode">
                        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Nama Provinsi</label>
                                <input type="text" name="province_name" x-model="form.province_name" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs" placeholder="Jawa Tengah">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Nama Kab / Kota</label>
                                <input type="text" name="regency_name" x-model="form.regency_name" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs" placeholder="Kabupaten Tegal">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Nama Kecamatan</label>
                                <input type="text" name="district_name" x-model="form.district_name" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs" placeholder="Dukuhturi">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Nama Desa / Kelurahan</label>
                                <input type="text" name="village_name" x-model="form.village_name" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs" placeholder="Lawatan">
                            </div>
                        </div>
                    </template>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Detail Alamat (Jalan / Dusun / RT / RW) <span class="text-rose-500">*</span></label>
                            <input type="text" name="address_detail" x-model="form.address_detail" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs" placeholder="Jl. Raya Lawatan RT 001/RW 003">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tautan Google Maps (Opsional)</label>
                            <input type="url" name="maps_url" x-model="form.maps_url" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs" placeholder="https://maps.google.com/?q=...">
                        </div>
                    </div>
                </div>

                <!-- Status Legalitas & Sertifikasi -->
                <div class="rounded-xl border border-slate-200 p-3.5 space-y-3">
                    <div class="font-extrabold text-slate-800">Status Legalitas &amp; Sertifikasi Usaha</div>
                    <div class="grid sm:grid-cols-3 gap-3">
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                            <label class="block font-bold text-slate-700">Status NIB</label>
                            <select name="nib_status" x-model="form.nib_status" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold">
                                <option value="belum">Belum Punya</option>
                                <option value="proses">Sedang Proses</option>
                                <option value="punya">Punya NIB</option>
                            </select>
                            <input type="text" name="nib_number" x-model="form.nib_number" placeholder="Nomor NIB (jika punya)" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-mono">
                        </div>
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                            <label class="block font-bold text-slate-700">Sertifikat Halal</label>
                            <select name="halal_status" x-model="form.halal_status" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold">
                                <option value="belum">Belum Punya</option>
                                <option value="proses">Sedang Proses</option>
                                <option value="punya">Punya Sertifikat Halal</option>
                            </select>
                            <input type="text" name="halal_number" x-model="form.halal_number" placeholder="Nomor Sertifikat Halal" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-mono">
                        </div>
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                            <label class="block font-bold text-slate-700">Izin PIRT / BPOM</label>
                            <select name="pirt_bpom_status" x-model="form.pirt_bpom_status" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold">
                                <option value="belum">Belum Punya</option>
                                <option value="proses">Sedang Proses</option>
                                <option value="punya">Punya PIRT / BPOM</option>
                            </select>
                            <input type="text" name="pirt_bpom_number" x-model="form.pirt_bpom_number" placeholder="Nomor PIRT / BPOM" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-mono">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-6 pt-1">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="has_npwp" value="1" x-model="form.has_npwp" class="rounded border-slate-300 text-[#134E5E]">
                            <span class="font-semibold text-slate-700">Sudah Memiliki NPWP Usaha / Pemilik</span>
                        </label>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-[#134E5E]">
                            <span class="font-semibold text-slate-700">Status UMKM Aktif</span>
                        </label>
                    </div>
                </div>

                <!-- Dokumentasi Foto (Telegram Cloud, Maks 5 Foto) -->
                <div class="rounded-xl border border-slate-200 p-3.5 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-extrabold text-slate-800">Foto Produk / Tempat Usaha (Maks. 5 Foto &bull; Telegram Cloud)</div>
                            <div class="text-[11px] text-slate-500">Setiap foto dikompres otomatis oleh server hingga &le; 1 MB (maks. 1280px) dan diunggah langsung ke Telegram Cloud.</div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold"
                              x-text="'Terpasang: ' + keptExistingPhotosCount() + '/5 foto • Sisa kuota: ' + remainingPhotoSlots()"></span>
                    </div>

                    <!-- Existing photos (in Edit mode) -->
                    <template x-if="form.existing_photos.length > 0">
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                            <template x-for="ph in form.existing_photos" :key="ph.id">
                                <div class="relative rounded-xl border overflow-hidden p-1.5 text-center transition"
                                     :class="form.remove_photo_ids.includes(ph.id) ? 'border-rose-400 bg-rose-50 opacity-50' : 'border-slate-200 bg-slate-50'">
                                    <img :src="ph.url" :alt="ph.original_name" class="w-full h-20 object-cover rounded-lg">
                                    <button type="button" @click="toggleRemoveExistingPhoto(ph.id)"
                                            class="mt-1 w-full py-0.5 rounded text-[10px] font-bold cursor-pointer"
                                            :class="form.remove_photo_ids.includes(ph.id) ? 'bg-slate-600 text-white' : 'bg-rose-100 text-rose-700 hover:bg-rose-200'"
                                            x-text="form.remove_photo_ids.includes(ph.id) ? 'Batalkan Hapus' : 'Hapus Foto'"></button>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-for="rid in form.remove_photo_ids" :key="'rm-' + rid">
                        <input type="hidden" name="remove_photo_ids[]" :value="rid">
                    </template>

                    <div>
                        <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp"
                               @change="onPhotoFilesSelected($event)"
                               :disabled="remainingPhotoSlots() <= 0"
                               class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-[#134E5E] file:text-white hover:file:bg-[#0F3D4C] disabled:opacity-50">
                    </div>

                    <template x-if="newPhotoPreviews.length > 0">
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                            <template x-for="(np, nIdx) in newPhotoPreviews" :key="nIdx">
                                <div class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-1.5 text-center">
                                    <img :src="np.url" class="w-full h-20 object-cover rounded-lg">
                                    <div class="text-[10px] text-slate-600 truncate mt-1" x-text="np.name"></div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Catatan Pembinaan / Hasil Survei Lapangan</label>
                    <textarea name="notes" x-model="form.notes" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="Catatan tindak lanjut pendampingan koperasi..."></textarea>
                </div>

                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="formOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">
                        Simpan Data UMKM
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail & Galeri Foto UMKM -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-4" @keydown.escape.window="detailOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden" @click.away="detailOpen = false">
            <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <div>
                    <h3 class="text-sm sm:text-base font-extrabold text-[#134E5E]" x-text="detailItem?.business_name || ''"></h3>
                    <p class="text-[11px] text-slate-500">
                        Pemilik: <strong x-text="detailItem?.owner_name"></strong>
                        &bull; <span x-text="detailItem?.classification_name"></span>
                    </p>
                </div>
                <button type="button" @click="detailOpen = false" class="p-1.5 rounded-lg hover:bg-slate-200 text-slate-500 cursor-pointer">&times;</button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs" x-if="detailItem">
                <div class="grid sm:grid-cols-2 gap-3">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <div><span class="text-slate-500">NIK Pemilik:</span> <strong class="font-mono" x-text="detailItem.nik_masked || '-'"></strong></div>
                        <div><span class="text-slate-500">WhatsApp:</span> <strong x-text="detailItem.whatsapp || '-'"></strong></div>
                        <div><span class="text-slate-500">Jenis Kemitraan:</span> <strong x-text="detailItem.partnership_name || '-'"></strong></div>
                        <div><span class="text-slate-500">Kendala Utama:</span> <strong x-text="detailItem.challenge_name || '-'"></strong></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <div><span class="text-slate-500">Kapasitas:</span> <strong x-text="detailItem.production_capacity || '-'"></strong></div>
                        <div><span class="text-slate-500">Tahun Berdiri / TK:</span> <strong x-text="(detailItem.established_year || '-') + ' / ' + detailItem.employees_count + ' orang'"></strong></div>
                        <div><span class="text-slate-500">Wilayah:</span> <strong x-text="detailItem.full_region || '-'"></strong></div>
                        <div><span class="text-slate-500">Alamat:</span> <strong x-text="detailItem.address_detail || '-'"></strong></div>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-emerald-50/60 border border-emerald-200">
                    <div class="font-bold text-[#134E5E] mb-0.5">Produk Utama &amp; Kisaran Harga:</div>
                    <div class="text-slate-800 whitespace-pre-line" x-text="detailItem.main_products"></div>
                </div>

                <div class="p-3 rounded-xl border border-slate-200 space-y-1">
                    <div class="font-bold text-slate-700 mb-1">Status Legalitas:</div>
                    <div class="flex flex-wrap gap-3">
                        <span>NIB: <strong class="uppercase" x-text="detailItem.nib_status"></strong> <span class="font-mono text-slate-500" x-text="detailItem.nib_number ? '(' + detailItem.nib_number + ')' : ''"></span></span>
                        <span>Halal: <strong class="uppercase" x-text="detailItem.halal_status"></strong> <span class="font-mono text-slate-500" x-text="detailItem.halal_number ? '(' + detailItem.halal_number + ')' : ''"></span></span>
                        <span>PIRT/BPOM: <strong class="uppercase" x-text="detailItem.pirt_bpom_status"></strong> <span class="font-mono text-slate-500" x-text="detailItem.pirt_bpom_number ? '(' + detailItem.pirt_bpom_number + ')' : ''"></span></span>
                        <span>NPWP: <strong x-text="detailItem.has_npwp ? 'Ya' : 'Tidak'"></strong></span>
                    </div>
                    <div x-show="detailItem.notes" class="pt-1.5 border-t border-slate-100 text-slate-600">
                        <strong>Catatan:</strong> <span x-text="detailItem.notes"></span>
                    </div>
                </div>

                <!-- Galeri Foto Telegram Cloud -->
                <div>
                    <div class="font-bold text-slate-700 mb-2" x-text="'Galeri Foto UMKM (' + (detailItem.photos?.length || 0) + '/5 dari Telegram Cloud)'"></div>
                    <template x-if="(detailItem.photos?.length || 0) > 0">
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                            <template x-for="ph in detailItem.photos" :key="ph.id">
                                <div class="rounded-xl border border-slate-200 overflow-hidden bg-slate-50">
                                    <a :href="ph.url" target="_blank" class="block">
                                        <img :src="ph.url" :alt="ph.original_name" class="w-full h-36 object-cover hover:opacity-90 transition">
                                    </a>
                                    <div class="p-2 flex items-center justify-between gap-1 text-[10px] text-slate-500">
                                        <span class="truncate" x-text="ph.original_name"></span>
                                        <span class="font-mono shrink-0" x-text="Math.max(1, Math.round((ph.file_size || 0) / 1024)) + ' KB'"></span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="(detailItem.photos?.length || 0) === 0">
                        <div class="py-6 text-center rounded-xl border border-dashed border-slate-200 text-slate-400">
                            Belum ada foto usaha / produk yang diunggah.
                        </div>
                    </template>
                </div>
            </div>

            <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex flex-wrap justify-between items-center gap-2">
                <div class="flex items-center gap-2">
                    <a x-show="detailItem?.whatsapp_url" :href="detailItem?.whatsapp_url" target="_blank" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold">💬 Chat WhatsApp</a>
                    <a x-show="detailItem?.maps_url" :href="detailItem?.maps_url" target="_blank" class="px-3 py-1.5 rounded-xl bg-sky-600 text-white text-xs font-bold">📍 Buka Maps</a>
                </div>
                <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal 2-Stage Import Excel UMKM -->
    <div x-show="importOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-3 sm:p-4" @keydown.escape.window="importOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-5xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <div>
                    <h3 class="text-sm sm:text-base font-extrabold text-[#134E5E]">Import Data UMKM Desa via Excel (.xlsx)</h3>
                    <p class="text-[11px] text-slate-500">Tahap 1: Preview &amp; validasi kolom otomatis. Tahap 2: Simpan ke database beserta file log.txt hasil import.</p>
                </div>
                <button type="button" @click="importOpen = false" class="p-1.5 rounded-lg hover:bg-slate-200 text-slate-500 cursor-pointer">&times;</button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs">
                <div class="grid sm:grid-cols-3 gap-3 items-end rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Pilih File Excel (.xlsx)</label>
                        <input type="file" accept=".xlsx,.xls" x-ref="importFileInput" class="block w-full text-xs text-slate-600">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Mode Duplikat (NIK / Nama Usaha)</label>
                        <select x-model="importMode" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                            <option value="insert_only">Lewati jika sudah ada (Insert Baru Saja)</option>
                            <option value="upsert">Perbarui jika sudah ada (Upsert)</option>
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" @click="runImportPreview()" :disabled="importLoading"
                                class="flex-1 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                                x-text="importLoading ? 'Memproses...' : 'Preview & Validasi'"></button>
                    </div>
                </div>

                <div x-show="importError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold" x-text="importError"></div>

                <!-- Summary & Result -->
                <div x-show="importCommitResult" class="p-4 rounded-xl bg-emerald-50 border border-emerald-300 space-y-2">
                    <div class="font-extrabold text-emerald-900" x-text="importCommitResult?.message"></div>
                    <a :href="importCommitResult?.log_url" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-700 text-white text-xs font-bold">
                        📄 Download log.txt Hasil Import
                    </a>
                </div>

                <template x-if="importPreview">
                    <div class="space-y-3">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-center">
                            <div class="p-2.5 rounded-xl bg-slate-100"><div class="text-slate-500">Total Baris</div><strong class="text-base" x-text="importPreview.summary.total"></strong></div>
                            <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-800"><div>Data Baru Valid</div><strong class="text-base" x-text="importPreview.summary.new"></strong></div>
                            <div class="p-2.5 rounded-xl bg-sky-50 text-sky-800"><div>Akan Diperbarui</div><strong class="text-base" x-text="importPreview.summary.update"></strong></div>
                            <div class="p-2.5 rounded-xl bg-rose-50 text-rose-800"><div>Error / Ditolak</div><strong class="text-base" x-text="importPreview.summary.error"></strong></div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[11px] font-bold">
                                <button type="button" @click="importFilter = 'all'" :class="importFilter === 'all' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg cursor-pointer">Semua</button>
                                <button type="button" @click="importFilter = 'valid'" :class="importFilter === 'valid' ? 'bg-emerald-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg cursor-pointer">Hanya Valid</button>
                                <button type="button" @click="importFilter = 'error'" :class="importFilter === 'error' ? 'bg-rose-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg cursor-pointer">Hanya Error</button>
                            </div>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" x-model="importSkipErrors" class="rounded border-slate-300 text-[#134E5E]">
                                <span class="font-semibold text-slate-700">Tetap proses hanya baris yang valid (abaikan baris error)</span>
                            </label>
                        </div>

                        <div class="overflow-x-auto max-h-64 rounded-xl border border-slate-200">
                            <table class="w-full text-[11px] simkop-table">
                                <thead>
                                    <tr>
                                        <th class="px-2.5 py-2">Baris</th>
                                        <th class="px-2.5 py-2">Nama Usaha</th>
                                        <th class="px-2.5 py-2">Pemilik &amp; NIK</th>
                                        <th class="px-2.5 py-2">Klasifikasi</th>
                                        <th class="px-2.5 py-2">Status Validasi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <template x-for="r in filteredImportRows()" :key="r.excel_row">
                                        <tr>
                                            <td class="px-2.5 py-1.5 font-mono text-center" x-text="r.excel_row"></td>
                                            <td class="px-2.5 py-1.5 font-bold" x-text="r.payload.business_name || '-'"></td>
                                            <td class="px-2.5 py-1.5" x-text="(r.payload.owner_name || '-') + (r.payload.nik ? ' (' + r.payload.nik + ')' : '')"></td>
                                            <td class="px-2.5 py-1.5" x-text="r.payload.classification_name || '-'"></td>
                                            <td class="px-2.5 py-1.5 font-semibold" :class="r.valid ? (r.action === 'update' ? 'text-sky-700' : 'text-emerald-700') : 'text-rose-600'" x-text="r.status_label"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </div>

            <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button type="button" @click="importOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Tutup</button>
                <button type="button" x-show="importPreview && !importCommitResult" @click="commitImport()" :disabled="importLoading"
                        class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50">
                    Konfirmasi &amp; Masukkan ke Database
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Kelola Link Pendaftaran Mandiri UMKM (Bertoken) -->
    @if($canCreate || $canEdit)
    <div x-show="inviteOpen" x-cloak @click.self="inviteOpen = false" @keydown.escape.window="inviteOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl border border-slate-200 max-h-[90vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]">Link Pendaftaran Mandiri UMKM</h3>
                    <p class="text-[11px] text-slate-500">Bagikan ke warga agar mengisi formulir mandiri. Data kiriman otomatis masuk status <strong>Menunggu Verifikasi</strong>.</p>
                </div>
                <button type="button" @click="inviteOpen = false" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs">
                @if(session('created_umkm_link'))
                    <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-3 space-y-1.5">
                        <div class="font-bold text-emerald-900">Link Baru Siap Dibagikan:</div>
                        <div class="flex items-center gap-2">
                            <input type="text" readonly value="{{ session('created_umkm_link') }}" class="flex-1 rounded-lg border border-emerald-200 bg-white px-2.5 py-1.5 font-mono text-[11px]">
                            <button type="button" @click="copyInviteLink(@js(session('created_umkm_link')))"
                                    class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer shrink-0">
                                Salin
                            </button>
                        </div>
                    </div>
                @endif

                @if($canCreate)
                    <form method="POST" action="{{ route('umkm.invite.store') }}" class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-3">
                        @csrf
                        <div class="font-bold text-slate-700">Buat Link Pendaftaran Baru</div>
                        <div class="grid sm:grid-cols-3 gap-2.5">
                            <div class="sm:col-span-1">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Label (Opsional)</label>
                                <input type="text" name="label" maxlength="120" placeholder="mis. RT 01–03"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Masa Aktif</label>
                                <select name="duration_days" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                                    <option value="3">3 Hari</option>
                                    <option value="7" selected>7 Hari</option>
                                    <option value="14">14 Hari</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Batas Kiriman (Opsional)</label>
                                <input type="number" name="max_submissions" min="1" max="1000" placeholder="Tanpa batas"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">
                                + Buat Link Undangan
                            </button>
                        </div>
                    </form>
                @endif

                <div class="space-y-2">
                    <div class="font-bold text-slate-700">Daftar Link Pendaftaran (20 Terbaru)</div>
                    @forelse($inviteLinks ?? [] as $lnk)
                        @php
                            $lnkBadge = match ($lnk->status_key) {
                                'active' => 'bg-emerald-100 text-emerald-800',
                                'expired' => 'bg-amber-100 text-amber-800',
                                'full' => 'bg-sky-100 text-sky-800',
                                default => 'bg-rose-100 text-rose-700',
                            };
                        @endphp
                        <div class="rounded-xl border border-slate-200 bg-white p-3 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-bold text-slate-800">{{ $lnk->label ?: 'Link Pendaftaran UMKM' }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $lnkBadge }}">{{ $lnk->status_label }}</span>
                                </div>
                                <div class="text-[11px] text-slate-500">
                                    Kiriman: <strong>{{ $lnk->submissions_count }}</strong>{{ $lnk->max_submissions ? ' / '.$lnk->max_submissions : '' }}
                                    &bull; s/d {{ $lnk->expires_at ? format_tanggal_id($lnk->expires_at, true) : '-' }}
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="text" readonly value="{{ $lnk->public_url }}" class="flex-1 min-w-[180px] rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 font-mono text-[10.5px] text-slate-700">
                                <button type="button" @click="copyInviteLink(@js($lnk->public_url))"
                                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:border-[#134E5E] text-slate-700 font-bold text-[11px] cursor-pointer">
                                    <span x-text="copiedUrl === @js($lnk->public_url) ? 'Tersalin ✓' : 'Salin Link'"></span>
                                </button>
                                @if($canEdit && $lnk->is_active && $lnk->revoked_at === null)
                                    <form method="POST" action="{{ route('umkm.invite.revoke', $lnk) }}" data-confirm="Nonaktifkan / cabut link pendaftaran ini? Warga tidak bisa lagi mengaksesnya.">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 font-bold text-[11px] cursor-pointer transition">
                                            Cabut
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-200 p-5 text-center text-slate-400">
                            Belum ada link pendaftaran mandiri yang dibuat.
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex justify-end">
                <button type="button" @click="inviteOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>
    @endif
</div>
</div>

@push('scripts')
<script>
window.KDKMP_UMKM_MAP = @js($umkmJsMap);
window.KDKMP_UMKM_CUSTOMERS = @js($customersQuickPick);

window.kdkmpUmkmPage = function () {
    const emptyForm = () => ({
        id: null,
        customer_id: '',
        customer_label: '',
        business_name: '',
        owner_name: '',
        nik: '',
        whatsapp: '',
        classification_id: '',
        partnership_type_id: '',
        challenge_id: '',
        main_products: '',
        production_capacity: '',
        established_year: '',
        employees_count: 1,
        province_code: '',
        province_name: '',
        regency_code: '',
        regency_name: '',
        district_code: '',
        district_name: '',
        village_code: '',
        village_name: '',
        address_detail: '',
        maps_url: '',
        nib_status: 'belum',
        nib_number: '',
        halal_status: 'belum',
        halal_number: '',
        pirt_bpom_status: 'belum',
        pirt_bpom_number: '',
        has_npwp: false,
        is_active: true,
        notes: '',
        existing_photos: [],
        remove_photo_ids: [],
    });

    return {
        umkmMap: window.KDKMP_UMKM_MAP || {},
        customersQuickPick: window.KDKMP_UMKM_CUSTOMERS || [],
        formOpen: false,
        formMode: 'create',
        wilayahAiNote: null,
        form: emptyForm(),
        manualRegionMode: false,
        provinces: [],
        regencies: [],
        districts: [],
        villages: [],
        newPhotoPreviews: [],
        detailOpen: false,
        detailItem: null,
        importOpen: false,
        inviteOpen: {{ session('open_invite_modal') ? 'true' : 'false' }},
        copiedUrl: '',
        copyInviteLink(url) {
            if (!url) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(() => {
                    this.copiedUrl = url;
                    window.showToast?.('success', 'Link pendaftaran berhasil disalin.');
                    setTimeout(() => { if (this.copiedUrl === url) this.copiedUrl = ''; }, 2000);
                }).catch(() => {});
            } else {
                const ta = document.createElement('textarea');
                ta.value = url;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
                this.copiedUrl = url;
                window.showToast?.('success', 'Link pendaftaran berhasil disalin.');
                setTimeout(() => { if (this.copiedUrl === url) this.copiedUrl = ''; }, 2000);
            }
        },
        importMode: 'insert_only',
        importLoading: false,
        importError: '',
        importPreview: null,
        importFilter: 'all',
        importSkipErrors: true,
        importCommitResult: null,
        formAction() {
            if (this.formMode === 'edit' && this.form.id) {
                return '{{ url('/umkm') }}/' + this.form.id;
            }
            return '{{ route('umkm.store') }}';
        },
        async fetchRegionList(url) {
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return [];
                const json = await res.json();
                return Array.isArray(json.data) ? json.data : [];
            } catch (e) {
                return [];
            }
        },
        async ensureProvincesLoaded() {
            if (this.provinces.length > 0) return;
            this.provinces = await this.fetchRegionList('{{ route('wilayah.provinces') }}');
            if (this.provinces.length === 0) {
                this.manualRegionMode = true;
            }
        },
        async onProvinceChange() {
            const p = this.provinces.find(item => item.code === this.form.province_code);
            this.form.province_name = p ? p.name : '';
            this.form.regency_code = '';
            this.form.regency_name = '';
            this.form.district_code = '';
            this.form.district_name = '';
            this.form.village_code = '';
            this.form.village_name = '';
            this.regencies = [];
            this.districts = [];
            this.villages = [];
            if (this.form.province_code) {
                this.regencies = await this.fetchRegionList('{{ url('/wilayah/regencies') }}/' + encodeURIComponent(this.form.province_code));
            }
        },
        async onRegencyChange() {
            const r = this.regencies.find(item => item.code === this.form.regency_code);
            this.form.regency_name = r ? r.name : '';
            this.form.district_code = '';
            this.form.district_name = '';
            this.form.village_code = '';
            this.form.village_name = '';
            this.districts = [];
            this.villages = [];
            if (this.form.regency_code) {
                this.districts = await this.fetchRegionList('{{ url('/wilayah/districts') }}/' + encodeURIComponent(this.form.regency_code));
            }
        },
        async onDistrictChange() {
            const d = this.districts.find(item => item.code === this.form.district_code);
            this.form.district_name = d ? d.name : '';
            this.form.village_code = '';
            this.form.village_name = '';
            this.villages = [];
            if (this.form.district_code) {
                this.villages = await this.fetchRegionList('{{ url('/wilayah/villages') }}/' + encodeURIComponent(this.form.district_code));
            }
        },
        onVillageChange() {
            const v = this.villages.find(item => item.code === this.form.village_code);
            this.form.village_name = v ? v.name : '';
        },
        applyCustomerPick() {
            if (!this.form.customer_id) return;
            const c = this.customersQuickPick.find(item => String(item.id) === String(this.form.customer_id));
            if (!c) return;
            this.form.customer_label = c.nama || '';
            this.form.owner_name = c.nama || this.form.owner_name;
            if (c.nik) this.form.nik = c.nik;
            if (c.whatsapp) this.form.whatsapp = c.whatsapp;
            if (c.alamat) this.form.address_detail = c.alamat;
        },
        clearCustomerPick() {
            this.form.customer_id = '';
            this.form.customer_label = '';
        },
        openAiKtpKkForUmkm() {
            window.openAiKtpKkModal?.({
                context: 'umkm',
                docType: 'auto',
                onSelect: async (p) => {
                    if (p.nama_lengkap) this.form.owner_name = p.nama_lengkap;
                    const nikClean = p.nik ? String(p.nik).replace(/\D/g, '').slice(0, 16) : '';
                    if (nikClean) this.form.nik = nikClean;
                    if (p.no_whatsapp) this.form.whatsapp = p.no_whatsapp;
                    this.wilayahAiNote = (p.wilayah_check && p.wilayah_check.short_badge) ? p.wilayah_check : null;
                    const addrParts = [p.alamat, (p.rt && p.rw) ? `RT ${p.rt}/RW ${p.rw}` : (p.rt_rw || '')].filter(Boolean);
                    if (addrParts.length > 0) this.form.address_detail = addrParts.join(', ');

                    const custHit = p.duplicate?.matches?.find(m => m.table === 'customer');
                    if (custHit) {
                        this.form.customer_id = String(custHit.id);
                        this.form.customer_label = custHit.nama || '';
                    }

                    const normReg = (s) => String(s || '')
                        .toLowerCase()
                        .replace(/\b(provinsi|prov|kabupaten|kab|kota|kecamatan|kec|kelurahan|kel|desa|ds|kel\/desa)\b/gi, ' ')
                        .replace(/[^a-z0-9\s]/g, ' ')
                        .replace(/\s+/g, ' ')
                        .trim();

                    await this.ensureProvincesLoaded();
                    const pProv = normReg(p.provinsi);
                    if (pProv && this.provinces.length > 0) {
                        const provHit = this.provinces.find(x => normReg(x.name) === pProv || normReg(x.name).includes(pProv));
                        if (provHit) {
                            this.form.province_code = provHit.code;
                            this.form.province_name = provHit.name;
                            this.regencies = await this.fetchRegionList('{{ url('/wilayah/regencies') }}/' + encodeURIComponent(provHit.code));
                            const pKab = normReg(p.kab_kota);
                            if (pKab && this.regencies.length > 0) {
                                const kabHit = this.regencies.find(x => normReg(x.name) === pKab || normReg(x.name).includes(pKab));
                                if (kabHit) {
                                    this.form.regency_code = kabHit.code;
                                    this.form.regency_name = kabHit.name;
                                    this.districts = await this.fetchRegionList('{{ url('/wilayah/districts') }}/' + encodeURIComponent(kabHit.code));
                                    const pKec = normReg(p.kecamatan);
                                    if (pKec && this.districts.length > 0) {
                                        const kecHit = this.districts.find(x => normReg(x.name) === pKec || normReg(x.name).includes(pKec));
                                        if (kecHit) {
                                            this.form.district_code = kecHit.code;
                                            this.form.district_name = kecHit.name;
                                            this.villages = await this.fetchRegionList('{{ url('/wilayah/villages') }}/' + encodeURIComponent(kecHit.code));
                                            const pKel = normReg(p.kel_desa);
                                            if (pKel && this.villages.length > 0) {
                                                const kelHit = this.villages.find(x => normReg(x.name) === pKel || normReg(x.name).includes(pKel));
                                                if (kelHit) {
                                                    this.form.village_code = kelHit.code;
                                                    this.form.village_name = kelHit.name;
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            });
        },
        async openCreateModal() {
            this.formMode = 'create';
            this.wilayahAiNote = null;
            this.form = emptyForm();
            this.newPhotoPreviews = [];
            this.regencies = [];
            this.districts = [];
            this.villages = [];
            this.manualRegionMode = false;
            this.formOpen = true;
            await this.ensureProvincesLoaded();
        },
        async openEditModal(id) {
            const data = this.umkmMap[id];
            if (!data) return;
            this.formMode = 'edit';
            this.wilayahAiNote = null;
            this.newPhotoPreviews = [];
            const pickedCust = data.customer_id ? this.customersQuickPick.find(c => String(c.id) === String(data.customer_id)) : null;
            this.form = {
                ...emptyForm(),
                ...data,
                customer_id: data.customer_id ? String(data.customer_id) : '',
                customer_label: pickedCust ? pickedCust.nama : '',
                classification_id: data.classification_id ? String(data.classification_id) : '',
                partnership_type_id: data.partnership_type_id ? String(data.partnership_type_id) : '',
                challenge_id: data.challenge_id ? String(data.challenge_id) : '',
                existing_photos: JSON.parse(JSON.stringify(data.photos || [])),
                remove_photo_ids: [],
            };
            this.regencies = [];
            this.districts = [];
            this.villages = [];
            this.manualRegionMode = !data.province_code && Boolean(data.province_name || data.regency_name || data.village_name);
            this.formOpen = true;
            if (!this.manualRegionMode) {
                await this.ensureProvincesLoaded();
                if (this.form.province_code) {
                    this.regencies = await this.fetchRegionList('{{ url('/wilayah/regencies') }}/' + encodeURIComponent(this.form.province_code));
                }
                if (this.form.regency_code) {
                    this.districts = await this.fetchRegionList('{{ url('/wilayah/districts') }}/' + encodeURIComponent(this.form.regency_code));
                }
                if (this.form.district_code) {
                    this.villages = await this.fetchRegionList('{{ url('/wilayah/villages') }}/' + encodeURIComponent(this.form.district_code));
                }
            }
        },
        keptExistingPhotosCount() {
            const total = (this.form.existing_photos || []).length;
            const removed = (this.form.remove_photo_ids || []).length;
            return Math.max(0, total - removed);
        },
        remainingPhotoSlots() {
            return Math.max(0, 5 - this.keptExistingPhotosCount());
        },
        toggleRemoveExistingPhoto(id) {
            const idx = this.form.remove_photo_ids.indexOf(id);
            if (idx >= 0) {
                this.form.remove_photo_ids.splice(idx, 1);
            } else {
                this.form.remove_photo_ids.push(id);
            }
        },
        onPhotoFilesSelected(ev) {
            const files = Array.from(ev.target.files || []);
            const maxAllowed = this.remainingPhotoSlots();
            if (files.length > maxAllowed) {
                alert('Maksimal 5 foto per UMKM. Sisa kuota unggah saat ini hanya ' + maxAllowed + ' foto.');
                ev.target.value = '';
                this.newPhotoPreviews = [];
                return;
            }
            this.newPhotoPreviews = files.map(f => ({
                name: f.name,
                url: URL.createObjectURL(f),
            }));
        },
        openDetailModal(id) {
            this.detailItem = this.umkmMap[id] || null;
            if (this.detailItem) {
                this.detailOpen = true;
            }
        },
        confirmDeleteUmkm(formEl, name) {
            if (window.Swal) {
                window.Swal.fire({
                    title: 'Hapus Data UMKM?',
                    text: 'Profil usaha \"' + name + '\" beserta foto di Telegram Cloud akan dihapus.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal',
                }).then(r => {
                    if (r.isConfirmed) formEl.submit();
                });
            } else if (confirm('Hapus data UMKM \"' + name + '\"?')) {
                formEl.submit();
            }
        },
        openImportModal() {
            this.importError = '';
            this.importPreview = null;
            this.importCommitResult = null;
            this.importFilter = 'all';
            this.importOpen = true;
        },
        async runImportPreview() {
            const fileEl = this.$refs.importFileInput;
            if (!fileEl?.files?.length) {
                this.importError = 'Silakan pilih file Excel (.xlsx) terlebih dahulu.';
                return;
            }
            this.importLoading = true;
            this.importError = '';
            this.importPreview = null;
            this.importCommitResult = null;
            try {
                const fd = new FormData();
                fd.append('file', fileEl.files[0]);
                fd.append('mode', this.importMode);
                const res = await fetch('{{ route('umkm.import.preview') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json',
                    },
                    body: fd,
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.importError = json.message || 'Gagal memproses preview file Excel.';
                } else {
                    this.importPreview = json;
                }
            } catch (e) {
                this.importError = 'Terjadi kesalahan jaringan saat membaca file.';
            } finally {
                this.importLoading = false;
            }
        },
        filteredImportRows() {
            const rows = this.importPreview?.rows || [];
            if (this.importFilter === 'valid') return rows.filter(r => r.valid);
            if (this.importFilter === 'error') return rows.filter(r => !r.valid);
            return rows;
        },
        async commitImport() {
            if (!this.importPreview?.token) return;
            this.importLoading = true;
            this.importError = '';
            try {
                const res = await fetch('{{ route('umkm.import.commit') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        token: this.importPreview.token,
                        skip_errors: this.importSkipErrors,
                    }),
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.importError = json.message || 'Gagal menyimpan data import UMKM.';
                } else {
                    this.importCommitResult = json;
                }
            } catch (e) {
                this.importError = 'Gagal mengirim konfirmasi import.';
            } finally {
                this.importLoading = false;
            }
        }
    };
};
</script>
@endpush

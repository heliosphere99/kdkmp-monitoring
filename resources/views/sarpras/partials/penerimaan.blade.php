@php
    $geraiNameInfo = trim((string) kdkmp_setting('gerai_name', 'KDKMP')) ?: 'KDKMP';
    $geraiAlamatInfo = kdkmp_alamat_lengkap() ?: (trim((string) kdkmp_setting('alamat_gerai', '-')) ?: '-');
    $geraiWaInfo = trim((string) kdkmp_setting('telepon_wa', '-')) ?: '-';
    $defaultPenerima = trim((string) (auth()->user()?->name ?? ''));
    $defaultWaPenerima = $geraiWaInfo !== '-' ? $geraiWaInfo : '';
    $tzLabel = kdkmp_tz_label();
    $handoverMonthObj = \Carbon\Carbon::createFromFormat('Y-m', $monthYm, $tz)->startOfMonth();
    $handoverDefaultStart = $handoverMonthObj->toDateString();
    $handoverDefaultEnd = $handoverMonthObj->copy()->endOfMonth()->toDateString();
    $handoverHasActiveFilter = request()->anyFilled(['q', 'jenis', 'status_qc', 'all_time'])
        || ($startDate !== $handoverDefaultStart)
        || ($endDate !== $handoverDefaultEnd);

    $handoverAssetMap = $allAssets->mapWithKeys(fn ($a) => [
        (string) $a->id => [
            'id' => $a->id,
            'kode' => $a->kode_aset,
            'nama' => $a->nama_aset,
            'kategori' => $a->category?->nama ?? 'Lainnya',
            'is_vehicle' => (bool) ($a->category?->is_vehicle),
            'plates' => $a->effectivePlates(),
            'serial' => (string) ($a->nomor_seri_atau_plat ?? ''),
        ],
    ])->all();

    $handoverDefaults = [
        'nomor_dokumen' => $nextHandoverNumber,
        'jenis_aktivitas' => 'penerimaan',
        'tanggal_serah_terima' => now($tz)->format('Y-m-d'),
        'jam_wib' => now($tz)->format('H:i'),
        'nomor_referensi' => '',
        'perusahaan_pengirim' => '',
        'asal_pengambilan' => '',
        'plat_kendaraan_pengantar' => '',
        'nama_kurir' => '',
        'wa_kurir' => '',
        'nama_penerima' => $defaultPenerima,
        'jabatan_penerima' => trim((string) (auth()->user()?->role_jabatan ?? '')),
        'wa_penerima' => $defaultWaPenerima,
        'keterangan' => '',
        'status_qc' => 'belum_qc',
        'tanggal_qc' => '',
        'nama_pemeriksa_qc' => '',
        'photos' => [],
        'items' => [],
    ];
    $nowDtLocal = now($tz)->format('Y-m-d\TH:i');
@endphp

<div
    x-data="{
        modalOpen: false,
        editMode: false,
        formKey: 1,
        actionUrl: '{{ route('sarpras.penerimaan.store') }}',
        form: @js($handoverDefaults),
        detailOpen: false,
        detailData: {},
        assetMap: @js($handoverAssetMap),
        shareMap: @js($handoverSharePayloads ?? []),
        pickerAssetId: '',
        pickerAssetLabel: '',
        pickerUnit: '',
        pickerQty: 1,
        pickerKondisi: 'belum_qc',
        pickerCatatan: '',
        pickerError: '',
        pickerKey: 1,
        defaultNowLocal: @js($nowDtLocal),
        defaultInspectorName: @js($defaultPenerima),
        get dayNameLabel() {
            const raw = String(this.form.tanggal_serah_terima || '');
            if (!/^\d{4}-\d{2}-\d{2}$/.test(raw)) return '-';
            const parts = raw.split('-').map(Number);
            const d = new Date(parts[0], parts[1] - 1, parts[2]);
            const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            return days[d.getDay()] || '-';
        },
        normalizePlateJs(raw) {
            const clean = String(raw || '').toUpperCase().replace(/\s+/g, ' ').trim();
            if (!clean) return '';
            if (clean === 'BELUM ADA PLAT' || clean.includes('BELUM ADA PLAT')) return 'BELUM ADA PLAT';
            const compact = clean.replace(/\s+/g, '');
            const m = compact.match(/^([A-Z]{1,2})(\d{1,4})([A-Z]{0,3})$/);
            if (m) return (m[1] + ' ' + m[2] + (m[3] ? ' ' + m[3] : '')).trim();
            return clean.slice(0, 30);
        },
        isNonVehicleAlreadyAdded(assetId) {
            const info = this.assetMap[String(assetId)];
            if (!info || info.is_vehicle) return false;
            return (this.form.items || []).some(it => String(it.asset_id) === String(assetId));
        },
        isVehiclePlateAlreadyAdded(assetId, unitStr) {
            const norm = this.normalizePlateJs(unitStr).toUpperCase();
            return (this.form.items || []).some(it => String(it.asset_id) === String(assetId) && this.normalizePlateJs(it.identitas_unit).toUpperCase() === norm);
        },
        get assetPickerOptions() {
            return Object.values(this.assetMap).map(a => {
                const already = !a.is_vehicle && this.isNonVehicleAlreadyAdded(a.id);
                const subParts = [];
                if (a.is_vehicle) subParts.push('Kendaraan');
                if (a.plates && a.plates.length > 0) subParts.push(a.plates.join(', '));
                if (already) subParts.push('Sudah ditambahkan');
                return {
                    code: String(a.id),
                    name: '[' + a.kode + '] ' + a.nama + ' (' + a.kategori + ')',
                    subtitle: subParts.join(' • '),
                };
            });
        },
        get pickedAssetInfo() {
            return this.assetMap[String(this.pickerAssetId || '')] || null;
        },
        init() {
            this.$watch('form.status_qc', (val) => {
                if (val === 'sudah_qc') {
                    if (!this.form.tanggal_qc) this.form.tanggal_qc = this.defaultNowLocal;
                    if (!this.form.nama_pemeriksa_qc) this.form.nama_pemeriksa_qc = this.defaultInspectorName;
                }
            });
            this.$watch('pickerAssetId', (val) => {
                this.pickerError = '';
                const info = this.assetMap[String(val || '')];
                if (!info) {
                    this.pickerUnit = '';
                    return;
                }
                if (info.is_vehicle) {
                    const plates = info.plates || [];
                    if (plates.length === 1) {
                        this.pickerUnit = plates[0];
                    } else if (plates.length > 1) {
                        const firstAvail = plates.find(p => !this.isVehiclePlateAlreadyAdded(info.id, p));
                        this.pickerUnit = firstAvail || '';
                    } else {
                        this.pickerUnit = '';
                    }
                } else {
                    this.pickerUnit = '';
                    if (this.isNonVehicleAlreadyAdded(info.id)) {
                        this.pickerError = 'Aset non-kendaraan ini sudah ada di daftar barang (maks. 1 baris per dokumen).';
                    }
                }
            });
        },
        addItemRow() {
            this.pickerError = '';
            const info = this.pickedAssetInfo;
            if (!info) {
                this.pickerError = 'Pilih aset SARPRAS terlebih dahulu melalui kolom pencarian.';
                return;
            }
            const qtyVal = Math.max(1, parseInt(this.pickerQty || 1, 10) || 1);
            if (!info.is_vehicle) {
                if (this.isNonVehicleAlreadyAdded(info.id)) {
                    this.pickerError = 'Duplikat: ' + info.nama + ' (' + info.kode + ') sudah ada di daftar barang.';
                    return;
                }
            } else {
                const plates = info.plates || [];
                const normUnit = plates.length > 0 ? this.normalizePlateJs(this.pickerUnit) : String(this.pickerUnit || '').trim();
                if (plates.length > 0 && !normUnit) {
                    this.pickerError = 'Pilih plat nomor unit kendaraan untuk ' + info.nama + '.';
                    return;
                }
                if (this.isVehiclePlateAlreadyAdded(info.id, normUnit)) {
                    this.pickerError = 'Duplikat: ' + info.nama + (normUnit ? ' (' + normUnit + ')' : '') + ' sudah ada di daftar barang.';
                    return;
                }
                this.form.items.push({
                    uid: Date.now() + '-' + Math.random().toString(36).slice(2, 7),
                    asset_id: info.id,
                    kode_aset: info.kode,
                    nama_aset: info.nama,
                    kategori: info.kategori,
                    is_vehicle: true,
                    identitas_unit: normUnit,
                    qty: qtyVal,
                    kondisi: this.pickerKondisi || 'belum_qc',
                    catatan_item: String(this.pickerCatatan || '').trim(),
                });
                this.resetPicker();
                return;
            }

            this.form.items.push({
                uid: Date.now() + '-' + Math.random().toString(36).slice(2, 7),
                asset_id: info.id,
                kode_aset: info.kode,
                nama_aset: info.nama,
                kategori: info.kategori,
                is_vehicle: false,
                identitas_unit: String(this.pickerUnit || '').trim(),
                qty: qtyVal,
                kondisi: this.pickerKondisi || 'belum_qc',
                catatan_item: String(this.pickerCatatan || '').trim(),
            });
            this.resetPicker();
        },
        resetPicker() {
            this.pickerAssetId = '';
            this.pickerAssetLabel = '';
            this.pickerUnit = '';
            this.pickerQty = 1;
            this.pickerKondisi = 'belum_qc';
            this.pickerCatatan = '';
            this.pickerError = '';
            this.pickerKey++;
        },
        get pendingQcItemCount() {
            return (this.form.items || []).filter(it => (it.kondisi || 'belum_qc') === 'belum_qc').length;
        },
        removeItemRow(idx) {
            this.form.items.splice(idx, 1);
            this.pickerError = '';
        },
        get totalItemsQty() {
            return (this.form.items || []).reduce((sum, it) => sum + (parseInt(it.qty || 0, 10) || 0), 0);
        },
        updateShareState(share) {
            if (!share || share.type !== 'penerimaan_sarpras' || !share.stb_id) return;
            this.shareMap = { ...this.shareMap, [String(share.stb_id)]: share };
        },
        shareWaDirect(id) {
            const s = this.shareMap[String(id)];
            if (!s) return;
            const phone = String(s.supplier_wa || '').replace(/[^0-9]/g, '');
            const text = encodeURIComponent(s.wa_text || s.url || '');
            const url = phone ? ('https://wa.me/' + phone + '?text=' + text) : ('https://wa.me/?text=' + text);
            window.open(url, '_blank');
        },
        openAdd() {
            this.editMode = false;
            this.actionUrl = '{{ route('sarpras.penerimaan.store') }}';
            this.form = @js($handoverDefaults);
            this.form.items = [];
            this.resetPicker();
            this.formKey++;
            this.modalOpen = true;
        },
        openEdit(hv, focusQc = false) {
            this.editMode = true;
            this.actionUrl = window.appUrl('/sarpras/penerimaan/' + hv.id);
            const targetStatusQc = focusQc ? 'sudah_qc' : (hv.status_qc || 'belum_qc');
            this.form = {
                nomor_dokumen: hv.nomor_dokumen || '',
                jenis_aktivitas: hv.jenis_aktivitas || 'penerimaan',
                tanggal_serah_terima: hv.tanggal_input || '',
                jam_wib: hv.jam_wib || '08:00',
                nomor_referensi: hv.nomor_referensi || '',
                perusahaan_pengirim: hv.perusahaan_pengirim || '',
                asal_pengambilan: hv.asal_pengambilan || '',
                plat_kendaraan_pengantar: hv.plat_kendaraan_pengantar || '',
                nama_kurir: hv.nama_kurir || '',
                wa_kurir: hv.wa_kurir || '',
                nama_penerima: hv.nama_penerima || '',
                jabatan_penerima: hv.jabatan_penerima || '',
                wa_penerima: hv.wa_penerima || '',
                keterangan: hv.keterangan || '',
                status_qc: targetStatusQc,
                tanggal_qc: hv.tanggal_qc_input || (targetStatusQc === 'sudah_qc' ? this.defaultNowLocal : ''),
                nama_pemeriksa_qc: hv.nama_pemeriksa_qc || (targetStatusQc === 'sudah_qc' ? this.defaultInspectorName : ''),
                photos: hv.photos_raw || [],
                items: (hv.items || []).map((it, idx) => ({
                    uid: 'edit-' + hv.id + '-' + idx + '-' + Date.now(),
                    asset_id: it.asset_id,
                    kode_aset: it.kode_aset_snapshot,
                    nama_aset: it.nama_aset_snapshot,
                    kategori: it.kategori || '',
                    is_vehicle: Boolean(it.is_vehicle),
                    identitas_unit: it.identitas_unit || '',
                    qty: it.qty || 1,
                    kondisi: it.kondisi || 'belum_qc',
                    catatan_item: it.catatan_item || '',
                })),
            };
            this.resetPicker();
            this.formKey++;
            this.modalOpen = true;
            if (focusQc) {
                this.$nextTick(() => {
                    this.$refs.qcStatusBox?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                });
            }
        },
        openDetail(d) {
            this.detailData = d;
            this.detailOpen = true;
        }
    }"
    @stb-share-updated.window="updateShareState($event.detail)"
    @sarpras-share-map-replace.window="shareMap = $event.detail || {}"
    class="space-y-4"
>
    <!-- Summary Cards Tab 5 -->
    <div data-sarpras-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-slate-500">Total Berita Acara</span>
                <span class="text-sm">📄</span>
            </div>
            <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($handoverSummary['total_dokumen'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-slate-400 truncate">📥 {{ $handoverSummary['penerimaan'] ?? 0 }} Terima &bull; 📤 {{ $handoverSummary['pengambilan'] ?? 0 }} Ambil</div>
        </div>
        <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-amber-900">Belum di-QC</span>
                <span class="text-sm">⏳</span>
            </div>
            <div class="text-lg font-black text-amber-800 mt-1">{{ number_format($handoverSummary['belum_qc'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-amber-700/80">Menunggu cek fisik</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-emerald-800">Sudah di-QC</span>
                <span class="text-sm">✅</span>
            </div>
            <div class="text-lg font-black text-emerald-700 mt-1">{{ number_format($handoverSummary['sudah_qc'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-emerald-700/80">Pemeriksaan fisik selesai</div>
        </div>
        <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-sky-800">Total Unit</span>
                <span class="text-sm">📦</span>
            </div>
            <div class="text-lg font-black text-sky-800 mt-1">{{ number_format($handoverSummary['total_unit'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-sky-700/80">{{ $periodLabel }}</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Berita Acara Penerimaan / Pengambilan SARPRAS</h1>
                <p class="text-xs text-slate-500">Arsip serah terima fisik multi-barang khusus aset yang sudah terdata di Buku Induk Aset (tidak mengubah <code>qty</code> atau kondisi di Tab 1).</p>
            </div>
            @if(kdkmp_can('sarpras', 'can_create'))
                <button type="button" @click="openAdd()"
                        class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer transition shrink-0">
                    + Buat Berita Acara
                </button>
            @endif
        </div>

        <!-- Filter Bar (DateRangePicker + Live Search + Jenis Aktivitas + Status QC) -->
        <form method="GET" action="{{ route('sarpras.index') }}" data-sarpras-filter class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
            <input type="hidden" name="tab" value="penerimaan">
            <div class="lg:col-span-3">
                <x-daterangepicker :start-date="$startDate" :end-date="$endDate" :allow-empty="true" :ajax="true" :compact="true" label="" />
            </div>
            <div class="lg:col-span-4 relative">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari no. BAST, pengirim, kurir, aset, plat..."
                       class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-8 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
            </div>
            <select name="jenis" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Aktivitas</option>
                <option value="penerimaan" @selected(request('jenis') === 'penerimaan')>Penerimaan</option>
                <option value="pengambilan" @selected(request('jenis') === 'pengambilan')>Pengambilan</option>
            </select>
            <div class="lg:col-span-3 flex gap-1.5">
                <select name="status_qc" class="flex-1 min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                    <option value="">Semua Status QC</option>
                    <option value="belum_qc" @selected(request('status_qc') === 'belum_qc')>⏳ Belum di-QC</option>
                    <option value="sudah_qc" @selected(request('status_qc') === 'sudah_qc')>✅ Sudah di-QC</option>
                </select>
                <a href="{{ route('sarpras.index', ['tab' => 'penerimaan']) }}" data-sarpras-reset data-reset-start="{{ $handoverDefaultStart }}" data-reset-end="{{ $handoverDefaultEnd }}"
                   class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-100 shrink-0 {{ $handoverHasActiveFilter ? '' : 'hidden' }}">
                    Reset
                </a>
            </div>
        </form>

        <!-- Tabel Riwayat (AJAX Swap Area) -->
        <div class="relative">
            <div data-sarpras-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>
            <div data-sarpras-swap="table" class="space-y-3 transition-opacity duration-150">
                <script type="application/json" data-sarpras-share-map>@json($handoverSharePayloads ?? [])</script>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3.5 py-3 text-left">No. BAST &amp; Waktu</th>
                                <th class="px-3.5 py-3 text-left">Jenis &amp; Referensi</th>
                                <th class="px-3.5 py-3 text-left">Pengirim / Kurir</th>
                                <th class="px-3.5 py-3 text-left">Penerima</th>
                                <th class="px-3.5 py-3 text-left">Barang / Unit</th>
                                <th class="px-3.5 py-3 text-center">Foto</th>
                                <th class="px-3.5 py-3 text-center">Aksi &amp; Link</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($handovers as $hv)
                                @php
                                    $isPengambilan = $hv->jenis_aktivitas === 'pengambilan';
                                    $actBadge = $isPengambilan
                                        ? 'bg-amber-50 text-amber-900 border-amber-200'
                                        : 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                    $totalUnitRow = (int) $hv->items->sum('qty');
                                    $hariRow = $hv->tanggal_serah_terima
                                        ? \Carbon\Carbon::parse($hv->tanggal_serah_terima->toDateString(), $tz)->locale('id')->translatedFormat('l')
                                        : '';
                                    $photoUrls = collect($hv->photos ?? [])->values()->map(function ($ph, $idx) use ($hv) {
                                        return [
                                            'url' => route('sarpras.penerimaan.photo', ['handover' => $hv, 'photo' => $idx]),
                                            'name' => is_array($ph) ? ($ph['original_name'] ?? 'Foto '.($idx + 1)) : ('Foto '.($idx + 1)),
                                        ];
                                    })->all();
                                    $hvPayload = [
                                        'id' => $hv->id,
                                        'nomor_dokumen' => $hv->nomor_dokumen,
                                        'jenis_aktivitas' => $hv->jenis_aktivitas,
                                        'activity_label' => $hv->activityLabel(),
                                        'activity_short' => $hv->activityShortLabel(),
                                        'tanggal_label' => ($hariRow ? $hariRow.', ' : '').format_tanggal_id($hv->tanggal_serah_terima).' • '.$hv->jam_wib.' '.$tzLabel,
                                        'tanggal_input' => $hv->tanggal_serah_terima?->format('Y-m-d') ?? '',
                                        'jam_wib' => $hv->jam_wib,
                                        'nomor_referensi' => $hv->nomor_referensi ?: '',
                                        'perusahaan_pengirim' => $hv->perusahaan_pengirim,
                                        'asal_pengambilan' => $hv->asal_pengambilan ?: '',
                                        'plat_kendaraan_pengantar' => $hv->plat_kendaraan_pengantar ?: '',
                                        'nama_kurir' => $hv->nama_kurir,
                                        'wa_kurir' => $hv->wa_kurir,
                                        'nama_penerima' => $hv->nama_penerima,
                                        'jabatan_penerima' => $hv->jabatan_penerima ?: '',
                                        'wa_penerima' => $hv->wa_penerima,
                                        'keterangan' => $hv->keterangan ?: '',
                                        'status_qc' => $hv->status_qc ?? 'belum_qc',
                                        'status_qc_label' => $hv->qcStatusLabel(),
                                        'status_qc_summary' => $hv->qcSummarySentence(),
                                        'tanggal_qc_input' => $hv->tanggal_qc ? $hv->tanggal_qc->copy()->setTimezone($tz)->format('Y-m-d\TH:i') : '',
                                        'nama_pemeriksa_qc' => $hv->nama_pemeriksa_qc ?: '',
                                        'total_qty' => $totalUnitRow,
                                        'photos_raw' => $hv->photos ?? [],
                                        'photos' => $photoUrls,
                                        'pdf_url' => route('sarpras.penerimaan.pdf', $hv),
                                        'items' => $hv->items->map(fn ($it) => [
                                            'id' => $it->id,
                                            'asset_id' => $it->asset_id,
                                            'kode_aset_snapshot' => $it->kode_aset_snapshot,
                                            'nama_aset_snapshot' => $it->nama_aset_snapshot,
                                            'kategori' => $it->asset?->category?->nama ?? '',
                                            'is_vehicle' => (bool) ($it->asset?->category?->is_vehicle),
                                            'identitas_unit' => $it->identitas_unit ?: '',
                                            'qty' => $it->qty,
                                            'kondisi' => $it->kondisi,
                                            'kondisi_label' => $it->conditionLabel(),
                                            'catatan_item' => $it->catatan_item ?: '',
                                        ])->values()->all(),
                                    ];
                                @endphp
                                <tr>
                                    <td class="px-3.5 py-2.5 whitespace-nowrap">
                                        <div class="font-mono font-extrabold text-[#134E5E]">{{ $hv->nomor_dokumen }}</div>
                                        <div class="text-[11px] text-slate-500">{{ $hariRow ? $hariRow.', ' : '' }}{{ format_tanggal_id($hv->tanggal_serah_terima) }} &bull; {{ $hv->jam_wib }} {{ $tzLabel }}</div>
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $actBadge }}">
                                                {{ $hv->activityShortLabel() }}
                                            </span>
                                            @if($hv->isQcDone())
                                                <span class="inline-flex px-2 py-0.5 rounded-full border border-emerald-200 bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                                                    ✅ Sudah di-QC
                                                </span>
                                            @else
                                                <span class="inline-flex px-2 py-0.5 rounded-full border border-amber-300 bg-amber-50 text-amber-900 text-[10px] font-bold">
                                                    ⏳ Belum di-QC
                                                </span>
                                            @endif
                                        </div>
                                        @if($hv->nomor_referensi)
                                            <div class="text-[10.5px] font-mono text-slate-600 mt-0.5">Ref: {{ $hv->nomor_referensi }}</div>
                                        @endif
                                        @if($hv->isQcDone() && $hv->tanggal_qc)
                                            <div class="text-[9.5px] text-emerald-700 mt-0.5">QC: {{ format_tanggal_id($hv->tanggal_qc) }} {{ $hv->nama_pemeriksa_qc ? '('.$hv->nama_pemeriksa_qc.')' : '' }}</div>
                                        @endif
                                        @if($isPengambilan && $hv->asal_pengambilan)
                                            <div class="text-[10px] text-amber-800 truncate max-w-[160px]" title="{{ $hv->asal_pengambilan }}">Asal: {{ $hv->asal_pengambilan }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <div class="font-bold text-slate-800">{{ $hv->perusahaan_pengirim }}</div>
                                        <div class="text-[11px] text-slate-500">{{ $hv->nama_kurir }} (<span class="font-mono">{{ $hv->wa_kurir }}</span>)</div>
                                        @if($hv->plat_kendaraan_pengantar)
                                            <div class="text-[10px] font-mono text-slate-400">Plat: {{ $hv->plat_kendaraan_pengantar }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <div class="font-semibold text-slate-800">{{ $hv->nama_penerima }}</div>
                                        @if($hv->jabatan_penerima)
                                            <div class="text-[10px] text-slate-500">{{ $hv->jabatan_penerima }}</div>
                                        @endif
                                        <div class="text-[10.5px] font-mono text-slate-500">{{ $hv->wa_penerima }}</div>
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <div class="font-bold text-[#134E5E]">{{ $hv->items->count() }} Baris &bull; {{ $totalUnitRow }} Unit</div>
                                        <div class="text-[10.5px] text-slate-500 max-w-[200px] truncate" title="{{ $hv->items->pluck('nama_aset_snapshot')->implode(', ') }}">
                                            {{ $hv->items->take(2)->map(fn ($it) => $it->nama_aset_snapshot.($it->identitas_unit ? ' ['.$it->identitas_unit.']' : ''))->implode(', ') }}@if($hv->items->count() > 2), +{{ $hv->items->count() - 2 }} lainnya @endif
                                        </div>
                                    </td>
                                    <td class="px-3.5 py-2.5 text-center whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10.5px] font-bold">
                                            📷 {{ count($hv->photos ?? []) }}/5
                                        </span>
                                    </td>
                                    <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center justify-center gap-1">
                                            <template x-if="shareMap['{{ $hv->id }}'] && shareMap['{{ $hv->id }}'].is_active">
                                                <button type="button"
                                                        @click="$dispatch('open-stb-share', shareMap['{{ $hv->id }}'])"
                                                        :title="'Link Publik Aktif • ' + (shareMap['{{ $hv->id }}'].views_count || 0) + ' kali dilihat'"
                                                        class="px-2 h-7 inline-flex items-center gap-1 rounded-lg bg-teal-50 hover:bg-teal-100 border border-teal-200 text-[#134E5E] text-[10px] font-extrabold cursor-pointer transition">
                                                    👁️ <span x-text="shareMap['{{ $hv->id }}'].views_count || 0"></span>
                                                </button>
                                            </template>
                                            @if(kdkmp_can('sarpras', 'can_edit'))
                                                <button type="button"
                                                        @click="$dispatch('open-stb-share', shareMap['{{ $hv->id }}'])"
                                                        title="Pengaturan Link Publik Berita Acara"
                                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg border transition cursor-pointer"
                                                        :class="(shareMap['{{ $hv->id }}'] && shareMap['{{ $hv->id }}'].is_active) ? 'bg-[#134E5E] border-[#134E5E] text-white' : 'bg-teal-50 border-teal-200 hover:bg-[#134E5E] text-[#134E5E] hover:text-white'">
                                                    🔗
                                                </button>
                                            @endif
                                            <button type="button"
                                                    @click="shareWaDirect('{{ $hv->id }}')"
                                                    title="Kirim Berita Acara via WhatsApp"
                                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 border border-emerald-200 hover:bg-emerald-600 text-emerald-700 hover:text-white transition cursor-pointer text-[11px] font-bold">
                                                WA
                                            </button>
                                            <button type="button" @click='openDetail(@json($hvPayload))' title="Detail Berita Acara" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 cursor-pointer"><x-action-icon name="detail" /></button>
                                            <a href="{{ route('sarpras.penerimaan.pdf', $hv) }}" target="_blank" title="Cetak Berita Acara PDF A4" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition"><x-action-icon name="pdf" /></a>
                                            @if(kdkmp_can('sarpras', 'can_edit') && ! $hv->isQcDone())
                                                <button type="button" @click='openEdit(@json($hvPayload), true)' title="Perbarui Hasil QC di Form Edit" class="px-2 h-7 inline-flex items-center justify-center rounded-lg bg-amber-100 hover:bg-amber-600 border border-amber-300 text-amber-900 hover:text-white text-[10px] font-extrabold cursor-pointer transition">Update QC</button>
                                            @endif
                                            @if(kdkmp_can('sarpras', 'can_edit'))
                                                <button type="button" @click='openEdit(@json($hvPayload))' title="Edit Berita Acara" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white cursor-pointer transition"><x-action-icon name="edit" /></button>
                                            @endif
                                            @if(kdkmp_can('sarpras', 'can_delete'))
                                                <form action="{{ route('sarpras.penerimaan.destroy', $hv) }}" method="POST" data-sarpras-delete-confirm="Hapus Berita Acara {{ $hv->nomor_dokumen }}? Data Buku Induk Aset tidak akan terpengaruh.">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" title="Hapus Berita Acara" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white cursor-pointer transition"><x-action-icon name="delete" /></button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="py-10 text-center text-slate-400">Belum ada Berita Acara penerimaan / pengambilan SARPRAS.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $handovers->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Detail BAST -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-3xl w-full p-5 sm:p-6 my-8 max-h-[90vh] overflow-y-auto space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="detailData.nomor_dokumen"></h3>
                    <p class="text-xs text-slate-500" x-text="(detailData.activity_label || '') + ' • ' + (detailData.tanggal_label || '')"></p>
                </div>
                <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>
            <div class="grid sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-4 rounded-2xl border border-slate-200">
                <div><span class="text-slate-500">Status QC:</span> <strong :class="detailData.status_qc === 'sudah_qc' ? 'text-emerald-700' : 'text-amber-800'" x-text="detailData.status_qc_summary || detailData.status_qc_label || '-'"></strong></div>
                <div><span class="text-slate-500">No. Surat Jalan / DO:</span> <strong class="font-mono" x-text="detailData.nomor_referensi || '-'"></strong></div>
                <div><span class="text-slate-500">Perusahaan / Vendor:</span> <strong x-text="detailData.perusahaan_pengirim"></strong></div>
                <div><span class="text-slate-500">Pengirim / Kurir:</span> <strong x-text="(detailData.nama_kurir || '-') + ' (WA: ' + (detailData.wa_kurir || '-') + ')'"></strong></div>
                <div><span class="text-slate-500">Penerima:</span> <strong x-text="(detailData.nama_penerima || '-') + (detailData.jabatan_penerima ? ' — ' + detailData.jabatan_penerima : '') + ' (WA: ' + (detailData.wa_penerima || '-') + ')'"></strong></div>
                <div x-show="detailData.plat_kendaraan_pengantar"><span class="text-slate-500">Plat Pengantar:</span> <strong class="font-mono" x-text="detailData.plat_kendaraan_pengantar"></strong></div>
                <div x-show="detailData.jenis_aktivitas === 'pengambilan' && detailData.asal_pengambilan"><span class="text-slate-500">Asal Pengambilan:</span> <strong x-text="detailData.asal_pengambilan"></strong></div>
                <div class="sm:col-span-2" x-show="detailData.keterangan"><span class="text-slate-500">Keterangan:</span> <div class="mt-0.5 whitespace-pre-line text-slate-800" x-text="detailData.keterangan"></div></div>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-700 border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2 text-center w-8">No</th>
                            <th class="px-3 py-2 text-left">Kode &amp; Nama SARPRAS</th>
                            <th class="px-3 py-2 text-left">Unit / Plat</th>
                            <th class="px-3 py-2 text-center">Qty</th>
                            <th class="px-3 py-2 text-left">Kondisi</th>
                            <th class="px-3 py-2 text-left">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(it, idx) in (detailData.items || [])" :key="'dit-' + idx">
                            <tr>
                                <td class="px-3 py-2 text-center text-slate-500" x-text="idx + 1"></td>
                                <td class="px-3 py-2"><strong x-text="it.nama_aset_snapshot"></strong> <span class="text-[10px] font-mono text-slate-500" x-text="'(' + it.kode_aset_snapshot + ')'"></span></td>
                                <td class="px-3 py-2 font-mono" x-text="it.identitas_unit || '-'"></td>
                                <td class="px-3 py-2 text-center font-bold" x-text="it.qty"></td>
                                <td class="px-3 py-2 font-semibold" x-text="it.kondisi_label"></td>
                                <td class="px-3 py-2 text-slate-600" x-text="it.catatan_item || '-'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div x-show="(detailData.photos || []).length > 0">
                <div class="font-bold text-xs text-slate-700 mb-2">Foto Bukti Serah Terima</div>
                <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                    <template x-for="(ph, i) in (detailData.photos || [])" :key="'dp-' + i">
                        <img :src="ph.url" :alt="ph.name" @click="window.openLightbox(ph.url, detailData.nomor_dokumen + ' — ' + ph.name)" class="aspect-square w-full rounded-xl object-cover border cursor-zoom-in">
                    </template>
                </div>
            </div>
            <div class="flex flex-wrap justify-between gap-2 pt-2 border-t border-slate-100">
                <div class="flex flex-wrap gap-2">
                    <a :href="detailData.pdf_url" target="_blank" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">🖨️ Cetak PDF A4</a>
                    <button type="button" @click="shareWaDirect(detailData.id)" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">💬 Share WA</button>
                </div>
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Berita Acara Multi-Item -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-4xl w-full p-4 sm:p-6 my-6 max-h-[94vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Berita Acara Serah Terima SARPRAS' : 'Buat Berita Acara Penerimaan / Pengambilan SARPRAS'"></h3>
                    <p class="text-[11px] text-slate-500">Arsip dokumen saja — tidak mengubah qty maupun kondisi di Data Aset SARPRAS.</p>
                </div>
                <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>

            <form :action="actionUrl" method="POST" class="mt-4 space-y-4 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <!-- Info Gerai Read-Only -->
                <div class="rounded-2xl border border-teal-200 bg-teal-50/60 p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-teal-800">Informasi Gerai (Otomatis dari Pengaturan)</div>
                        <div class="font-extrabold text-sm text-[#134E5E] truncate">{{ $geraiNameInfo }}</div>
                        <div class="text-[11px] text-slate-600 truncate">{{ $geraiAlamatInfo }}</div>
                    </div>
                    <div class="shrink-0 px-3 py-1.5 rounded-xl bg-white border border-teal-200 text-[11px] font-mono font-bold text-[#134E5E]">
                        WA: {{ $geraiWaInfo }}
                    </div>
                </div>

                <!-- Baris Header Dokumen -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Nomor Dokumen</label>
                        <input type="text" name="nomor_dokumen" x-model="form.nomor_dokumen" placeholder="Otomatis" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono uppercase">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Jenis Aktivitas *</label>
                        <select name="jenis_aktivitas" x-model="form.jenis_aktivitas" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            <option value="penerimaan">Penerimaan (Droping Masuk)</option>
                            <option value="pengambilan">Pengambilan ke Gudang / Vendor</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Tanggal * <span class="text-[#134E5E] font-semibold" x-text="'(' + dayNameLabel + ')'"></span></label>
                        <input type="date" name="tanggal_serah_terima" x-model="form.tanggal_serah_terima" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Jam ({{ $tzLabel }}) *</label>
                        <input type="time" name="jam_wib" x-model="form.jam_wib" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">No. Surat Jalan / DO / Resi</label>
                        <input type="text" name="nomor_referensi" x-model="form.nomor_referensi" placeholder="Opsional" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Perusahaan Pengirim / Vendor *</label>
                        <input type="text" name="perusahaan_pengirim" x-model="form.perusahaan_pengirim" required placeholder="Mis. PT. Agrinas / Vendor Logistik" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Plat Kendaraan Pengantar</label>
                        <input type="text" name="plat_kendaraan_pengantar" x-model="form.plat_kendaraan_pengantar" placeholder="Opsional, mis. G 1234 AA" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono uppercase">
                    </div>
                </div>

                <div x-show="form.jenis_aktivitas === 'pengambilan'" x-cloak>
                    <label class="block font-bold mb-1 text-amber-900">Asal Pengambilan (Gudang / Vendor / Lokasi)</label>
                    <input type="text" name="asal_pengambilan" x-model="form.asal_pengambilan" placeholder="Mis. Gudang Agrinas Kab. Tegal" class="w-full rounded-xl border border-amber-300 bg-amber-50/40 px-3 py-2">
                </div>

                <!-- Pihak Pengirim/Kurir & Penerima -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-2.5">
                        <div class="font-extrabold text-slate-800">Pihak Pengirim / Kurir</div>
                        <div class="grid sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block font-bold mb-1">Nama Kurir *</label>
                                <input type="text" name="nama_kurir" x-model="form.nama_kurir" required placeholder="Nama pengantar" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold mb-1">No. WA Kurir *</label>
                                <input type="text" name="wa_kurir" x-model="form.wa_kurir" required placeholder="08xxxxxxxxxx" inputmode="tel" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                            </div>
                        </div>
                    </div>
                    <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-2.5">
                        <div class="font-extrabold text-slate-800">Diterima Oleh (Gerai)</div>
                        <div class="grid sm:grid-cols-3 gap-2.5">
                            <div>
                                <label class="block font-bold mb-1">Nama Penerima *</label>
                                <input type="text" name="nama_penerima" x-model="form.nama_penerima" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold mb-1">Jabatan</label>
                                <input type="text" name="jabatan_penerima" x-model="form.jabatan_penerima" placeholder="Opsional" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold mb-1">No. WA Penerima *</label>
                                <input type="text" name="wa_penerima" x-model="form.wa_penerima" required placeholder="08xxxxxxxxxx" inputmode="tel" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pemilih Barang Select2 + Anti-Duplikat -->
                <div class="p-3.5 rounded-2xl border-2 border-[#134E5E]/25 bg-slate-50/60 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-extrabold text-[#134E5E]">Pilih &amp; Tambahkan Barang SARPRAS *</div>
                        <span class="text-[10.5px] font-semibold text-slate-500">Anti-duplikat aktif (kendaraan dibedakan berdasarkan plat).</span>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 items-end">
                        <div class="lg:col-span-5 min-w-0">
                            <label class="block font-bold mb-1">Cari Aset SARPRAS</label>
                            <template x-if="pickerKey > 0">
                                <x-select2-wilayah
                                    codeModel="pickerAssetId"
                                    nameModel="pickerAssetLabel"
                                    optionsExpr="assetPickerOptions"
                                    placeholder="-- Cari [KODE] Nama Aset (Kategori) --"
                                    search-placeholder="🔍 Ketik kode, nama aset, kategori, atau plat..."
                                />
                            </template>
                        </div>
                        <div class="lg:col-span-2">
                            <label class="block font-bold mb-1">Qty</label>
                            <input type="number" min="1" x-model.number="pickerQty" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold">
                        </div>
                        <div class="lg:col-span-3">
                            <label class="block font-bold mb-1">Kondisi</label>
                            <select x-model="pickerKondisi" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold">
                                @foreach(\App\Models\SarprasHandoverItem::CONDITIONS as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="lg:col-span-2">
                            <button type="button" @click="addItemRow()"
                                    class="w-full px-3 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white font-bold cursor-pointer transition shadow-2xs">
                                + Tambah Barang
                            </button>
                        </div>
                    </div>

                    <!-- Conditional Unit / Plat Picker -->
                    <div x-show="pickedAssetInfo" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                        <div>
                            <label class="block font-bold mb-1">
                                <span x-show="pickedAssetInfo && pickedAssetInfo.is_vehicle">Identitas Unit / Plat Nomor Kendaraan</span>
                                <span x-show="pickedAssetInfo && !pickedAssetInfo.is_vehicle">No. Seri / Keterangan Unit (Opsional)</span>
                            </label>
                            <template x-if="pickedAssetInfo && pickedAssetInfo.is_vehicle && (pickedAssetInfo.plates || []).length > 0">
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="pl in (pickedAssetInfo.plates || [])" :key="'pkp-' + pl">
                                        <button type="button"
                                                @click="if (!isVehiclePlateAlreadyAdded(pickedAssetInfo.id, pl)) pickerUnit = pl"
                                                :disabled="isVehiclePlateAlreadyAdded(pickedAssetInfo.id, pl)"
                                                :class="isVehiclePlateAlreadyAdded(pickedAssetInfo.id, pl) ? 'bg-slate-100 text-slate-400 border-slate-200 line-through cursor-not-allowed' : (pickerUnit === pl ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50 cursor-pointer')"
                                                class="px-2.5 py-1.5 rounded-xl border font-mono text-[11px] font-bold transition"
                                                x-text="pl + (isVehiclePlateAlreadyAdded(pickedAssetInfo.id, pl) ? ' (Sudah ada)' : '')"></button>
                                    </template>
                                </div>
                            </template>
                            <template x-if="!pickedAssetInfo || !pickedAssetInfo.is_vehicle || (pickedAssetInfo.plates || []).length === 0">
                                <input type="text" x-model="pickerUnit" placeholder="Opsional: nomor seri / plat / posisi" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                            </template>
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Catatan Item (Opsional)</label>
                            <input type="text" x-model="pickerCatatan" placeholder="Mis. Lengkap kunci & STNK / dus penyok sedikit" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                        </div>
                    </div>

                    <div x-show="pickerError" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-rose-700 font-semibold text-[11px]" x-text="pickerError"></div>

                    <!-- Tabel Daftar Barang Sementara -->
                    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <table class="w-full text-[11px]">
                            <thead class="bg-slate-100 text-slate-700 border-b border-slate-200">
                                <tr>
                                    <th class="px-2.5 py-2 text-center w-8">No</th>
                                    <th class="px-2.5 py-2 text-left">Aset SARPRAS</th>
                                    <th class="px-2.5 py-2 text-left w-32">Unit / Plat</th>
                                    <th class="px-2.5 py-2 text-center w-20">Qty</th>
                                    <th class="px-2.5 py-2 text-left w-36">Kondisi</th>
                                    <th class="px-2.5 py-2 text-left">Catatan</th>
                                    <th class="px-2.5 py-2 text-center w-16">Hapus</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in form.items" :key="it.uid">
                                    <tr>
                                        <td class="px-2.5 py-2 text-center text-slate-500" x-text="idx + 1"></td>
                                        <td class="px-2.5 py-2">
                                            <input type="hidden" :name="'items[' + idx + '][asset_id]'" :value="it.asset_id">
                                            <div class="font-bold text-slate-800" x-text="it.nama_aset"></div>
                                            <div class="text-[10px] font-mono text-slate-500" x-text="it.kode_aset + (it.kategori ? ' • ' + it.kategori : '')"></div>
                                        </td>
                                        <td class="px-2.5 py-2">
                                            <input type="text" :name="'items[' + idx + '][identitas_unit]'" x-model="it.identitas_unit" :readonly="it.is_vehicle && ((assetMap[String(it.asset_id)]?.plates || []).length > 0)" placeholder="-" class="w-full rounded-lg border border-slate-200 px-2 py-1 font-mono text-[11px]" :class="it.is_vehicle && ((assetMap[String(it.asset_id)]?.plates || []).length > 0) ? 'bg-slate-50 text-slate-700' : 'bg-white'">
                                        </td>
                                        <td class="px-2.5 py-2 text-center">
                                            <input type="number" min="1" :name="'items[' + idx + '][qty]'" x-model.number="it.qty" required class="w-16 rounded-lg border border-slate-200 px-2 py-1 text-center font-bold">
                                        </td>
                                        <td class="px-2.5 py-2">
                                            <select :name="'items[' + idx + '][kondisi]'" x-model="it.kondisi"
                                                    class="w-full rounded-lg border px-2 py-1 font-semibold bg-white"
                                                    :class="form.status_qc === 'sudah_qc' && it.kondisi === 'belum_qc' ? 'border-rose-400 bg-rose-50 text-rose-800' : 'border-slate-200'">
                                                @foreach(\App\Models\SarprasHandoverItem::CONDITIONS as $k => $lbl)
                                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="px-2.5 py-2">
                                            <input type="text" :name="'items[' + idx + '][catatan_item]'" x-model="it.catatan_item" placeholder="Opsional" class="w-full rounded-lg border border-slate-200 px-2 py-1">
                                        </td>
                                        <td class="px-2.5 py-2 text-center">
                                            <button type="button" @click="removeItemRow(idx)" class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white font-bold cursor-pointer transition" title="Hapus Baris">✕</button>
                                        </td>
                                    </tr>
                                </template>
                                <tr x-show="(form.items || []).length === 0">
                                    <td colspan="7" class="py-5 text-center text-slate-400">Belum ada barang ditambahkan. Pilih aset dari kolom Select2 di atas lalu klik <strong>+ Tambah Barang</strong>.</td>
                                </tr>
                            </tbody>
                            <tfoot x-show="(form.items || []).length > 0" class="bg-slate-50 border-t border-slate-200 font-bold">
                                <tr>
                                    <td colspan="3" class="px-2.5 py-2 text-right text-slate-600">Total Daftar:</td>
                                    <td class="px-2.5 py-2 text-center text-[#134E5E] font-extrabold" x-text="totalItemsQty"></td>
                                    <td colspan="3" class="px-2.5 py-2 text-slate-500 font-normal" x-text="form.items.length + ' baris barang'"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- Status Pemeriksaan Fisik (QC) -->
                <div x-ref="qcStatusBox" class="rounded-2xl border-2 p-3.5 space-y-3 transition"
                     :class="form.status_qc === 'sudah_qc' ? 'border-emerald-300 bg-emerald-50/50' : 'border-amber-300 bg-amber-50/60'">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <div class="font-extrabold text-slate-800">Status Pemeriksaan Fisik (QC)</div>
                            <div class="text-[11px]"
                                 :class="form.status_qc === 'sudah_qc' ? 'text-emerald-800' : 'text-amber-900'"
                                 x-text="form.status_qc === 'sudah_qc' ? 'Barang telah diperiksa fisik. Pastikan setiap barang sudah ditentukan kondisi akhirnya.' : 'Barang diterima, belum dilakukan pemeriksaan fisik / QC.'"></div>
                        </div>
                        <div class="inline-flex rounded-xl border border-slate-300 bg-white p-0.5 shrink-0">
                            <input type="hidden" name="status_qc" :value="form.status_qc">
                            <button type="button" @click="form.status_qc = 'belum_qc'"
                                    class="px-3 py-1.5 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="form.status_qc === 'belum_qc' ? 'bg-amber-500 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-100'">
                                ⏳ Belum di-QC
                            </button>
                            <button type="button" @click="form.status_qc = 'sudah_qc'"
                                    class="px-3 py-1.5 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="form.status_qc === 'sudah_qc' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-100'">
                                ✅ Sudah di-QC
                            </button>
                        </div>
                    </div>

                    <div x-show="form.status_qc === 'sudah_qc'" x-cloak class="grid sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label class="block font-bold mb-1 text-emerald-900">Tanggal &amp; Jam QC ({{ $tzLabel }}) *</label>
                            <input type="datetime-local" name="tanggal_qc" x-model="form.tanggal_qc" :required="form.status_qc === 'sudah_qc'" class="w-full rounded-xl border border-emerald-300 bg-white px-3 py-2 font-medium">
                        </div>
                        <div>
                            <label class="block font-bold mb-1 text-emerald-900">Diperiksa Oleh *</label>
                            <input type="text" name="nama_pemeriksa_qc" x-model="form.nama_pemeriksa_qc" :required="form.status_qc === 'sudah_qc'" placeholder="Nama petugas pemeriksa" class="w-full rounded-xl border border-emerald-300 bg-white px-3 py-2">
                        </div>
                    </div>

                    <div x-show="form.status_qc === 'sudah_qc' && pendingQcItemCount > 0" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-semibold text-rose-700">
                        ⚠️ Masih ada <span x-text="pendingQcItemCount"></span> barang berstatus <strong>Belum di-QC</strong>. Ubah kondisi akhir tiap baris barang di bawah (Baik / Rusak / Kurang) sebelum menyimpan.
                    </div>
                </div>

                <div>
                    <label class="block font-bold mb-1">Keterangan Umum (Opsional)</label>
                    <textarea name="keterangan" x-model="form.keterangan" rows="2" placeholder="Catatan kondisi serah terima, kelengkapan dokumen, dll." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>

                <div class="pt-1">
                    <template x-if="modalOpen && formKey > 0">
                        <x-photo-uploader name="photos" :max-files="5" initial-expr="form.photos" label="Foto Bukti Serah Terima (Maks. 5 Foto)" hint="Tersimpan ke Telegram Cloud & lokal aman." />
                    </template>
                </div>

                <div class="flex flex-wrap justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">Simpan Berita Acara</button>
                </div>
            </form>
        </div>
    </div>

    <x-stb-share-modal />
</div>

@php
    $assetSelectOptions = $allAssets->map(fn ($a) => [
        'code' => (string) $a->id,
        'name' => $a->kode_aset.' — '.$a->nama_aset.($a->qty > 1 ? " (Qty: {$a->qty})" : ''),
        'subtitle' => trim(($a->category?->nama ?? '').($a->platesDisplayLabel() ? ' • '.$a->platesDisplayLabel() : '')),
    ])->values()->all();
    $assetVehicleMap = $allAssets->mapWithKeys(fn ($a) => [
        (string) $a->id => [
            'is_vehicle' => (bool) ($a->category?->is_vehicle),
            'plates' => $a->effectivePlates(),
        ],
    ])->all();
    $incDefaults = [
        'kode_laporan' => $nextIncidentCode,
        'cakupan_laporan' => 'aset_sarpras',
        'asset_id' => '',
        'asset_label' => '',
        'identitas_unit' => '',
        'bagian_atau_lokasi' => '',
        'tanggal_kejadian' => now($tz)->format('Y-m-d\TH:i'),
        'jenis_kejadian' => 'Kerusakan Ringan',
        'prioritas' => 'normal',
        'dampak_operasional' => 'buka_normal',
        'pihak_terkait' => '',
        'deskripsi_kejadian' => '',
        'status_penanganan' => 'Dilaporkan',
        'tindakan_perbaikan' => '',
        'tanggal_selesai' => '',
        'estimasi_kerugian' => '',
        'biaya_perbaikan' => '',
        'catatan' => '',
        'photos_before' => [],
        'photos_after' => [],
    ];
@endphp

<div
    x-data="{
        modalOpen: false,
        editMode: false,
        formKey: 1,
        actionUrl: '{{ route('sarpras.kejadian.store') }}',
        form: @js($incDefaults),
        detailOpen: false,
        detailData: {},
        assetOptions: @js($assetSelectOptions),
        assetVehicleMap: @js($assetVehicleMap),
        shareMap: @js($incidentSharePayloads ?? []),
        get selectedAssetVehicleInfo() {
            const info = this.assetVehicleMap[String(this.form.asset_id || '')];
            return info || { is_vehicle: false, plates: [] };
        },
        syncVehicleUnit() {
            const info = this.selectedAssetVehicleInfo;
            if (!info.is_vehicle) return;
            const plates = info.plates || [];
            if (plates.length === 1) {
                this.form.identitas_unit = plates[0];
            } else if (plates.length > 1 && !plates.includes(this.form.identitas_unit)) {
                if (!this.editMode) {
                    this.form.identitas_unit = '';
                }
            }
        },
        init() {
            this.$watch('form.asset_id', () => this.syncVehicleUnit());
        },
        updateShareState(share) {
            if (!share || share.type !== 'kejadian' || !share.stb_id) return;
            this.shareMap = { ...this.shareMap, [String(share.stb_id)]: share };
        },
        openAdd() {
            this.editMode = false;
            this.actionUrl = '{{ route('sarpras.kejadian.store') }}';
            this.form = @js($incDefaults);
            this.formKey++;
            this.modalOpen = true;
        },
        openEdit(inc) {
            this.editMode = true;
            this.actionUrl = window.appUrl(`/sarpras/kejadian/${inc.id}`);
            const matchedAsset = this.assetOptions.find(o => String(o.code) === String(inc.asset_id || ''));
            this.form = {
                kode_laporan: inc.kode_laporan || '',
                cakupan_laporan: inc.cakupan_laporan || 'aset_sarpras',
                asset_id: inc.asset_id ? String(inc.asset_id) : '',
                asset_label: matchedAsset ? matchedAsset.name : '',
                identitas_unit: inc.identitas_unit || '',
                bagian_atau_lokasi: inc.bagian_atau_lokasi || '',
                tanggal_kejadian: inc.tanggal_input || '',
                jenis_kejadian: inc.jenis_kejadian || 'Kerusakan Ringan',
                prioritas: inc.prioritas || 'normal',
                dampak_operasional: inc.dampak_operasional || 'buka_normal',
                pihak_terkait: inc.pihak_terkait || '',
                deskripsi_kejadian: inc.deskripsi_kejadian || '',
                status_penanganan: inc.status_penanganan || 'Dilaporkan',
                tindakan_perbaikan: inc.tindakan_perbaikan || '',
                tanggal_selesai: inc.tanggal_selesai_input || '',
                estimasi_kerugian: inc.estimasi_kerugian_raw ?? '',
                biaya_perbaikan: inc.biaya_perbaikan_raw ?? '',
                catatan: inc.catatan || '',
                photos_before: inc.photos_before_raw || [],
                photos_after: inc.photos_after_raw || [],
            };
            this.formKey++;
            this.modalOpen = true;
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
    <!-- Summary Cards Tab 2 -->
    <div data-sarpras-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-slate-500">Total Laporan</span>
                <span class="text-sm">📋</span>
            </div>
            <div class="text-lg font-black text-[#134E5E] mt-1">{{ number_format($incidentSummary['total_laporan'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-slate-400 truncate">{{ $periodLabel }}</div>
        </div>
        <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-sky-800">Terbuka / Proses</span>
                <span class="text-sm">🔧</span>
            </div>
            <div class="text-lg font-black text-sky-800 mt-1">{{ number_format($incidentSummary['dalam_proses'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-sky-700/80">Perlu tindak lanjut</div>
        </div>
        <div class="p-4 rounded-2xl bg-rose-50/70 border border-rose-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-rose-800">Prioritas Darurat</span>
                <span class="text-sm">🚨</span>
            </div>
            <div class="text-lg font-black text-rose-700 mt-1">{{ number_format($incidentSummary['darurat'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-rose-700/80">Pada periode terpilih</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-emerald-800">Selesai Ditangani</span>
                <span class="text-sm">✅</span>
            </div>
            <div class="text-lg font-black text-emerald-700 mt-1">{{ number_format($incidentSummary['selesai'] ?? 0, 0, ',', '.') }}</div>
            <div class="text-[10px] text-emerald-700/80">Tuntas / normal kembali</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Laporan Kejadian, Kerusakan &amp; Bencana</h1>
                <p class="text-xs text-slate-500">Catat kerusakan aset SARPRAS, bangunan/fasilitas, atau bencana &amp; keamanan lengkap dengan Berita Acara PDF A4 &amp; Link Publik.</p>
            </div>
            @if(kdkmp_can('sarpras', 'can_create'))
                <button type="button" @click="openAdd()"
                        class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer transition shrink-0">
                    + Laporkan Kejadian / Kerusakan
                </button>
            @endif
        </div>

        <!-- Filter Bar (DateRangePicker + Live Search + Dropdowns) -->
        <form method="GET" action="{{ route('sarpras.index') }}" data-sarpras-filter class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
            <input type="hidden" name="tab" value="kejadian">
            <div class="lg:col-span-3">
                <x-daterangepicker :start-date="$startDate" :end-date="$endDate" :allow-empty="true" :ajax="true" :compact="true" label="" />
            </div>
            <div class="lg:col-span-3 relative">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari kode, aset, unit, lokasi..."
                       class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-8 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
            </div>
            <select name="cakupan" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Cakupan</option>
                @foreach(\App\Models\SarprasIncident::SCOPES as $k => $lbl)
                    <option value="{{ $k }}" @selected(request('cakupan') === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <select name="prioritas" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Prioritas</option>
                @foreach(\App\Models\SarprasIncident::PRIORITIES as $k => $lbl)
                    <option value="{{ $k }}" @selected(request('prioritas') === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <div class="lg:col-span-2 flex gap-1.5">
                <select name="status" class="flex-1 min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                    <option value="">Semua Status</option>
                    @foreach(\App\Models\SarprasIncident::STATUSES as $st)
                        <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                    @endforeach
                </select>
                <a href="{{ route('sarpras.index', ['tab' => 'kejadian']) }}" data-sarpras-reset data-reset-start="" data-reset-end=""
                   class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-100 shrink-0 {{ request()->anyFilled(['q', 'cakupan', 'prioritas', 'status', 'start_date', 'end_date']) ? '' : 'hidden' }}">
                    Reset
                </a>
            </div>
        </form>

        <!-- Tabel Kejadian (AJAX Swap Area) -->
        <div class="relative">
            <div data-sarpras-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>
            <div data-sarpras-swap="table" class="space-y-3 transition-opacity duration-150">
                <script type="application/json" data-sarpras-share-map>@json($incidentSharePayloads ?? [])</script>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3.5 py-3 text-left">Kode &amp; Waktu</th>
                    <th class="px-3.5 py-3 text-left">Objek Aset / Lokasi</th>
                    <th class="px-3.5 py-3 text-left">Jenis, Prioritas &amp; Dampak</th>
                    <th class="px-3.5 py-3 text-left">Status Penanganan</th>
                    <th class="px-3.5 py-3 text-left">Nominal Internal</th>
                    <th class="px-3.5 py-3 text-center">Bukti Foto</th>
                    <th class="px-3.5 py-3 text-center">Aksi &amp; Link Publik</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($incidents as $inc)
                    @php
                        $prioBadge = match ($inc->prioritas) {
                            'darurat' => 'bg-rose-600 text-white',
                            'penting' => 'bg-amber-100 text-amber-900 border border-amber-300',
                            default => 'bg-slate-100 text-slate-700',
                        };
                        $statBadge = match ($inc->status_penanganan) {
                            'Selesai' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'Dalam Penanganan / Perbaikan' => 'bg-sky-50 text-sky-800 border-sky-200',
                            'Dihapuskan' => 'bg-slate-200 text-slate-700 border-slate-300',
                            default => 'bg-amber-50 text-amber-800 border-amber-200',
                        };
                        $incPayload = [
                            'id' => $inc->id,
                            'kode_laporan' => $inc->kode_laporan,
                            'cakupan_laporan' => $inc->cakupan_laporan,
                            'scope_label' => \App\Models\SarprasIncident::SCOPES[$inc->cakupan_laporan] ?? $inc->cakupan_laporan,
                            'asset_id' => $inc->asset_id,
                            'objek_label' => $inc->objectTitle(),
                            'identitas_unit' => $inc->identitas_unit ?: '',
                            'bagian_atau_lokasi' => $inc->bagian_atau_lokasi ?: '',
                            'tanggal_label' => format_tanggal_id($inc->tanggal_kejadian, true),
                            'tanggal_input' => $inc->tanggal_kejadian ? $inc->tanggal_kejadian->setTimezone($tz)->format('Y-m-d\TH:i') : '',
                            'jenis_kejadian' => $inc->jenis_kejadian,
                            'prioritas' => $inc->prioritas,
                            'prioritas_label' => \App\Models\SarprasIncident::PRIORITIES[$inc->prioritas] ?? $inc->prioritas,
                            'dampak_operasional' => $inc->dampak_operasional,
                            'dampak_label' => \App\Models\SarprasIncident::IMPACTS[$inc->dampak_operasional] ?? $inc->dampak_operasional,
                            'pihak_terkait' => $inc->pihak_terkait ?: '',
                            'deskripsi_kejadian' => $inc->deskripsi_kejadian,
                            'status_penanganan' => $inc->status_penanganan,
                            'tindakan_perbaikan' => $inc->tindakan_perbaikan ?: '',
                            'tanggal_selesai_label' => $inc->tanggal_selesai ? format_tanggal_id($inc->tanggal_selesai, true) : '-',
                            'tanggal_selesai_input' => $inc->tanggal_selesai ? $inc->tanggal_selesai->setTimezone($tz)->format('Y-m-d\TH:i') : '',
                            'estimasi_kerugian_raw' => $inc->estimasi_kerugian !== null ? (float) $inc->estimasi_kerugian : '',
                            'estimasi_kerugian_rp' => $inc->estimasi_kerugian !== null ? rupiah($inc->estimasi_kerugian) : '-',
                            'biaya_perbaikan_raw' => $inc->biaya_perbaikan !== null ? (float) $inc->biaya_perbaikan : '',
                            'biaya_perbaikan_rp' => $inc->biaya_perbaikan !== null ? rupiah($inc->biaya_perbaikan) : '-',
                            'catatan' => $inc->catatan ?: '',
                            'reporter' => $inc->reporter?->name ?? '-',
                            'photos_before_raw' => $inc->photos_before ?? [],
                            'photos_after_raw' => $inc->photos_after ?? [],
                            'photos_before' => collect($inc->photos_before ?? [])->map(fn ($ph) => ! empty($ph['local_path']) ? asset($ph['local_path']) : '')->filter()->values()->all(),
                            'photos_after' => collect($inc->photos_after ?? [])->map(fn ($ph) => ! empty($ph['local_path']) ? asset($ph['local_path']) : '')->filter()->values()->all(),
                            'pdf_url' => route('sarpras.kejadian.pdf', $inc),
                        ];
                    @endphp
                    <tr>
                        <td class="px-3.5 py-2.5 whitespace-nowrap">
                            <div class="font-mono font-extrabold text-[#134E5E]">{{ $inc->kode_laporan }}</div>
                            <div class="text-[11px] text-slate-500">{{ format_tanggal_id($inc->tanggal_kejadian, true) }}</div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-bold text-slate-800">{{ $inc->objectTitle() }}</div>
                            @if($inc->identitas_unit)
                                <div class="text-[11px] font-mono text-[#134E5E] font-semibold mt-0.5">Unit: {{ $inc->identitas_unit }}</div>
                            @endif
                            <div class="text-[11px] text-slate-500">
                                {{ \App\Models\SarprasIncident::SCOPES[$inc->cakupan_laporan] ?? $inc->cakupan_laporan }}
                                @if($inc->bagian_atau_lokasi && $inc->asset) &bull; {{ $inc->bagian_atau_lokasi }} @endif
                            </div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-bold text-slate-800">{{ $inc->jenis_kejadian }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase {{ $prioBadge }}">
                                    {{ \App\Models\SarprasIncident::PRIORITIES[$inc->prioritas] ?? $inc->prioritas }}
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                Dampak: {{ \App\Models\SarprasIncident::IMPACTS[$inc->dampak_operasional] ?? $inc->dampak_operasional }}
                            </div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $statBadge }}">
                                {{ $inc->status_penanganan }}
                            </span>
                            @if($inc->pihak_terkait)
                                <div class="text-[10px] text-slate-500 mt-0.5">Koord: {{ $inc->pihak_terkait }}</div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5 text-[11px]">
                            <div>Rugi: <strong>{{ $inc->estimasi_kerugian !== null ? rupiah($inc->estimasi_kerugian) : '-' }}</strong></div>
                            <div>Servis: <strong>{{ $inc->biaya_perbaikan !== null ? rupiah($inc->biaya_perbaikan) : '-' }}</strong></div>
                            <div class="text-[9.5px] text-slate-400">(Khusus internal)</div>
                        </td>
                        <td class="px-3.5 py-2.5 text-center">
                            <div class="text-[11px] font-semibold text-slate-700">
                                Sblm: {{ count($inc->photos_before ?? []) }} | Ssdh: {{ count($inc->photos_after ?? []) }}
                            </div>
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center justify-center gap-1">
                                <template x-if="shareMap['{{ $inc->id }}'] && shareMap['{{ $inc->id }}'].is_active">
                                    <button type="button"
                                            @click="$dispatch('open-stb-share', shareMap['{{ $inc->id }}'])"
                                            :title="'Link Publik Aktif • ' + (shareMap['{{ $inc->id }}'].views_count || 0) + ' kali dilihat'"
                                            class="px-2 h-7 inline-flex items-center gap-1 rounded-lg bg-teal-50 hover:bg-teal-100 border border-teal-200 text-[#134E5E] text-[10px] font-extrabold cursor-pointer transition">
                                        👁️ <span x-text="shareMap['{{ $inc->id }}'].views_count || 0"></span>
                                    </button>
                                </template>
                                @if(kdkmp_can('sarpras', 'can_edit'))
                                    <button type="button"
                                            @click="$dispatch('open-stb-share', shareMap['{{ $inc->id }}'])"
                                            title="Bagikan Link Publik Berita Acara"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg border transition cursor-pointer"
                                            :class="(shareMap['{{ $inc->id }}'] && shareMap['{{ $inc->id }}'].is_active) ? 'bg-[#134E5E] border-[#134E5E] text-white' : 'bg-teal-50 border-teal-200 hover:bg-[#134E5E] text-[#134E5E] hover:text-white'">
                                        🔗
                                    </button>
                                @endif
                                <button type="button" @click='openDetail(@json($incPayload))' title="Detail Kejadian" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 cursor-pointer"><x-action-icon name="detail" /></button>
                                <a href="{{ route('sarpras.kejadian.pdf', $inc) }}" target="_blank" title="Cetak Berita Acara PDF A4" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition"><x-action-icon name="pdf" /></a>
                                @if(kdkmp_can('sarpras', 'can_edit'))
                                    <button type="button" @click='openEdit(@json($incPayload))' title="Edit Laporan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white cursor-pointer transition"><x-action-icon name="edit" /></button>
                                @endif
                                @if(kdkmp_can('sarpras', 'can_delete'))
                                    <form action="{{ route('sarpras.kejadian.destroy', $inc) }}" method="POST" data-sarpras-delete-confirm="Hapus laporan {{ $inc->kode_laporan }}?">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Hapus Laporan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white cursor-pointer transition"><x-action-icon name="delete" /></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-400">Belum ada laporan kejadian, kerusakan, atau bencana.</td></tr>
                @endforelse
                    </tbody>
                </table>
                </div>
                {{ $incidents->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Detail Kejadian -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="detailData.objek_label"></h3>
                    <p class="text-xs font-mono text-slate-500" x-text="(detailData.kode_laporan || '') + ' • ' + (detailData.tanggal_label || '')"></p>
                </div>
                <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>
            <div class="grid sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-4 rounded-2xl border border-slate-200">
                <div><span class="text-slate-500">Cakupan:</span> <strong x-text="detailData.scope_label"></strong></div>
                <div><span class="text-slate-500">Identitas Unit:</span> <strong class="font-mono" x-text="detailData.identitas_unit || '-'"></strong></div>
                <div><span class="text-slate-500">Jenis / Prioritas:</span> <strong x-text="(detailData.jenis_kejadian || '-') + ' (' + (detailData.prioritas_label || '-') + ')'"></strong></div>
                <div><span class="text-slate-500">Status:</span> <strong x-text="detailData.status_penanganan"></strong></div>
                <div><span class="text-slate-500">Dampak Operasional:</span> <strong x-text="detailData.dampak_label"></strong></div>
                <div><span class="text-slate-500">Estimasi Kerugian (Internal):</span> <strong x-text="detailData.estimasi_kerugian_rp"></strong></div>
                <div><span class="text-slate-500">Biaya Perbaikan (Internal):</span> <strong x-text="detailData.biaya_perbaikan_rp"></strong></div>
                <div class="sm:col-span-2"><span class="text-slate-500">Kronologi Kejadian:</span> <div class="mt-0.5 whitespace-pre-line text-slate-800" x-text="detailData.deskripsi_kejadian"></div></div>
                <div class="sm:col-span-2"><span class="text-slate-500">Tindakan Perbaikan:</span> <div class="mt-0.5 whitespace-pre-line text-slate-800" x-text="detailData.tindakan_perbaikan || '-'"></div></div>
            </div>
            <div x-show="(detailData.photos_before || []).length > 0">
                <div class="font-bold text-xs text-slate-700 mb-2">Foto Sebelum Kejadian</div>
                <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                    <template x-for="(u, i) in (detailData.photos_before || [])" :key="'b'+i">
                        <img :src="u" @click="window.openLightbox(u, 'Sebelum - ' + detailData.kode_laporan)" class="aspect-square w-full rounded-xl object-cover border cursor-zoom-in">
                    </template>
                </div>
            </div>
            <div x-show="(detailData.photos_after || []).length > 0">
                <div class="font-bold text-xs text-emerald-700 mb-2">Foto Sesudah Penanganan</div>
                <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                    <template x-for="(u, i) in (detailData.photos_after || [])" :key="'a'+i">
                        <img :src="u" @click="window.openLightbox(u, 'Sesudah - ' + detailData.kode_laporan)" class="aspect-square w-full rounded-xl object-cover border border-emerald-300 cursor-zoom-in">
                    </template>
                </div>
            </div>
            <div class="flex justify-between pt-2 border-t border-slate-100">
                <a :href="detailData.pdf_url" target="_blank" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">🖨️ Cetak PDF A4</a>
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Kejadian -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-3xl w-full p-5 sm:p-6 my-8 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Laporan Kejadian / Kerusakan' : 'Laporkan Kejadian, Kerusakan atau Bencana'"></h3>
                <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" class="mt-4 space-y-3.5 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Nomor Laporan *</label>
                        <input type="text" name="kode_laporan" x-model="form.kode_laporan" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono uppercase">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Cakupan Laporan *</label>
                        <select name="cakupan_laporan" x-model="form.cakupan_laporan" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            @foreach(\App\Models\SarprasIncident::SCOPES as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Waktu Kejadian *</label>
                        <input type="datetime-local" name="tanggal_kejadian" x-model="form.tanggal_kejadian" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div class="min-w-0">
                        <label class="block font-bold mb-1">
                            Aset SARPRAS Terdampak
                            <span x-show="form.cakupan_laporan === 'aset_sarpras'" class="text-rose-600">*</span>
                            <span x-show="form.cakupan_laporan !== 'aset_sarpras'" class="font-normal text-slate-400">(Opsional / Kosongkan jika Non-Aset)</span>
                        </label>
                        <x-select2-wilayah
                            codeModel="form.asset_id"
                            nameModel="form.asset_label"
                            codeInput="asset_id"
                            nameInput=""
                            optionsExpr="assetOptions"
                            placeholder="-- Cari & Pilih Aset SARPRAS --"
                            search-placeholder="🔍 Cari kode, nama aset, kategori, atau plat..."
                        />
                    </div>
                    <div>
                        <label class="block font-bold mb-1">
                            <span x-show="selectedAssetVehicleInfo.is_vehicle">Unit / Plat Nomor Kendaraan <span class="text-rose-600" x-show="(selectedAssetVehicleInfo.plates || []).length > 0">*</span></span>
                            <span x-show="!selectedAssetVehicleInfo.is_vehicle">Identitas Unit / Plat / Seri (Opsional)</span>
                        </label>
                        <template x-if="selectedAssetVehicleInfo.is_vehicle && (selectedAssetVehicleInfo.plates || []).length === 1">
                            <div class="space-y-1">
                                <input type="text" name="identitas_unit" x-model="form.identitas_unit" readonly class="w-full rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 font-mono font-bold text-sky-900 cursor-not-allowed">
                                <div class="text-[10px] text-sky-700 font-semibold">Otomatis terisi (1 unit kendaraan)</div>
                            </div>
                        </template>
                        <template x-if="selectedAssetVehicleInfo.is_vehicle && (selectedAssetVehicleInfo.plates || []).length > 1">
                            <div class="space-y-1.5">
                                <input type="hidden" name="identitas_unit" :value="form.identitas_unit">
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="pl in (selectedAssetVehicleInfo.plates || [])" :key="pl">
                                        <button type="button"
                                                @click="form.identitas_unit = pl"
                                                :class="form.identitas_unit === pl ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-2xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                                                class="px-2.5 py-1.5 rounded-xl border font-mono text-[11px] font-bold transition cursor-pointer"
                                                x-text="pl"></button>
                                    </template>
                                    <template x-if="editMode && form.identitas_unit && !(selectedAssetVehicleInfo.plates || []).includes(form.identitas_unit)">
                                        <span class="px-2.5 py-1.5 rounded-xl border border-amber-300 bg-amber-50 text-amber-900 font-mono text-[11px] font-bold" x-text="form.identitas_unit + ' (historis)'"></span>
                                    </template>
                                </div>
                                <div x-show="!form.identitas_unit" class="text-[10px] text-rose-600 font-semibold">Wajib pilih salah satu plat unit terdampak.</div>
                            </div>
                        </template>
                        <template x-if="!selectedAssetVehicleInfo.is_vehicle || (selectedAssetVehicleInfo.plates || []).length === 0">
                            <input type="text" name="identitas_unit" x-model="form.identitas_unit" placeholder="Mis. Plat G 1234 AB / Unit dekat pintu masuk" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </template>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Bagian / Lokasi Kejadian</label>
                        <input type="text" name="bagian_atau_lokasi" x-model="form.bagian_atau_lokasi" placeholder="Mis. Atap Gerai Depan, Rolling Door, Gudang" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Jenis Kejadian *</label>
                        <select name="jenis_kejadian" x-model="form.jenis_kejadian" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\SarprasIncident::TYPES as $tp)
                                <option value="{{ $tp }}">{{ $tp }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Prioritas *</label>
                        <select name="prioritas" x-model="form.prioritas" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                            @foreach(\App\Models\SarprasIncident::PRIORITIES as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Dampak Operasional *</label>
                        <select name="dampak_operasional" x-model="form.dampak_operasional" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\SarprasIncident::IMPACTS as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Status Penanganan *</label>
                        <select name="status_penanganan" x-model="form.status_penanganan" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            @foreach(\App\Models\SarprasIncident::STATUSES as $st)
                                <option value="{{ $st }}">{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Pihak Terkait / Koordinasi</label>
                        <input type="text" name="pihak_terkait" x-model="form.pihak_terkait" placeholder="Mis. Pemdes, Polsek, Teknisi PLN" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Waktu Selesai (Opsional)</label>
                        <input type="datetime-local" name="tanggal_selesai" x-model="form.tanggal_selesai" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold mb-1">Deskripsi / Kronologi Kejadian *</label>
                    <textarea name="deskripsi_kejadian" x-model="form.deskripsi_kejadian" rows="3" required placeholder="Jelaskan kronologi lengkap kejadian atau kerusakan..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>

                <div>
                    <label class="block font-bold mb-1">Tindakan Penanganan / Perbaikan</label>
                    <textarea name="tindakan_perbaikan" x-model="form.tindakan_perbaikan" rows="2" placeholder="Langkah perbaikan / tindak lanjut yang dilakukan..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>

                <!-- Nominal Internal Saja -->
                <div class="p-3.5 rounded-2xl bg-amber-50/70 border border-amber-200 grid sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2 text-[11px] font-bold text-amber-900">
                        ℹ️ Catatan Nominal Internal (Hanya tampil untuk Admin — otomatis disembunyikan dari Link Publik &amp; PDF Publik):
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Estimasi Kerugian (Rp)</label>
                        <input type="number" step="1" min="0" name="estimasi_kerugian" x-model="form.estimasi_kerugian" placeholder="Opsional" class="w-full rounded-xl border border-amber-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Biaya Perbaikan (Rp)</label>
                        <input type="number" step="1" min="0" name="biaya_perbaikan" x-model="form.biaya_perbaikan" placeholder="Opsional" class="w-full rounded-xl border border-amber-300 bg-white px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold mb-1">Catatan Internal Tambahan</label>
                    <textarea name="catatan" x-model="form.catatan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>

                <div class="grid sm:grid-cols-2 gap-4 pt-1">
                    <template x-if="modalOpen && formKey > 0">
                        <x-photo-uploader name="photos_before" :max-files="5" initial-expr="form.photos_before" label="Foto Sebelum / Kejadian (Maks. 5)" />
                    </template>
                    <template x-if="modalOpen && formKey > 0">
                        <x-photo-uploader name="photos_after" :max-files="5" initial-expr="form.photos_after" label="Foto Sesudah / Perbaikan (Maks. 5)" />
                    </template>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">Simpan Laporan</button>
                </div>
            </form>
        </div>
    </div>

    <x-stb-share-modal />
</div>

@php
    $vehicleMetaMap = $vehicleAssets->mapWithKeys(fn ($va) => [
        (string) $va->id => [
            'nama_aset' => $va->nama_aset,
            'kode_aset' => $va->kode_aset,
            'plates' => $va->effectivePlates(),
        ],
    ])->all();
    $vehicleFilterOptions = [];
    foreach ($vehicleAssets as $va) {
        $pls = $va->effectivePlates();
        if ($pls === []) {
            $vehicleFilterOptions[] = [
                'key' => $va->id.'|',
                'label' => $va->nama_aset.' ('.$va->kode_aset.')',
            ];
        } else {
            foreach ($pls as $pl) {
                $vehicleFilterOptions[] = [
                    'key' => $va->id.'|'.$pl,
                    'label' => $va->nama_aset.' ('.$pl.')',
                ];
            }
        }
    }
    $firstVehicle = $vehicleAssets->first();
    $firstPlates = $firstVehicle ? $firstVehicle->effectivePlates() : [];
    $fuelDefaults = [
        'asset_id' => (string) ($firstVehicle?->id ?? ''),
        'plat_nomor' => count($firstPlates) === 1 ? $firstPlates[0] : '',
        'tanggal_isi' => now($tz)->format('Y-m-d\TH:i'),
        'jenis_bbm' => 'Pertalite',
        'keperluan' => '',
        'liter' => '',
        'total_biaya' => '',
        'odometer_km' => '',
        'spbu_lokasi' => '',
        'petugas_nama' => auth()->user()->name,
        'metode_bayar' => 'Tunai',
        'sumber_biaya' => 'kas_sendiri',
        'nominal_nilai_voucher' => '',
        'pemberi_voucher' => '',
        'catatan' => '',
        'photo_struk' => [],
    ];
@endphp

<div
    x-data="{
        modalOpen: false,
        editMode: false,
        formKey: 1,
        actionUrl: '{{ route('sarpras.bbm.store') }}',
        form: @js($fuelDefaults),
        latestOdoMap: @js($latestOdoMap ?? []),
        vehicleMetaMap: @js($vehicleMetaMap),
        get selectedVehiclePlates() {
            const info = this.vehicleMetaMap[String(this.form.asset_id || '')];
            return info && Array.isArray(info.plates) ? info.plates : [];
        },
        syncSelectedPlate() {
            const pls = this.selectedVehiclePlates;
            if (pls.length === 1) {
                this.form.plat_nomor = pls[0];
            } else if (pls.length > 1) {
                if (!this.editMode && !pls.includes(this.form.plat_nomor)) {
                    this.form.plat_nomor = '';
                }
            } else if (!this.editMode) {
                this.form.plat_nomor = '';
            }
        },
        init() {
            this.$watch('form.asset_id', () => this.syncSelectedPlate());
        },
        get prevVehicleOdo() {
            const key = String(this.form.asset_id || '') + '|' + String(this.form.plat_nomor || '');
            const val = this.latestOdoMap[key];
            return val !== undefined && val !== null ? Number(val) : null;
        },
        get hasLowerOdoWarning() {
            if (this.editMode) return false;
            const cur = Number(this.form.odometer_km);
            return this.form.odometer_km !== '' && !Number.isNaN(cur) && this.prevVehicleOdo !== null && cur < this.prevVehicleOdo;
        },
        get livePricePerLiter() {
            const l = Number(this.form.liter || 0);
            const b = Number(this.form.total_biaya || 0);
            if (l <= 0 || b <= 0 || this.form.sumber_biaya === 'voucher_bantuan') return 0;
            return Math.round(b / l);
        },
        openAdd() {
            this.editMode = false;
            this.actionUrl = '{{ route('sarpras.bbm.store') }}';
            this.form = @js($fuelDefaults);
            this.formKey++;
            this.modalOpen = true;
        },
        openEdit(r) {
            this.editMode = true;
            this.actionUrl = window.appUrl(`/sarpras/bbm/${r.id}`);
            this.form = {
                asset_id: String(r.asset_id || ''),
                plat_nomor: r.plat_nomor || '',
                tanggal_isi: r.tanggal_input || '',
                jenis_bbm: r.jenis_bbm || 'Pertalite',
                keperluan: r.keperluan || '',
                liter: r.liter_raw ?? '',
                total_biaya: r.total_biaya_raw ?? '',
                odometer_km: r.odometer_km ?? '',
                spbu_lokasi: r.spbu_lokasi || '',
                petugas_nama: r.petugas_nama || '',
                metode_bayar: r.metode_bayar || 'Tunai',
                sumber_biaya: r.sumber_biaya || 'kas_sendiri',
                nominal_nilai_voucher: r.nominal_nilai_voucher_raw ?? '',
                pemberi_voucher: r.pemberi_voucher || '',
                catatan: r.catatan || '',
                photo_struk: r.photo_struk_raw || [],
            };
            this.formKey++;
            this.modalOpen = true;
        }
    }"
    class="space-y-4"
>
    <!-- Ringkasan BBM Sesuai Periode Aktif -->
    @php
        $bbmDefaultStart = now($tz)->startOfMonth()->toDateString();
        $bbmDefaultEnd = now($tz)->endOfMonth()->toDateString();
        $bbmHasActiveFilter = request()->anyFilled(['q', 'asset_id', 'vehicle_key', 'jenis_bbm', 'sumber_biaya', 'all_time'])
            || ($startDate !== $bbmDefaultStart)
            || ($endDate !== $bbmDefaultEnd);
    @endphp
    <div data-sarpras-swap="summary" class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs transition-opacity duration-150">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-slate-500">Total Liter BBM</span>
                <span class="text-sm">⛽</span>
            </div>
            <div class="text-lg font-black text-[#134E5E] mt-1">{{ rtrim(rtrim(number_format($fuelSummary['total_liter'] ?? 0, 2, ',', '.'), '0'), ',') ?: '0' }} L</div>
            <div class="text-[10px] text-slate-400 truncate">{{ $fuelSummary['logs_count'] ?? 0 }}x pengisian &bull; {{ $periodLabel }}</div>
        </div>
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-slate-500">Total Biaya Kas BBM</span>
                <span class="text-sm">💸</span>
            </div>
            <div class="text-lg font-black text-rose-600 mt-1">{{ rupiah($fuelSummary['kas_biaya'] ?? 0) }}</div>
            <div class="text-[10px] text-slate-400">Otomatis masuk ke /operasional</div>
        </div>
        <div class="p-4 rounded-2xl bg-purple-50/70 border border-purple-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-purple-800">Voucher / Bantuan BBM</span>
                <span class="text-sm">🎟️</span>
            </div>
            <div class="text-lg font-black text-purple-800 mt-1">{{ rupiah($fuelSummary['voucher_nilai'] ?? 0) }}</div>
            <div class="text-[10px] text-purple-600">Terpisah dari kas (Kas = Rp 0)</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold text-emerald-800">Estimasi Efisiensi</span>
                <span class="text-sm">📈</span>
            </div>
            <div class="text-lg font-black text-emerald-700 mt-1">
                {{ ($fuelSummary['estimasi_km_per_liter'] ?? null) !== null ? rtrim(rtrim(number_format($fuelSummary['estimasi_km_per_liter'], 2, ',', '.'), '0'), ',').' km/L' : '-' }}
            </div>
            <div class="text-[10px] text-emerald-700/80">Dari selisih odometer antar isi</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Riwayat Pengisian BBM Kendaraan Operasional</h1>
                <p class="text-xs text-slate-500">Daftar kendaraan diambil otomatis dari Aset SARPRAS berkategori Kendaraan (<code class="px-1 bg-slate-100 rounded">is_vehicle</code>) &amp; tersinkronisasi ke /operasional.</p>
            </div>
            @if(kdkmp_can('sarpras', 'can_create'))
                <button type="button" @click="openAdd()"
                        @if($vehicleAssets->isEmpty()) disabled title="Tambahkan aset kendaraan di Tab 1 terlebih dahulu" @endif
                        class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 text-white text-xs font-bold shadow-xs cursor-pointer transition shrink-0">
                    + Catat Isi BBM
                </button>
            @endif
        </div>

        @if($vehicleAssets->isEmpty())
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 font-semibold">
                ℹ️ Belum ada aset kendaraan terdaftar. Silakan tambah aset pada <strong>Tab 1: Data Aset SARPRAS</strong> dengan kategori berkendara (mis. <strong>Kendaraan</strong>) agar muncul di sini.
            </div>
        @endif

        <!-- Filter Bar (DateRangePicker + Kendaraan + Jenis BBM + Sumber Biaya + Live Search) -->
        <form method="GET" action="{{ route('sarpras.index') }}" data-sarpras-filter class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
            <input type="hidden" name="tab" value="bbm">
            <div class="lg:col-span-3">
                <x-daterangepicker :start-date="$startDate" :end-date="$endDate" :allow-empty="true" :ajax="true" :compact="true" label="" />
            </div>
            <div class="lg:col-span-3 relative">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari keperluan, SPBU, petugas..."
                       class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-8 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
            </div>
            <select name="vehicle_key" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Kendaraan</option>
                @foreach($vehicleFilterOptions as $vfo)
                    <option value="{{ $vfo['key'] }}" @selected((string) request('vehicle_key') === (string) $vfo['key'])>{{ $vfo['label'] }}</option>
                @endforeach
            </select>
            <select name="jenis_bbm" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Jenis BBM</option>
                @foreach($fuelTypes as $ft)
                    <option value="{{ $ft }}" @selected(request('jenis_bbm') === $ft)>{{ $ft }}</option>
                @endforeach
            </select>
            <div class="lg:col-span-2 flex gap-1.5">
                <select name="sumber_biaya" class="flex-1 min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                    <option value="">Semua Biaya</option>
                    <option value="kas_sendiri" @selected(request('sumber_biaya') === 'kas_sendiri')>Kas Sendiri</option>
                    <option value="voucher_bantuan" @selected(request('sumber_biaya') === 'voucher_bantuan')>Voucher / Bantuan</option>
                </select>
                <a href="{{ route('sarpras.index', ['tab' => 'bbm']) }}" data-sarpras-reset data-reset-start="{{ $bbmDefaultStart }}" data-reset-end="{{ $bbmDefaultEnd }}"
                   class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-100 shrink-0 {{ $bbmHasActiveFilter ? '' : 'hidden' }}">
                    Reset
                </a>
            </div>
        </form>

        <!-- Tabel BBM (AJAX Swap Area) -->
        <div class="relative">
            <div data-sarpras-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>
            <div data-sarpras-swap="table" class="space-y-3 transition-opacity duration-150">
                @if(!empty($fuelSummary['per_kendaraan']))
                    <div class="flex flex-wrap gap-2">
                        @foreach($fuelSummary['per_kendaraan'] as $pk)
                            <div class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px] flex items-center gap-2">
                                <span class="font-bold text-[#134E5E]">{{ $pk['nama_aset'] }}</span>
                                <span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-900 font-mono font-bold text-[10px]">{{ $pk['plat'] }}</span>
                                <span class="text-slate-600">{{ rtrim(rtrim(number_format($pk['total_liter'], 2, ',', '.'), '0'), ',') ?: '0' }} L</span>
                                <span class="font-bold text-emerald-700">{{ $pk['km_per_liter'] !== null ? rtrim(rtrim(number_format($pk['km_per_liter'], 2, ',', '.'), '0'), ',').' km/L' : 'km/L: -' }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-left">Waktu Isi</th>
                        <th class="px-3.5 py-3 text-left">Kendaraan</th>
                        <th class="px-3.5 py-3 text-left">Keperluan / Peruntukan &amp; SPBU</th>
                        <th class="px-3.5 py-3 text-center">Jenis &amp; Liter</th>
                        <th class="px-3.5 py-3 text-right">Total &amp; /L</th>
                        <th class="px-3.5 py-3 text-center">Struk</th>
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($fuelLogs as $fl)
                        @php
                            $flPayload = [
                                'id' => $fl->id,
                                'asset_id' => $fl->asset_id,
                                'plat_nomor' => $fl->plat_nomor ?: '',
                                'tanggal_input' => $fl->tanggal_isi ? $fl->tanggal_isi->setTimezone($tz)->format('Y-m-d\TH:i') : '',
                                'jenis_bbm' => $fl->jenis_bbm,
                                'keperluan' => $fl->keperluan,
                                'liter_raw' => (float) $fl->liter,
                                'total_biaya_raw' => (float) $fl->total_biaya,
                                'odometer_km' => $fl->odometer_km,
                                'spbu_lokasi' => $fl->spbu_lokasi ?: '',
                                'petugas_nama' => $fl->petugas_nama,
                                'metode_bayar' => $fl->metode_bayar,
                                'sumber_biaya' => $fl->sumber_biaya,
                                'nominal_nilai_voucher_raw' => $fl->nominal_nilai_voucher !== null ? (float) $fl->nominal_nilai_voucher : '',
                                'pemberi_voucher' => $fl->pemberi_voucher ?: '',
                                'catatan' => $fl->catatan ?: '',
                                'photo_struk_raw' => $fl->photo_struk ?? [],
                            ];
                        @endphp
                        <tr>
                            <td class="px-3.5 py-2.5 whitespace-nowrap">
                                <div class="font-semibold">{{ format_tanggal_id($fl->tanggal_isi, true) }}</div>
                                <div class="text-[11px] text-slate-500">Petugas: {{ $fl->petugas_nama }}</div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-[#134E5E]">{{ $fl->asset?->nama_aset ?? '-' }}</div>
                                <div class="flex flex-wrap items-center gap-1 mt-0.5 text-[11px] font-mono text-slate-600">
                                    <span class="px-1.5 py-0.5 rounded bg-sky-50 border border-sky-200 text-sky-900 font-bold text-[10px]">
                                        {{ $fl->plat_nomor ?: ($fl->asset?->firstPlate() ?: $fl->asset?->kode_aset) }}
                                    </span>
                                    @if($fl->odometer_km) <span>&bull; Odo: {{ number_format($fl->odometer_km, 0, ',', '.') }} km</span> @endif
                                </div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-slate-800">{{ $fl->keperluan }}</div>
                                <div class="text-[11px] text-slate-500">{{ $fl->spbu_lokasi ?: '-' }} &bull; {{ $fl->metode_bayar }}</div>
                            </td>
                            <td class="px-3.5 py-2.5 text-center whitespace-nowrap">
                                <div class="font-extrabold text-[#134E5E]">{{ rtrim(rtrim(number_format($fl->liter, 2, ',', '.'), '0'), ',') }} L</div>
                                <div class="text-[10px] text-slate-500">{{ $fl->jenis_bbm }}</div>
                            </td>
                            <td class="px-3.5 py-2.5 text-right whitespace-nowrap">
                                @if($fl->sumber_biaya === 'voucher_bantuan')
                                    <span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-[10px] font-bold">Voucher (Rp 0)</span>
                                    @if($fl->nominal_nilai_voucher)
                                        <div class="text-[10px] text-purple-700 mt-0.5">Nilai: {{ rupiah($fl->nominal_nilai_voucher) }}</div>
                                    @endif
                                @else
                                    <div class="font-extrabold text-rose-600">{{ rupiah($fl->total_biaya) }}</div>
                                    <div class="text-[10px] text-slate-500">{{ rupiah($fl->harga_per_liter) }}/L</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 text-center">
                                @if(!empty($fl->photo_struk))
                                    <div class="flex justify-center gap-1">
                                        @foreach(array_slice($fl->photo_struk, 0, 2) as $ph)
                                            @if(!empty($ph['local_path']))
                                                <img src="{{ asset($ph['local_path']) }}" @click="window.openLightbox('{{ asset($ph['local_path']) }}', 'Struk BBM {{ $fl->asset?->nama_aset }}')" class="w-8 h-8 rounded object-cover border cursor-zoom-in">
                                            @endif
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    @if(kdkmp_can('sarpras', 'can_edit'))
                                        <button type="button" @click='openEdit(@json($flPayload))' title="Edit BBM" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white cursor-pointer"><x-action-icon name="edit" /></button>
                                    @endif
                                    @if(kdkmp_can('sarpras', 'can_delete'))
                                        <form action="{{ route('sarpras.bbm.destroy', $fl) }}" method="POST" data-sarpras-delete-confirm="Hapus catatan BBM ini beserta baris sinkronisasinya di /operasional?">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Hapus BBM" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white cursor-pointer"><x-action-icon name="delete" /></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-400">Belum ada catatan pengisian BBM pada periode ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
                {{ $fuelLogs->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit BBM -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-6 my-8 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Catatan BBM Kendaraan' : 'Catat Pengisian BBM Kendaraan'"></h3>
                <button type="button" @click="modalOpen=false" class="text-slate-400 cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" class="mt-4 space-y-3.5 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Kendaraan (Kategori is_vehicle) *</label>
                        <select name="asset_id" x-model="form.asset_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            @foreach($vehicleAssets as $va)
                                <option value="{{ $va->id }}">{{ $va->nama_aset }} ({{ $va->platesDisplayLabel() ?: $va->kode_aset }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Tanggal &amp; Jam Isi *</label>
                        <input type="datetime-local" name="tanggal_isi" x-model="form.tanggal_isi" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <!-- Pilihan Plat Unit Kendaraan (otomatis jika 1 unit, chip radio wajib jika > 1 unit) -->
                <div x-show="selectedVehiclePlates.length > 0">
                    <label class="block font-bold mb-1">Plat Nomor Unit Kendaraan <span class="text-rose-600">*</span></label>
                    <template x-if="selectedVehiclePlates.length === 1">
                        <div class="space-y-1">
                            <input type="text" name="plat_nomor" x-model="form.plat_nomor" readonly class="w-full rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 font-mono font-bold text-sky-900 cursor-not-allowed">
                            <div class="text-[10px] text-sky-700 font-semibold">Otomatis terisi (1 unit kendaraan)</div>
                        </div>
                    </template>
                    <template x-if="selectedVehiclePlates.length > 1">
                        <div class="space-y-1.5">
                            <input type="hidden" name="plat_nomor" :value="form.plat_nomor">
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="pl in selectedVehiclePlates" :key="pl">
                                    <button type="button"
                                            @click="form.plat_nomor = pl"
                                            :class="form.plat_nomor === pl ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-2xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                                            class="px-3 py-1.5 rounded-xl border font-mono text-xs font-bold transition cursor-pointer"
                                            x-text="pl"></button>
                                </template>
                                <template x-if="editMode && form.plat_nomor && !selectedVehiclePlates.includes(form.plat_nomor)">
                                    <span class="px-3 py-1.5 rounded-xl border border-amber-300 bg-amber-50 text-amber-900 font-mono text-xs font-bold" x-text="form.plat_nomor + ' (historis)'"></span>
                                </template>
                            </div>
                            <div x-show="!form.plat_nomor" class="text-[10px] text-rose-600 font-semibold">Wajib pilih plat nomor unit yang diisi BBM.</div>
                        </div>
                    </template>
                </div>

                <div>
                    <label class="block font-bold mb-1">Keperluan / Peruntukan Perjalanan *</label>
                    <input type="text" name="keperluan" x-model="form.keperluan" required placeholder="Mis. Antar barang droping ke Poktan / Operasional desa" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>

                <div>
                    <label class="block font-bold mb-1.5">Sumber Biaya *</label>
                    <div class="grid grid-cols-2 gap-2.5">
                        <label class="p-2.5 rounded-xl border cursor-pointer flex items-center gap-2" :class="form.sumber_biaya === 'kas_sendiri' ? 'border-[#134E5E] bg-teal-50 font-bold text-[#134E5E]' : 'border-slate-200'">
                            <input type="radio" name="sumber_biaya" value="kas_sendiri" x-model="form.sumber_biaya">
                            <span>💵 Kas Gerai (Beli Sendiri)</span>
                        </label>
                        <label class="p-2.5 rounded-xl border cursor-pointer flex items-center gap-2" :class="form.sumber_biaya === 'voucher_bantuan' ? 'border-purple-600 bg-purple-50 font-bold text-purple-800' : 'border-slate-200'">
                            <input type="radio" name="sumber_biaya" value="voucher_bantuan" x-model="form.sumber_biaya">
                            <span>🎟️ Voucher / Bantuan (Kas Rp 0)</span>
                        </label>
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Jenis BBM *</label>
                        <select name="jenis_bbm" x-model="form.jenis_bbm" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\SarprasFuelLog::FUEL_TYPES as $ft)
                                <option value="{{ $ft }}">{{ $ft }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Jumlah Liter *</label>
                        <input type="number" step="0.01" min="0.01" name="liter" x-model="form.liter" required placeholder="15.5" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                    <div x-show="form.sumber_biaya === 'kas_sendiri'">
                        <label class="block font-bold mb-1">Total Biaya (Rp) *</label>
                        <input type="number" step="1" :min="form.sumber_biaya === 'kas_sendiri' ? 1 : 0" name="total_biaya" x-model="form.total_biaya" :required="form.sumber_biaya === 'kas_sendiri'" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                        <div x-show="livePricePerLiter > 0" class="text-[10px] text-emerald-700 font-semibold mt-0.5">
                            ≈ Rp <span x-text="livePricePerLiter.toLocaleString('id-ID')"></span> / liter
                        </div>
                    </div>
                </div>

                <div x-show="form.sumber_biaya === 'voucher_bantuan'" x-cloak class="grid sm:grid-cols-2 gap-3 p-3 rounded-2xl bg-purple-50/70 border border-purple-200">
                    <div>
                        <label class="block font-bold text-purple-900 mb-1">Nilai Voucher / Kupon BBM (Rp)</label>
                        <input type="number" step="1" min="0" name="nominal_nilai_voucher" x-model="form.nominal_nilai_voucher" class="w-full rounded-xl border border-purple-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-purple-900 mb-1">Pemberi Voucher</label>
                        <input type="text" name="pemberi_voucher" x-model="form.pemberi_voucher" placeholder="Contoh: Pemdes / Sponsor" class="w-full rounded-xl border border-purple-300 bg-white px-3 py-2">
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Odometer (km)</label>
                        <input type="number" min="0" name="odometer_km" x-model="form.odometer_km" placeholder="Contoh: 12450" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                        <div x-show="hasLowerOdoWarning" x-cloak class="text-[10px] text-amber-800 font-bold mt-1">
                            ⚠️ Lebih kecil dari odo terakhir (<span x-text="prevVehicleOdo?.toLocaleString('id-ID')"></span> km)!
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Lokasi SPBU</label>
                        <input type="text" name="spbu_lokasi" x-model="form.spbu_lokasi" placeholder="Mis. SPBU 44.521.02" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Metode Bayar *</label>
                        <select name="metode_bayar" x-model="form.metode_bayar" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="Tunai">Tunai</option>
                            <option value="QRIS">QRIS</option>
                            <option value="Transfer">Transfer</option>
                        </select>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Nama Petugas / Supir *</label>
                        <input type="text" name="petugas_nama" x-model="form.petugas_nama" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Catatan Tambahan</label>
                        <input type="text" name="catatan" x-model="form.catatan" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <template x-if="modalOpen && formKey > 0">
                    <x-photo-uploader name="photo_struk" :max-files="2" initial-expr="form.photo_struk" label="Foto Struk BBM (Maks. 2 Foto — Sinkron ke /operasional)" />
                </template>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">Simpan &amp; Sinkronkan</button>
                </div>
            </form>
        </div>
    </div>
</div>

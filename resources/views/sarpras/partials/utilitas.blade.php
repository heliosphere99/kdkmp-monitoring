@php
    $accountsMap = $utilityAccounts->mapWithKeys(fn ($acc) => [
        (string) $acc->id => [
            'id' => $acc->id,
            'utility_type' => $acc->utility_type,
            'nama_akun' => $acc->nama_akun,
            'nomor' => $acc->nomor_pelanggan_atau_meter ?: '',
            'daya' => $acc->daya_atau_paket ?: '',
            'linked_id' => $acc->linked_utility_account_id,
            'linked_name' => $acc->linkedElectricAccount?->nama_akun,
        ],
    ]);
    $logDefaults = [
        'utility_account_id' => (string) ($utilityAccounts->where('is_active', true)->first()?->id ?? ''),
        'tanggal_transaksi' => now($tz)->format('Y-m-d\TH:i'),
        'periode_bulan' => now($tz)->format('Y-m'),
        'sumber_biaya' => 'kas_sendiri',
        'nominal_bayar' => '',
        'biaya_admin' => '0',
        'nominal_nilai_voucher' => '',
        'pemberi_voucher' => '',
        'jumlah_kwh' => '',
        'kode_token' => '',
        'kode_token_masked' => '',
        'meter_sebelum' => '',
        'meter_sesudah' => '',
        'kode_voucher_atau_paket' => '',
        'masa_aktif_sampai' => '',
        'meter_m3_sebelum' => '',
        'meter_m3_sesudah' => '',
        'pemakaian_m3' => '',
        'catatan' => '',
        'photo_struk' => [],
    ];
@endphp

<div
    x-data="{
        accountsMap: @js($accountsMap),
        logModalOpen: false,
        logEditMode: false,
        logFormKey: 1,
        logActionUrl: '{{ route('sarpras.utilitas.log.store') }}',
        logForm: @js($logDefaults),
        accModalOpen: false,
        accEditMode: false,
        accActionUrl: '{{ route('sarpras.utilitas.akun.store') }}',
        accForm: { utility_type: 'listrik_prabayar', nama_akun: '', nomor_pelanggan_atau_meter: '', daya_atau_paket: '', linked_utility_account_id: '', is_active: true, catatan: '' },
        get selectedAccountType() {
            const acc = this.accountsMap[String(this.logForm.utility_account_id)];
            return acc ? acc.utility_type : 'listrik_prabayar';
        },
        openAddLog() {
            this.logEditMode = false;
            this.logActionUrl = '{{ route('sarpras.utilitas.log.store') }}';
            this.logForm = @js($logDefaults);
            this.logFormKey++;
            this.logModalOpen = true;
        },
        openEditLog(r) {
            this.logEditMode = true;
            this.logActionUrl = window.appUrl(`/sarpras/utilitas/log/${r.id}`);
            this.logForm = {
                utility_account_id: String(r.utility_account_id || ''),
                tanggal_transaksi: r.tanggal_input || '',
                periode_bulan: r.periode_bulan || '',
                sumber_biaya: r.sumber_biaya || 'kas_sendiri',
                nominal_bayar: r.nominal_bayar_raw ?? '',
                biaya_admin: r.biaya_admin_raw ?? '0',
                nominal_nilai_voucher: r.nominal_nilai_voucher_raw ?? '',
                pemberi_voucher: r.pemberi_voucher || '',
                jumlah_kwh: r.jumlah_kwh_raw ?? '',
                kode_token: '',
                kode_token_masked: r.kode_token_masked || '',
                meter_sebelum: r.meter_sebelum_raw ?? '',
                meter_sesudah: r.meter_sesudah_raw ?? '',
                kode_voucher_atau_paket: r.kode_voucher_atau_paket || '',
                masa_aktif_sampai: r.masa_aktif_sampai || '',
                meter_m3_sebelum: r.meter_m3_sebelum_raw ?? '',
                meter_m3_sesudah: r.meter_m3_sesudah_raw ?? '',
                pemakaian_m3: r.pemakaian_m3_raw ?? '',
                catatan: r.catatan || '',
                photo_struk: r.photo_struk_raw || [],
            };
            this.logFormKey++;
            this.logModalOpen = true;
        },
        openAccModal() {
            this.resetAccForm();
            this.accModalOpen = true;
        },
        editAcc(a) {
            this.accEditMode = true;
            this.accActionUrl = window.appUrl(`/sarpras/utilitas/akun/${a.id}`);
            this.accForm = {
                utility_type: a.utility_type || 'listrik_prabayar',
                nama_akun: a.nama_akun || '',
                nomor_pelanggan_atau_meter: a.nomor_pelanggan_atau_meter || '',
                daya_atau_paket: a.daya_atau_paket || '',
                linked_utility_account_id: a.linked_utility_account_id ? String(a.linked_utility_account_id) : '',
                is_active: Boolean(a.is_active),
                catatan: a.catatan || '',
            };
        },
        resetAccForm() {
            this.accEditMode = false;
            this.accActionUrl = '{{ route('sarpras.utilitas.akun.store') }}';
            this.accForm = { utility_type: 'listrik_prabayar', nama_akun: '', nomor_pelanggan_atau_meter: '', daya_atau_paket: '', linked_utility_account_id: '', is_active: true, catatan: '' };
        }
    }"
    class="space-y-4"
>
    <!-- Ringkasan Otomatis Utilitas Sesuai Periode Aktif -->
    @php
        $utilDefaultStart = now($tz)->startOfMonth()->toDateString();
        $utilDefaultEnd = now($tz)->endOfMonth()->toDateString();
        $utilHasActiveFilter = request()->anyFilled(['q', 'account_id', 'sumber_biaya', 'utility_type', 'all_time'])
            || ($startDate !== $utilDefaultStart)
            || ($endDate !== $utilDefaultEnd);
    @endphp
    <div data-sarpras-swap="summary" class="grid grid-cols-2 lg:grid-cols-5 gap-3 text-xs transition-opacity duration-150">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-semibold text-slate-500">Pengeluaran Kas</span>
                <span class="text-sm">💸</span>
            </div>
            <div class="text-lg font-black text-rose-600 mt-1">{{ rupiah($utilitySummary['kas_bulan_ini'] ?? 0) }}</div>
            <div class="text-[10px] text-slate-400 truncate">{{ $periodLabel }}</div>
        </div>
        <div class="p-4 rounded-2xl bg-purple-50/70 border border-purple-200 shadow-2xs">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-semibold text-purple-800">Voucher / Bantuan</span>
                <span class="text-sm">🎟️</span>
            </div>
            <div class="text-lg font-black text-purple-800 mt-1">{{ rupiah($utilitySummary['voucher_bulan_ini'] ?? 0) }}</div>
            <div class="text-[10px] text-purple-600">Terpisah dari kas (Kas = Rp 0)</div>
        </div>
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-semibold text-slate-500">Total kWh Terbeli</span>
                <span class="text-sm">⚡</span>
            </div>
            <div class="text-lg font-black text-[#134E5E] mt-1">{{ rtrim(rtrim(number_format($utilitySummary['total_kwh'] ?? 0, 2, ',', '.'), '0'), ',') ?: '0' }} kWh</div>
            <div class="text-[10px] text-slate-400">{{ $utilitySummary['logs_count'] ?? 0 }} transaksi</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 shadow-2xs">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-semibold text-emerald-800">Harga Efektif / kWh</span>
                <span class="text-sm">📊</span>
            </div>
            <div class="text-lg font-black text-emerald-700 mt-1">{{ rupiah($utilitySummary['harga_efektif_kwh'] ?? 0) }}</div>
            <div class="text-[10px] text-emerald-700/80">Rata-rata pembelian kas</div>
        </div>
        <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200 shadow-2xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-semibold text-sky-800">Estimasi / Hari</span>
                <span class="text-sm">⏱️</span>
            </div>
            <div class="text-lg font-black text-sky-700 mt-1">{{ rtrim(rtrim(number_format($utilitySummary['estimasi_kwh_per_hari'] ?? 0, 2, ',', '.'), '0'), ',') ?: '0' }} kWh</div>
            <div class="text-[10px] text-sky-700/80">Berdasarkan rentang aktif</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Riwayat Pengisian, Tagihan &amp; Voucher Utilitas (Listrik, Wi-Fi &amp; Air)</h1>
                <p class="text-xs text-slate-500">Setiap transaksi otomatis tersinkronisasi 2 arah ke Pengeluaran Operasional (<code class="px-1 bg-slate-100 rounded">Auto: Utilitas</code>).</p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                @if(kdkmp_can('sarpras', 'can_create') || kdkmp_can('sarpras', 'can_edit'))
                    <button type="button" @click="openAccModal()"
                            class="px-3.5 py-2 rounded-xl border border-teal-200 bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-xs font-bold cursor-pointer transition">
                        ⚡ Kelola Akun / ID Meter ({{ $utilityAccounts->count() }})
                    </button>
                @endif
                @if(kdkmp_can('sarpras', 'can_create'))
                    <button type="button" @click="openAddLog()"
                            class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer transition">
                        + Catat Utilitas / Token
                    </button>
                @endif
            </div>
        </div>

        <!-- Filter Bar (DateRangePicker + Akun + Jenis + Sumber Biaya + Live Search) -->
        <form method="GET" action="{{ route('sarpras.index') }}" data-sarpras-filter class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
            <input type="hidden" name="tab" value="utilitas">
            <div class="lg:col-span-3">
                <x-daterangepicker :start-date="$startDate" :end-date="$endDate" :allow-empty="true" :ajax="true" :compact="true" label="" />
            </div>
            <div class="lg:col-span-3 relative">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari ID meter, pemberi voucher, ket..."
                       class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-8 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
            </div>
            <select name="account_id" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Akun</option>
                @foreach($utilityAccounts as $ua)
                    <option value="{{ $ua->id }}" @selected((string) request('account_id') === (string) $ua->id)>{{ $ua->nama_akun }}</option>
                @endforeach
            </select>
            <select name="utility_type" class="lg:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                <option value="">Semua Jenis</option>
                @foreach(\App\Models\UtilityAccount::TYPES as $k => $lbl)
                    <option value="{{ $k }}" @selected(request('utility_type') === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <div class="lg:col-span-2 flex gap-1.5">
                <select name="sumber_biaya" class="flex-1 min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                    <option value="">Semua Biaya</option>
                    <option value="kas_sendiri" @selected(request('sumber_biaya') === 'kas_sendiri')>Kas Sendiri</option>
                    <option value="voucher_bantuan" @selected(request('sumber_biaya') === 'voucher_bantuan')>Voucher / Bantuan</option>
                </select>
                <a href="{{ route('sarpras.index', ['tab' => 'utilitas']) }}" data-sarpras-reset data-reset-start="{{ $utilDefaultStart }}" data-reset-end="{{ $utilDefaultEnd }}"
                   class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-100 shrink-0 {{ $utilHasActiveFilter ? '' : 'hidden' }}">
                    Reset
                </a>
            </div>
        </form>

        <!-- Tabel Log Utilitas (AJAX Swap Area) -->
        <div class="relative">
            <div data-sarpras-spinner class="hidden absolute inset-0 z-20 items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>
            <div data-sarpras-swap="table" class="space-y-3 transition-opacity duration-150">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-left">Tanggal</th>
                        <th class="px-3.5 py-3 text-left">Akun &amp; ID Meter</th>
                        <th class="px-3.5 py-3 text-left">Rincian Teknis (kWh / Token / m³)</th>
                        <th class="px-3.5 py-3 text-left">Sumber Biaya</th>
                        <th class="px-3.5 py-3 text-right">Kas Keluar</th>
                        <th class="px-3.5 py-3 text-center">Struk</th>
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($utilityLogs as $row)
                        @php
                            $rowPayload = [
                                'id' => $row->id,
                                'utility_account_id' => $row->utility_account_id,
                                'tanggal_input' => $row->tanggal_transaksi ? $row->tanggal_transaksi->setTimezone($tz)->format('Y-m-d\TH:i') : '',
                                'periode_bulan' => $row->periode_bulan ?: '',
                                'sumber_biaya' => $row->sumber_biaya,
                                'nominal_bayar_raw' => (float) $row->nominal_bayar,
                                'biaya_admin_raw' => (float) $row->biaya_admin,
                                'nominal_nilai_voucher_raw' => $row->nominal_nilai_voucher !== null ? (float) $row->nominal_nilai_voucher : '',
                                'pemberi_voucher' => $row->pemberi_voucher ?: '',
                                'jumlah_kwh_raw' => $row->jumlah_kwh !== null ? (float) $row->jumlah_kwh : '',
                                'kode_token_masked' => $row->maskedToken(),
                                'meter_sebelum_raw' => $row->meter_sebelum !== null ? (float) $row->meter_sebelum : '',
                                'meter_sesudah_raw' => $row->meter_sesudah !== null ? (float) $row->meter_sesudah : '',
                                'kode_voucher_atau_paket' => $row->kode_voucher_atau_paket ?: '',
                                'masa_aktif_sampai' => $row->masa_aktif_sampai ? $row->masa_aktif_sampai->format('Y-m-d') : '',
                                'meter_m3_sebelum_raw' => $row->meter_m3_sebelum !== null ? (float) $row->meter_m3_sebelum : '',
                                'meter_m3_sesudah_raw' => $row->meter_m3_sesudah !== null ? (float) $row->meter_m3_sesudah : '',
                                'pemakaian_m3_raw' => $row->pemakaian_m3 !== null ? (float) $row->pemakaian_m3 : '',
                                'catatan' => $row->catatan ?: '',
                                'photo_struk_raw' => $row->photo_struk ?? [],
                            ];
                            $kasRow = (float) $row->nominal_bayar + (float) $row->biaya_admin;
                        @endphp
                        <tr>
                            <td class="px-3.5 py-2.5 whitespace-nowrap">
                                <div class="font-semibold">{{ format_tanggal_id($row->tanggal_transaksi, true) }}</div>
                                @if($row->periode_bulan)
                                    <div class="text-[11px] text-slate-500">Periode: {{ $row->periode_bulan }}</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-[#134E5E]">{{ $row->account?->nama_akun ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500 font-mono">
                                    {{ \App\Models\UtilityAccount::TYPES[$row->account?->utility_type ?? ''] ?? '' }}
                                    @if($row->account?->nomor_pelanggan_atau_meter) &bull; {{ $row->account->nomor_pelanggan_atau_meter }} @endif
                                </div>
                            </td>
                            <td class="px-3.5 py-2.5 space-y-0.5">
                                @if($row->jumlah_kwh !== null)
                                    <div><strong>{{ rtrim(rtrim(number_format($row->jumlah_kwh, 2, ',', '.'), '0'), ',') }} kWh</strong></div>
                                @endif
                                @if($row->kode_token)
                                    <div class="text-[11px] font-mono text-sky-800">Token: {{ $row->maskedToken() }}</div>
                                @endif
                                @if($row->kode_voucher_atau_paket)
                                    <div class="text-[11px] font-semibold text-slate-700">Paket/Voucher: {{ $row->kode_voucher_atau_paket }}</div>
                                @endif
                                @if($row->pemakaian_m3 !== null)
                                    <div class="text-[11px] text-slate-700">Pemakaian Air: <strong>{{ rtrim(rtrim(number_format($row->pemakaian_m3, 2, ',', '.'), '0'), ',') }} m³</strong></div>
                                @endif
                                @if($row->catatan)
                                    <div class="text-[11px] text-slate-500">{{ $row->catatan }}</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5">
                                @if($row->sumber_biaya === 'voucher_bantuan')
                                    <span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-[10px] font-bold">🎟️ Voucher / Bantuan</span>
                                    <div class="text-[11px] text-purple-700 mt-0.5">
                                        Nilai: {{ $row->nominal_nilai_voucher !== null ? rupiah($row->nominal_nilai_voucher) : '-' }}
                                        @if($row->pemberi_voucher) ({{ $row->pemberi_voucher }}) @endif
                                    </div>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold">💵 Kas Sendiri</span>
                                    @if((float) $row->biaya_admin > 0)
                                        <div class="text-[10px] text-slate-500 mt-0.5">Admin: {{ rupiah($row->biaya_admin) }}</div>
                                    @endif
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 text-right font-extrabold {{ $row->sumber_biaya === 'voucher_bantuan' ? 'text-purple-700' : 'text-rose-600' }} whitespace-nowrap">
                                {{ $row->sumber_biaya === 'voucher_bantuan' ? 'Voucher (Rp 0)' : rupiah($kasRow) }}
                            </td>
                            <td class="px-3.5 py-2.5 text-center">
                                @if(!empty($row->photo_struk))
                                    <div class="flex justify-center gap-1">
                                        @foreach(array_slice($row->photo_struk, 0, 2) as $ph)
                                            @if(!empty($ph['local_path']))
                                                <img src="{{ asset($ph['local_path']) }}" @click="window.openLightbox('{{ asset($ph['local_path']) }}', 'Struk Utilitas')" class="w-8 h-8 rounded object-cover border cursor-zoom-in">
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
                                        <button type="button" @click='openEditLog(@json($rowPayload))' title="Edit Utilitas" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white cursor-pointer"><x-action-icon name="edit" /></button>
                                    @endif
                                    @if(kdkmp_can('sarpras', 'can_delete'))
                                        <form action="{{ route('sarpras.utilitas.log.destroy', $row) }}" method="POST" data-sarpras-delete-confirm="Hapus catatan utilitas ini beserta entri sinkronisasi di /operasional?">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Hapus Utilitas" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white cursor-pointer"><x-action-icon name="delete" /></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-400">Belum ada catatan pengisian / tagihan utilitas pada bulan ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
                {{ $utilityLogs->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Catat / Edit Log Utilitas -->
    <div x-show="logModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="logModalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-6 my-8 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="logEditMode ? 'Edit Transaksi Utilitas' : 'Catat Pengisian / Tagihan / Voucher Utilitas'"></h3>
                <button type="button" @click="logModalOpen=false" class="text-slate-400 cursor-pointer">✕</button>
            </div>
            <form :action="logActionUrl" method="POST" class="mt-4 space-y-3.5 text-xs">
                @csrf
                <template x-if="logEditMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold mb-1">Akun Utilitas *</label>
                        <select name="utility_account_id" x-model="logForm.utility_account_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            @foreach($utilityAccounts->where('is_active', true) as $ua)
                                <option value="{{ $ua->id }}">{{ $ua->nama_akun }} ({{ \App\Models\UtilityAccount::TYPES[$ua->utility_type] ?? $ua->utility_type }})</option>
                            @endforeach
                        </select>
                        <p x-show="selectedAccountType === 'air_sumur_listrik'" x-cloak class="text-[11px] text-sky-700 mt-1">
                            ℹ️ Pompa sumur bor menumpang meter listrik utama bila ditautkan.
                        </p>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Waktu Transaksi *</label>
                        <input type="datetime-local" name="tanggal_transaksi" x-model="logForm.tanggal_transaksi" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold mb-1.5">Sumber Biaya *</label>
                    <div class="grid grid-cols-2 gap-2.5">
                        <label class="p-2.5 rounded-xl border cursor-pointer flex items-center gap-2" :class="logForm.sumber_biaya === 'kas_sendiri' ? 'border-[#134E5E] bg-teal-50 font-bold text-[#134E5E]' : 'border-slate-200'">
                            <input type="radio" name="sumber_biaya" value="kas_sendiri" x-model="logForm.sumber_biaya">
                            <span>💵 Beli Sendiri (Kas Gerai)</span>
                        </label>
                        <label class="p-2.5 rounded-xl border cursor-pointer flex items-center gap-2" :class="logForm.sumber_biaya === 'voucher_bantuan' ? 'border-purple-600 bg-purple-50 font-bold text-purple-800' : 'border-slate-200'">
                            <input type="radio" name="sumber_biaya" value="voucher_bantuan" x-model="logForm.sumber_biaya">
                            <span>🎟️ Voucher / Bantuan (Kas Rp 0)</span>
                        </label>
                    </div>
                </div>

                <div x-show="logForm.sumber_biaya === 'kas_sendiri'" class="grid sm:grid-cols-3 gap-3 p-3 rounded-2xl bg-slate-50 border border-slate-200">
                    <div>
                        <label class="block font-bold mb-1">Nominal Bayar (Rp) *</label>
                        <input type="number" step="1" :min="logForm.sumber_biaya === 'kas_sendiri' ? 1 : 0" name="nominal_bayar" x-model="logForm.nominal_bayar" :required="logForm.sumber_biaya === 'kas_sendiri'" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Biaya Admin (Rp)</label>
                        <input type="number" step="1" min="0" name="biaya_admin" x-model="logForm.biaya_admin" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Periode Tagihan</label>
                        <input type="month" name="periode_bulan" x-model="logForm.periode_bulan" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                </div>

                <div x-show="logForm.sumber_biaya === 'voucher_bantuan'" x-cloak class="grid sm:grid-cols-2 gap-3 p-3 rounded-2xl bg-purple-50/70 border border-purple-200">
                    <div>
                        <label class="block font-bold text-purple-900 mb-1">Nilai Voucher / Bantuan (Rp)</label>
                        <input type="number" step="1" min="0" name="nominal_nilai_voucher" x-model="logForm.nominal_nilai_voucher" placeholder="Contoh: 100000" class="w-full rounded-xl border border-purple-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-purple-900 mb-1">Pemberi Voucher / Bantuan</label>
                        <input type="text" name="pemberi_voucher" x-model="logForm.pemberi_voucher" placeholder="Contoh: PT Agrinas / Pemdes" class="w-full rounded-xl border border-purple-300 bg-white px-3 py-2">
                    </div>
                </div>

                <!-- Field Khusus Listrik -->
                <div x-show="selectedAccountType === 'listrik_prabayar' || selectedAccountType === 'listrik_pascabayar'" class="grid sm:grid-cols-2 gap-3 p-3 rounded-2xl bg-amber-50/50 border border-amber-200">
                    <div>
                        <label class="block font-bold mb-1">Jumlah kWh</label>
                        <input type="number" step="0.01" min="0" name="jumlah_kwh" x-model="logForm.jumlah_kwh" placeholder="Mis. 135.4" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div x-show="selectedAccountType === 'listrik_prabayar'">
                        <label class="block font-bold mb-1">Nomor Token PLN (Tersamar di Tabel)</label>
                        <input type="text" name="kode_token" x-model="logForm.kode_token" :placeholder="logEditMode && logForm.kode_token_masked ? ('Kosongkan jika tetap (' + logForm.kode_token_masked + ')') : '20 digit token'" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Meter Sebelum (kWh)</label>
                        <input type="number" step="0.01" min="0" name="meter_sebelum" x-model="logForm.meter_sebelum" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Meter Sesudah (kWh)</label>
                        <input type="number" step="0.01" min="0" name="meter_sesudah" x-model="logForm.meter_sesudah" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                </div>

                <!-- Field Khusus Wi-Fi -->
                <div x-show="selectedAccountType === 'wifi_internet'" x-cloak class="grid sm:grid-cols-2 gap-3 p-3 rounded-2xl bg-sky-50/60 border border-sky-200">
                    <div>
                        <label class="block font-bold mb-1">Kode Voucher / Nama Paket Wi-Fi</label>
                        <input type="text" name="kode_voucher_atau_paket" x-model="logForm.kode_voucher_atau_paket" placeholder="Mis. IndiHome 50Mbps" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Masa Aktif Sampai</label>
                        <input type="date" name="masa_aktif_sampai" x-model="logForm.masa_aktif_sampai" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                </div>

                <!-- Field Khusus Air PDAM -->
                <div x-show="selectedAccountType === 'air_pdam'" x-cloak class="grid sm:grid-cols-3 gap-3 p-3 rounded-2xl bg-cyan-50/60 border border-cyan-200">
                    <div>
                        <label class="block font-bold mb-1">Meter Awal (m³)</label>
                        <input type="number" step="0.01" min="0" name="meter_m3_sebelum" x-model="logForm.meter_m3_sebelum" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Meter Akhir (m³)</label>
                        <input type="number" step="0.01" min="0" name="meter_m3_sesudah" x-model="logForm.meter_m3_sesudah" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Pemakaian (m³)</label>
                        <input type="number" step="0.01" min="0" name="pemakaian_m3" x-model="logForm.pemakaian_m3" placeholder="Auto hitung" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold mb-1">Catatan</label>
                    <textarea name="catatan" x-model="logForm.catatan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>

                <template x-if="logModalOpen && logFormKey > 0">
                    <x-photo-uploader name="photo_struk" :max-files="2" initial-expr="logForm.photo_struk" label="Foto Struk Utilitas (Maks. 2 Foto — Sinkron ke /operasional)" />
                </template>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="logModalOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">Simpan &amp; Sinkronkan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Kelola Akun / ID Pelanggan Utilitas -->
    <div x-show="accModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="accModalOpen=false" class="bg-white rounded-3xl max-w-3xl w-full p-5 sm:p-6 my-8 max-h-[92vh] overflow-y-auto space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]">Kelola Akun &amp; Nomor Meter Utilitas</h3>
                    <p class="text-[11px] text-slate-500">Simpan ID PLN, Wi-Fi, PDAM, atau tautkan Air Sumur Pompa Listrik ke ID PLN utama.</p>
                </div>
                <button type="button" @click="accModalOpen=false" class="text-slate-400 cursor-pointer">✕</button>
            </div>

            <form :action="accActionUrl" method="POST" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-3 text-xs">
                @csrf
                <template x-if="accEditMode"><input type="hidden" name="_method" value="PUT"></template>
                <div class="grid sm:grid-cols-3 gap-2.5">
                    <div>
                        <label class="block font-bold mb-1">Jenis Utilitas *</label>
                        <select name="utility_type" x-model="accForm.utility_type" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            @foreach(\App\Models\UtilityAccount::TYPES as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Nama Akun *</label>
                        <input type="text" name="nama_akun" x-model="accForm.nama_akun" required placeholder="Mis. PLN Gerai Utama" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">No. ID Pelanggan / Meter</label>
                        <input type="text" name="nomor_pelanggan_atau_meter" x-model="accForm.nomor_pelanggan_atau_meter" placeholder="Mis. 531234567890" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                    </div>
                </div>
                <div class="grid sm:grid-cols-3 gap-2.5 items-end">
                    <div>
                        <label class="block font-bold mb-1">Daya / Paket</label>
                        <input type="text" name="daya_atau_paket" x-model="accForm.daya_atau_paket" placeholder="Mis. 2200 VA / 50 Mbps" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div x-show="accForm.utility_type === 'air_sumur_listrik'">
                        <label class="block font-bold mb-1">Tautkan ke PLN Utama</label>
                        <select name="linked_utility_account_id" x-model="accForm.linked_utility_account_id" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            <option value="">-- Tidak Ditautkan --</option>
                            @foreach($electricAccounts as $ea)
                                <option value="{{ $ea->id }}">{{ $ea->nama_akun }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center justify-between gap-2" :class="accForm.utility_type !== 'air_sumur_listrik' ? 'sm:col-span-2' : ''">
                        <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="accForm.is_active" class="rounded border-slate-300">
                            <span>Aktif</span>
                        </label>
                        <div class="flex gap-1.5">
                            <button x-show="accEditMode" type="button" @click="resetAccForm()" class="px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold cursor-pointer">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer" x-text="accEditMode ? 'Update Akun' : '+ Simpan Akun'"></button>
                        </div>
                    </div>
                </div>
            </form>

            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-slate-100 text-slate-700">
                        <tr>
                            <th class="px-3 py-2 text-left">Akun Utilitas</th>
                            <th class="px-3 py-2 text-left">ID / Daya / Paket</th>
                            <th class="px-3 py-2 text-center">Riwayat</th>
                            <th class="px-3 py-2 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($utilityAccounts as $ua)
                            @php
                                $uaRow = [
                                    'id' => $ua->id,
                                    'utility_type' => $ua->utility_type,
                                    'nama_akun' => $ua->nama_akun,
                                    'nomor_pelanggan_atau_meter' => $ua->nomor_pelanggan_atau_meter,
                                    'daya_atau_paket' => $ua->daya_atau_paket,
                                    'linked_utility_account_id' => $ua->linked_utility_account_id,
                                    'is_active' => (bool) $ua->is_active,
                                    'catatan' => $ua->catatan,
                                ];
                            @endphp
                            <tr>
                                <td class="px-3 py-2">
                                    <div class="font-bold text-slate-800">{{ $ua->nama_akun }}</div>
                                    <div class="text-[10px] text-slate-500">
                                        {{ \App\Models\UtilityAccount::TYPES[$ua->utility_type] ?? $ua->utility_type }}
                                        @if($ua->linkedElectricAccount) &bull; Terkait: {{ $ua->linkedElectricAccount->nama_akun }} @endif
                                    </div>
                                </td>
                                <td class="px-3 py-2 font-mono text-[11px]">
                                    {{ $ua->nomor_pelanggan_atau_meter ?: '-' }}
                                    @if($ua->daya_atau_paket) <span class="text-slate-500">({{ $ua->daya_atau_paket }})</span> @endif
                                </td>
                                <td class="px-3 py-2 text-center font-mono font-bold">{{ $ua->logs_count }}</td>
                                <td class="px-3 py-2 text-center whitespace-nowrap">
                                    <div class="inline-flex gap-1">
                                        <button type="button" @click='editAcc(@json($uaRow))' class="px-2 py-1 rounded bg-[#134E5E]/10 text-[#134E5E] text-[10px] font-bold cursor-pointer">Edit</button>
                                        <form action="{{ route('sarpras.utilitas.akun.destroy', $ua) }}" method="POST" data-sarpras-delete-confirm="Hapus akun {{ $ua->nama_akun }}?">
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
</div>

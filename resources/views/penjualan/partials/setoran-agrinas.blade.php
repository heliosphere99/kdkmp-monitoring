@php
    $dailyList = ($dailyAgrinasForSelect ?? $closedShiftsForSelect ?? collect())->map(fn($d) => [
        'tanggal' => $d->tanggal_str ?? ($d->tanggal?->toDateString() ?? ''),
        'tanggal_label' => $d->tanggal_label ?? format_tanggal_id($d->tanggal),
        'trx_count' => (int) ($d->trx_count ?? 0),
        'wajib' => (float) $d->agrinas_wajib,
        'disetor' => (float) $d->agrinas_disetor,
        'sisa' => (float) $d->agrinas_sisa,
        'wajib_rp' => rupiah($d->agrinas_wajib),
        'sisa_rp' => rupiah($d->agrinas_sisa),
    ])->values();
    $dailyMap = $dailyList->keyBy('tanggal');
    $preselectDate = (string) request('tanggal_penjualan', '');
    $defaultNextDay = ($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->first();
    $defaultNextDateStr = $defaultNextDay ? ($defaultNextDay->tanggal_str ?? ($defaultNextDay->tanggal?->toDateString() ?? '')) : '';
@endphp

<div
    x-data="{
        modalOpen: false,
        editMode: false,
        dayPickerOpen: false,
        daySearch: '',
        dailyList: @js($dailyList),
        dailyMap: @js($dailyMap),
        actionUrl: '{{ route('penjualan.agrinas.store') }}',
        form: {
            shift_reconciliation_id: '',
            tanggal_shift: '{{ $preselectDate ?: $defaultNextDateStr }}',
            tanggal_transfer: '{{ now()->format('Y-m-d\TH:i') }}',
            nominal: '{{ $preselectDate && isset($dailyMap[$preselectDate]) ? $dailyMap[$preselectDate]['sisa'] : ($defaultNextDay?->agrinas_sisa ?? '') }}',
            bank_tujuan: @js(kdkmp_setting('agrinas_bank_name', 'PT. Agrinas Pangan Nusantara')),
            nomor_rekening: @js(kdkmp_setting('agrinas_account_number', '')),
            nomor_referensi: '',
            catatan: '',
            photos: []
        },
        init() {
            @if($preselectDate)
                this.$nextTick(() => this.openForDate('{{ $preselectDate }}'));
            @endif
        },
        filteredDays() {
            const q = (this.daySearch || '').toLowerCase().trim();
            if (!q) return this.dailyList;
            return this.dailyList.filter(d =>
                (d.tanggal_label + ' ' + d.tanggal).toLowerCase().includes(q)
            );
        },
        selectDay(d) {
            if (!d) {
                this.form.tanggal_shift = '';
                this.form.shift_reconciliation_id = '';
                this.dayPickerOpen = false;
                this.daySearch = '';
                return;
            }
            this.form.shift_reconciliation_id = '';
            this.form.tanggal_shift = d.tanggal || '';
            if (!this.editMode && (!this.form.nominal || Number(this.form.nominal) <= 0 || this.dailyMap[String(d.tanggal)])) {
                this.form.nominal = d.sisa > 0 ? d.sisa : d.wajib;
            }
            if (!this.editMode && !this.form.catatan) {
                this.form.catatan = `Setoran Penjualan Agrinas Tanggal ${d.tanggal_label}`;
            }
            this.dayPickerOpen = false;
            this.daySearch = '';
        },
        openAdd() {
            const defDate = '{{ $defaultNextDateStr }}';
            const defDay = defDate ? this.dailyMap[String(defDate)] : null;
            this.editMode = false;
            this.dayPickerOpen = false;
            this.daySearch = '';
            this.actionUrl = '{{ route('penjualan.agrinas.store') }}';
            this.form = {
                shift_reconciliation_id: '',
                tanggal_shift: defDay ? defDay.tanggal : '',
                tanggal_transfer: '{{ now()->format('Y-m-d\TH:i') }}',
                nominal: defDay ? (defDay.sisa > 0 ? defDay.sisa : '') : '',
                bank_tujuan: @js(kdkmp_setting('agrinas_bank_name', 'PT. Agrinas Pangan Nusantara')),
                nomor_rekening: @js(kdkmp_setting('agrinas_account_number', '')),
                nomor_referensi: '',
                catatan: defDay ? `Setoran Penjualan Agrinas Tanggal ${defDay.tanggal_label}` : '',
                photos: []
            };
            this.modalOpen = true;
        },
        openForDate(dateStr) {
            const d = this.dailyMap[String(dateStr)];
            this.editMode = false;
            this.dayPickerOpen = false;
            this.daySearch = '';
            this.actionUrl = '{{ route('penjualan.agrinas.store') }}';
            this.form = {
                shift_reconciliation_id: '',
                tanggal_shift: d ? d.tanggal : (dateStr || ''),
                tanggal_transfer: '{{ now()->format('Y-m-d\TH:i') }}',
                nominal: d ? (d.sisa > 0 ? d.sisa : d.wajib) : '',
                bank_tujuan: @js(kdkmp_setting('agrinas_bank_name', 'PT. Agrinas Pangan Nusantara')),
                nomor_rekening: @js(kdkmp_setting('agrinas_account_number', '')),
                nomor_referensi: '',
                catatan: d ? `Setoran Penjualan Agrinas Tanggal ${d.tanggal_label}` : '',
                photos: []
            };
            this.modalOpen = true;
        },
        openEdit(t) {
            this.editMode = true;
            this.dayPickerOpen = false;
            this.daySearch = '';
            this.actionUrl = window.appUrl(`/penjualan/agrinas-transfer/${t.id}`);
            const legacyDate = t.shift_reconciliation?.tanggal ? String(t.shift_reconciliation.tanggal).slice(0, 10) : '';
            this.form = {
                shift_reconciliation_id: t.shift_reconciliation_id ? String(t.shift_reconciliation_id) : '',
                tanggal_shift: t.tanggal_shift ? String(t.tanggal_shift).slice(0, 10) : legacyDate,
                tanggal_transfer: t.tanggal_transfer ? String(t.tanggal_transfer).slice(0, 16) : '',
                nominal: t.nominal,
                bank_tujuan: t.bank_tujuan,
                nomor_rekening: t.nomor_rekening || '',
                nomor_referensi: t.nomor_referensi || '',
                catatan: t.catatan || '',
                photos: t.photos || []
            };
            this.modalOpen = true;
        }
    }"
    class="space-y-5"
>
    <!-- Pengingat Setoran Harian Berdasarkan Tanggal Penjualan Agrinas -->
    <div class="rounded-2xl border {{ ($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->isNotEmpty() ? 'border-amber-300 bg-amber-50/70' : 'border-emerald-200 bg-emerald-50/60' }} p-4 shadow-2xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-2">
            <div class="flex items-center gap-2">
                <span class="text-base">{{ ($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->isNotEmpty() ? '⏰' : '✅' }}</span>
                <div>
                    <h2 class="text-sm font-extrabold {{ ($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->isNotEmpty() ? 'text-amber-900' : 'text-emerald-900' }}">
                        Pengingat Kewajiban Setoran Harian Agrinas (Per Tanggal Penjualan)
                    </h2>
                    <p class="text-[11px] {{ ($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->isNotEmpty() ? 'text-amber-800' : 'text-emerald-700' }}">
                        @if(($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->isNotEmpty())
                            Terdapat {{ ($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->count() }} tanggal penjualan yang masih memiliki kewajiban setoran tunai ke PT. Agrinas Pangan Nusantara.
                        @else
                            Semua kewajiban setoran harian dari penjualan Agrinas yang tercatat sudah disetorkan.
                        @endif
                    </p>
                </div>
            </div>
        </div>

        @if(($unpaidAgrinasDays ?? $unpaidAgrinasShifts)->isNotEmpty())
            <div class="overflow-x-auto rounded-xl border border-amber-200 bg-white mt-3">
                <table class="w-full text-xs">
                    <thead class="bg-amber-100/70 text-amber-950">
                        <tr>
                            <th class="px-3 py-2 text-left">Tanggal Penjualan Agrinas</th>
                            <th class="px-3 py-2 text-right">Wajib Setor (Tunai)</th>
                            <th class="px-3 py-2 text-right">Non-Tunai (Otomatis)</th>
                            <th class="px-3 py-2 text-right">Sudah Disetor</th>
                            <th class="px-3 py-2 text-right">Kurang Setor (Tunai)</th>
                            <th class="px-3 py-2 text-center">Status Pengingat</th>
                            <th class="px-3 py-2 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-amber-100">
                        @foreach(($unpaidAgrinasDays ?? $unpaidAgrinasShifts) as $ud)
                            @php
                                $dayCarbon = $ud->tanggal instanceof \Carbon\CarbonInterface ? $ud->tanggal : \Carbon\Carbon::parse($ud->tanggal);
                                $isOverdue = $dayCarbon->lt(now()->startOfDay());
                                $dStr = $ud->tanggal_str ?? $dayCarbon->toDateString();
                            @endphp
                            <tr>
                                <td class="px-3 py-2">
                                    <div class="font-bold text-slate-800">{{ $ud->tanggal_label ?? format_tanggal_id($dayCarbon) }}</div>
                                    <div class="text-[10px] text-slate-500">{{ (int) ($ud->trx_count ?? 0) }} transaksi Agrinas &bull; Total {{ rupiah($ud->omzet_total ?? ($ud->agrinas_wajib + ($ud->agrinas_non_tunai ?? 0))) }}</div>
                                </td>
                                <td class="px-3 py-2 text-right font-semibold">{{ rupiah($ud->agrinas_wajib) }}</td>
                                <td class="px-3 py-2 text-right text-sky-700 font-semibold">{{ rupiah($ud->agrinas_non_tunai ?? 0) }}</td>
                                <td class="px-3 py-2 text-right text-emerald-700">{{ rupiah($ud->agrinas_disetor) }}</td>
                                <td class="px-3 py-2 text-right font-extrabold text-rose-600">{{ rupiah($ud->agrinas_sisa) }}</td>
                                <td class="px-3 py-2 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isOverdue ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $isOverdue ? 'Terlewat — Segera Setor' : ($ud->agrinas_disetor > 0 ? 'Kurang Setor' : 'Belum Setor Hari Ini') }}
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-center whitespace-nowrap">
                                    @if(kdkmp_can('penjualan', 'can_create'))
                                        <button type="button" @click="openForDate('{{ $dStr }}')" title="Setor Sekarang" aria-label="Setor Sekarang" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white transition cursor-pointer">
                                            <x-action-icon name="setor" />
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- Rekap & Rekonsiliasi Otomatis -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="text-xs font-semibold text-slate-500">Total Omzet Produk Agrinas</div>
            <div class="text-2xl font-black text-[#134E5E] mt-1">{{ rupiah($rekapAgrinas['total_omzet']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">
                Tunai Wajib Setor: <strong>{{ rupiah($rekapAgrinas['total_tunai_wajib'] ?? $rekapAgrinas['total_omzet']) }}</strong>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-sky-200 bg-sky-50/30 p-5 shadow-2xs">
            <div class="text-xs font-semibold text-sky-800">Agrinas Non-Tunai (Otomatis)</div>
            <div class="text-2xl font-black text-sky-700 mt-1">{{ rupiah($rekapAgrinas['total_non_tunai'] ?? 0) }}</div>
            <div class="text-[11px] text-sky-700 mt-1">QRIS/Transfer masuk rekening otomatis (tidak perlu setor tunai)</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="text-xs font-semibold text-slate-500">Sudah Ditransfer (Tunai)</div>
            <div class="text-2xl font-black text-[#16A34A] mt-1">{{ rupiah($rekapAgrinas['total_disetor']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Dana tunai tercatat telah disetorkan</div>
        </div>
        <div class="bg-white rounded-2xl border {{ $rekapAgrinas['belum_disetor'] > 0 ? 'border-amber-300 bg-amber-50/40' : 'border-emerald-200 bg-emerald-50/40' }} p-5 shadow-2xs">
            <div class="text-xs font-semibold text-slate-600">Selisih / Dana Tunai Belum Disetor</div>
            <div class="text-2xl font-black {{ $rekapAgrinas['belum_disetor'] > 0 ? 'text-amber-700' : 'text-emerald-700' }} mt-1">
                {{ rupiah($rekapAgrinas['belum_disetor']) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1">
                {{ $rekapAgrinas['belum_disetor'] > 0 ? 'Kewajiban Tunai Agrinas - Sudah Disetor' : 'Kewajiban Tunai Lunas (Non-Tunai Otomatis)' }}
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h2 class="text-lg font-extrabold text-slate-800">Bukti Transfer ke Rekening PT. Agrinas Pangan Nusantara</h2>
                <p class="text-xs text-slate-500">Tautkan setoran ke tanggal penjualan harian Agrinas, unggah resi (maks. 5 foto), & ekspor PDF A4 / Excel.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('penjualan.agrinas.pdf') }}" target="_blank" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">🖨️ PDF A4</a>
                <a href="{{ route('penjualan.agrinas.excel') }}" class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold">📊 Excel (.xlsx)</a>
                @if(kdkmp_can('penjualan', 'can_create'))
                    <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">+ Catat Transfer Agrinas</button>
                @endif
            </div>
        </div>

        <form method="GET" action="{{ route('penjualan.index') }}" class="grid sm:grid-cols-4 gap-3 mb-4">
            <input type="hidden" name="tab" value="setoran-agrinas">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari bank, no. referensi, atau catatan..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
            <input type="date" name="tanggal_shift" value="{{ request('tanggal_shift') }}" onchange="this.form.submit()" title="Filter Tanggal Penjualan Acuan" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <div class="flex gap-2">
                <select name="status_verifikasi" onchange="this.form.submit()" class="flex-1 rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    <option value="">Semua Status</option>
                    <option value="tercatat" @selected(request('status_verifikasi') === 'tercatat')>Tercatat</option>
                    <option value="terverifikasi" @selected(request('status_verifikasi') === 'terverifikasi')>Terverifikasi</option>
                </select>
                @if(request('q') || request('status_verifikasi') || request('tanggal_shift'))
                    <a href="{{ route('penjualan.index', ['tab' => 'setoran-agrinas']) }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-600">Reset</a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-center w-10">No</th>
                        <x-sort-th column="tanggal_transfer" label="Tanggal Transfer" />
                        <x-sort-th column="tanggal_shift" label="Untuk Penjualan (Tgl)" />
                        <x-sort-th column="bank_tujuan" label="Bank & Rekening Tujuan" />
                        <th class="px-3.5 py-3 text-left">No. Referensi</th>
                        <x-sort-th column="nominal" label="Nominal Setor" />
                        <th class="px-3.5 py-3 text-center">Resi Transfer</th>
                        <x-sort-th column="status_verifikasi" label="Status" />
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($transfers as $i => $t)
                        <tr>
                            <td class="px-3 py-2.5 text-center">{{ $transfers->firstItem() + $i }}</td>
                            <td class="px-3.5 py-2.5">
                                <div>{{ format_tanggal_id($t->tanggal_transfer, true) }}</div>
                                <div class="text-[11px] text-slate-500">Oleh: {{ $t->creator?->name }}</div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                @if($t->tanggal_shift)
                                    <div class="font-bold text-[#134E5E]">{{ format_tanggal_id($t->tanggal_shift) }}</div>
                                    <div class="text-[10px] text-slate-400">Penjualan Harian</div>
                                @elseif($t->shiftReconciliation)
                                    <div class="font-bold text-[#134E5E]">{{ format_tanggal_id($t->shiftReconciliation->tanggal) }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $t->shiftReconciliation->shift_nama }}</div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold">{{ $t->bank_tujuan }}</div>
                                <div class="text-[11px] text-slate-500 font-mono">{{ $t->nomor_rekening ?: '-' }}</div>
                            </td>
                            <td class="px-3.5 py-2.5 font-mono">{{ $t->nomor_referensi ?: '-' }}</td>
                            <td class="px-3.5 py-2.5 font-extrabold text-[#134E5E]">{{ rupiah($t->nominal) }}</td>
                            <td class="px-3.5 py-2.5 text-center">
                                @if(!empty($t->photos))
                                    <div class="flex justify-center gap-1">
                                        @foreach(array_slice($t->photos, 0, 3) as $ph)
                                            @php $path = is_array($ph) ? ($ph['local_path'] ?? '') : $ph; @endphp
                                            @if($path)
                                                <img src="{{ asset($path) }}" @click="window.openLightbox('{{ asset($path) }}', 'Resi Transfer {{ rupiah($t->nominal) }}')" class="w-8 h-8 rounded object-cover border cursor-zoom-in">
                                            @endif
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $t->status_verifikasi === 'terverifikasi' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                    {{ strtoupper($t->status_verifikasi) }}
                                </span>
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    @if(auth()->user()->isManager() && $t->status_verifikasi !== 'terverifikasi')
                                        <form action="{{ route('penjualan.agrinas.verify', $t) }}" method="POST" data-confirm="Verifikasi bukti transfer sebesar {{ rupiah($t->nominal) }}?">
                                            @csrf
                                            <button type="submit" title="Verifikasi Setoran" aria-label="Verifikasi Setoran" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white transition cursor-pointer"><x-action-icon name="verify" /></button>
                                        </form>
                                    @endif
                                    <button type="button" @click='openEdit(@json($t))' title="Edit Transfer" aria-label="Edit Transfer" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                    <form action="{{ route('penjualan.agrinas.destroy', $t) }}" method="POST" data-confirm="Hapus catatan transfer ini?">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Hapus Transfer" aria-label="Hapus Transfer" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-slate-400">Belum ada catatan transfer ke rekening Agrinas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $transfers->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Add/Edit Setoran Agrinas -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Bukti Transfer Agrinas' : 'Catat Setoran ke Rekening Agrinas'"></h3>
                <button type="button" @click="modalOpen=false" class="text-slate-400">✕</button>
            </div>
            <form :action="actionUrl" method="POST" class="mt-4 space-y-4">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-3">
                    <!-- Pilih Tanggal Penjualan Harian Agrinas (Per Hari) -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Untuk Penjualan Tanggal (Per Hari)</label>
                        <input type="hidden" name="shift_reconciliation_id" :value="form.shift_reconciliation_id">
                        <div class="relative" @click.outside="dayPickerOpen = false">
                            <button type="button" @click="dayPickerOpen = !dayPickerOpen; if(dayPickerOpen) $nextTick(() => $refs.daySearchInput?.focus())"
                                class="w-full flex items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-left hover:border-[#134E5E] focus:outline-none">
                                <span class="truncate" :class="form.tanggal_shift ? 'text-slate-800 font-semibold' : 'text-slate-400'"
                                    x-text="dailyMap[String(form.tanggal_shift)] ? (dailyMap[String(form.tanggal_shift)].tanggal_label + ' — Sisa: ' + dailyMap[String(form.tanggal_shift)].sisa_rp) : (form.tanggal_shift ? ('Tanggal ' + form.tanggal_shift) : '-- Pilih Tanggal Penjualan Agrinas (Opsional / Umum) --')"></span>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span x-show="form.tanggal_shift" @click.stop="selectDay(null)" class="px-1 text-slate-400 hover:text-rose-600 font-bold" title="Kosongkan">×</span>
                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </div>
                            </button>
                            <div x-show="dayPickerOpen" x-cloak class="absolute left-0 right-0 z-30 mt-1 rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden">
                                <div class="p-2 border-b border-slate-100 bg-slate-50">
                                    <input type="text" x-ref="daySearchInput" x-model="daySearch" @click.stop
                                        placeholder="Cari tanggal penjualan Agrinas..."
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                                </div>
                                <div class="max-h-52 overflow-y-auto divide-y divide-slate-100">
                                    <button type="button" @click="selectDay(null)"
                                        class="w-full px-3 py-2 text-left text-xs hover:bg-slate-50 text-slate-500">
                                        Tanpa Tertaut Tanggal / Setoran Umum
                                    </button>
                                    <template x-for="d in filteredDays()" :key="d.tanggal">
                                        <button type="button" @click="selectDay(d)"
                                            class="w-full px-3 py-2 text-left text-xs hover:bg-teal-50/70 flex items-center justify-between gap-2"
                                            :class="String(form.tanggal_shift) === String(d.tanggal) ? 'bg-teal-50 font-bold text-[#134E5E]' : 'text-slate-700'">
                                            <div class="min-w-0">
                                                <div class="truncate" x-text="d.tanggal_label"></div>
                                                <div class="text-[10px] text-slate-400">
                                                    <span x-text="d.trx_count + ' Trx'"></span> &bull;
                                                    Tagihan Tunai: <span x-text="d.wajib_rp"></span>
                                                </div>
                                            </div>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                                                :class="d.sisa > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'"
                                                x-text="d.sisa > 0 ? ('Kurang ' + d.sisa_rp) : 'Lunas'"></span>
                                        </button>
                                    </template>
                                    <div x-show="filteredDays().length === 0" class="px-3 py-4 text-center text-xs text-slate-400">Belum ada tanggal penjualan Agrinas.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold mb-1">Tanggal Penjualan Acuan (Per Hari)</label>
                        <input type="date" name="tanggal_shift" x-model="form.tanggal_shift" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Tanggal & Jam Transfer *</label>
                        <input type="datetime-local" name="tanggal_transfer" x-model="form.tanggal_transfer" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Nominal Setor (Rp) *</label>
                        <input type="number" step="0.01" min="1" name="nominal" x-model="form.nominal" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Bank / Rekening Tujuan *</label>
                        <input type="text" name="bank_tujuan" x-model="form.bank_tujuan" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Nomor Rekening Tujuan</label>
                        <input type="text" name="nomor_rekening" x-model="form.nomor_rekening" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Nomor Referensi Transfer</label>
                        <input type="text" name="nomor_referensi" x-model="form.nomor_referensi" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Catatan</label>
                        <textarea name="catatan" x-model="form.catatan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                    </div>
                </div>

                <template x-if="modalOpen">
                    <div class="pt-2 border-t border-slate-100" x-data="photoUploader({ name: 'photos', maxFiles: 5, initial: form.photos })">
                        <div class="flex justify-between mb-2">
                            <label class="text-xs font-bold">Foto Resi Transfer (Maks. 5 Foto — Rotasi 90°)</label>
                            <span class="text-xs text-slate-500" x-text="`(${items.length}/5)`"></span>
                        </div>
                        <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-dashed border-[#134E5E]/50 bg-[#134E5E]/5 text-[#134E5E] text-xs font-semibold cursor-pointer">
                            <span>+ Pilih Foto Resi</span>
                            <input type="file" accept="image/*" multiple @change="handleFiles($event)" class="hidden">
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
                                            <button type="button" @click="rotateItem(idx, -90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px]">↺90°</button>
                                            <button type="button" @click="rotateItem(idx, 90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px]">↻90°</button>
                                        </div>
                                        <button type="button" @click="removeItem(idx)" class="text-rose-600 text-xs font-bold px-1">✕</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="pt-3 flex justify-end gap-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Setoran</button>
                </div>
            </form>
        </div>
    </div>
</div>

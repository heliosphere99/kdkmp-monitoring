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
    $bankListInit = ($bankAccounts ?? collect())->values()->all();
    $defaultBankObj = $defaultBankAccount ?? null;
    $phpLimitLabel = $phpUploadInfo['max_bytes_label'] ?? 'Maks. 15 MB per file';
    $enabledChannelsLabel = strtoupper(implode(' + ', $reconcileChannels ?? ['tunai']));
@endphp

<div
    x-data="{
        modalOpen: false,
        editMode: false,
        dayPickerOpen: false,
        daySearch: '',
        dailyList: @js($dailyList),
        dailyMap: @js($dailyMap),
        bankAccounts: @js($bankListInit),
        shareMap: @js($agrinasSharePayloads ?? []),
        bankModalOpen: false,
        bankEditMode: false,
        bankSaving: false,
        bankError: '',
        bankForm: { id: null, nama_bank: '', nomor_rekening: '', atas_nama: 'PT. Agrinas Pangan Nusantara', catatan: '', is_active: true, is_default: false },
        detailOpen: false,
        detailData: {},
        actionUrl: '{{ route('penjualan.agrinas.store') }}',
        form: {
            shift_reconciliation_id: '',
            tanggal_shift: '{{ $preselectDate ?: $defaultNextDateStr }}',
            tanggal_transfer: '{{ now()->format('Y-m-d\TH:i') }}',
            nominal: '{{ $preselectDate && isset($dailyMap[$preselectDate]) ? $dailyMap[$preselectDate]['sisa'] : ($defaultNextDay?->agrinas_sisa ?? '') }}',
            agrinas_bank_account_id: '{{ $defaultBankObj?->id ?? '' }}',
            bank_label: @js($defaultBankObj ? $defaultBankObj->displayLabel() : ''),
            bank_tujuan: @js($defaultBankObj?->nama_bank ?? kdkmp_setting('agrinas_bank_name', 'PT. Agrinas Pangan Nusantara')),
            nomor_rekening: @js($defaultBankObj?->nomor_rekening ?? kdkmp_setting('agrinas_account_number', '')),
            nomor_referensi: '',
            catatan: '',
            user_validated: false,
            photos: [],
            existing_struk: null,
            existing_bukti: null,
            existing_extras: [],
            remove_extra_indices: []
        },
        selectedStrukName: '',
        selectedBuktiName: '',
        selectedExtraNames: [],
        aiLoading: false,
        aiResult: null,
        aiPayloadJson: '',
        aiConfirmedSubmit: false,
        get activeBankOptions() {
            return (this.bankAccounts || []).filter(b => b.is_active).map(b => ({
                code: String(b.id),
                name: b.nama_bank + ' — ' + b.nomor_rekening + ' (a.n. ' + b.atas_nama + ')',
                subtitle: b.is_default ? 'Default' : '',
            }));
        },
        get defaultBank() {
            const active = (this.bankAccounts || []).filter(b => b.is_active);
            return active.find(b => b.is_default) || active[0] || null;
        },
        get isAiMismatchBlocked() {
            return Boolean(this.aiResult && this.aiResult.status === 'mismatch');
        },
        get canSubmitForm() {
            return Boolean(this.form.user_validated) && !this.isAiMismatchBlocked && !this.aiLoading;
        },
        init() {
            this.$watch('form.agrinas_bank_account_id', (val) => {
                const found = (this.bankAccounts || []).find(b => String(b.id) === String(val));
                if (found) {
                    this.form.bank_tujuan = found.nama_bank;
                    this.form.nomor_rekening = found.nomor_rekening;
                }
            });
            @if($preselectDate)
                this.$nextTick(() => this.openForDate('{{ $preselectDate }}'));
            @endif
        },
        formatRupiah(n) {
            const val = Math.round(Number(n || 0));
            return 'Rp ' + val.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        },
        filteredDays() {
            const q = (this.daySearch || '').toLowerCase().trim();
            if (!q) return this.dailyList;
            return this.dailyList.filter(d => (d.tanggal_label + ' ' + d.tanggal).toLowerCase().includes(q));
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
                this.form.catatan = 'Setoran Penjualan Agrinas Tanggal ' + d.tanggal_label;
            }
            this.dayPickerOpen = false;
            this.daySearch = '';
        },
        resetFilePickers() {
            this.selectedStrukName = '';
            this.selectedBuktiName = '';
            this.selectedExtraNames = [];
            this.aiResult = null;
            this.aiPayloadJson = '';
            this.aiConfirmedSubmit = false;
            if (this.$refs.strukInput) this.$refs.strukInput.value = '';
            if (this.$refs.buktiInput) this.$refs.buktiInput.value = '';
            if (this.$refs.extraInput) this.$refs.extraInput.value = '';
        },
        openAdd() {
            const defDate = '{{ $defaultNextDateStr }}';
            const defDay = defDate ? this.dailyMap[String(defDate)] : null;
            const dbank = this.defaultBank;
            this.editMode = false;
            this.dayPickerOpen = false;
            this.daySearch = '';
            this.actionUrl = '{{ route('penjualan.agrinas.store') }}';
            this.form = {
                shift_reconciliation_id: '',
                tanggal_shift: defDay ? defDay.tanggal : '',
                tanggal_transfer: '{{ now()->format('Y-m-d\TH:i') }}',
                nominal: defDay ? (defDay.sisa > 0 ? defDay.sisa : '') : '',
                agrinas_bank_account_id: dbank ? String(dbank.id) : '',
                bank_label: dbank ? (dbank.nama_bank + ' — ' + dbank.nomor_rekening + ' (a.n. ' + dbank.atas_nama + ')') : '',
                bank_tujuan: dbank ? dbank.nama_bank : @js(kdkmp_setting('agrinas_bank_name', 'PT. Agrinas Pangan Nusantara')),
                nomor_rekening: dbank ? dbank.nomor_rekening : @js(kdkmp_setting('agrinas_account_number', '')),
                nomor_referensi: '',
                catatan: defDay ? ('Setoran Penjualan Agrinas Tanggal ' + defDay.tanggal_label) : '',
                user_validated: false,
                photos: [],
                existing_struk: null,
                existing_bukti: null,
                existing_extras: [],
                remove_extra_indices: []
            };
            this.resetFilePickers();
            this.modalOpen = true;
        },
        openForDate(dateStr) {
            this.openAdd();
            const d = this.dailyMap[String(dateStr)];
            if (d) {
                this.selectDay(d);
            } else {
                this.form.tanggal_shift = dateStr || '';
            }
        },
        openEdit(t) {
            this.editMode = true;
            this.dayPickerOpen = false;
            this.daySearch = '';
            this.actionUrl = window.appUrl('/penjualan/agrinas-transfer/' + t.id);
            const legacyDate = t.shift_reconciliation?.tanggal ? String(t.shift_reconciliation.tanggal).slice(0, 10) : '';
            const matchedBank = (this.bankAccounts || []).find(b => String(b.id) === String(t.agrinas_bank_account_id || ''));
            const bankSnapLabel = (t.nama_bank_snapshot || t.bank_tujuan || '') + ' — ' + (t.nomor_rekening_snapshot || t.nomor_rekening || '-') + (t.atas_nama_snapshot ? (' (a.n. ' + t.atas_nama_snapshot + ')') : '');
            this.form = {
                shift_reconciliation_id: t.shift_reconciliation_id ? String(t.shift_reconciliation_id) : '',
                tanggal_shift: t.tanggal_shift ? String(t.tanggal_shift).slice(0, 10) : legacyDate,
                tanggal_transfer: t.tanggal_transfer ? String(t.tanggal_transfer).slice(0, 16) : '',
                nominal: t.nominal,
                agrinas_bank_account_id: t.agrinas_bank_account_id ? String(t.agrinas_bank_account_id) : '',
                bank_label: matchedBank ? (matchedBank.nama_bank + ' — ' + matchedBank.nomor_rekening + ' (a.n. ' + matchedBank.atas_nama + ')') : bankSnapLabel,
                bank_tujuan: t.nama_bank_snapshot || t.bank_tujuan || '',
                nomor_rekening: t.nomor_rekening_snapshot || t.nomor_rekening || '',
                nomor_referensi: t.nomor_referensi || '',
                catatan: t.catatan || '',
                user_validated: Boolean(t.user_validated_at),
                photos: t.photos || [],
                existing_struk: t.struk_close_shift_doc || null,
                existing_bukti: t.bukti_transfer_doc || null,
                existing_extras: Array.isArray(t.extra_attachments) ? t.extra_attachments : [],
                remove_extra_indices: []
            };
            this.resetFilePickers();
            if (t.ai_raw_result && t.ai_raw_result.status) {
                this.aiResult = t.ai_raw_result;
                this.aiPayloadJson = JSON.stringify(t.ai_raw_result);
            }
            this.modalOpen = true;
        },
        toggleRemoveExtra(idx) {
            const list = this.form.remove_extra_indices || [];
            if (list.includes(idx)) {
                this.form.remove_extra_indices = list.filter(x => x !== idx);
            } else {
                this.form.remove_extra_indices = [...list, idx];
            }
        },
        onExtraFilesChanged(e) {
            const files = Array.from(e.target.files || []);
            this.selectedExtraNames = files.map(f => f.name + ' (' + (f.size / 1024 / 1024).toFixed(2) + ' MB)');
        },
        async runAiVerify() {
            const sFile = this.$refs.strukInput?.files?.[0];
            const bFile = this.$refs.buktiInput?.files?.[0];
            if (!sFile || !bFile) {
                window.showToast?.('warning', 'Unggah file Struk Close Shift dan SS Bukti Transfer terlebih dahulu untuk verifikasi AI.');
                return;
            }
            this.aiLoading = true;
            this.aiResult = null;
            this.aiPayloadJson = '';
            try {
                const fd = new FormData();
                fd.append('struk_close_shift', sFile);
                fd.append('bukti_transfer', bFile);
                if (this.form.tanggal_shift) fd.append('tanggal_shift', this.form.tanggal_shift);

                const res = await fetch('{{ route('penjualan.agrinas.verify-ai') }}', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                    body: fd,
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json) {
                    const firstErr = json?.errors ? Object.values(json.errors).flat()[0] : null;
                    this.aiResult = { status: 'error', message: firstErr || json?.message || ('Gagal menghubungi endpoint verifikasi AI (HTTP ' + res.status + ').') };
                    this.aiPayloadJson = JSON.stringify(this.aiResult);
                    return;
                }
                this.aiResult = json;
                this.aiPayloadJson = JSON.stringify(json);
                if (json.parsed_transfer) {
                    if (json.parsed_transfer.nomor_referensi && !this.form.nomor_referensi) {
                        this.form.nomor_referensi = json.parsed_transfer.nomor_referensi;
                    }
                    if (json.parsed_transfer.nominal_transfer > 0) {
                        this.form.nominal = json.parsed_transfer.nominal_transfer;
                    }
                    if (json.parsed_transfer.tanggal_jam_transfer && !this.editMode) {
                        const dt = String(json.parsed_transfer.tanggal_jam_transfer).replace(' ', 'T').slice(0, 16);
                        if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(dt)) this.form.tanggal_transfer = dt;
                    }
                }
                if (json.status === 'matched') {
                    window.showToast?.('success', 'Rekonsiliasi AI 3-arah COCOK!');
                } else if (json.status === 'mismatch') {
                    window.showToast?.('error', 'Nominal tidak cocok! Periksa rincian selisih.');
                } else {
                    window.showToast?.('warning', json.message || 'Gagal menganalisis dokumen AI.');
                }
            } catch (e) {
                this.aiResult = { status: 'error', message: 'Terjadi gangguan jaringan saat menjalankan verifikasi AI.' };
                this.aiPayloadJson = JSON.stringify(this.aiResult);
            } finally {
                this.aiLoading = false;
            }
        },
        handleDepositSubmit(e) {
            if (!this.canSubmitForm) {
                e.preventDefault();
                window.showToast?.('warning', this.isAiMismatchBlocked ? 'Nominal AI tidak cocok. Perbaiki dokumen atau cek ulang terlebih dahulu.' : 'Centang pernyataan validasi kesamaan nominal terlebih dahulu.');
                return;
            }
            if (this.aiConfirmedSubmit) return;
            e.preventDefault();
            const formEl = e.target;
            const run = () => {
                this.aiConfirmedSubmit = true;
                formEl.submit();
            };
            if (window.Swal) {
                Swal.fire({
                    title: 'Konfirmasi Validasi Setoran',
                    html: '<div style=text-align:left;font-size:12px;><strong>Pastikan kembali:</strong><br>1. Nominal setoran <strong>' + this.formatRupiah(this.form.nominal) + '</strong> SAMA PERSIS dengan total penjualan di sistem.<br>2. Nominal pada Struk Close Shift SAMA PERSIS dengan jumlah pada SS Bukti Transfer.</div>',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#134E5E',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Sudah Sama — Simpan',
                    cancelButtonText: 'Cek Ulang',
                }).then(r => { if (r.isConfirmed) run(); });
            } else if (confirm('Pastikan nominal penjualan sistem, struk close shift, dan bukti transfer sudah sama persis. Lanjutkan?')) {
                run();
            }
        },
        // ==================== MODAL CRUD REKENING AGRINAS ====================
        openBankModal() {
            this.resetBankForm();
            this.bankModalOpen = true;
        },
        resetBankForm() {
            this.bankEditMode = false;
            this.bankError = '';
            this.bankForm = { id: null, nama_bank: '', nomor_rekening: '', atas_nama: 'PT. Agrinas Pangan Nusantara', catatan: '', is_active: true, is_default: false };
        },
        editBank(b) {
            this.bankEditMode = true;
            this.bankError = '';
            this.bankForm = {
                id: b.id,
                nama_bank: b.nama_bank || '',
                nomor_rekening: b.nomor_rekening || '',
                atas_nama: b.atas_nama || '',
                catatan: b.catatan || '',
                is_active: Boolean(b.is_active),
                is_default: Boolean(b.is_default),
            };
        },
        async saveBank() {
            if (this.bankSaving) return;
            this.bankSaving = true;
            this.bankError = '';
            const url = this.bankEditMode
                ? window.appUrl('/penjualan/rekening-agrinas/' + this.bankForm.id)
                : '{{ route('penjualan.rekening-agrinas.store') }}';
            const fd = new FormData();
            if (this.bankEditMode) fd.append('_method', 'PUT');
            fd.append('nama_bank', this.bankForm.nama_bank);
            fd.append('nomor_rekening', this.bankForm.nomor_rekening);
            fd.append('atas_nama', this.bankForm.atas_nama);
            fd.append('catatan', this.bankForm.catatan || '');
            fd.append('is_active', this.bankForm.is_active ? '1' : '0');
            fd.append('is_default', this.bankForm.is_default ? '1' : '0');
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
                    body: fd,
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.ok) {
                    const firstErr = json?.errors ? Object.values(json.errors).flat()[0] : null;
                    this.bankError = firstErr || json?.message || 'Gagal menyimpan rekening Agrinas.';
                    return;
                }
                this.bankAccounts = json.accounts || [];
                this.resetBankForm();
                window.showToast?.('success', json.message || 'Rekening Agrinas tersimpan.');
            } catch (e) {
                this.bankError = 'Gangguan jaringan saat menyimpan rekening.';
            } finally {
                this.bankSaving = false;
            }
        },
        async bankAction(url, method = 'POST') {
            try {
                const res = await fetch(url, {
                    method,
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.ok) {
                    window.showToast?.('error', json?.message || 'Aksi gagal dijalankan.');
                    return;
                }
                this.bankAccounts = json.accounts || [];
                window.showToast?.('success', json.message || 'Berhasil diperbarui.');
            } catch (e) {
                window.showToast?.('error', 'Gagal menghubungi server.');
            }
        },
        confirmDeleteBank(b) {
            const run = () => this.bankAction(window.appUrl('/penjualan/rekening-agrinas/' + b.id), 'DELETE');
            if (window.Swal) {
                Swal.fire({
                    title: 'Hapus Rekening Agrinas?',
                    text: 'Hapus ' + b.nama_bank + ' (' + b.nomor_rekening + ')? Snapshot rekening pada histori setoran lama tetap aman.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal',
                }).then(r => { if (r.isConfirmed) run(); });
            } else if (confirm('Hapus rekening ' + b.nama_bank + '?')) {
                run();
            }
        },
        updateShareState(share) {
            if (!share || share.type !== 'setoran_agrinas' || !share.stb_id) return;
            this.shareMap = { ...this.shareMap, [String(share.stb_id)]: share };
        },
        async copyShareLink(id) {
            const s = this.shareMap[String(id)];
            if (!s || !s.url) {
                window.showToast?.('warning', 'Link publik belum aktif. Klik ikon tautan untuk mengaktifkan.');
                return;
            }
            try {
                await navigator.clipboard.writeText(s.url);
                window.showToast?.('success', 'Link publik setoran Agrinas berhasil disalin!');
            } catch (e) {
                window.showToast?.('error', 'Gagal menyalin link publik.');
            }
        },
        shareWaDirect(id) {
            const s = this.shareMap[String(id)];
            if (!s) return;
            const text = encodeURIComponent(s.wa_text || s.url || '');
            window.open('https://wa.me/?text=' + text, '_blank');
        },
        openDetail(d) {
            this.detailData = d;
            this.detailOpen = true;
        }
    }"
    @stb-share-updated.window="updateShareState($event.detail)"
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
            <div class="text-[11px] text-slate-500 mt-1">Tunai Wajib Setor: <strong>{{ rupiah($rekapAgrinas['total_tunai_wajib'] ?? $rekapAgrinas['total_omzet']) }}</strong></div>
        </div>
        <div class="bg-white rounded-2xl border border-sky-200 bg-sky-50/30 p-5 shadow-2xs">
            <div class="text-xs font-semibold text-sky-800">Agrinas Non-Tunai (Otomatis)</div>
            <div class="text-2xl font-black text-sky-700 mt-1">{{ rupiah($rekapAgrinas['total_non_tunai'] ?? 0) }}</div>
            <div class="text-[11px] text-sky-700 mt-1">QRIS/Transfer masuk rekening otomatis</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="text-xs font-semibold text-slate-500">Sudah Ditransfer (Tunai)</div>
            <div class="text-2xl font-black text-[#16A34A] mt-1">{{ rupiah($rekapAgrinas['total_disetor']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Dana tunai tercatat telah disetorkan</div>
        </div>
        <div class="bg-white rounded-2xl border {{ $rekapAgrinas['belum_disetor'] > 0 ? 'border-amber-300 bg-amber-50/40' : 'border-emerald-200 bg-emerald-50/40' }} p-5 shadow-2xs">
            <div class="text-xs font-semibold text-slate-600">Selisih / Dana Tunai Belum Disetor</div>
            <div class="text-2xl font-black {{ $rekapAgrinas['belum_disetor'] > 0 ? 'text-amber-700' : 'text-emerald-700' }} mt-1">{{ rupiah($rekapAgrinas['belum_disetor']) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ $rekapAgrinas['belum_disetor'] > 0 ? 'Kewajiban Tunai Agrinas - Sudah Disetor' : 'Kewajiban Tunai Lunas (Non-Tunai Otomatis)' }}</div>
        </div>
    </div>

    <div data-kdkmp-ajax-root class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h2 class="text-lg font-extrabold text-slate-800">Bukti Transfer ke Rekening PT. Agrinas Pangan Nusantara</h2>
                <p class="text-xs text-slate-500">2 Dokumen Utama (Struk Close Shift &amp; SS Transfer maks. 15 MB), Lampiran Bebas, AI Rekonsiliasi 3-Arah ({{ $enabledChannelsLabel }}), &amp; Link Publik UUID.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="openBankModal()" class="px-3.5 py-2 rounded-xl border border-[#134E5E] text-[#134E5E] hover:bg-teal-50 text-xs font-bold cursor-pointer">🏦 Kelola Rekening</button>
                <a href="{{ route('penjualan.agrinas.pdf') }}" target="_blank" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">🖨️ PDF Rekap</a>
                <a href="{{ route('penjualan.agrinas.excel') }}" class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold">📊 Excel</a>
                @if(kdkmp_can('penjualan', 'can_create'))
                    <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">+ Catat Transfer Agrinas</button>
                @endif
            </div>
        </div>

        <form method="GET" action="{{ route('penjualan.index') }}" data-kdkmp-ajax-filter class="grid sm:grid-cols-4 gap-3 mb-4">
            <input type="hidden" name="tab" value="setoran-agrinas">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari no. setoran, bank, rekening, referensi..." class="sm:col-span-2 rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
            <input type="date" name="tanggal_shift" value="{{ request('tanggal_shift') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs">
            <div class="flex gap-2">
                <select name="status_verifikasi" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Status</option>
                    <option value="tercatat" @selected(request('status_verifikasi') === 'tercatat')>Tercatat</option>
                    <option value="terverifikasi" @selected(request('status_verifikasi') === 'terverifikasi')>Terverifikasi</option>
                </select>
                <a href="{{ route('penjualan.index', ['tab' => 'setoran-agrinas']) }}" data-kdkmp-ajax-reset class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 transition flex items-center">Reset</a>
            </div>
        </form>

        <div class="relative">
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-start justify-center pt-12 rounded-xl bg-white/65 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>
            <div data-kdkmp-ajax-swap="table">
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-left">No. Setoran &amp; Transfer</th>
                        <x-sort-th column="tanggal_shift" label="Acuan Penjualan" />
                        <x-sort-th column="bank_tujuan" label="Rekening Tujuan" />
                        <x-sort-th column="nominal" label="Nominal" />
                        <th class="px-3 py-3 text-center">AI 3-Arah</th>
                        <th class="px-3 py-3 text-center">Dokumen</th>
                        <x-sort-th column="status_verifikasi" label="Status" />
                        <th class="px-3 py-3 text-center">Aksi &amp; Link</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($transfers as $t)
                        @php
                            $reconcileSvc = app(\App\Services\AgrinasReconciliationService::class);
                            $docLinks = $reconcileSvc->formatDocumentLinks($t, null);
                            $aiBadgeClass = match ($t->ai_verification_status) {
                                'matched' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'mismatch' => 'bg-rose-50 text-rose-700 border-rose-200',
                                'error' => 'bg-amber-50 text-amber-800 border-amber-200',
                                default => 'bg-slate-100 text-slate-500 border-slate-200',
                            };
                            $detailPayload = [
                                'id' => $t->id,
                                'nomor_setoran' => $t->displayNomorSetoran(),
                                'tanggal_transfer' => format_tanggal_id($t->tanggal_transfer, true),
                                'tanggal_shift' => $t->tanggal_shift ? format_tanggal_id($t->tanggal_shift) : '-',
                                'bank_nama' => $t->displayBankName(),
                                'bank_rek' => $t->displayAccountNumber(),
                                'bank_holder' => $t->displayAccountHolder(),
                                'nomor_referensi' => $t->nomor_referensi ?: '-',
                                'nominal_rp' => rupiah($t->nominal),
                                'status_verifikasi' => strtoupper($t->status_verifikasi),
                                'creator' => $t->creator?->name ?? '-',
                                'validated_by' => $t->validator?->name ?? null,
                                'validated_at' => $t->user_validated_at ? format_tanggal_id($t->user_validated_at, true) : null,
                                'catatan' => $t->catatan ?: '',
                                'ai_status' => $t->ai_verification_status,
                                'ai_label' => $t->aiStatusLabel(),
                                'ai_db_rp' => $t->ai_db_amount !== null ? rupiah($t->ai_db_amount) : '-',
                                'ai_shift_rp' => $t->ai_close_shift_amount !== null ? rupiah($t->ai_close_shift_amount) : '-',
                                'ai_transfer_rp' => $t->ai_transfer_amount !== null ? rupiah($t->ai_transfer_amount) : '-',
                                'ai_warnings' => $t->ai_raw_result['warnings'] ?? [],
                                'docs' => $docLinks,
                                'pdf_url' => route('penjualan.agrinas.deposit.pdf', $t),
                            ];
                        @endphp
                        <tr>
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                <div class="font-mono font-extrabold text-[#134E5E]">{{ $t->displayNomorSetoran() }}</div>
                                <div class="text-[10.5px] text-slate-500">{{ format_tanggal_id($t->tanggal_transfer, true) }}</div>
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                @if($t->tanggal_shift)
                                    <div class="font-bold text-slate-800">{{ format_tanggal_id($t->tanggal_shift) }}</div>
                                @elseif($t->shiftReconciliation)
                                    <div class="font-bold text-slate-800">{{ format_tanggal_id($t->shiftReconciliation->tanggal) }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $t->shiftReconciliation->shift_nama }}</div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-slate-800">{{ $t->displayBankName() }}</div>
                                <div class="text-[11px] font-mono text-slate-600">{{ $t->displayAccountNumber() }}</div>
                                <div class="text-[10px] text-slate-400 truncate max-w-[170px]">a.n. {{ $t->displayAccountHolder() }}</div>
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                <div class="font-extrabold text-[#134E5E]">{{ rupiah($t->nominal) }}</div>
                                @if($t->nomor_referensi)
                                    <div class="text-[10px] font-mono text-slate-500">Ref: {{ $t->nomor_referensi }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $aiBadgeClass }}">{{ $t->aiStatusLabel() }}</span>
                                @if($t->user_validated_at)
                                    <div class="text-[9.5px] text-emerald-700 font-semibold mt-0.5">✓ Divalidasi</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10.5px] font-bold">📎 {{ $t->totalAttachmentCount() }} file</span>
                            </td>
                            <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $t->status_verifikasi === 'terverifikasi' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                    {{ strtoupper($t->status_verifikasi) }}
                                </span>
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1">
                                    <button type="button" @click='openDetail(@json($detailPayload))' title="Detail Setoran" aria-label="Detail Setoran" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 cursor-pointer"><x-action-icon name="detail" /></button>
                                    <a href="{{ route('penjualan.agrinas.deposit.pdf', $t) }}" target="_blank" title="Cetak PDF A4 Setoran" aria-label="Cetak PDF A4" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700"><x-action-icon name="pdf" /></a>
                                    <button type="button" @click='openEdit(@json($t))' title="Edit Transfer" aria-label="Edit Transfer" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white cursor-pointer"><x-action-icon name="edit" /></button>
                                    <x-action-menu width="w-52">
                                        @if(kdkmp_can('penjualan', 'can_edit'))
                                            <button type="button" @click="$dispatch('open-stb-share', shareMap['{{ $t->id }}'])" class="w-full px-3 py-2 flex items-center justify-between gap-2 hover:bg-teal-50 text-[#134E5E] font-semibold cursor-pointer">
                                                <span class="flex items-center gap-2"><span>🔗</span> Pengaturan Link Publik</span>
                                                <template x-if="shareMap['{{ $t->id }}'] && shareMap['{{ $t->id }}'].is_active">
                                                    <span class="px-1.5 py-0.5 rounded bg-teal-100 text-[10px] font-extrabold" x-text="'👁 ' + (shareMap['{{ $t->id }}'].views_count || 0)"></span>
                                                </template>
                                            </button>
                                        @endif
                                        <button type="button" @click="copyShareLink('{{ $t->id }}')" class="w-full px-3 py-2 flex items-center gap-2 hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer">
                                            <span>📋</span> Salin Link Publik
                                        </button>
                                        <button type="button" @click="shareWaDirect('{{ $t->id }}')" class="w-full px-3 py-2 flex items-center gap-2 hover:bg-emerald-50 text-emerald-700 font-semibold cursor-pointer">
                                            <span>💬</span> Share via WhatsApp
                                        </button>
                                        @if(auth()->user()->isManager() && $t->status_verifikasi !== 'terverifikasi')
                                            <div class="my-1 border-t border-slate-100"></div>
                                            <form action="{{ route('penjualan.agrinas.verify', $t) }}" method="POST" data-confirm="Verifikasi bukti transfer sebesar {{ rupiah($t->nominal) }}?">
                                                @csrf
                                                <button type="submit" class="w-full px-3 py-2 flex items-center gap-2 hover:bg-emerald-50 text-emerald-700 font-bold cursor-pointer">
                                                    <span>✅</span> Verifikasi Setoran
                                                </button>
                                            </form>
                                        @endif
                                        <div class="my-1 border-t border-slate-100"></div>
                                        <form action="{{ route('penjualan.agrinas.destroy', $t) }}" method="POST" data-confirm="Hapus catatan transfer ini?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="w-full px-3 py-2 flex items-center gap-2 hover:bg-rose-50 text-rose-600 font-bold cursor-pointer">
                                                <span>🗑️</span> Hapus Setoran
                                            </button>
                                        </form>
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada catatan transfer ke rekening Agrinas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $transfers->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Detail Setoran -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-6 my-8 max-h-[90vh] overflow-y-auto space-y-4 text-xs">
            <div class="flex items-start justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="detailData.nomor_setoran"></h3>
                    <p class="text-[11px] text-slate-500" x-text="'Transfer: ' + (detailData.tanggal_transfer || '-') + ' • Acuan: ' + (detailData.tanggal_shift || '-')"></p>
                </div>
                <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>
            <div class="grid sm:grid-cols-2 gap-3 bg-slate-50 p-4 rounded-2xl border border-slate-200">
                <div><span class="text-slate-500">Rekening Tujuan:</span> <strong x-text="(detailData.bank_nama || '-') + ' — ' + (detailData.bank_rek || '-')"></strong><div class="text-[10.5px] text-slate-500" x-text="'a.n. ' + (detailData.bank_holder || '-')"></div></div>
                <div><span class="text-slate-500">Nominal Setoran:</span> <strong class="text-sm text-[#16A34A]" x-text="detailData.nominal_rp"></strong><div class="text-[10.5px] font-mono text-slate-500" x-text="'Ref: ' + (detailData.nomor_referensi || '-')"></div></div>
                <div><span class="text-slate-500">AI 3-Arah:</span> <strong x-text="detailData.ai_label"></strong><div class="text-[10.5px] text-slate-500" x-text="'DB: ' + (detailData.ai_db_rp || '-') + ' | Shift: ' + (detailData.ai_shift_rp || '-') + ' | TF: ' + (detailData.ai_transfer_rp || '-')"></div></div>
                <div><span class="text-slate-500">Validasi Petugas:</span> <strong x-text="detailData.validated_by ? ('✓ ' + detailData.validated_by + ' (' + detailData.validated_at + ')') : 'Belum divalidasi'"></strong></div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
                <template x-for="slot in [{title:'Struk Close Shift', doc: detailData.docs?.struk}, {title:'SS Bukti Transfer', doc: detailData.docs?.bukti}]" :key="slot.title">
                    <div class="rounded-xl border border-slate-200 p-3 space-y-2 bg-white">
                        <div class="font-bold text-[#134E5E]" x-text="slot.title"></div>
                        <template x-if="slot.doc">
                            <div class="space-y-2">
                                <div class="text-[11px] truncate text-slate-600" x-text="slot.doc.name"></div>
                                <div class="flex gap-2">
                                    <a :href="slot.doc.view_url" target="_blank" class="flex-1 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-center font-bold">Lihat</a>
                                    <a :href="slot.doc.download_url" class="flex-1 py-1.5 rounded-lg bg-[#134E5E] text-white text-center font-bold">⬇ Unduh</a>
                                </div>
                            </div>
                        </template>
                        <div x-show="!slot.doc" class="text-[11px] text-slate-400">Belum ada file.</div>
                    </div>
                </template>
            </div>
            <div x-show="(detailData.docs?.extras || []).length > 0" class="space-y-2">
                <div class="font-bold text-slate-700">Lampiran Pelengkap</div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                    <template x-for="(ex, i) in (detailData.docs?.extras || [])" :key="'dex-' + i">
                        <a :href="ex.view_url" target="_blank" class="p-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-[11px] truncate font-semibold text-[#134E5E]" x-text="'📎 ' + ex.name"></a>
                    </template>
                </div>
            </div>
            <div class="flex flex-wrap justify-between gap-2 pt-2 border-t border-slate-100">
                <div class="flex flex-wrap gap-2">
                    <a :href="detailData.pdf_url" target="_blank" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">🖨️ PDF A4</a>
                    <button type="button" @click="copyShareLink(detailData.id)" class="px-3.5 py-2 rounded-xl border border-slate-300 font-bold cursor-pointer">📋 Copy Link</button>
                    <button type="button" @click="shareWaDirect(detailData.id)" class="px-3.5 py-2 rounded-xl bg-emerald-600 text-white font-bold cursor-pointer">💬 Share WA</button>
                </div>
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Kelola Rekening Agrinas (AJAX CRUD) -->
    <div x-show="bankModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="bankModalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-6 my-8 max-h-[90vh] overflow-y-auto space-y-4 text-xs">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]">🏦 Master Rekening Tujuan Agrinas</h3>
                <button type="button" @click="bankModalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>

            <div x-show="bankError" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-rose-700 font-semibold" x-text="bankError"></div>

            <form @submit.prevent="saveBank()" class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                <div class="font-bold text-slate-700" x-text="bankEditMode ? 'Edit Rekening Agrinas' : 'Tambah Rekening Baru'"></div>
                <div class="grid sm:grid-cols-3 gap-2.5">
                    <div>
                        <label class="block font-bold mb-1">Nama Bank *</label>
                        <input type="text" x-model="bankForm.nama_bank" required placeholder="Mis. BRI / Mandiri" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Nomor Rekening *</label>
                        <input type="text" x-model="bankForm.nomor_rekening" required placeholder="001234567890" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Atas Nama *</label>
                        <input type="text" x-model="bankForm.atas_nama" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    </div>
                </div>
                <div class="grid sm:grid-cols-2 gap-2.5 items-center">
                    <input type="text" x-model="bankForm.catatan" placeholder="Catatan opsional" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                    <div class="flex flex-wrap gap-3">
                        <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer"><input type="checkbox" x-model="bankForm.is_active" class="rounded text-[#134E5E]"> Aktif</label>
                        <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer"><input type="checkbox" x-model="bankForm.is_default" class="rounded text-[#134E5E]"> Default</label>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" x-show="bankEditMode" @click="resetBankForm()" class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white font-bold cursor-pointer">Batal Edit</button>
                    <button type="submit" :disabled="bankSaving" class="px-4 py-1.5 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer disabled:opacity-50" x-text="bankSaving ? 'Menyimpan...' : (bankEditMode ? 'Update Rekening' : '+ Simpan Rekening')"></button>
                </div>
            </form>

            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-700 border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2 text-left">Bank &amp; Rekening</th>
                            <th class="px-3 py-2 text-center">Status</th>
                            <th class="px-3 py-2 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="b in bankAccounts" :key="'bk-' + b.id">
                            <tr>
                                <td class="px-3 py-2">
                                    <div class="font-bold text-slate-800" x-text="b.nama_bank"></div>
                                    <div class="font-mono text-[#134E5E] font-bold" x-text="b.nomor_rekening"></div>
                                    <div class="text-[10px] text-slate-500" x-text="'a.n. ' + b.atas_nama"></div>
                                </td>
                                <td class="px-3 py-2 text-center space-x-1">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="b.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'" x-text="b.is_active ? 'Aktif' : 'Nonaktif'"></span>
                                    <span x-show="b.is_default" class="px-2 py-0.5 rounded-full bg-teal-100 text-[#134E5E] text-[10px] font-bold">Default</span>
                                </td>
                                <td class="px-3 py-2 text-center whitespace-nowrap space-x-1">
                                    <button type="button" x-show="!b.is_default" @click="bankAction(window.appUrl('/penjualan/rekening-agrinas/' + b.id + '/default'))" class="px-2 py-1 rounded bg-teal-50 text-[#134E5E] text-[10px] font-bold cursor-pointer">Set Default</button>
                                    <button type="button" @click="bankAction(window.appUrl('/penjualan/rekening-agrinas/' + b.id + '/toggle'))" class="px-2 py-1 rounded bg-amber-50 text-amber-800 text-[10px] font-bold cursor-pointer" x-text="b.is_active ? 'Nonaktifkan' : 'Aktifkan'"></button>
                                    <button type="button" @click="editBank(b)" class="px-2 py-1 rounded bg-slate-100 text-slate-700 text-[10px] font-bold cursor-pointer">Edit</button>
                                    <button type="button" @click="confirmDeleteBank(b)" class="px-2 py-1 rounded bg-rose-50 text-rose-700 text-[10px] font-bold cursor-pointer">Hapus</button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="(bankAccounts || []).length === 0">
                            <td colspan="3" class="py-6 text-center text-slate-400">Belum ada rekening Agrinas terdaftar.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Add/Edit Setoran Agrinas (Multipart 15 MB + AI 3-Arah + Hard Warning) -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-3xl w-full p-4 sm:p-6 my-6 max-h-[94vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Bukti Transfer Agrinas' : 'Catat Setoran ke Rekening Agrinas'"></h3>
                <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
            </div>

            <!-- HARD WARNING BANNER -->
            <div class="mt-3 rounded-2xl border-2 border-rose-300 bg-rose-50 p-3.5 text-xs text-rose-900 space-y-1">
                <div class="font-extrabold flex items-center gap-1.5"><span>⚠️</span> PERINGATAN WAJIB SEBELUM MENGIRIM SETORAN</div>
                <div>1. Pastikan nominal setoran memiliki jumlah yang <strong>SAMA PERSIS</strong> dengan total penjualan di sistem.</div>
                <div>2. Pastikan nominal pada <strong>Struk Close Shift</strong> <strong>SAMA PERSIS</strong> dengan jumlah yang ditransfer pada <strong>SS Bukti Transfer</strong>.</div>
            </div>

            <form :action="actionUrl" method="POST" enctype="multipart/form-data" data-no-modal-ajax="1" @submit="handleDepositSubmit($event)" class="mt-4 space-y-4 text-xs">
                @csrf
                <input type="hidden" name="require_validation" value="1">
                <input type="hidden" name="ai_payload_json" :value="aiPayloadJson">
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-bold mb-1">Untuk Penjualan Tanggal (Per Hari)</label>
                        <input type="hidden" name="shift_reconciliation_id" :value="form.shift_reconciliation_id">
                        <div class="relative" @click.outside="dayPickerOpen = false">
                            <button type="button" @click="dayPickerOpen = !dayPickerOpen"
                                class="w-full flex items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-left">
                                <span class="truncate" :class="form.tanggal_shift ? 'text-slate-800 font-semibold' : 'text-slate-400'"
                                    x-text="dailyMap[String(form.tanggal_shift)] ? (dailyMap[String(form.tanggal_shift)].tanggal_label + ' — Sisa: ' + dailyMap[String(form.tanggal_shift)].sisa_rp) : (form.tanggal_shift ? ('Tanggal ' + form.tanggal_shift) : '-- Pilih Tanggal Penjualan Agrinas --')"></span>
                                <span class="text-slate-400">▾</span>
                            </button>
                            <div x-show="dayPickerOpen" x-cloak class="absolute left-0 right-0 z-30 mt-1 rounded-xl border border-slate-200 bg-white shadow-xl overflow-hidden">
                                <div class="p-2 border-b bg-slate-50"><input type="text" x-model="daySearch" @click.stop placeholder="Cari tanggal..." class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"></div>
                                <div class="max-h-48 overflow-y-auto divide-y divide-slate-100">
                                    <template x-for="d in filteredDays()" :key="d.tanggal">
                                        <button type="button" @click="selectDay(d)" class="w-full px-3 py-2 text-left hover:bg-teal-50 flex justify-between gap-2">
                                            <span x-text="d.tanggal_label"></span>
                                            <span class="font-bold text-amber-800" x-text="d.sisa > 0 ? ('Kurang ' + d.sisa_rp) : 'Lunas'"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold mb-1">Tanggal Penjualan Acuan</label>
                        <input type="date" name="tanggal_shift" x-model="form.tanggal_shift" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Tanggal &amp; Jam Transfer *</label>
                        <input type="datetime-local" name="tanggal_transfer" x-model="form.tanggal_transfer" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>

                    <div class="sm:col-span-2">
                        <div class="flex items-center justify-between mb-1">
                            <label class="font-bold">Bank / Rekening Tujuan Agrinas *</label>
                            <button type="button" @click="openBankModal()" class="text-[10.5px] font-bold text-[#134E5E] hover:underline cursor-pointer">+ Kelola Rekening</button>
                        </div>
                        <template x-if="(bankAccounts || []).filter(b => b.is_active).length > 0">
                            <div>
                                <x-select2-wilayah
                                    codeModel="form.agrinas_bank_account_id"
                                    nameModel="form.bank_label"
                                    codeInput="agrinas_bank_account_id"
                                    nameInput=""
                                    optionsExpr="activeBankOptions"
                                    placeholder="-- Pilih Rekening Tujuan Agrinas --"
                                    search-placeholder="🔍 Cari nama bank atau nomor rekening..."
                                />
                                <input type="hidden" name="bank_tujuan" :value="form.bank_tujuan">
                                <input type="hidden" name="nomor_rekening" :value="form.nomor_rekening">
                            </div>
                        </template>
                        <template x-if="(bankAccounts || []).filter(b => b.is_active).length === 0">
                            <div class="grid sm:grid-cols-2 gap-2">
                                <input type="text" name="bank_tujuan" x-model="form.bank_tujuan" required placeholder="Nama Bank Tujuan" class="rounded-xl border border-slate-300 px-3 py-2">
                                <input type="text" name="nomor_rekening" x-model="form.nomor_rekening" placeholder="Nomor Rekening" class="rounded-xl border border-slate-300 px-3 py-2 font-mono">
                            </div>
                        </template>
                    </div>

                    <div>
                        <label class="block font-bold mb-1">Nominal Setor (Rp) *</label>
                        <input type="number" step="0.01" min="1" name="nominal" x-model="form.nominal" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Nomor Referensi Transfer</label>
                        <input type="text" name="nomor_referensi" x-model="form.nomor_referensi" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                    </div>
                </div>

                <!-- 2 SLOT DOKUMEN UTAMA (MAKS. 15 MB) + LAMPIRAN BEBAS -->
                <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-extrabold text-[#134E5E]">Dokumen Bukti Setoran (PDF / JPG / PNG / WEBP)</div>
                        <span class="text-[10px] text-slate-500">{{ $phpLimitLabel }}</span>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <div class="p-3 rounded-xl bg-white border border-slate-200 space-y-1.5">
                            <label class="block font-bold text-slate-800">1. Struk Close Shift (1 File, Maks. 15 MB)</label>
                            <input type="file" x-ref="strukInput" name="struk_close_shift" accept=".pdf,.jpg,.jpeg,.png,.webp" @change="selectedStrukName = $event.target.files[0]?.name || ''" class="w-full text-[11px]">
                            <div x-show="selectedStrukName" class="text-[10px] text-emerald-700 font-semibold truncate" x-text="'Dipilih: ' + selectedStrukName"></div>
                            <div x-show="!selectedStrukName && form.existing_struk" class="text-[10px] text-slate-500 truncate" x-text="'Saat ini: ' + (form.existing_struk?.original_name || '')"></div>
                        </div>

                        <div class="p-3 rounded-xl bg-white border border-slate-200 space-y-1.5">
                            <label class="block font-bold text-slate-800">2. SS Bukti Transfer (1 File, Maks. 15 MB)</label>
                            <input type="file" x-ref="buktiInput" name="bukti_transfer" accept=".pdf,.jpg,.jpeg,.png,.webp" @change="selectedBuktiName = $event.target.files[0]?.name || ''" class="w-full text-[11px]">
                            <div x-show="selectedBuktiName" class="text-[10px] text-emerald-700 font-semibold truncate" x-text="'Dipilih: ' + selectedBuktiName"></div>
                            <div x-show="!selectedBuktiName && form.existing_bukti" class="text-[10px] text-slate-500 truncate" x-text="'Saat ini: ' + (form.existing_bukti?.original_name || '')"></div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <div class="text-[10.5px] text-slate-600">Kanal target setoran aktif: <strong>{{ $enabledChannelsLabel }}</strong> (<em>Total Kas tidak pernah dipakai</em>).</div>
                        <button type="button" @click="runAiVerify()" :disabled="aiLoading"
                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold cursor-pointer disabled:opacity-50 transition">
                            <span x-show="!aiLoading">🤖 Verifikasi AI 3-Arah</span>
                            <span x-show="aiLoading" x-cloak>⏳ Menganalisis dokumen...</span>
                        </button>
                    </div>

                    <!-- Hasil Rekonsiliasi AI -->
                    <div x-show="aiResult" x-cloak class="rounded-xl border-2 p-3 space-y-2"
                         :class="aiResult?.status === 'matched' ? 'border-emerald-300 bg-emerald-50 text-emerald-950' : (aiResult?.status === 'mismatch' ? 'border-rose-300 bg-rose-50 text-rose-950' : 'border-amber-300 bg-amber-50 text-amber-950')">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="font-extrabold" x-text="aiResult?.status === 'matched' ? '✅ COCOK — Siap Divalidasi & Dikirim' : (aiResult?.status === 'mismatch' ? '❌ TIDAK COCOK — Periksa Selisih' : '⚠️ Analisis AI Gagal')"></div>
                            <button type="button" x-show="aiResult?.status === 'error'" @click="runAiVerify()" class="px-2.5 py-1 rounded-lg bg-amber-600 text-white text-[10px] font-bold cursor-pointer">🔄 Coba Analisis Ulang</button>
                        </div>
                        <div class="text-[11px]" x-text="aiResult?.message"></div>
                        <div x-show="aiResult?.amounts && aiResult?.status !== 'error'" class="grid grid-cols-3 gap-2 text-[11px]">
                            <div class="bg-white/80 rounded-lg p-2 border border-black/10"><div class="text-[9.5px] text-slate-500">1. Penjualan DB</div><strong x-text="formatRupiah(aiResult?.amounts?.db_amount)"></strong></div>
                            <div class="bg-white/80 rounded-lg p-2 border border-black/10"><div class="text-[9.5px] text-slate-500">2. Target Close Shift</div><strong x-text="formatRupiah(aiResult?.amounts?.close_shift_amount)"></strong></div>
                            <div class="bg-white/80 rounded-lg p-2 border border-black/10"><div class="text-[9.5px] text-slate-500">3. Bukti Transfer</div><strong x-text="formatRupiah(aiResult?.amounts?.transfer_amount)"></strong></div>
                        </div>
                        <div x-show="(aiResult?.warnings || []).length > 0" class="rounded-lg bg-amber-100 border border-amber-300 px-2.5 py-1.5 text-[10.5px] font-bold text-amber-950" x-text="'⚠️ ' + (aiResult?.warnings || []).join(' | ')"></div>
                    </div>

                    <!-- Lampiran Pelengkap Bebas -->
                    <div class="pt-2 border-t border-slate-200 space-y-1.5">
                        <label class="block font-bold text-slate-800">3. Lampiran Pelengkap (Bebas Jumlah File, Maks. 15 MB/file)</label>
                        <input type="file" x-ref="extraInput" name="extra_attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp" @change="onExtraFilesChanged($event)" class="w-full text-[11px]">
                        <div x-show="selectedExtraNames.length > 0" class="flex flex-wrap gap-1">
                            <template x-for="(nm, i) in selectedExtraNames" :key="'sn-' + i">
                                <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px]" x-text="nm"></span>
                            </template>
                        </div>
                        <div x-show="(form.existing_extras || []).length > 0" class="space-y-1 pt-1">
                            <template x-for="(ex, idx) in (form.existing_extras || [])" :key="'ex-' + idx">
                                <div class="flex items-center justify-between gap-2 px-2 py-1 rounded bg-white border border-slate-200 text-[10.5px]">
                                    <span :class="form.remove_extra_indices.includes(idx) ? 'line-through text-rose-500' : 'text-slate-700'" class="truncate" x-text="ex.original_name || ('Lampiran #' + (idx + 1))"></span>
                                    <button type="button" @click="toggleRemoveExtra(idx)" class="text-[10px] font-bold cursor-pointer" :class="form.remove_extra_indices.includes(idx) ? 'text-emerald-700' : 'text-rose-600'" x-text="form.remove_extra_indices.includes(idx) ? 'Batal Hapus' : 'Hapus'"></button>
                                </div>
                            </template>
                            <template x-for="ri in form.remove_extra_indices" :key="'ri-' + ri">
                                <input type="hidden" name="remove_extra_indices[]" :value="ri">
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block font-bold mb-1">Catatan</label>
                    <textarea name="catatan" x-model="form.catatan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>

                <!-- MANDATORY CHECKBOX VALIDASI -->
                <label class="flex items-start gap-2.5 p-3.5 rounded-2xl border-2 cursor-pointer transition"
                       :class="form.user_validated ? 'border-emerald-400 bg-emerald-50/70' : 'border-amber-300 bg-amber-50/60'">
                    <input type="checkbox" name="user_validated" value="1" x-model="form.user_validated" class="mt-0.5 rounded border-slate-400 text-[#16A34A] focus:ring-[#16A34A]">
                    <span class="font-bold text-slate-800 leading-snug">
                        Saya telah memvalidasi bahwa penjualan sistem, struk close shift, dan bukti transfer memiliki jumlah yang sama.
                    </span>
                </label>

                <div class="pt-2 flex flex-wrap justify-end gap-2 border-t border-slate-100">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" :disabled="!canSubmitForm"
                            class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition">
                        Simpan Setoran
                    </button>
                </div>
            </form>
        </div>
    </div>

    <x-stb-share-modal />
</div>

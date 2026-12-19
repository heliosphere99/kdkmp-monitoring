<div data-kdkmp-partial-zone="master-konsumen">
<div
    @kdkmp-auto-table-swapped.window="selectedIds = [];"
    x-data="{
        modalOpen: false,
        selectedIds: [],
        pageIds: @js($customers->pluck('id')->map(fn($id) => (int) $id)->values()->all()),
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
                    title: `Hapus ${this.selectedIds.length} konsumen terpilih?`,
                    text: 'Konsumen yang masih memiliki Riwayat Penjualan atau Data UMKM Desa otomatis dilindungi & dilewati.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Hapus Terpilih',
                    cancelButtonText: 'Batal',
                }).then(res => { if (res.isConfirmed) runSubmit(); });
            } else if (confirm(`Hapus ${this.selectedIds.length} konsumen terpilih?`)) {
                runSubmit();
            }
        },
        detailOpen: false,
        detailData: {},
        editMode: false,
        revealOpen: false,
        revealData: { nama: '', nik: '', kk: '' },
        wilayahAiNote: null,
        actionUrl: '{{ route('master.konsumen.store') }}',
        openDetail(d) {
            this.detailData = d;
            this.detailOpen = true;
        },
        form: {
            nama_lengkap: '', asal_wilayah: 'Warga Desa', rt: '', rw: '', no_whatsapp: '',
            nik: '', kk: '', alamat_singkat: '',
            is_anggota_koperasi: false, tanggal_bergabung: '', nomor_anggota: '',
            is_petani_erdkk: false, nama_poktan: '', no_reg_erdkk: '', luas_lahan_ha: '', kuota_pupuk_kg: '',
            dokumen_petani: []
        },
        padRtRw(val) {
            const digits = String(val || '').replace(/\D/g, '').slice(0, 3);
            if (!digits) return '';
            const num = parseInt(digits, 10);
            if (!num || num < 1) return '';
            return String(num).padStart(3, '0');
        },
        openAdd() {
            this.editMode = false;
            this.wilayahAiNote = null;
            this.actionUrl = '{{ route('master.konsumen.store') }}';
            this.form = {
                nama_lengkap: '', asal_wilayah: 'Warga Desa', rt: '', rw: '', no_whatsapp: '',
                nik: '', kk: '', alamat_singkat: '',
                is_anggota_koperasi: false, tanggal_bergabung: '', nomor_anggota: '',
                is_petani_erdkk: false, nama_poktan: '', no_reg_erdkk: '', luas_lahan_ha: '', kuota_pupuk_kg: '',
                dokumen_petani: []
            };
            this.modalOpen = true;
        },
        openEdit(c) {
            this.editMode = true;
            this.wilayahAiNote = null;
            this.actionUrl = window.appUrl(`/master/konsumen/${c.id}`);
            this.form = {
                nama_lengkap: c.nama_lengkap,
                asal_wilayah: c.asal_wilayah,
                rt: this.padRtRw(c.rt || ''),
                rw: this.padRtRw(c.rw || ''),
                no_whatsapp: c.no_whatsapp || '',
                nik: '',
                kk: '',
                alamat_singkat: c.alamat_singkat || '',
                is_anggota_koperasi: !!c.is_anggota_koperasi,
                tanggal_bergabung: c.tanggal_bergabung ? String(c.tanggal_bergabung).slice(0,10) : '',
                nomor_anggota: c.nomor_anggota || '',
                is_petani_erdkk: !!c.is_petani_erdkk,
                nama_poktan: c.nama_poktan || '',
                no_reg_erdkk: c.no_reg_erdkk || '',
                luas_lahan_ha: c.luas_lahan_ha || '',
                kuota_pupuk_kg: c.kuota_pupuk_kg || '',
                dokumen_petani: c.dokumen_petani || []
            };
            this.modalOpen = true;
        },
        async revealSensitive(id, nama) {
            try {
                const res = await fetch(window.appUrl(`/master/konsumen/${id}/reveal`), {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' }
                });
                const json = await res.json();
                if (!res.ok) { window.showToast('error', json.message || 'Gagal membuka data.'); return; }
                this.revealData = { nama, nik: json.nik, kk: json.kk };
                this.revealOpen = true;
            } catch (e) { window.showToast('error', 'Terjadi kesalahan jaringan.'); }
        },
        openAiKtpKkForCustomer() {
            window.openAiKtpKkModal?.({
                context: 'customer',
                docType: 'auto',
                onSelect: (p) => {
                    if (p.nama_lengkap) this.form.nama_lengkap = p.nama_lengkap;
                    const nikClean = p.nik ? String(p.nik).replace(/\D/g, '').slice(0, 16) : '';
                    const kkClean = p.no_kk ? String(p.no_kk).replace(/\D/g, '').slice(0, 16) : '';
                    if (nikClean) this.form.nik = nikClean;
                    if (kkClean) this.form.kk = kkClean;
                    if (p.no_whatsapp) this.form.no_whatsapp = p.no_whatsapp;
                    if (p.rt) this.form.rt = this.padRtRw(p.rt);
                    if (p.rw) this.form.rw = this.padRtRw(p.rw);
                    const autoStatus = p.detected_asal_wilayah || p.wilayah_check?.asal_wilayah || '';
                    if (autoStatus === 'Warga Desa' || autoStatus === 'Luar Desa') {
                        this.form.asal_wilayah = autoStatus;
                    }
                    this.wilayahAiNote = (p.wilayah_check && p.wilayah_check.badge_message) ? p.wilayah_check : null;
                    const addr = [p.alamat, p.kel_desa ? 'Desa/Kel. ' + p.kel_desa : '', p.kecamatan ? 'Kec. ' + p.kecamatan : ''].filter(Boolean).join(', ');
                    if (addr) this.form.alamat_singkat = addr;
                }
            });
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Konsumen, Anggota Koperasi & Petani e-RDKK</h1>
            <p class="text-xs text-slate-500">NIK & No. KK disimpan terenkripsi AES-256 (UU PDP) dengan tampilan tersamar.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(kdkmp_can('master', 'can_export'))
                <a href="{{ route('master.konsumen.print', array_filter(request()->only(['q', 'asal_wilayah', 'status_khusus', 'rt', 'rw']), fn($v) => $v !== null && $v !== '')) }}"
                   target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold transition">
                    🖨️ Cetak Rekap RT/RW
                </a>
                <a href="{{ route('master.export', array_merge(['type' => 'warga'], array_filter(request()->only(['q', 'asal_wilayah', 'status_khusus', 'rt', 'rw']), fn($v) => $v !== null && $v !== ''))) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition">
                    📊 Export .xlsx
                </a>
            @endif
            <a href="{{ route('master.template', ['type' => 'warga']) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold transition">
                📥 Template
            </a>
            @if(kdkmp_can('master', 'can_create'))
                <button type="button" @click="$dispatch('open-ktp-kk-scan')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-sky-600 text-sky-800 hover:bg-sky-50 text-xs font-bold transition cursor-pointer">
                    📷 Scan KTP / KK
                </button>
                <button type="button" @click="$dispatch('open-excel-import-warga')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-teal-600 text-teal-800 hover:bg-teal-50 text-xs font-bold transition cursor-pointer">
                    📤 Import Excel
                </button>
                <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">+ Tambah Konsumen / Anggota</button>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('master.index') }}" class="grid sm:grid-cols-6 gap-2.5 mb-4">
        <input type="hidden" name="tab" value="konsumen">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama, WA, Poktan, RT/RW, atau NIK..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
        <select name="asal_wilayah" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <option value="">Semua Asal Wilayah</option>
            <option value="Warga Desa" @selected(request('asal_wilayah') === 'Warga Desa')>Warga Desa</option>
            <option value="Luar Desa" @selected(request('asal_wilayah') === 'Luar Desa')>Luar Desa</option>
        </select>
        <select name="rt" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
            <option value="">Semua RT</option>
            @foreach($rtOptions ?? [] as $rtOpt)
                <option value="{{ $rtOpt }}" @selected(request('rt') === $rtOpt)>RT {{ $rtOpt }}</option>
            @endforeach
        </select>
        <select name="rw" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
            <option value="">Semua RW</option>
            @foreach($rwOptions ?? [] as $rwOpt)
                <option value="{{ $rwOpt }}" @selected(request('rw') === $rwOpt)>RW {{ $rwOpt }}</option>
            @endforeach
        </select>
        <select name="status_khusus" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <option value="">Semua Status</option>
            <option value="anggota" @selected(request('status_khusus') === 'anggota')>Anggota Koperasi</option>
            <option value="petani" @selected(request('status_khusus') === 'petani')>Petani e-RDKK</option>
        </select>
    </form>

    @if(session('bulk_delete_report.module') === 'konsumen')
        @php $rep = session('bulk_delete_report'); @endphp
        <div class="mb-4 rounded-xl border {{ ($rep['skipped_count'] ?? 0) > 0 ? 'border-amber-300 bg-amber-50/90 text-amber-950' : 'border-emerald-300 bg-emerald-50 text-emerald-950' }} p-3.5 text-xs space-y-1.5">
            <div class="font-extrabold">
                Ringkasan Hapus Massal Konsumen: {{ $rep['deleted_count'] ?? 0 }} berhasil dihapus, {{ $rep['skipped_count'] ?? 0 }} dilewati (dilindungi).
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
        <form x-ref="bulkDeleteForm" action="{{ route('master.konsumen.bulk-destroy') }}" method="POST" class="hidden">
            @csrf
            <template x-for="id in selectedIds" :key="'bulk-c-' + id">
                <input type="hidden" name="ids[]" :value="id">
            </template>
        </form>
        <div x-show="selectedIds.length > 0" x-cloak class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs">
            <div class="font-bold text-rose-900">
                <span x-text="selectedIds.length"></span> konsumen dipilih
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

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    @if(kdkmp_can('master', 'can_delete'))
                        <th class="px-3 py-3 text-center w-9">
                            <input type="checkbox" :checked="allSelected" @change="toggleSelectAll()" title="Pilih Semua" aria-label="Pilih Semua Konsumen" class="rounded border-slate-300 text-[#134E5E] focus:ring-[#134E5E] cursor-pointer">
                        </th>
                    @endif
                    <th class="px-3 py-3 text-center w-10">No</th>
                    <x-sort-th column="nama_lengkap" label="Nama Lengkap" />
                    <x-sort-th column="asal_wilayah" label="Wilayah" />
                    <x-sort-th column="rt" label="RT / RW" />
                    <th class="px-3.5 py-3 text-left">NIK / No. KK (Tersamar)</th>
                    <th class="px-3.5 py-3 text-left">Status Keanggotaan & e-RDKK</th>
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($customers as $i => $c)
                    @php
                        $rtRwLabel = $c->rt_rw_label;
                        $cDetail = [
                            'id' => $c->id,
                            'nama_lengkap' => $c->nama_lengkap,
                            'asal_wilayah' => $c->asal_wilayah,
                            'rt' => $c->rt ?: '-',
                            'rw' => $c->rw ?: '-',
                            'rt_rw_label' => $rtRwLabel,
                            'no_whatsapp' => $c->no_whatsapp ?: '-',
                            'alamat_singkat' => $c->alamat_singkat ?: '-',
                            'nik_masked' => $c->nik_masked ?: '-',
                            'kk_masked' => $c->kk_masked ?: '-',
                            'has_sensitive' => (bool) ($c->nik_encrypted || $c->kk_encrypted),
                            'is_anggota_koperasi' => (bool) $c->is_anggota_koperasi,
                            'nomor_anggota' => $c->nomor_anggota ?: '-',
                            'tanggal_bergabung' => $c->tanggal_bergabung ? format_tanggal_id($c->tanggal_bergabung) : '-',
                            'is_petani_erdkk' => (bool) $c->is_petani_erdkk,
                            'nama_poktan' => $c->nama_poktan ?: '-',
                            'no_reg_erdkk' => $c->no_reg_erdkk ?: '-',
                            'luas_lahan_ha' => $c->luas_lahan_ha !== null ? rtrim(rtrim(number_format($c->luas_lahan_ha, 2, ',', '.'), '0'), ',') . ' Ha' : '-',
                            'kuota_pupuk_kg' => $c->kuota_pupuk_kg !== null ? rtrim(rtrim(number_format($c->kuota_pupuk_kg, 2, ',', '.'), '0'), ',') . ' Kg' : '-',
                            'dokumen' => collect($c->dokumen_petani ?? [])->map(fn($d) => asset(is_array($d) ? ($d['local_path'] ?? '') : $d))->filter()->values()->all(),
                        ];
                    @endphp
                    <tr>
                        @if(kdkmp_can('master', 'can_delete'))
                            <td class="px-3 py-2.5 text-center">
                                <input type="checkbox" :value="{{ (int) $c->id }}" x-model.number="selectedIds" aria-label="Pilih konsumen {{ $c->nama_lengkap }}" class="rounded border-slate-300 text-[#134E5E] focus:ring-[#134E5E] cursor-pointer">
                            </td>
                        @endif
                        <td class="px-3 py-2.5 text-center">{{ $customers->firstItem() + $i }}</td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-bold text-slate-800">{{ $c->nama_lengkap }}</div>
                            <div class="text-[11px] text-slate-500">{{ $c->no_whatsapp ?: 'Tanpa WA' }} &bull; {{ $c->alamat_singkat ?: '-' }}</div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $c->asal_wilayah === 'Warga Desa' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                {{ $c->asal_wilayah }}
                            </span>
                        </td>
                        <td class="px-3.5 py-2.5 font-mono text-[11px] whitespace-nowrap">
                            @if($rtRwLabel !== '-')
                                <span class="px-2 py-0.5 rounded-md bg-sky-50 border border-sky-200 text-sky-900 font-bold">{{ $rtRwLabel }}</span>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5 font-mono text-[11px]">
                            <div>NIK: {{ $c->nik_masked ?: '-' }}</div>
                            <div>KK: {{ $c->kk_masked ?: '-' }}</div>
                            @if(auth()->user()->isManager() && ($c->nik_encrypted || $c->kk_encrypted))
                                <button type="button" @click="revealSensitive({{ $c->id }}, @js($c->nama_lengkap))" class="mt-1 text-[10px] font-sans font-bold text-[#134E5E] hover:underline">
                                    👁 Reveal (Audit Log)
                                </button>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5 space-y-1">
                            @if($c->is_anggota_koperasi)
                                <div class="inline-block px-2 py-0.5 rounded bg-teal-50 text-[#134E5E] text-[10px] font-bold">
                                    ✓ Anggota ({{ $c->nomor_anggota ?: 'No.-' }}, Gabung: {{ $c->tanggal_bergabung ? format_tanggal_id($c->tanggal_bergabung) : '-' }})
                                </div>
                            @endif
                            @if($c->is_petani_erdkk)
                                <div class="inline-block px-2 py-0.5 rounded bg-amber-50 text-amber-800 text-[10px] font-bold">
                                    🌾 Petani e-RDKK: {{ $c->nama_poktan ?: '-' }} ({{ $c->kuota_pupuk_kg ?? 0 }} Kg)
                                </div>
                            @endif
                            @if(!$c->is_anggota_koperasi && !$c->is_petani_erdkk)
                                <span class="text-slate-400">Konsumen Umum</span>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" @click='openDetail(@json($cDetail))' title="Detail Konsumen / Anggota" aria-label="Detail Konsumen / Anggota" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 transition cursor-pointer"><x-action-icon name="detail" /></button>
                                @if(kdkmp_can('master', 'can_edit'))
                                    <button type="button" @click='openEdit(@json($c))' title="Edit Konsumen / Anggota" aria-label="Edit Konsumen / Anggota" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                @endif
                                @if(kdkmp_can('master', 'can_delete'))
                                    <form action="{{ route('master.konsumen.destroy', $c) }}" method="POST" data-confirm="Hapus data konsumen {{ $c->nama_lengkap }}?">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Hapus Konsumen / Anggota" aria-label="Hapus Konsumen / Anggota" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ kdkmp_can('master', 'can_delete') ? 7 : 6 }}" class="py-8 text-center text-slate-400">Belum ada data konsumen.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $customers->links('vendor.pagination.simkopdes') }}

    <!-- Modal Add/Edit Konsumen -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 gap-2">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Konsumen / Anggota' : 'Tambah Konsumen / Anggota'"></h3>
                <div class="flex flex-wrap items-center gap-2">
                    @if(kdkmp_ai_enabled())
                        <button type="button" @click="openAiKtpKkForCustomer()"
                                class="inline-flex items-center gap-1 px-3 py-1 rounded-xl border border-amber-400 bg-amber-50 hover:bg-amber-100 text-amber-900 text-[11px] font-bold cursor-pointer">
                            <span>🪪 Scan KTP / KK (AI)</span>
                            <span class="px-1 py-0.5 rounded bg-amber-200/80 text-amber-950 font-mono text-[9px] font-bold">{{ kdkmp_ai_model() }}</span>
                        </button>
                    @endif
                    <button x-show="!editMode" type="button" @click="modalOpen=false; $dispatch('open-ktp-kk-scan')"
                            class="px-3 py-1 rounded-xl border border-sky-600 bg-sky-50 hover:bg-sky-100 text-sky-800 text-[11px] font-bold cursor-pointer">
                        📷 Scan KTP / KK
                    </button>
                    <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
                </div>
            </div>

            <form :action="actionUrl" method="POST" class="mt-4 space-y-4">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Nama Lengkap *</label>
                        <input type="text" name="nama_lengkap" x-model="form.nama_lengkap" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Asal Wilayah *</label>
                        <select name="asal_wilayah" x-model="form.asal_wilayah" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="Warga Desa">Warga Desa</option>
                            <option value="Luar Desa">Luar Desa</option>
                        </select>
                        <template x-if="wilayahAiNote && wilayahAiNote.badge_message">
                            <div class="mt-1.5 px-2.5 py-1 rounded-lg text-[10.5px] font-bold border leading-snug"
                                 :class="wilayahAiNote.matched ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-900 border-amber-200'"
                                 x-text="wilayahAiNote.badge_message"></div>
                        </template>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">No. WhatsApp</label>
                        <input type="text" name="no_whatsapp" x-model="form.no_whatsapp" placeholder="08..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-xs font-bold mb-1">
                                RT (3 Digit) <span x-show="form.asal_wilayah === 'Warga Desa'" class="text-rose-600">*</span>
                            </label>
                            <input type="text"
                                   name="rt"
                                   maxlength="3"
                                   inputmode="numeric"
                                   pattern="(?!000)\d{3}"
                                   :required="form.asal_wilayah === 'Warga Desa'"
                                   x-model="form.rt"
                                   @blur="form.rt = padRtRw(form.rt)"
                                   placeholder="001"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">
                                RW (3 Digit) <span x-show="form.asal_wilayah === 'Warga Desa'" class="text-rose-600">*</span>
                            </label>
                            <input type="text"
                                   name="rw"
                                   maxlength="3"
                                   inputmode="numeric"
                                   pattern="(?!000)\d{3}"
                                   :required="form.asal_wilayah === 'Warga Desa'"
                                   x-model="form.rw"
                                   @blur="form.rw = padRtRw(form.rw)"
                                   placeholder="005"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                        </div>
                        <p class="col-span-2 text-[10.5px] text-slate-500 -mt-1">
                            Format 3 digit standar KTP &amp; Dukcapil: <code class="px-1 bg-slate-100 rounded">001</code>–<code class="px-1 bg-slate-100 rounded">999</code> (cth: RT 001 / RW 005).
                        </p>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Alamat / Dusun / Jalan</label>
                        <input type="text" name="alamat_singkat" x-model="form.alamat_singkat" placeholder="Dusun Krajan / Jl. Merdeka..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">NIK (16 Digit — Opsional, Enkripsi AES-256)</label>
                        <input type="text" name="nik" maxlength="16" x-model="form.nik" :placeholder="editMode ? 'Kosongkan jika tidak diubah' : '16 digit angka'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">No. KK (16 Digit — Opsional, Enkripsi AES-256)</label>
                        <input type="text" name="kk" maxlength="16" x-model="form.kk" :placeholder="editMode ? 'Kosongkan jika tidak diubah' : '16 digit angka'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>

                <!-- 2 Opsi Centang Independen -->
                <div class="space-y-3 pt-2 border-t border-slate-100">
                    <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/70">
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-[#134E5E] cursor-pointer">
                            <input type="checkbox" name="is_anggota_koperasi" value="1" x-model="form.is_anggota_koperasi" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Anggota Koperasi</span>
                        </label>
                        <div x-show="form.is_anggota_koperasi" class="grid sm:grid-cols-2 gap-3 mt-3">
                            <div>
                                <label class="block text-[11px] font-bold mb-1">Tanggal Mulai Bergabung</label>
                                <input type="date" name="tanggal_bergabung" x-model="form.tanggal_bergabung" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold mb-1">Nomor Anggota</label>
                                <input type="text" name="nomor_anggota" x-model="form.nomor_anggota" placeholder="ANG-001" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                        </div>
                    </div>

                    <div class="p-3.5 rounded-2xl border border-slate-200 bg-amber-50/40">
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-amber-800 cursor-pointer">
                            <input type="checkbox" name="is_petani_erdkk" value="1" x-model="form.is_petani_erdkk" class="rounded border-slate-300 text-amber-600">
                            <span>Petani e-RDKK (Penebus Pupuk Bersubsidi)</span>
                        </label>
                        <div x-show="form.is_petani_erdkk" class="space-y-3 mt-3">
                            <div class="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold mb-1">Nama Kelompok Tani (Poktan)</label>
                                    <input type="text" name="nama_poktan" x-model="form.nama_poktan" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold mb-1">No. Registrasi e-RDKK</label>
                                    <input type="text" name="no_reg_erdkk" x-model="form.no_reg_erdkk" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold mb-1">Luas Lahan (Ha)</label>
                                    <input type="number" step="0.01" name="luas_lahan_ha" x-model="form.luas_lahan_ha" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold mb-1">Kuota Alokasi Pupuk (Kg)</label>
                                    <input type="number" step="0.01" name="kuota_pupuk_kg" x-model="form.kuota_pupuk_kg" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                </div>
                            </div>
                            <template x-if="modalOpen && form.is_petani_erdkk">
                                <div x-data="photoUploader({ name: 'dokumen_petani', maxFiles: 2, initial: form.dokumen_petani })" class="pt-2">
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Foto KTP / Kartu Tani (Opsional, Maks. 2 Foto + Rotasi 90°)</label>
                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-dashed border-amber-500 bg-white text-amber-800 text-xs font-semibold cursor-pointer">
                                        <span>+ Pilih Foto Dokumen</span>
                                        <input type="file" accept="image/*" multiple @change="handleFiles($event)" class="hidden">
                                    </label>
                                    <div x-show="items.length > 0" class="grid grid-cols-2 gap-2 mt-2">
                                        <template x-for="(item, idx) in items" :key="item.uid">
                                            <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                                                <img :src="item.previewUrl" class="h-28 w-full object-cover">
                                                <input type="hidden" :name="`dokumen_petani[${idx}][data_url]`" :value="item.data_url">
                                                <input type="hidden" :name="`dokumen_petani[${idx}][local_path]`" :value="item.local_path">
                                                <input type="hidden" :name="`dokumen_petani[${idx}][telegram_file_id]`" :value="item.telegram_file_id">
                                                <input type="hidden" :name="`dokumen_petani[${idx}][name]`" :value="item.name">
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
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail Konsumen / Anggota -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]">Detail Konsumen / Anggota</h3>
                    <p class="text-xs text-slate-500" x-text="detailData.nama_lengkap"></p>
                </div>
                <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <div class="mt-4 space-y-4 text-xs">
                <div class="grid sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                    <div>
                        <div class="text-slate-400 text-[11px]">Nama Lengkap</div>
                        <div class="font-bold text-slate-800" x-text="detailData.nama_lengkap"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Asal Wilayah</div>
                        <div class="font-semibold text-slate-700" x-text="detailData.asal_wilayah"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">No. WhatsApp</div>
                        <div class="font-semibold text-slate-700" x-text="detailData.no_whatsapp"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">RT / RW (Standar Dukcapil)</div>
                        <div class="font-mono font-bold text-sky-800" x-text="detailData.rt_rw_label || '-'"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Alamat / Dusun</div>
                        <div class="font-semibold text-slate-700" x-text="detailData.alamat_singkat"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">NIK (Tersamar)</div>
                        <div class="font-mono font-semibold text-slate-800" x-text="detailData.nik_masked"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">No. KK (Tersamar)</div>
                        <div class="font-mono font-semibold text-slate-800" x-text="detailData.kk_masked"></div>
                    </div>
                    @if(auth()->user()->isManager())
                        <div class="sm:col-span-2" x-show="detailData.has_sensitive">
                            <button type="button" @click="revealSensitive(detailData.id, detailData.nama_lengkap)" class="px-3 py-1.5 rounded-lg bg-[#134E5E]/10 text-[#134E5E] font-bold">
                                👁 Buka NIK / No. KK Asli (Audit Log)
                            </button>
                        </div>
                    @endif
                </div>

                <div class="p-3.5 rounded-2xl border border-slate-200 bg-teal-50/40 space-y-2">
                    <div class="font-bold text-[#134E5E] flex items-center justify-between">
                        <span>Status Keanggotaan Koperasi</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px]" :class="detailData.is_anggota_koperasi ? 'bg-teal-100 text-[#134E5E]' : 'bg-slate-200 text-slate-600'"
                            x-text="detailData.is_anggota_koperasi ? 'Anggota Aktif' : 'Bukan Anggota'"></span>
                    </div>
                    <div x-show="detailData.is_anggota_koperasi" class="grid grid-cols-2 gap-2 pt-1">
                        <div><span class="text-slate-500">Nomor Anggota:</span> <strong x-text="detailData.nomor_anggota"></strong></div>
                        <div><span class="text-slate-500">Tanggal Gabung:</span> <strong x-text="detailData.tanggal_bergabung"></strong></div>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl border border-amber-200 bg-amber-50/40 space-y-2">
                    <div class="font-bold text-amber-800 flex items-center justify-between">
                        <span>Status Petani e-RDKK</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px]" :class="detailData.is_petani_erdkk ? 'bg-amber-200 text-amber-900' : 'bg-slate-200 text-slate-600'"
                            x-text="detailData.is_petani_erdkk ? 'Terdaftar e-RDKK' : 'Non e-RDKK'"></span>
                    </div>
                    <div x-show="detailData.is_petani_erdkk" class="grid grid-cols-2 gap-2 pt-1">
                        <div><span class="text-slate-500">Poktan:</span> <strong x-text="detailData.nama_poktan"></strong></div>
                        <div><span class="text-slate-500">No. Reg e-RDKK:</span> <strong x-text="detailData.no_reg_erdkk"></strong></div>
                        <div><span class="text-slate-500">Luas Lahan:</span> <strong x-text="detailData.luas_lahan_ha"></strong></div>
                        <div><span class="text-slate-500">Kuota Pupuk:</span> <strong x-text="detailData.kuota_pupuk_kg"></strong></div>
                    </div>
                    <div x-show="(detailData.dokumen || []).length > 0" class="pt-2">
                        <div class="text-[11px] font-bold text-slate-600 mb-1.5">Foto Dokumen Petani</div>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="(url, idx) in (detailData.dokumen || [])" :key="idx">
                                <img :src="url" @click="window.openLightbox(url, detailData.nama_lengkap)" class="w-20 h-20 rounded-xl object-cover border border-amber-200 cursor-zoom-in">
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-5 text-right">
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Reveal NIK/KK (Manajer) -->
    <div x-show="revealOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="revealOpen=false" class="bg-white rounded-2xl max-w-sm w-full p-5">
            <h4 class="font-bold text-sm text-[#134E5E]">Data Sensitif (UU PDP Audit Recorded)</h4>
            <p class="text-xs text-slate-500 mt-0.5" x-text="revealData.nama"></p>
            <div class="mt-4 space-y-2 text-xs bg-slate-50 p-3 rounded-xl font-mono">
                <div>NIK: <strong class="text-slate-900" x-text="revealData.nik"></strong></div>
                <div>No. KK: <strong class="text-slate-900" x-text="revealData.kk"></strong></div>
            </div>
            <div class="mt-4 text-right">
                <button type="button" @click="revealOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Tutup</button>
            </div>
        </div>
    </div>
</div>
</div>
@if(kdkmp_can('master', 'can_create'))
    @include('master.partials.excel_import_modal', ['type' => 'warga'])
    @include('master.partials.scan_ktp_kk_modal')
@endif

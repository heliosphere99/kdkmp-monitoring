@extends('layouts.app')
@section('title', 'Kepegawaian / SDM')

@section('content')
<div data-kdkmp-partial-zone="sdm-index">
<div
    x-data="{
        modalOpen: false,
        detailOpen: false,
        detailData: {},
        editMode: false,
        revealOpen: false,
        revealNikValue: '',
        revealNama: '',
        wilayahAiNote: null,
        actionUrl: '{{ route('sdm.store') }}',
        openDetail(d) {
            this.detailData = d;
            this.detailOpen = true;
        },
        provinces: [],
        allRegencies: [],
        ktpKabs: [], ktpKecs: [], ktpKels: [],
        domKabs: [], domKecs: [], domKels: [],
        form: {},
        async init() {
            const pRes = await this.fetchWilayah('/wilayah/provinces');
            this.provinces = pRes.data || [];
        },
        async fetchWilayah(path) {
            try {
                const res = await fetch(window.appUrl(path));
                return await res.json();
            } catch (e) { return { data: [] }; }
        },
        resetForm() {
            this.form = {
                no_pegawai: '{{ $nextNoPegawai }}', jabatan: 'Kasir', is_active: true, show_on_public_portal: false,
                tanggal_mulai_kerja: '{{ now()->toDateString() }}', nik: '', nama_lengkap: '',
                jenis_kelamin: 'Laki-laki', agama: 'Islam', no_whatsapp: '', email: '',
                tempat_lahir_kode: '', tempat_lahir_nama: '', tanggal_lahir: '',
                ktp_provinsi_kode: '', ktp_provinsi_nama: '', ktp_kabupaten_kode: '', ktp_kabupaten_nama: '',
                ktp_kecamatan_kode: '', ktp_kecamatan_nama: '', ktp_kelurahan_kode: '', ktp_kelurahan_nama: '',
                ktp_alamat_detail: '', domisili_sama_ktp: true,
                domisili_provinsi_kode: '', domisili_provinsi_nama: '', domisili_kabupaten_kode: '', domisili_kabupaten_nama: '',
                domisili_kecamatan_kode: '', domisili_kecamatan_nama: '', domisili_kelurahan_kode: '', domisili_kelurahan_nama: '',
                domisili_alamat_detail: '', foto_ktp: [], pas_foto: [],
                create_account: true, account_username: '', account_email: '', account_password: ''
            };
        },
        openAdd() {
            this.editMode = false;
            this.wilayahAiNote = null;
            this.actionUrl = '{{ route('sdm.store') }}';
            this.resetForm();
            this.modalOpen = true;
        },
        async openEdit(emp) {
            this.editMode = true;
            this.wilayahAiNote = null;
            this.actionUrl = window.appUrl(`/sdm/${emp.id}`);
            this.resetForm();
            Object.assign(this.form, emp);
            this.form.nik = '';
            this.form.tanggal_mulai_kerja = emp.tanggal_mulai_kerja ? String(emp.tanggal_mulai_kerja).slice(0,10) : '';
            this.form.tanggal_lahir = emp.tanggal_lahir ? String(emp.tanggal_lahir).slice(0,10) : '';
            this.form.foto_ktp = emp.foto_ktp ? [emp.foto_ktp] : [];
            this.form.pas_foto = emp.pas_foto ? [emp.pas_foto] : [];
            this.form.create_account = !!emp.user_id;
            this.form.account_username = emp.user?.username || '';
            this.form.account_email = emp.user?.email || emp.email || '';
            this.form.account_password = '';
            if (emp.ktp_provinsi_kode) {
                this.ktpKabs = (await this.fetchWilayah(`/wilayah/regencies/${emp.ktp_provinsi_kode}`)).data || [];
            }
            if (emp.ktp_kabupaten_kode) {
                this.ktpKecs = (await this.fetchWilayah(`/wilayah/districts/${emp.ktp_kabupaten_kode}`)).data || [];
            }
            if (emp.ktp_kecamatan_kode) {
                this.ktpKels = (await this.fetchWilayah(`/wilayah/villages/${emp.ktp_kecamatan_kode}`)).data || [];
            }
            if (!emp.domisili_sama_ktp) {
                if (emp.domisili_provinsi_kode) {
                    this.domKabs = (await this.fetchWilayah(`/wilayah/regencies/${emp.domisili_provinsi_kode}`)).data || [];
                }
                if (emp.domisili_kabupaten_kode) {
                    this.domKecs = (await this.fetchWilayah(`/wilayah/districts/${emp.domisili_kabupaten_kode}`)).data || [];
                }
                if (emp.domisili_kecamatan_kode) {
                    this.domKels = (await this.fetchWilayah(`/wilayah/villages/${emp.domisili_kecamatan_kode}`)).data || [];
                }
            }
            this.modalOpen = true;
        },
        async onKtpProvChange() {
            this.form.ktp_kabupaten_kode = ''; this.form.ktp_kabupaten_nama = '';
            this.form.ktp_kecamatan_kode = ''; this.form.ktp_kecamatan_nama = '';
            this.form.ktp_kelurahan_kode = ''; this.form.ktp_kelurahan_nama = '';
            this.ktpKabs = this.form.ktp_provinsi_kode ? ((await this.fetchWilayah(`/wilayah/regencies/${this.form.ktp_provinsi_kode}`)).data || []) : [];
            this.ktpKecs = []; this.ktpKels = [];
        },
        async onKtpKabChange() {
            this.form.ktp_kecamatan_kode = ''; this.form.ktp_kecamatan_nama = '';
            this.form.ktp_kelurahan_kode = ''; this.form.ktp_kelurahan_nama = '';
            this.ktpKecs = this.form.ktp_kabupaten_kode ? ((await this.fetchWilayah(`/wilayah/districts/${this.form.ktp_kabupaten_kode}`)).data || []) : [];
            this.ktpKels = [];
        },
        async onKtpKecChange() {
            this.form.ktp_kelurahan_kode = ''; this.form.ktp_kelurahan_nama = '';
            this.ktpKels = this.form.ktp_kecamatan_kode ? ((await this.fetchWilayah(`/wilayah/villages/${this.form.ktp_kecamatan_kode}`)).data || []) : [];
        },
        async onDomProvChange() {
            this.form.domisili_kabupaten_kode = ''; this.form.domisili_kabupaten_nama = '';
            this.form.domisili_kecamatan_kode = ''; this.form.domisili_kecamatan_nama = '';
            this.form.domisili_kelurahan_kode = ''; this.form.domisili_kelurahan_nama = '';
            this.domKabs = this.form.domisili_provinsi_kode ? ((await this.fetchWilayah(`/wilayah/regencies/${this.form.domisili_provinsi_kode}`)).data || []) : [];
            this.domKecs = []; this.domKels = [];
        },
        async onDomKabChange() {
            this.form.domisili_kecamatan_kode = ''; this.form.domisili_kecamatan_nama = '';
            this.form.domisili_kelurahan_kode = ''; this.form.domisili_kelurahan_nama = '';
            this.domKecs = this.form.domisili_kabupaten_kode ? ((await this.fetchWilayah(`/wilayah/districts/${this.form.domisili_kabupaten_kode}`)).data || []) : [];
            this.domKels = [];
        },
        async onDomKecChange() {
            this.form.domisili_kelurahan_kode = ''; this.form.domisili_kelurahan_nama = '';
            this.domKels = this.form.domisili_kecamatan_kode ? ((await this.fetchWilayah(`/wilayah/villages/${this.form.domisili_kecamatan_kode}`)).data || []) : [];
        },
        get computedAge() {
            if (!this.form.tanggal_lahir) return '-';
            const dob = new Date(this.form.tanggal_lahir);
            const refMode = '{{ kdkmp_setting('age_reference_mode', 'today') }}';
            const cutoff = '{{ kdkmp_setting('age_cutoff_date', '') }}';
            const ref = (refMode === 'cutoff' && cutoff) ? new Date(cutoff) : new Date();
            let years = ref.getFullYear() - dob.getFullYear();
            let months = ref.getMonth() - dob.getMonth();
            if (ref.getDate() < dob.getDate()) months--;
            if (months < 0) { years--; months += 12; }
            return years >= 0 ? `${years} Tahun ${months} Bulan` : '0 Tahun 0 Bulan';
        },
        async revealNik(id, nama) {
            const res = await fetch(window.appUrl(`/sdm/${id}/reveal`), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' }
            });
            const json = await res.json();
            if (!res.ok) { window.showToast('error', json.message || 'Gagal membuka NIK.'); return; }
            this.revealNama = nama;
            this.revealNikValue = json.nik;
            this.revealOpen = true;
        },
        openAiKtpKkScan() {
            window.openAiKtpKkModal?.({
                context: 'sdm',
                docType: 'auto',
                onSelect: async (p) => {
                    const nikClean = p.nik ? String(p.nik).replace(/\D/g, '').slice(0, 16) : '';
                    if (nikClean) this.form.nik = nikClean;
                    if (p.nama_lengkap) this.form.nama_lengkap = p.nama_lengkap;
                    if (p.jenis_kelamin) this.form.jenis_kelamin = p.jenis_kelamin;
                    if (p.agama) this.form.agama = p.agama;
                    if (p.tanggal_lahir) this.form.tanggal_lahir = p.tanggal_lahir;
                    this.wilayahAiNote = (p.wilayah_check && p.wilayah_check.short_badge) ? p.wilayah_check : null;
                    const addrParts = [p.alamat, (p.rt && p.rw) ? `RT ${p.rt}/RW ${p.rw}` : (p.rt_rw || '')].filter(Boolean);
                    if (addrParts.length > 0) this.form.ktp_alamat_detail = addrParts.join(', ');

                    const normReg = (s) => String(s || '')
                        .toLowerCase()
                        .replace(/\b(provinsi|prov|kabupaten|kab|kota|kecamatan|kec|kelurahan|kel|desa|ds|kel\/desa)\b/gi, ' ')
                        .replace(/[^a-z0-9\s]/g, ' ')
                        .replace(/\s+/g, ' ')
                        .trim();

                    if (p.tempat_lahir) {
                        this.form.tempat_lahir_nama = p.tempat_lahir;
                        try {
                            const regAll = (await this.fetchWilayah('/wilayah/regencies-all')).data || [];
                            const needle = normReg(p.tempat_lahir);
                            const hit = regAll.find(r => normReg(r.name) === needle || normReg(r.name).includes(needle));
                            if (hit) {
                                this.form.tempat_lahir_kode = hit.code;
                                this.form.tempat_lahir_nama = hit.name;
                            }
                        } catch (e) {}
                    }
                    const pProv = normReg(p.provinsi);
                    if (pProv && this.provinces.length > 0) {
                        const provHit = this.provinces.find(x => normReg(x.name) === pProv || normReg(x.name).includes(pProv));
                        if (provHit) {
                            this.form.ktp_provinsi_kode = provHit.code;
                            this.form.ktp_provinsi_nama = provHit.name;
                            this.ktpKabs = (await this.fetchWilayah(`/wilayah/regencies/${provHit.code}`)).data || [];
                            const pKab = normReg(p.kab_kota);
                            if (pKab && this.ktpKabs.length > 0) {
                                const kabHit = this.ktpKabs.find(x => normReg(x.name) === pKab || normReg(x.name).includes(pKab));
                                if (kabHit) {
                                    this.form.ktp_kabupaten_kode = kabHit.code;
                                    this.form.ktp_kabupaten_nama = kabHit.name;
                                    this.ktpKecs = (await this.fetchWilayah(`/wilayah/districts/${kabHit.code}`)).data || [];
                                    const pKec = normReg(p.kecamatan);
                                    if (pKec && this.ktpKecs.length > 0) {
                                        const kecHit = this.ktpKecs.find(x => normReg(x.name) === pKec || normReg(x.name).includes(pKec));
                                        if (kecHit) {
                                            this.form.ktp_kecamatan_kode = kecHit.code;
                                            this.form.ktp_kecamatan_nama = kecHit.name;
                                            this.ktpKels = (await this.fetchWilayah(`/wilayah/villages/${kecHit.code}`)).data || [];
                                            const pKel = normReg(p.kel_desa);
                                            if (pKel && this.ktpKels.length > 0) {
                                                const kelHit = this.ktpKels.find(x => normReg(x.name) === pKel || normReg(x.name).includes(pKel));
                                                if (kelHit) {
                                                    this.form.ktp_kelurahan_kode = kelHit.code;
                                                    this.form.ktp_kelurahan_nama = kelHit.name;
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
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Kepegawaian / SDM & Akun Karyawan</h1>
            <p class="text-xs text-slate-500">Manajemen profil karyawan lengkap, NIK terenkripsi AES-256, alamat wilayah Indonesia, umur dinamis, & akun login internal.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->isManager())
                <a href="{{ route('pengaturan.index', ['tab' => 'jadwal']) }}" class="px-3.5 py-2 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-bold transition">
                    📅 Atur Jadwal & Off Karyawan
                </a>
            @endif
            @if(kdkmp_can('sdm', 'can_create'))
                <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer">
                    + Tambah Karyawan & Akun
                </button>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('sdm.index') }}" class="grid sm:grid-cols-4 gap-3 mb-4">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama, no. pegawai, atau NIK lengkap..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
        <select name="jabatan" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <option value="">Semua Jabatan</option>
            @foreach(\App\Models\User::JABATAN_LIST as $jab)
                <option value="{{ $jab }}" @selected(request('jabatan') === $jab)>{{ $jab }}</option>
            @endforeach
        </select>
        <select name="is_active" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <option value="">Semua Status</option>
            <option value="1" @selected(request('is_active') === '1')>Aktif</option>
            <option value="0" @selected(request('is_active') === '0')>Non-Aktif</option>
        </select>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-3 text-center w-10">No</th>
                    <th class="px-3 py-3 text-center">Pas Foto</th>
                    <x-sort-th column="no_pegawai" label="No. Pegawai & Nama" />
                    <x-sort-th column="jabatan" label="Jabatan & Akun" />
                    <th class="px-3.5 py-3 text-left">NIK (Tersamar) & Umur</th>
                    <th class="px-3.5 py-3 text-left">Domisili</th>
                    <x-sort-th column="is_active" label="Status" />
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($employees as $i => $e)
                    @php
                        $fotoPath = $e->pas_foto['local_path'] ?? '';
                        $empDetail = [
                            'id' => $e->id,
                            'no_pegawai' => $e->no_pegawai,
                            'nama_lengkap' => $e->nama_lengkap,
                            'jabatan' => $e->jabatan,
                            'is_active' => (bool) $e->is_active,
                            'show_on_public_portal' => (bool) $e->show_on_public_portal,
                            'jenis_kelamin' => $e->jenis_kelamin ?: '-',
                            'agama' => $e->agama ?: '-',
                            'tempat_lahir' => $e->tempat_lahir_nama ?: '-',
                            'tanggal_lahir' => $e->tanggal_lahir ? format_tanggal_id($e->tanggal_lahir) : '-',
                            'umur' => $e->umur_teks ?: '-',
                            'tanggal_mulai_kerja' => $e->tanggal_mulai_kerja ? format_tanggal_id($e->tanggal_mulai_kerja) : '-',
                            'no_whatsapp' => $e->no_whatsapp ?: '-',
                            'email' => $e->email ?: ($e->user?->email ?? '-'),
                            'username' => $e->user?->username ?? '-',
                            'nik_masked' => $e->nik_masked ?: '-',
                            'has_nik' => (bool) $e->nik_encrypted,
                            'alamat_ktp' => trim(collect([$e->ktp_alamat_detail, $e->ktp_kelurahan_nama, $e->ktp_kecamatan_nama, $e->ktp_kabupaten_nama, $e->ktp_provinsi_nama])->filter()->implode(', ')) ?: '-',
                            'alamat_domisili' => $e->domisili_sama_ktp
                                ? 'Sama dengan Alamat KTP'
                                : (trim(collect([$e->domisili_alamat_detail, $e->domisili_kelurahan_nama, $e->domisili_kecamatan_nama, $e->domisili_kabupaten_nama, $e->domisili_provinsi_nama])->filter()->implode(', ')) ?: '-'),
                            'pas_foto' => $fotoPath ? asset($fotoPath) : '',
                            'foto_ktp' => !empty($e->foto_ktp['local_path']) ? asset($e->foto_ktp['local_path']) : '',
                        ];
                    @endphp
                    <tr>
                        <td class="px-3 py-2.5 text-center">{{ $employees->firstItem() + $i }}</td>
                        <td class="px-3 py-2.5 text-center">
                            @if($fotoPath)
                                <img src="{{ asset($fotoPath) }}" @click="window.openLightbox('{{ asset($fotoPath) }}', '{{ $e->nama_lengkap }}')" class="w-10 h-10 rounded-full object-cover mx-auto border cursor-zoom-in">
                            @else
                                <div class="w-10 h-10 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold flex items-center justify-center mx-auto">{{ strtoupper(substr($e->nama_lengkap, 0, 1)) }}</div>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-bold text-slate-800">{{ $e->nama_lengkap }}</div>
                            <div class="text-[11px] font-mono text-[#134E5E]">{{ $e->no_pegawai }} &bull; {{ $e->jenis_kelamin }}</div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $e->jabatan }}</span>
                            <div class="text-[11px] text-slate-500 mt-0.5">{{ $e->user ? "Login: {$e->user->email}" : 'Belum ada akun login' }}</div>
                        </td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-mono text-[11px]">{{ $e->nik_masked ?: '-' }}</div>
                            @if(auth()->user()->isManager() && $e->nik_encrypted)
                                <button type="button" @click="revealNik({{ $e->id }}, @js($e->nama_lengkap))" class="text-[10px] font-bold text-[#134E5E] hover:underline">👁 Reveal NIK</button>
                            @endif
                            <div class="text-[11px] text-slate-500 mt-0.5">Umur: <strong>{{ $e->umur_teks ?: '-' }}</strong></div>
                        </td>
                        <td class="px-3.5 py-2.5 text-[11px] text-slate-600 max-w-xs">
                            {{ $e->domisili_kelurahan_nama ? "{$e->domisili_kelurahan_nama}, {$e->domisili_kecamatan_nama}, {$e->domisili_kabupaten_nama}" : ($e->domisili_alamat_detail ?: '-') }}
                        </td>
                        <td class="px-3.5 py-2.5 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $e->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                {{ $e->is_active ? 'Aktif' : 'Non-Aktif' }}
                            </span>
                            @if($e->dayOffs->isNotEmpty())
                                <div class="mt-1 flex flex-wrap justify-center gap-1">
                                    @foreach($e->dayOffs as $off)
                                        <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold">
                                            Off: {{ $off->jadwal_label }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" @click='openDetail(@json($empDetail))' title="Detail Karyawan" aria-label="Detail Karyawan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 transition cursor-pointer"><x-action-icon name="detail" /></button>
                                @if(kdkmp_can('sdm', 'can_edit'))
                                    <button type="button" @click='openEdit(@json($e))' title="Edit Karyawan" aria-label="Edit Karyawan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                @endif
                                @if(kdkmp_can('sdm', 'can_delete') && $e->user_id !== auth()->id())
                                    <form action="{{ route('sdm.destroy', $e) }}" method="POST" data-confirm="Hapus data pegawai {{ $e->nama_lengkap }} beserta akun loginnya?">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Hapus Karyawan" aria-label="Hapus Karyawan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada data SDM.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $employees->links('vendor.pagination.simkopdes') }}

    <!-- Modal Add / Edit SDM -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-4xl w-full p-6 my-8 max-h-[92vh] overflow-y-auto">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Data Pegawai & Akun' : 'Tambah Pegawai & Akun Baru'"></h3>
                <div class="flex items-center gap-2">
                    @if(kdkmp_ai_enabled())
                        <button type="button" @click="openAiKtpKkScan()" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-amber-400 bg-amber-50 hover:bg-amber-100 text-amber-900 text-[11px] font-bold cursor-pointer">
                            <span>🪪 Scan KTP / KK (AI)</span>
                            <span class="px-1 py-0.5 rounded bg-amber-200/80 text-amber-950 font-mono text-[9px] font-bold">{{ kdkmp_ai_model() }}</span>
                        </button>
                    @endif
                    <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700 cursor-pointer">✕</button>
                </div>
            </div>

            <form :action="actionUrl" method="POST" class="mt-4 space-y-5">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <!-- 1. Identitas Kepegawaian -->
                <div class="grid sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">No. Pegawai *</label>
                        <input type="text" name="no_pegawai" x-model="form.no_pegawai" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Jabatan Baku *</label>
                        <select name="jabatan" x-model="form.jabatan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            @foreach(\App\Models\User::JABATAN_LIST as $jab)
                                <option value="{{ $jab }}">{{ $jab }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Mulai Kerja</label>
                        <input type="date" name="tanggal_mulai_kerja" x-model="form.tanggal_mulai_kerja" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div class="flex flex-col justify-end gap-1.5 pb-1">
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Status Pegawai Aktif</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-[11px] font-semibold text-teal-800 cursor-pointer">
                            <input type="checkbox" name="show_on_public_portal" value="1" x-model="form.show_on_public_portal" class="rounded border-slate-300 text-[#134E5E]">
                            <span>Tampilkan di Portal Publik (Struktur)</span>
                        </label>
                    </div>
                </div>

                <!-- 2. Data Pribadi, NIK, TTL & Umur -->
                <div class="grid sm:grid-cols-3 gap-3 pt-3 border-t border-slate-100">
                    <div>
                        <label class="block text-xs font-bold mb-1">NIK (16 Digit - AES-256) <span x-show="!editMode">*</span></label>
                        <input type="text" name="nik" maxlength="16" x-model="form.nik" :required="!editMode" :placeholder="editMode ? 'Kosongkan jika tetap' : '16 digit'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold mb-1">Nama Lengkap *</label>
                        <input type="text" name="nama_lengkap" x-model="form.nama_lengkap" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Jenis Kelamin *</label>
                        <select name="jenis_kelamin" x-model="form.jenis_kelamin" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            <option value="Laki-laki">Laki-laki</option>
                            <option value="Perempuan">Perempuan</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Agama *</label>
                        <select name="agama" x-model="form.agama" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            @foreach(['Islam','Kristen','Katolik','Hindu','Buddha','Khonghucu'] as $ag)
                                <option value="{{ $ag }}">{{ $ag }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">No. WhatsApp</label>
                        <input type="text" name="no_whatsapp" x-model="form.no_whatsapp" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <x-select2-wilayah
                            label="Tempat Lahir (Kab/Kota)"
                            codeModel="form.tempat_lahir_kode"
                            nameModel="form.tempat_lahir_nama"
                            codeInput="tempat_lahir_kode"
                            nameInput="tempat_lahir_nama"
                            asyncUrl="/wilayah/regencies-all"
                            placeholder="-- Cari Kab/Kota Tempat Lahir --"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Tanggal Lahir</label>
                        <input type="date" name="tanggal_lahir" x-model="form.tanggal_lahir" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div class="flex items-end">
                        <div class="w-full px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800">
                            Umur Otomatis: <strong x-text="computedAge"></strong>
                        </div>
                    </div>
                </div>

                <!-- 3. Alamat KTP & Domisili (api.kodewilayah.web.id + Select2 UI) -->
                <div class="grid sm:grid-cols-2 gap-4 pt-3 border-t border-slate-100">
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-1.5">
                            <span class="text-xs font-extrabold text-[#134E5E]">Alamat KTP (Wilayah Indonesia)</span>
                            <template x-if="wilayahAiNote && wilayahAiNote.short_badge">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                      :class="wilayahAiNote.matched ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-900 border-amber-200'"
                                      x-text="wilayahAiNote.short_badge"></span>
                            </template>
                        </div>
                        <x-select2-wilayah
                            codeModel="form.ktp_provinsi_kode"
                            nameModel="form.ktp_provinsi_nama"
                            codeInput="ktp_provinsi_kode"
                            nameInput="ktp_provinsi_nama"
                            optionsExpr="provinces"
                            placeholder="-- Pilih Provinsi --"
                            onChange="onKtpProvChange()"
                        />
                        <x-select2-wilayah
                            codeModel="form.ktp_kabupaten_kode"
                            nameModel="form.ktp_kabupaten_nama"
                            codeInput="ktp_kabupaten_kode"
                            nameInput="ktp_kabupaten_nama"
                            optionsExpr="ktpKabs"
                            placeholder="-- Pilih Kab/Kota --"
                            disabledExpr="!form.ktp_provinsi_kode"
                            onChange="onKtpKabChange()"
                        />
                        <x-select2-wilayah
                            codeModel="form.ktp_kecamatan_kode"
                            nameModel="form.ktp_kecamatan_nama"
                            codeInput="ktp_kecamatan_kode"
                            nameInput="ktp_kecamatan_nama"
                            optionsExpr="ktpKecs"
                            placeholder="-- Pilih Kecamatan --"
                            disabledExpr="!form.ktp_kabupaten_kode"
                            onChange="onKtpKecChange()"
                        />
                        <x-select2-wilayah
                            codeModel="form.ktp_kelurahan_kode"
                            nameModel="form.ktp_kelurahan_nama"
                            codeInput="ktp_kelurahan_kode"
                            nameInput="ktp_kelurahan_nama"
                            optionsExpr="ktpKels"
                            placeholder="-- Pilih Kelurahan/Desa --"
                            disabledExpr="!form.ktp_kecamatan_kode"
                        />
                        <textarea name="ktp_alamat_detail" x-model="form.ktp_alamat_detail" rows="2" placeholder="Jalan / RT / RW sesuai KTP" class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs"></textarea>
                    </div>

                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-extrabold text-[#134E5E]">Alamat Domisili</span>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-bold cursor-pointer">
                                <input type="checkbox" name="domisili_sama_ktp" value="1" x-model="form.domisili_sama_ktp" class="rounded border-slate-300 text-[#134E5E]">
                                <span>Sama dengan Alamat KTP</span>
                            </label>
                        </div>
                        <div x-show="form.domisili_sama_ktp" class="p-4 rounded-xl bg-white border border-dashed border-slate-300 text-xs text-slate-500 text-center">
                            Alamat domisili otomatis disalin dari Alamat KTP.
                        </div>
                        <div x-show="!form.domisili_sama_ktp" class="space-y-2.5">
                            <x-select2-wilayah
                                codeModel="form.domisili_provinsi_kode"
                                nameModel="form.domisili_provinsi_nama"
                                codeInput="domisili_provinsi_kode"
                                nameInput="domisili_provinsi_nama"
                                optionsExpr="provinces"
                                placeholder="-- Pilih Provinsi --"
                                onChange="onDomProvChange()"
                            />
                            <x-select2-wilayah
                                codeModel="form.domisili_kabupaten_kode"
                                nameModel="form.domisili_kabupaten_nama"
                                codeInput="domisili_kabupaten_kode"
                                nameInput="domisili_kabupaten_nama"
                                optionsExpr="domKabs"
                                placeholder="-- Pilih Kab/Kota --"
                                disabledExpr="!form.domisili_provinsi_kode"
                                onChange="onDomKabChange()"
                            />
                            <x-select2-wilayah
                                codeModel="form.domisili_kecamatan_kode"
                                nameModel="form.domisili_kecamatan_nama"
                                codeInput="domisili_kecamatan_kode"
                                nameInput="domisili_kecamatan_nama"
                                optionsExpr="domKecs"
                                placeholder="-- Pilih Kecamatan --"
                                disabledExpr="!form.domisili_kabupaten_kode"
                                onChange="onDomKecChange()"
                            />
                            <x-select2-wilayah
                                codeModel="form.domisili_kelurahan_kode"
                                nameModel="form.domisili_kelurahan_nama"
                                codeInput="domisili_kelurahan_kode"
                                nameInput="domisili_kelurahan_nama"
                                optionsExpr="domKels"
                                placeholder="-- Pilih Kelurahan/Desa --"
                                disabledExpr="!form.domisili_kecamatan_kode"
                            />
                            <textarea name="domisili_alamat_detail" x-model="form.domisili_alamat_detail" rows="2" placeholder="Jalan / RT / RW domisili" class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs"></textarea>
                        </div>
                    </div>
                </div>

                <!-- 4. Foto KTP & Pas Foto -->
                <template x-if="modalOpen">
                    <div class="grid sm:grid-cols-2 gap-4 pt-3 border-t border-slate-100">
                        <div x-data="photoUploader({ name: 'foto_ktp', maxFiles: 1, initial: form.foto_ktp })">
                            <label class="block text-xs font-bold mb-1.5">Foto KTP (Rotasi 90°)</label>
                            <label class="inline-flex px-3 py-1.5 rounded-lg border border-dashed border-[#134E5E]/50 text-xs font-semibold text-[#134E5E] cursor-pointer">+ Pilih Foto KTP<input type="file" accept="image/*" @change="handleFiles($event)" class="hidden"></label>
                            <div x-show="items.length > 0" class="mt-2 w-40 rounded-xl border overflow-hidden">
                                <template x-for="(item, idx) in items" :key="item.uid">
                                    <div>
                                        <img :src="item.previewUrl" class="h-24 w-full object-cover">
                                        <input type="hidden" :name="`foto_ktp[${idx}][data_url]`" :value="item.data_url">
                                        <input type="hidden" :name="`foto_ktp[${idx}][local_path]`" :value="item.local_path">
                                        <input type="hidden" :name="`foto_ktp[${idx}][telegram_file_id]`" :value="item.telegram_file_id">
                                        <div class="flex justify-between p-1 bg-slate-50">
                                            <button type="button" @click="rotateItem(idx, -90)" class="px-1 bg-white border text-[10px]">↺90°</button>
                                            <button type="button" @click="rotateItem(idx, 90)" class="px-1 bg-white border text-[10px]">↻90°</button>
                                            <button type="button" @click="removeItem(idx)" class="text-rose-600 text-xs font-bold">✕</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div x-data="photoUploader({ name: 'pas_foto', maxFiles: 1, initial: form.pas_foto })">
                            <label class="block text-xs font-bold mb-1.5">Pas Foto Profil (Rotasi 90°)</label>
                            <label class="inline-flex px-3 py-1.5 rounded-lg border border-dashed border-[#134E5E]/50 text-xs font-semibold text-[#134E5E] cursor-pointer">+ Pilih Pas Foto<input type="file" accept="image/*" @change="handleFiles($event)" class="hidden"></label>
                            <div x-show="items.length > 0" class="mt-2 w-40 rounded-xl border overflow-hidden">
                                <template x-for="(item, idx) in items" :key="item.uid">
                                    <div>
                                        <img :src="item.previewUrl" class="h-24 w-full object-cover">
                                        <input type="hidden" :name="`pas_foto[${idx}][data_url]`" :value="item.data_url">
                                        <input type="hidden" :name="`pas_foto[${idx}][local_path]`" :value="item.local_path">
                                        <input type="hidden" :name="`pas_foto[${idx}][telegram_file_id]`" :value="item.telegram_file_id">
                                        <div class="flex justify-between p-1 bg-slate-50">
                                            <button type="button" @click="rotateItem(idx, -90)" class="px-1 bg-white border text-[10px]">↺90°</button>
                                            <button type="button" @click="rotateItem(idx, 90)" class="px-1 bg-white border text-[10px]">↻90°</button>
                                            <button type="button" @click="removeItem(idx)" class="text-rose-600 text-xs font-bold">✕</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- 5. Akun Login Karyawan -->
                <div class="p-4 rounded-2xl bg-[#134E5E]/5 border border-[#134E5E]/20 space-y-3">
                    <label class="inline-flex items-center gap-2 text-xs font-extrabold text-[#134E5E] cursor-pointer">
                        <input type="checkbox" name="create_account" value="1" x-model="form.create_account" class="rounded border-slate-300 text-[#134E5E]">
                        <span>Buat / Kelola Akun Login Sistem untuk Karyawan Ini</span>
                    </label>
                    <div x-show="form.create_account" class="grid sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold mb-1">Username</label>
                            <input type="text" name="account_username" x-model="form.account_username" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold mb-1">Email Login</label>
                            <input type="email" name="account_email" x-model="form.account_email" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold mb-1">Kata Sandi <span x-show="editMode">(Kosongkan jika tetap)</span></label>
                            <input type="password" name="account_password" x-model="form.account_password" minlength="8" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-6 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Data Pegawai</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail Karyawan / SDM -->
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-3">
                    <template x-if="detailData.pas_foto">
                        <img :src="detailData.pas_foto" @click="window.openLightbox(detailData.pas_foto, detailData.nama_lengkap)" class="w-12 h-12 rounded-full object-cover border border-slate-200 cursor-zoom-in">
                    </template>
                    <div>
                        <h3 class="font-extrabold text-base text-[#134E5E]" x-text="detailData.nama_lengkap"></h3>
                        <p class="text-xs text-slate-500">
                            <span class="font-mono font-bold text-[#134E5E]" x-text="detailData.no_pegawai"></span>
                            &bull; <span x-text="detailData.jabatan"></span>
                            &bull; <span x-text="detailData.is_active ? 'Aktif' : 'Non-Aktif'"></span>
                        </p>
                    </div>
                </div>
                <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <div class="mt-4 space-y-4 text-xs">
                <div class="grid sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                    <div>
                        <div class="text-slate-400 text-[11px]">Tempat, Tanggal Lahir</div>
                        <div class="font-semibold text-slate-800"><span x-text="detailData.tempat_lahir"></span>, <span x-text="detailData.tanggal_lahir"></span></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Umur / Mulai Kerja</div>
                        <div class="font-semibold text-slate-800"><span x-text="detailData.umur"></span> (<span x-text="detailData.tanggal_mulai_kerja"></span>)</div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Jenis Kelamin / Agama</div>
                        <div class="font-semibold text-slate-800"><span x-text="detailData.jenis_kelamin"></span> &bull; <span x-text="detailData.agama"></span></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Kontak WA & Email</div>
                        <div class="font-semibold text-slate-800"><span x-text="detailData.no_whatsapp"></span> &bull; <span x-text="detailData.email"></span></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Username Login</div>
                        <div class="font-mono font-semibold text-slate-800" x-text="detailData.username"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">NIK (Tersamar)</div>
                        <div class="flex items-center gap-2">
                            <span class="font-mono font-semibold text-slate-800" x-text="detailData.nik_masked"></span>
                            @if(auth()->user()->isManager())
                                <button type="button" x-show="detailData.has_nik" @click="revealNik(detailData.id, detailData.nama_lengkap)" class="text-[10px] font-bold text-[#134E5E] hover:underline">👁 Reveal</button>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl border border-slate-200 space-y-2">
                    <div>
                        <div class="text-slate-400 text-[11px]">Alamat KTP</div>
                        <div class="font-medium text-slate-700" x-text="detailData.alamat_ktp"></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-[11px]">Alamat Domisili</div>
                        <div class="font-medium text-slate-700" x-text="detailData.alamat_domisili"></div>
                    </div>
                </div>

                <div x-show="detailData.foto_ktp" class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/70">
                    <div class="text-[11px] font-bold text-slate-600 mb-2">Foto KTP (Klik untuk perbesar)</div>
                    <img :src="detailData.foto_ktp" @click="window.openLightbox(detailData.foto_ktp, 'KTP ' + detailData.nama_lengkap)" class="h-32 rounded-xl object-cover border border-slate-200 cursor-zoom-in">
                </div>
            </div>

            <div class="mt-5 text-right">
                <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Reveal NIK -->
    <div x-show="revealOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="revealOpen=false" class="bg-white rounded-2xl max-w-sm w-full p-5">
            <h4 class="font-bold text-sm text-[#134E5E]">NIK Karyawan (Tercatat Audit Log)</h4>
            <p class="text-xs text-slate-500 mt-1" x-text="revealNama"></p>
            <div class="mt-3 p-3 rounded-xl bg-slate-50 font-mono text-sm font-bold text-center" x-text="revealNikValue"></div>
            <div class="mt-4 text-right"><button type="button" @click="revealOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Tutup</button></div>
        </div>
    </div>
</div>
</div>
@endsection

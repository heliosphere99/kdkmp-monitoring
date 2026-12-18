<div data-kdkmp-partial-zone="master-penyalur">
<script type="application/json" data-kdkmp-json-sync="KDKMP_SUPPLIER_UMKMS">@json($umkmsForSupplier ?? [])</script>
<div x-data="kdkmpMasterSupplierPage()" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Master Penyalur / Agen</h1>
            <p class="text-xs text-slate-500">Distributor resmi (PT. Agrinas Pangan Nusantara, Agen Pertamina/LPG, dan mitra UMKM Desa terhubung dari menu Data UMKM Desa).</p>
        </div>
        @if(kdkmp_can('master', 'can_create'))
            <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">+ Tambah Penyalur</button>
        @endif
    </div>

    <form method="GET" action="{{ route('master.index') }}" class="grid sm:grid-cols-3 gap-3 mb-4">
        <input type="hidden" name="tab" value="penyalur">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama, kode, PIC, atau UMKM terkait..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
        <select name="kategori" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <option value="">Semua Kategori</option>
            @foreach(['AGRINAS','PERTAMINA_LPG','UMKM','LAINNYA'] as $k)
                <option value="{{ $k }}" @selected(request('kategori') === $k)>{{ $k }}</option>
            @endforeach
        </select>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-3 text-center w-12">No</th>
                    <x-sort-th column="kode" label="Kode" />
                    <x-sort-th column="nama" label="Nama Penyalur" />
                    <x-sort-th column="kategori" label="Kategori" />
                    <x-sort-th column="pic_nama" label="PIC & WhatsApp" />
                    <th class="px-3.5 py-3 text-left">Alamat</th>
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($suppliers as $i => $s)
                    @php
                        $supPayload = [
                            'id' => $s->id,
                            'umkm_id' => $s->umkm_id ? (string) $s->umkm_id : '',
                            'umkm_label' => $s->umkm?->business_name ?? '',
                            'kode' => $s->kode,
                            'nama' => $s->nama,
                            'kategori' => $s->kategori,
                            'pic_nama' => $s->pic_nama ?? '',
                            'no_whatsapp' => $s->no_whatsapp ?? '',
                            'alamat' => $s->alamat ?? '',
                            'catatan' => $s->catatan ?? '',
                        ];
                    @endphp
                    <tr>
                        <td class="px-3 py-2.5 text-center">{{ $suppliers->firstItem() + $i }}</td>
                        <td class="px-3.5 py-2.5 font-mono font-bold">{{ $s->kode }}</td>
                        <td class="px-3.5 py-2.5">
                            <div class="font-semibold text-slate-800">{{ $s->nama }}</div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                @if($s->umkm)
                                    <a href="{{ route('umkm.index', ['q' => $s->umkm->business_name]) }}" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold hover:bg-indigo-100">
                                        🏪 UMKM Desa: {{ $s->umkm->business_name }}
                                    </a>
                                @endif
                                @if(($s->products_count ?? 0) > 0)
                                    <a href="{{ route('master.index', ['tab' => 'produk', 'supplier_id' => $s->id]) }}" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold hover:underline">
                                        {{ $s->products_count }} Barang
                                    </a>
                                @endif
                            </div>
                        </td>
                        <td class="px-3.5 py-2.5"><span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $s->kategori }}</span></td>
                        <td class="px-3.5 py-2.5">
                            <div>{{ $s->pic_nama ?: '-' }}</div>
                            @if($s->no_whatsapp)
                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $s->no_whatsapp) }}" target="_blank" class="text-[11px] text-emerald-600 hover:underline">{{ $s->no_whatsapp }}</a>
                            @endif
                        </td>
                        <td class="px-3.5 py-2.5 text-slate-500 max-w-xs">{{ $s->alamat ?: '-' }}</td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" @click="openEdit({{ \Illuminate\Support\Js::from($supPayload) }})" title="Edit Penyalur" aria-label="Edit Penyalur" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                <form action="{{ route('master.penyalur.destroy', $s) }}" method="POST" data-confirm="Hapus penyalur {{ $s->nama }}?">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Hapus Penyalur" aria-label="Hapus Penyalur" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada data penyalur.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $suppliers->links('vendor.pagination.simkopdes') }}

    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="modalOpen=false" class="bg-white rounded-2xl max-w-lg w-full p-5 max-h-[90vh] overflow-y-auto">
            <h3 class="font-bold text-sm text-[#134E5E]" x-text="editMode ? 'Edit Penyalur' : 'Tambah Penyalur'"></h3>
            <form :action="actionUrl" method="POST" class="mt-4 space-y-3">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <!-- Tautkan dari Data UMKM Desa (Select2) -->
                <div class="p-3 rounded-xl bg-teal-50/70 border border-teal-200 space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-extrabold text-[#134E5E]">Tautkan dari Data UMKM Desa (Opsional • Select2)</span>
                        <button type="button" x-show="form.umkm_id" @click="form.umkm_id=''; form.umkm_label=''" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Lepas Tautan</button>
                    </div>
                    <x-select2-wilayah
                        codeModel="form.umkm_id"
                        nameModel="form.umkm_label"
                        codeInput="umkm_id"
                        nameInput=""
                        optionsExpr="umkmOptions"
                        placeholder="-- Cari & Pilih UMKM Mitra (Opsional) --"
                        onChange="onUmkmPicked()"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Kode *</label>
                        <input type="text" name="kode" x-model="form.kode" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Kategori *</label>
                        <select name="kategori" x-model="form.kategori" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="AGRINAS">AGRINAS</option>
                            <option value="PERTAMINA_LPG">PERTAMINA_LPG</option>
                            <option value="UMKM">UMKM</option>
                            <option value="LAINNYA">LAINNYA</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Nama Penyalur *</label>
                    <input type="text" name="nama" x-model="form.nama" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Nama PIC</label>
                        <input type="text" name="pic_nama" x-model="form.pic_nama" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">No. WhatsApp</label>
                        <input type="text" name="no_whatsapp" x-model="form.no_whatsapp" placeholder="628..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Alamat</label>
                    <textarea name="alamat" x-model="form.alamat" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>

@push('scripts')
<script>
window.KDKMP_SUPPLIER_UMKMS = @js($umkmsForSupplier ?? []);

window.kdkmpMasterSupplierPage = function () {
    return {
        modalOpen: false,
        editMode: false,
        actionUrl: '{{ route('master.penyalur.store') }}',
        umkmOptions: window.KDKMP_SUPPLIER_UMKMS || [],
        form: {
            umkm_id: '',
            umkm_label: '',
            kode: '',
            nama: '',
            kategori: 'AGRINAS',
            pic_nama: '',
            no_whatsapp: '',
            alamat: '',
            catatan: '',
        },
        openAdd() {
            this.editMode = false;
            this.actionUrl = '{{ route('master.penyalur.store') }}';
            this.form = {
                umkm_id: '', umkm_label: '', kode: '', nama: '', kategori: 'AGRINAS',
                pic_nama: '', no_whatsapp: '', alamat: '', catatan: ''
            };
            this.modalOpen = true;
        },
        openEdit(s) {
            this.editMode = true;
            this.actionUrl = window.appUrl('/master/penyalur/' + s.id);
            this.form = {
                umkm_id: s.umkm_id || '',
                umkm_label: s.umkm_label || '',
                kode: s.kode || '',
                nama: s.nama || '',
                kategori: s.kategori || 'AGRINAS',
                pic_nama: s.pic_nama || '',
                no_whatsapp: s.no_whatsapp || '',
                alamat: s.alamat || '',
                catatan: s.catatan || '',
            };
            this.modalOpen = true;
        },
        onUmkmPicked() {
            if (!this.form.umkm_id) return;
            const u = this.umkmOptions.find(item => String(item.code) === String(this.form.umkm_id));
            if (!u) return;
            this.form.kategori = 'UMKM';
            this.form.nama = u.name || this.form.nama;
            if (u.owner_name) this.form.pic_nama = u.owner_name;
            if (u.whatsapp) this.form.no_whatsapp = u.whatsapp;
            if (u.alamat) this.form.alamat = u.alamat;
            if (!this.form.kode && u.suggested_kode) this.form.kode = u.suggested_kode;
        }
    };
};
</script>
@endpush

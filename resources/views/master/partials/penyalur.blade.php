<div x-data="{ modalOpen: false, editMode: false, actionUrl: '{{ route('master.penyalur.store') }}', form: { kode:'', nama:'', kategori:'AGRINAS', pic_nama:'', no_whatsapp:'', alamat:'', catatan:'' } }" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Master Penyalur / Agen</h1>
            <p class="text-xs text-slate-500">Distributor resmi (PT. Agrinas Pangan Nusantara, Agen Pertamina/LPG, UMKM mitra).</p>
        </div>
        @if(kdkmp_can('master', 'can_create'))
            <button type="button" @click="editMode=false; actionUrl='{{ route('master.penyalur.store') }}'; form={kode:'',nama:'',kategori:'AGRINAS',pic_nama:'',no_whatsapp:'',alamat:'',catatan:''}; modalOpen=true" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">+ Tambah Penyalur</button>
        @endif
    </div>

    <form method="GET" action="{{ route('master.index') }}" class="grid sm:grid-cols-3 gap-3 mb-4">
        <input type="hidden" name="tab" value="penyalur">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama, kode, atau PIC penyalur..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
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
                    <tr>
                        <td class="px-3 py-2.5 text-center">{{ $suppliers->firstItem() + $i }}</td>
                        <td class="px-3.5 py-2.5 font-mono font-bold">{{ $s->kode }}</td>
                        <td class="px-3.5 py-2.5 font-semibold text-slate-800">{{ $s->nama }}</td>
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
                                <button type="button" @click='editMode=true; actionUrl="{{ route('master.penyalur.update', $s) }}"; form=@json($s); modalOpen=true' title="Edit Penyalur" aria-label="Edit Penyalur" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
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
        <div @click.outside="modalOpen=false" class="bg-white rounded-2xl max-w-lg w-full p-5">
            <h3 class="font-bold text-sm text-[#134E5E]" x-text="editMode ? 'Edit Penyalur' : 'Tambah Penyalur'"></h3>
            <form :action="actionUrl" method="POST" class="mt-4 space-y-3">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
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
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div data-kdkmp-partial-zone="master-satuan">
<div x-data="{ modalOpen: false, editMode: false, actionUrl: '{{ route('master.satuan.store') }}', form: { kode: '', nama: '', keterangan: '', is_active: true } }" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Master Satuan</h1>
            <p class="text-xs text-slate-500">Satuan baku produk gerai (Sak, Tabung, Pcs, Botol, Dus, Kg, Liter).</p>
        </div>
        @if(kdkmp_can('master', 'can_create'))
            <button type="button" @click="editMode=false; actionUrl='{{ route('master.satuan.store') }}'; form={kode:'',nama:'',keterangan:'',is_active:true}; modalOpen=true" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">+ Tambah Satuan</button>
        @endif
    </div>

    <form method="GET" action="{{ route('master.index') }}" class="mb-4 max-w-md">
        <input type="hidden" name="tab" value="satuan">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama satuan..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-3 text-center w-12">No</th>
                    <x-sort-th column="kode" label="Kode" />
                    <x-sort-th column="nama" label="Nama Satuan" />
                    <th class="px-3.5 py-3 text-left">Keterangan</th>
                    <x-sort-th column="is_active" label="Status" />
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($unitRows as $i => $u)
                    <tr>
                        <td class="px-3 py-2.5 text-center">{{ $unitRows->firstItem() + $i }}</td>
                        <td class="px-3.5 py-2.5 font-mono font-bold">{{ $u->kode }}</td>
                        <td class="px-3.5 py-2.5 font-semibold">{{ $u->nama }}</td>
                        <td class="px-3.5 py-2.5 text-slate-500">{{ $u->keterangan ?: '-' }}</td>
                        <td class="px-3.5 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $u->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $u->is_active ? 'Aktif' : 'Non-Aktif' }}</span></td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" @click='editMode=true; actionUrl="{{ route('master.satuan.update', $u) }}"; form=@json($u); modalOpen=true' title="Edit Satuan" aria-label="Edit Satuan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                <form action="{{ route('master.satuan.destroy', $u) }}" method="POST" data-confirm="Hapus satuan {{ $u->nama }}?">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Hapus Satuan" aria-label="Hapus Satuan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-slate-400">Tidak ada data satuan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $unitRows->links('vendor.pagination.simkopdes') }}

    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="modalOpen=false" class="bg-white rounded-2xl max-w-md w-full p-5">
            <h3 class="font-bold text-sm text-[#134E5E]" x-text="editMode ? 'Edit Satuan' : 'Tambah Satuan'"></h3>
            <form :action="actionUrl" method="POST" class="mt-4 space-y-3">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                <div>
                    <label class="block text-xs font-bold mb-1">Kode *</label>
                    <input type="text" name="kode" x-model="form.kode" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Nama Satuan *</label>
                    <input type="text" name="nama" x-model="form.nama" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Keterangan</label>
                    <input type="text" name="keterangan" x-model="form.keterangan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>

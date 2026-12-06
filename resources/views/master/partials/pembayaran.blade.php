<div class="grid lg:grid-cols-2 gap-5">
    <!-- Kanal Pembayaran -->
    <div x-data="{ modalOpen: false, editMode: false, actionUrl: '{{ route('master.pembayaran.store') }}', form: { nama:'', nomor_rekening:'', atas_nama:'' } }" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
        <div class="flex items-center justify-between gap-2 mb-4">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Jenis / Kanal Pembayaran</h2>
                <p class="text-xs text-slate-500">Kanal Tunai terkunci sebagai standar cash, non-tunai bebas dikelola.</p>
            </div>
            @if(kdkmp_can('master', 'can_create'))
                <button type="button" @click="editMode=false; actionUrl='{{ route('master.pembayaran.store') }}'; form={nama:'',nomor_rekening:'',atas_nama:''}; modalOpen=true" class="px-3.5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">+ Kanal Non-Tunai</button>
            @endif
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-2.5 text-left">Nama Kanal</th>
                        <th class="px-3 py-2.5 text-left">Tipe</th>
                        <th class="px-3 py-2.5 text-left">Rekening</th>
                        <th class="px-3 py-2.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($paymentMethods as $pm)
                        <tr>
                            <td class="px-3 py-2.5 font-bold">{{ $pm->nama }}</td>
                            <td class="px-3 py-2.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $pm->tipe === 'tunai' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700' }}">
                                    {{ $pm->tipe === 'tunai' ? 'Tunai (Terkunci)' : 'Non-Tunai' }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-slate-500">{{ $pm->nomor_rekening ? "{$pm->nomor_rekening} ({$pm->atas_nama})" : '-' }}</td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                @if($pm->is_locked)
                                    <span class="text-[11px] text-slate-400" title="Terkunci">🔒</span>
                                @else
                                    <div class="inline-flex items-center gap-1">
                                        <button type="button" @click='editMode=true; actionUrl="{{ route('master.pembayaran.update', $pm) }}"; form=@json($pm); modalOpen=true' title="Edit Kanal Pembayaran" aria-label="Edit Kanal Pembayaran" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                        <form action="{{ route('master.pembayaran.destroy', $pm) }}" method="POST" data-confirm="Hapus kanal {{ $pm->nama }}?">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Hapus Kanal Pembayaran" aria-label="Hapus Kanal Pembayaran" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $paymentMethods->links('vendor.pagination.simkopdes') }}

        <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50">
            <div @click.outside="modalOpen=false" class="bg-white rounded-2xl max-w-md w-full p-5">
                <h3 class="font-bold text-sm text-[#134E5E]" x-text="editMode ? 'Edit Kanal Non-Tunai' : 'Tambah Kanal Non-Tunai'"></h3>
                <form :action="actionUrl" method="POST" class="mt-4 space-y-3">
                    @csrf
                    <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="block text-xs font-bold mb-1">Nama Kanal *</label>
                        <input type="text" name="nama" x-model="form.nama" required placeholder="QRIS Statis / Transfer BRI" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Nomor Rekening / ID Merchant</label>
                        <input type="text" name="nomor_rekening" x-model="form.nomor_rekening" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Atas Nama</label>
                        <input type="text" name="atas_nama" x-model="form.atas_nama" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Kategori Pengeluaran -->
    <div x-data="{ catModal: false }" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
        <div class="flex items-center justify-between gap-2 mb-4">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Kategori Pengeluaran Gerai</h2>
                <p class="text-xs text-slate-500">Digunakan untuk pencatatan kas keluar operasional gerai.</p>
            </div>
            @if(kdkmp_can('master', 'can_create'))
                <button type="button" @click="catModal=true" class="px-3.5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">+ Kategori</button>
            @endif
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-2.5 text-left">Nama Kategori</th>
                        <th class="px-3 py-2.5 text-left">Keterangan</th>
                        <th class="px-3 py-2.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($expenseCategories as $ec)
                        <tr>
                            <td class="px-3 py-2.5 font-semibold">{{ $ec->nama }}</td>
                            <td class="px-3 py-2.5 text-slate-500">{{ $ec->keterangan ?: '-' }}</td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <form action="{{ route('master.kategori-pengeluaran.destroy', $ec) }}" method="POST" data-confirm="Hapus kategori {{ $ec->nama }}?">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Hapus Kategori" aria-label="Hapus Kategori" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $expenseCategories->links('vendor.pagination.simkopdes') }}

        <div x-show="catModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50">
            <div @click.outside="catModal=false" class="bg-white rounded-2xl max-w-md w-full p-5">
                <h3 class="font-bold text-sm text-[#134E5E]">Tambah Kategori Pengeluaran</h3>
                <form action="{{ route('master.kategori-pengeluaran.store') }}" method="POST" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold mb-1">Nama Kategori *</label>
                        <input type="text" name="nama" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Keterangan</label>
                        <input type="text" name="keterangan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="catModal=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

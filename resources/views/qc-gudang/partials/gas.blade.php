<div class="space-y-5">
    <!-- Kartu Saldo Tabung Multi-Ukuran -->
    <div class="grid sm:grid-cols-3 gap-4">
        @foreach($gasBalances as $gb)
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-extrabold text-[#134E5E]">Tabung LPG {{ $gb->ukuran_gas }}</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-xs font-bold">Total: {{ $gb->total_aset }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2 mt-3 text-center text-xs">
                    <div class="p-2 rounded-xl bg-emerald-50 text-emerald-800">
                        <div class="text-lg font-black">{{ $gb->isi_layak_jual }}</div>
                        <div class="text-[10px]">Isi Layak</div>
                    </div>
                    <div class="p-2 rounded-xl bg-sky-50 text-sky-800">
                        <div class="text-lg font-black">{{ $gb->kosong_layak_tukar }}</div>
                        <div class="text-[10px]">Kosong</div>
                    </div>
                    <div class="p-2 rounded-xl bg-rose-50 text-rose-800">
                        <div class="text-lg font-black">{{ $gb->tabung_rusak }}</div>
                        <div class="text-[10px]">Rusak</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-2 gap-5">
        <!-- Form Pengambilan Tabung Kosong oleh Agen -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <h2 class="text-base font-extrabold text-[#134E5E] mb-3">Pengambilan Tabung Kosong oleh Agen</h2>
            <form action="{{ route('qc.gas.opname') }}" method="POST" class="space-y-3">
                @csrf
                <input type="hidden" name="tipe_aktivitas" value="pengambilan_agen">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Ukuran Tabung *</label>
                        <select name="ukuran_gas" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            @foreach($gasBalances as $gb)<option value="{{ $gb->ukuran_gas }}">{{ $gb->ukuran_gas }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Qty Tabung Kosong Diambil *</label>
                        <input type="number" min="1" name="qty_ambil_kosong" value="1" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Agen Penyalur *</label>
                    <select name="supplier_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Catatan</label>
                    <input type="text" name="catatan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <x-photo-uploader name="photos" :max-files="5" label="Foto Bukti Pengambilan Agen (Maks. 5)" />
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Catat Pengambilan Agen</button>
            </form>
        </div>

        <!-- Form SO Fisik Tabung Gas -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <h2 class="text-base font-extrabold text-[#134E5E] mb-3">Stock Opname (SO) Fisik Tabung Gas</h2>
            <form action="{{ route('qc.gas.opname') }}" method="POST" class="space-y-3" data-confirm="Sesuaikan saldo fisik tabung gas sesuai hasil SO?">
                @csrf
                <input type="hidden" name="tipe_aktivitas" value="stock_opname">
                <div>
                    <label class="block text-xs font-bold mb-1">Ukuran Tabung *</label>
                    <select name="ukuran_gas" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        @foreach($gasBalances as $gb)<option value="{{ $gb->ukuran_gas }}">{{ $gb->ukuran_gas }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div><label class="block text-[11px] font-bold mb-1">Isi Layak Jual</label><input type="number" min="0" name="isi_layak_jual" value="0" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div><label class="block text-[11px] font-bold mb-1">Kosong Layak</label><input type="number" min="0" name="kosong_layak_tukar" value="0" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div><label class="block text-[11px] font-bold mb-1">Tabung Rusak</label><input type="number" min="0" name="tabung_rusak" value="0" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Keterangan SO</label>
                    <input type="text" name="catatan" placeholder="Hasil cek fisik harian" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <x-photo-uploader name="photos" :max-files="5" label="Foto Bukti SO Fisik (Opsional)" />
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#16A34A] text-white text-xs font-bold">Simpan Hasil SO Fisik</button>
            </form>
        </div>
    </div>

    <!-- Riwayat Sirkulasi Gas -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
        <h3 class="text-sm font-extrabold text-slate-800 mb-3">Log Sirkulasi Tabung Gas</h3>
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-left">Tanggal</th><th class="px-3 py-2.5 text-left">Ukuran</th><th class="px-3 py-2.5 text-left">Aktivitas</th><th class="px-3 py-2.5 text-center">Δ Isi / Kosong / Rusak</th><th class="px-3 py-2.5 text-left">Catatan & Petugas</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($gasLogs as $gl)
                        <tr>
                            <td class="px-3 py-2">{{ format_tanggal_id($gl->tanggal, true) }}</td>
                            <td class="px-3 py-2 font-bold">{{ $gl->ukuran_gas }}</td>
                            <td class="px-3 py-2 uppercase text-[10px] font-bold">{{ str_replace('_', ' ', $gl->tipe_aktivitas) }}</td>
                            <td class="px-3 py-2 text-center font-mono">{{ $gl->qty_isi_delta }} / {{ $gl->qty_kosong_delta }} / {{ $gl->qty_rusak_delta }}</td>
                            <td class="px-3 py-2">{{ $gl->catatan }} <span class="text-slate-400">({{ $gl->creator?->name }})</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Belum ada log sirkulasi tabung gas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $gasLogs->links('vendor.pagination.simkopdes') }}
    </div>
</div>

<div class="space-y-5">
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
        <h1 class="text-lg font-extrabold text-slate-800">Antrean Pemeriksaan Fisik (QC Droping STB)</h1>
        <p class="text-xs text-slate-500 mt-1">Barang baik otomatis menambah <code>stok_gudang</code> (+ batch kedaluwarsa & saldo gas), barang rusak otomatis masuk antrean Retur.</p>

        <div class="mt-4 space-y-4">
            @forelse($pendingStbs as $stb)
                <form action="{{ route('qc.submit', $stb) }}" method="POST" class="p-4 rounded-2xl border border-amber-200 bg-amber-50/30 space-y-3">
                    @csrf
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="font-mono font-extrabold text-sm text-[#134E5E]">{{ $stb->no_stb }}</span>
                            <span class="text-xs text-slate-600 ml-2">{{ $stb->supplier?->nama }} &bull; {{ format_tanggal_id($stb->tanggal_terima, true) }}</span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Menunggu QC</span>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="p-2.5 text-left">Produk</th>
                                    <th class="p-2.5 text-center">Qty STB</th>
                                    <th class="p-2.5 text-center w-24">Baik</th>
                                    <th class="p-2.5 text-center w-24">Rusak</th>
                                    <th class="p-2.5 text-left w-32">Kode Batch</th>
                                    <th class="p-2.5 text-left w-36">Expired Date</th>
                                    <th class="p-2.5 text-left">Catatan Kerusakan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($stb->items as $it)
                                    <tr>
                                        <td class="p-2.5 font-semibold">{{ $it->product?->nama }} @if($it->kondisi_gas)<span class="text-sky-700">({{ $it->kondisi_gas }})</span>@endif</td>
                                        <td class="p-2.5 text-center font-bold">{{ rtrim(rtrim(number_format($it->qty_diterima, 2, ',', '.'), '0'), ',') }} {{ $it->product?->unit?->nama }}</td>
                                        <td class="p-2.5"><input type="number" step="0.01" min="0" name="items[{{ $it->id }}][qty_baik]" value="{{ $it->qty_diterima }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 text-center"></td>
                                        <td class="p-2.5"><input type="number" step="0.01" min="0" name="items[{{ $it->id }}][qty_rusak]" value="0" class="w-full rounded-lg border border-slate-300 px-2 py-1 text-center"></td>
                                        <td class="p-2.5"><input type="text" name="items[{{ $it->id }}][kode_batch]" value="{{ $it->kode_batch }}" placeholder="Auto BCH-..." class="w-full rounded-lg border border-slate-300 px-2 py-1 font-mono uppercase"></td>
                                        <td class="p-2.5">
                                            @if($it->product?->tanpa_kadaluarsa)
                                                <span class="inline-block px-2 py-1 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold">∞ Tanpa Expired</span>
                                            @else
                                                <input type="date" name="items[{{ $it->id }}][expired_date]" value="{{ $it->expired_date?->format('Y-m-d') }}" class="w-full rounded-lg border border-slate-300 px-2 py-1">
                                            @endif
                                        </td>
                                        <td class="p-2.5"><input type="text" name="items[{{ $it->id }}][alasan_rusak]" placeholder="Opsional" class="w-full rounded-lg border border-slate-300 px-2 py-1"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3 items-start">
                        <div>
                            <label class="block text-xs font-bold mb-1">Catatan QC</label>
                            <input type="text" name="catatan" placeholder="Hasil pemeriksaan fisik..." class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                        <x-photo-uploader name="photos" :max-files="5" label="Foto Dokumentasi QC (Maks. 5)" />
                    </div>

                    <div class="text-right">
                        <button type="submit" class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold">✓ Selesaikan QC & Masukkan Stok</button>
                    </div>
                </form>
            @empty
                <div class="p-8 text-center text-xs text-slate-400 border border-dashed rounded-2xl">Semua STB sudah melewati pemeriksaan QC.</div>
            @endforelse
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
        <h2 class="text-base font-extrabold text-slate-800 mb-3">Riwayat QC Droping Selesai</h2>
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead><tr><th class="px-3 py-2.5 text-left">Waktu QC</th><th class="px-3 py-2.5 text-left">No. STB & Penyalur</th><th class="px-3 py-2.5 text-left">Petugas QC</th><th class="px-3 py-2.5 text-left">Catatan</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($inspections as $ins)
                        <tr>
                            <td class="px-3 py-2.5">{{ format_tanggal_id($ins->inspected_at, true) }}</td>
                            <td class="px-3 py-2.5 font-bold">{{ $ins->stb?->no_stb }} <span class="font-normal text-slate-500">({{ $ins->stb?->supplier?->nama }})</span></td>
                            <td class="px-3 py-2.5">{{ $ins->inspector?->name }}</td>
                            <td class="px-3 py-2.5 text-slate-600">{{ $ins->catatan ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-slate-400">Belum ada riwayat QC.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $inspections->links('vendor.pagination.simkopdes') }}
    </div>
</div>

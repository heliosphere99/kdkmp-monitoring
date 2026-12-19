<div
    data-kdkmp-partial-zone="qc-gudang-retur"
    x-data="{
        returModal: false,
        waOpen: false,
        waTemplates: @js($waReturTemplates->map(fn($t) => ['id'=>$t->id, 'nama'=>$t->nama, 'isi'=>$t->isi_template])),
        selectedTpl: '{{ $waReturTemplates->first()?->id ?? '' }}',
        waData: {},
        waPreview: '',
        waPhone: '',
        openWa(data) {
            this.waData = data;
            this.waPhone = (data.supplier_wa || '').replace(/[^0-9]/g, '');
            this.renderWa();
            this.waOpen = true;
        },
        renderWa() {
            const tpl = this.waTemplates.find(t => String(t.id) === String(this.selectedTpl)) || this.waTemplates[0];
            if (!tpl) { this.waPreview = ''; return; }
            let txt = tpl.isi;
            Object.entries({
                '{NAMA_KDKMP}': @js(kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan')),
                '{ALAMAT_KDKMP}': @js(kdkmp_alamat_lengkap() ?: kdkmp_setting('alamat_gerai', '-')),
                '{TELEPON_WA}': @js(kdkmp_setting('telepon_wa', '-')),
                '{NO_RETUR}': this.waData.no_retur || '-',
                '{TANGGAL}': this.waData.tanggal || '-',
                '{PENYALUR}': this.waData.penyalur || '-',
                '{NO_DO}': this.waData.no_do || '-',
                '{DAFTAR_BARANG}': this.waData.daftar_barang || '-',
                '{ALASAN_RETUR}': this.waData.alasan || '-',
                '{JUMLAH_FOTO}': String(this.waData.jumlah_foto || 0),
                '{NAMA_APLIKASI}': @js(kdkmp_setting('app_name', config('app.name', 'KDKMP Monitoring'))),
                '{VERSI_APLIKASI}': @js('v'.kdkmp_app_version()),
                '{APLIKASI_BRANDING}': @js(kdkmp_app_branding()),
            }).forEach(([k, v]) => { txt = txt.split(k).join(v); });
            this.waPreview = txt;
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Manajemen Retur Barang</h1>
            <p class="text-xs text-slate-500">Antrean retur otomatis dari QC Droping & input retur mandiri + klaim WA + Berita Acara PDF A4.</p>
        </div>
        <button type="button" @click="returModal=true" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">+ Input Retur Mandiri</button>
    </div>

    <form method="GET" action="{{ route('qc.index') }}" class="grid sm:grid-cols-3 gap-3 mb-4">
        <input type="hidden" name="tab" value="retur">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari No. Retur atau alasan..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
        <select name="status" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <option value="">Semua Status</option>
            <option value="menunggu" @selected(request('status') === 'menunggu')>Menunggu</option>
            <option value="selesai" @selected(request('status') === 'selesai')>Selesai</option>
        </select>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <x-sort-th column="no_retur" label="No. Retur" />
                    <x-sort-th column="tanggal_retur" label="Tanggal" />
                    <th class="px-3 py-3 text-left">Penyalur & Produk</th>
                    <x-sort-th column="qty" label="Qty" />
                    <th class="px-3 py-3 text-left">Alasan</th>
                    <x-sort-th column="status" label="Status" />
                    <th class="px-3 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($returns as $r)
                    @php
                        $waPayload = [
                            'no_retur' => $r->no_retur,
                            'tanggal' => format_tanggal_id($r->tanggal_retur),
                            'penyalur' => $r->supplier?->nama ?? '-',
                            'supplier_wa' => $r->supplier?->no_whatsapp ?? '',
                            'no_do' => $r->stb?->no_do ?: '-',
                            'daftar_barang' => "• {$r->product?->nama}: {$r->qty} {$r->product?->unit?->nama}",
                            'alasan' => $r->alasan,
                            'jumlah_foto' => count($r->photos ?? []),
                        ];
                    @endphp
                    <tr>
                        <td class="px-3 py-2.5 font-mono font-bold text-[#134E5E]">{{ $r->no_retur }}</td>
                        <td class="px-3 py-2.5">{{ format_tanggal_id($r->tanggal_retur, true) }}</td>
                        <td class="px-3 py-2.5"><div class="font-bold">{{ $r->product?->nama }}</div><div class="text-[11px] text-slate-500">{{ $r->supplier?->nama }}</div></td>
                        <td class="px-3 py-2.5 font-bold">{{ rtrim(rtrim(number_format($r->qty, 2, ',', '.'), '0'), ',') }} {{ $r->product?->unit?->nama }}</td>
                        <td class="px-3 py-2.5 max-w-xs">{{ $r->alasan }}</td>
                        <td class="px-3 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $r->status === 'selesai' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                {{ strtoupper($r->status) }} {{ $r->jenis_penyelesaian ? "({$r->jenis_penyelesaian})" : '' }}
                            </span>
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center justify-center gap-1">
                                <button type="button" @click='openWa(@json($waPayload))' title="Kirim Info Retur via WA" aria-label="Kirim Info Retur via WA" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white transition cursor-pointer"><x-action-icon name="wa" /></button>
                                <a href="{{ route('qc.retur.pdf', $r) }}" target="_blank" title="Cetak Berita Acara PDF" aria-label="Cetak Berita Acara PDF" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition"><x-action-icon name="pdf" /></a>
                                @if($r->status !== 'selesai')
                                    <form action="{{ route('qc.retur.resolve', $r) }}" method="POST" class="inline-flex items-center gap-1" data-confirm="Selesaikan retur {{ $r->no_retur }}?">
                                        @csrf
                                        <select name="jenis_penyelesaian" class="rounded-lg border border-slate-300 text-[10px] px-1.5 py-1">
                                            <option value="Ganti Barang Baru">Ganti Barang Baru</option>
                                            <option value="Potong Tagihan">Potong Tagihan</option>
                                        </select>
                                        <button type="submit" title="Selesaikan Retur" aria-label="Selesaikan Retur" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white transition cursor-pointer"><x-action-icon name="check" /></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-slate-400">Tidak ada data retur barang.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $returns->links('vendor.pagination.simkopdes') }}

    <!-- Modal Input Retur Mandiri -->
    <div x-show="returModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="returModal=false" class="bg-white rounded-3xl max-w-xl w-full p-6">
            <h3 class="font-extrabold text-base text-[#134E5E] mb-4">Input Retur Barang Mandiri</h3>
            <form action="{{ route('qc.retur.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold mb-1">Penyalur / Agen *</label>
                    <select name="supplier_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Produk *</label>
                        <select name="product_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            @foreach($allProducts as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Qty Retur *</label>
                        <input type="number" step="0.01" min="0.01" name="qty" value="1" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Alasan Kerusakan / Retur *</label>
                    <textarea name="alasan" rows="2" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                </div>
                <x-photo-uploader name="photos" :max-files="5" label="Foto Bukti Kerusakan (Maks. 5)" />
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="returModal=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Retur</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal WA Klaim Retur -->
    <div x-show="waOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="waOpen=false" class="bg-white rounded-3xl max-w-lg w-full p-6 space-y-3">
            <h3 class="font-extrabold text-base text-[#134E5E]">Resume WA Klaim Retur</h3>
            <textarea x-model="waPreview" rows="8" class="w-full rounded-xl border border-emerald-200 bg-emerald-50/40 p-3 text-xs"></textarea>
            <div class="flex justify-end gap-2">
                <button type="button" @click="waOpen=false" class="px-3 py-2 rounded-xl border text-xs">Tutup</button>
                <button type="button" @click="navigator.clipboard.writeText(waPreview); window.showToast('success','Disalin!')" class="px-4 py-2 rounded-xl border text-xs font-bold">Salin</button>
                <button type="button" @click="window.open((waPhone ? 'https://wa.me/' + waPhone : 'https://wa.me/') + '?text=' + encodeURIComponent(waPreview), '_blank')" class="px-4 py-2 rounded-xl bg-[#16A34A] text-white text-xs font-bold">Kirim WA</button>
            </div>
        </div>
    </div>
</div>

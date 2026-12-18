<div
    x-data="aiPosProductScanModal(
        @js($activeProductCategories ?? \App\Models\Product::categoryNames(true)),
        @js(($units ?? collect())->map(fn($u) => ['id' => $u->id, 'kode' => $u->kode, 'nama' => $u->nama])->values()->all())
    )"
    x-on:open-ai-product-scan.window="openModal()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[75] flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs overflow-y-auto"
>
    <div @click.outside="closeModal()" class="bg-white w-full max-w-6xl rounded-3xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[93vh]">
        <!-- Header -->
        <div class="px-5 py-4 bg-gradient-to-r from-[#134E5E] to-[#1D6A7B] text-white flex items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm sm:text-base font-extrabold">📸 Scan Foto Daftar Barang POS Agrinas (Gemini AI)</h2>
                    <span class="px-2 py-0.5 rounded-full bg-white/15 border border-white/25 text-[10px] font-mono font-bold text-amber-200">{{ kdkmp_ai_model() }}</span>
                </div>
                <p class="text-[11px] text-teal-100 mt-0.5">Unggah 1 atau beberapa foto layar tablet POS Agrinas → pratinjau &amp; edit kolom → simpan ke Master Produk (stok awal selalu 0).</p>
            </div>
            <button type="button" @click="closeModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-white text-sm font-bold cursor-pointer">✕</button>
        </div>

        <div class="p-5 overflow-y-auto flex-1 space-y-4 text-xs">
            <!-- Callout Aturan Keras Stok & Penghapusan Foto -->
            <div class="rounded-2xl border border-amber-300 bg-amber-50/90 p-3.5 text-amber-950 text-[11px] space-y-1">
                <div class="font-extrabold text-amber-900">Aturan Pemindaian POS Agrinas:</div>
                <ul class="list-disc pl-4 space-y-0.5">
                    <li><strong>Pemetaan Kolom Otomatis:</strong> <code>ID Inventory</code> &rarr; <strong>SKU / Kode Produk</strong>, <code>Nomor SKU</code> &rarr; <strong>Barcode Pabrik</strong>, plus <code>Nama Barang</code>, <code>Satuan</code>, <code>Harga Jual</code>, kategori, &amp; status Subsidi / PPN.</li>
                    <li><strong>Aturan Keras Stok:</strong> Angka stok pada foto <strong>tidak pernah diimpor</strong>. Produk baru wajib dimulai dengan <strong>Stok 0</strong> (stok masuk lewat STB/QC).</li>
                    <li><strong>Privasi Disk:</strong> Foto dikompres ringan (&le; 1 MB) lalu <strong>langsung dihapus permanen dari server</strong> segera setelah dibaca AI.</li>
                </ul>
            </div>

            <template x-if="errorMsg">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold" x-text="errorMsg"></div>
            </template>

            <!-- Tahap 1: Upload Foto -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <div class="font-extrabold text-slate-800">1. Pilih 1 atau Beberapa Foto Layar Daftar Barang POS (Maks. 10 Foto)</div>
                        <div class="text-[11px] text-slate-500">Format JPG / PNG / WEBP. Pastikan angka ID Inventory, SKU, Nama &amp; Harga terbaca jelas.</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <label class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:border-[#134E5E] text-slate-700 font-bold cursor-pointer">
                            📁 Pilih Foto POS
                            <input type="file" x-ref="fileInput" multiple accept="image/*" @change="onFilesChanged($event)" class="hidden">
                        </label>
                        <button
                            type="button"
                            @click="runScan()"
                            :disabled="scanning || files.length === 0"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-50 text-white font-bold shadow-xs cursor-pointer transition"
                        >
                            <span x-show="!scanning">✨ Analisis Foto dengan Gemini AI</span>
                            <span x-show="scanning" x-cloak>⏳ Memindai &amp; Mencocokkan DB...</span>
                        </button>
                    </div>
                </div>

                <div x-show="previews.length > 0" class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 gap-2.5">
                    <template x-for="(pv, idx) in previews" :key="pv.id">
                        <div class="relative rounded-xl border border-slate-200 bg-white p-1.5 space-y-1">
                            <img :src="pv.url" class="w-full h-20 object-cover rounded-lg">
                            <div class="text-[10px] truncate text-slate-600 px-0.5" x-text="pv.name"></div>
                            <button type="button" @click="removeFile(idx)" class="absolute -top-1.5 -right-1.5 w-5 h-5 rounded-full bg-rose-600 text-white text-[10px] font-bold cursor-pointer">✕</button>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Tahap 2: Tabel Pratinjau Interaktif & Pencocokan DB -->
            <template x-if="items.length > 0">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold">
                            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-800">Total: <span x-text="items.length"></span></span>
                            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800">Baru (Stok 0): <span x-text="countByAction('create')"></span></span>
                            <span class="px-2.5 py-1 rounded-full bg-sky-100 text-sky-800">Update Harga/Info: <span x-text="countByAction('update')"></span></span>
                            <span class="px-2.5 py-1 rounded-full bg-slate-200 text-slate-600">Lewati: <span x-text="countByAction('skip')"></span></span>
                        </div>
                        <div x-show="scanMeta" class="text-[11px] text-slate-500 font-medium" x-text="scanMeta"></div>
                    </div>

                    <div class="overflow-x-auto rounded-2xl border border-slate-200">
                        <table class="w-full text-[11px] simkop-table">
                            <thead>
                                <tr>
                                    <th class="px-2.5 py-2.5 text-center w-8">No</th>
                                    <th class="px-2.5 py-2.5 text-left min-w-[140px]">Status DB &amp; Aksi</th>
                                    <th class="px-2.5 py-2.5 text-left min-w-[110px]">SKU / Kode Produk *<br><span class="font-normal text-[10px] opacity-80">(ID Inventory)</span></th>
                                    <th class="px-2.5 py-2.5 text-left min-w-[115px]">Barcode Pabrik<br><span class="font-normal text-[10px] opacity-80">(Nomor SKU)</span></th>
                                    <th class="px-2.5 py-2.5 text-left min-w-[170px]">Nama Produk *</th>
                                    <th class="px-2.5 py-2.5 text-left min-w-[135px]">Kategori</th>
                                    <th class="px-2.5 py-2.5 text-center min-w-[110px]">Subsidi &amp; Pajak</th>
                                    <th class="px-2.5 py-2.5 text-left min-w-[85px]">Satuan</th>
                                    <th class="px-2.5 py-2.5 text-right min-w-[110px]">Harga Jual (Rp)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(row, rIdx) in items" :key="rIdx">
                                    <tr :class="row.action === 'skip' ? 'bg-slate-50/70 opacity-60' : ''">
                                        <td class="px-2.5 py-2 text-center font-bold" x-text="rIdx + 1"></td>
                                        <td class="px-2.5 py-2 space-y-1">
                                            <template x-if="row.match_status === 'existing' && row.matched_product">
                                                <div class="space-y-1">
                                                    <span class="inline-block px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 text-[10px] font-bold">Ada di DB</span>
                                                    <div class="text-[10px] text-slate-600">
                                                        Harga lama: <strong x-text="'Rp ' + Number(row.matched_product.harga_jual || 0).toLocaleString('id-ID')"></strong>
                                                        &rarr; Baru: <strong class="text-[#134E5E]" x-text="'Rp ' + Number(row.harga_jual || 0).toLocaleString('id-ID')"></strong>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="row.match_status !== 'existing'">
                                                <span class="inline-block px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">Baru (Stok 0)</span>
                                            </template>

                                            <select x-model="row.action" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1 text-[11px] font-bold">
                                                <option value="create" x-show="row.match_status !== 'existing'">Tambah Baru</option>
                                                <option value="update" x-show="row.match_status === 'existing'">Update Harga/Info</option>
                                                <option value="skip">Lewati</option>
                                            </select>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="text" x-model="row.sku" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 font-mono uppercase">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="text" x-model="row.barcode" placeholder="Auto QR" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 font-mono">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="text" x-model="row.nama" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 font-semibold">
                                        </td>
                                        <td class="px-2 py-2">
                                            <select x-model="row.kategori" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5">
                                                <template x-for="cat in categories" :key="cat">
                                                    <option :value="cat" :selected="cat === row.kategori" x-text="cat"></option>
                                                </template>
                                            </select>
                                        </td>
                                        <td class="px-2 py-2 space-y-1">
                                            <label class="flex items-center gap-1.5 cursor-pointer font-semibold text-emerald-800">
                                                <input type="checkbox" x-model="row.is_subsidi" class="rounded border-slate-300 text-emerald-600">
                                                <span>Subsidi</span>
                                            </label>
                                            <label class="flex items-center gap-1.5 cursor-pointer font-semibold" :class="row.is_ppn ? 'text-amber-700' : 'text-slate-600'">
                                                <input type="checkbox" x-model="row.is_ppn" class="rounded border-slate-300 text-amber-600">
                                                <span x-text="row.is_ppn ? 'PPN' : 'NON PPN'"></span>
                                            </label>
                                        </td>
                                        <td class="px-2 py-2 space-y-1">
                                            <select x-model="row.satuan" @change="row.satuan_unmatched = false; row.satuan_warning = ''" class="w-full rounded-lg border bg-white px-2 py-1.5 font-mono font-bold" :class="row.satuan_unmatched ? 'border-amber-400 bg-amber-50/70' : 'border-slate-300'">
                                                <template x-for="u in units" :key="u.kode">
                                                    <option :value="u.kode" :selected="u.kode === row.satuan" x-text="u.kode + ' — ' + u.nama"></option>
                                                </template>
                                            </select>
                                            <template x-if="row.satuan_unmatched && row.satuan_warning">
                                                <div class="text-[10px] text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-1.5 py-0.5 leading-tight font-medium" x-text="row.satuan_warning"></div>
                                            </template>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" min="0" step="1" x-model.number="row.harga_jual" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-right font-bold">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>

        <!-- Footer -->
        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer">
                Tutup
            </button>
            <button
                type="button"
                x-show="items.length > 0"
                @click="commitSave()"
                :disabled="committing || (countByAction('create') + countByAction('update')) === 0"
                class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 text-white text-xs font-bold shadow-xs cursor-pointer transition"
            >
                <span x-show="!committing">💾 Konfirmasi &amp; Simpan ke Master Produk</span>
                <span x-show="committing" x-cloak>Menyimpan ke Database...</span>
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
function aiPosProductScanModal(initialCategories, initialUnits) {
    return {
        open: false,
        categories: Array.isArray(initialCategories) ? initialCategories : [],
        units: Array.isArray(initialUnits) ? initialUnits : [],
        files: [],
        previews: [],
        items: [],
        scanning: false,
        committing: false,
        errorMsg: '',
        scanMeta: '',

        openModal() {
            this.errorMsg = '';
            this.open = true;
        },
        closeModal() {
            this.open = false;
        },
        onFilesChanged(e) {
            const picked = Array.from(e.target.files || []).slice(0, 10);
            this.files = picked;
            this.previews = picked.map((f, i) => ({
                id: i + '-' + f.name + '-' + f.size,
                name: f.name,
                url: URL.createObjectURL(f),
            }));
            this.errorMsg = '';
        },
        removeFile(idx) {
            this.files.splice(idx, 1);
            this.previews.splice(idx, 1);
        },
        countByAction(act) {
            return this.items.filter(i => i.action === act).length;
        },
        csrf() {
            return document.querySelector('meta[name=csrf-token]')?.content || '';
        },
        async runScan() {
            if (this.scanning || this.files.length === 0) return;
            this.scanning = true;
            this.errorMsg = '';
            try {
                const fd = new FormData();
                this.files.forEach(f => fd.append('photos[]', f));
                const res = await fetch('{{ route('master.produk.scan-ai') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrf(), 'Accept': 'application/json' },
                    body: fd,
                });
                const json = await res.json();
                if (res.status === 429 && json.quota_exhausted) {
                    this.closeModal();
                    window.showGeminiQuotaExhaustedModal?.(json.exhausted_until_iso, json.message, json.reset_time_wib);
                    return;
                }
                if (!res.ok || !json.ok) {
                    this.errorMsg = json.message || 'Gagal menganalisis foto dengan AI.';
                    return;
                }
                const d = json.data || {};
                if (Array.isArray(d.categories) && d.categories.length > 0) {
                    this.categories = d.categories;
                }
                if (Array.isArray(d.units) && d.units.length > 0) {
                    this.units = d.units;
                }
                this.items = (d.items || []).map(it => ({
                    ...it,
                    matched_product_id: it.matched_product?.id || null,
                }));
                this.scanMeta = `Model: ${d.model || '-'} • ${d.latency_ms || 0} ms • ${d.temp_files_cleaned || 0} file sementara terhapus`;
                window.showToast?.('success', json.message);
            } catch (e) {
                this.errorMsg = 'Terjadi gangguan jaringan saat menghubungi server AI.';
            } finally {
                this.scanning = false;
            }
        },
        async commitSave() {
            if (this.committing) return;
            this.committing = true;
            this.errorMsg = '';
            try {
                const res = await fetch('{{ route('master.produk.scan-ai.commit') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ items: this.items }),
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.errorMsg = json.message || 'Gagal menyimpan data produk ke database.';
                    return;
                }
                if (typeof window.kdkmpRefreshPartialZone === 'function' && document.querySelector('[data-kdkmp-partial-zone="master-produk"]')) {
                    this.closeModal();
                    this.items = [];
                    this.files = [];
                    this.previews = [];
                    await window.kdkmpRefreshPartialZone('master-produk', json.message || 'Produk hasil scan AI berhasil disimpan.');
                } else {
                    window.location.href = json.redirect || '{{ route('master.index', ['tab' => 'produk']) }}';
                }
            } catch (e) {
                this.errorMsg = 'Terjadi gangguan saat menyimpan data ke database.';
            } finally {
                this.committing = false;
            }
        },
    };
}
</script>
@endpush

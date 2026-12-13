<div
    x-data="stbExcelImportModal()"
    @open-stb-excel-import.window="openModal()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[75] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto">
    <div @click.outside="closeModal()" class="bg-white rounded-3xl shadow-2xl max-w-5xl w-full p-6 my-8 max-h-[92vh] overflow-y-auto border border-slate-200">
        <!-- Header Modal -->
        <div class="flex items-start justify-between gap-3 pb-3.5 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-[#134E5E] flex items-center gap-2">
                    <span>📤 Import Excel Surat Terima Barang (STB)</span>
                    <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[10px] font-bold">
                        Tahap <span x-text="step"></span> / 3
                    </span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Unggah file <span class="font-mono font-semibold">.xlsx</span> sesuai template, tinjau konversi kemasan &amp; kuantitas POS, lalu masukkan ke antrean <strong>QC Droping</strong> dengan audit <span class="font-mono font-semibold">log.txt</span>.
                </p>
            </div>
            <button type="button" @click="closeModal()" class="text-slate-400 hover:text-slate-700 font-bold text-base px-1 cursor-pointer">✕</button>
        </div>

        <!-- Alert Error -->
        <div x-show="errorMessage" x-cloak class="mt-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium flex items-start gap-2">
            <span class="shrink-0">⚠️</span>
            <div x-text="errorMessage"></div>
        </div>

        <!-- STEP 1: Upload & Mode -->
        <div x-show="step === 1" class="mt-4 space-y-4">
            <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-3.5 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-0.5">
                    <div class="font-bold">Belum punya template atau butuh panduan konversi?</div>
                    <div class="text-[11px] text-amber-800">Baris dengan <strong>No. STB</strong> sama digabung ke 1 dokumen STB. Kolom <strong>Konversi Kemasan</strong> otomatis menghitung <strong>Qty POS (Terkecil)</strong> dan mencetak satuan besar di PDF STB.</div>
                </div>
                <a :href="templateUrl" class="px-3.5 py-2 rounded-xl bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 text-xs font-bold shadow-2xs shrink-0">
                    📥 Download Template STB (.xlsx)
                </a>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-2">1. Penanganan Duplikat No. STB</label>
                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="flex items-start gap-2.5 p-3 rounded-2xl border cursor-pointer transition"
                        :class="mode === 'skip_existing' ? 'border-[#134E5E] bg-teal-50/60' : 'border-slate-200 hover:border-slate-300'">
                        <input type="radio" x-model="mode" value="skip_existing" class="mt-0.5 accent-[#134E5E]">
                        <div class="text-xs">
                            <div class="font-bold text-slate-800">Tolak jika No. STB sudah terdaftar</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Menjaga tidak ada impor ganda. Jika kolom No. STB dikosongkan, sistem tetap membuatkan No. STB otomatis.</div>
                        </div>
                    </label>
                    <label class="flex items-start gap-2.5 p-3 rounded-2xl border cursor-pointer transition"
                        :class="mode === 'auto_number' ? 'border-[#134E5E] bg-teal-50/60' : 'border-slate-200 hover:border-slate-300'">
                        <input type="radio" x-model="mode" value="auto_number" class="mt-0.5 accent-[#134E5E]">
                        <div class="text-xs">
                            <div class="font-bold text-slate-800">Auto-Generate No. STB baru jika duplikat</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Jika No. STB sudah pernah dipakai, sistem otomatis menerbitkan No. STB baru yang unik.</div>
                        </div>
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-2">2. Pilih File Excel STB (<span class="font-mono">.xlsx</span> / <span class="font-mono">.xls</span>, maks. 5 MB)</label>
                <label class="flex flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 hover:border-[#134E5E] bg-slate-50/70 p-6 text-center cursor-pointer transition">
                    <span class="text-2xl mb-1.5">📊</span>
                    <span class="text-xs font-bold text-slate-700" x-text="selectedFileName || 'Klik untuk memilih file Excel STB dari komputer Anda'"></span>
                    <span class="text-[11px] text-slate-400 mt-1">Pastikan Penyalur (Nama/Kode) &amp; SKU/Barcode Produk sesuai Master Data agar langsung terhubung ke POS.</span>
                    <input type="file" x-ref="fileInput" accept=".xlsx,.xls" @change="onFileChange($event)" class="hidden">
                </label>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-100">
                <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                <button type="button" @click="runPreview()" :disabled="loading || !selectedFile"
                    class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                    <span x-show="!loading">🔍 Upload &amp; Preview Validasi</span>
                    <span x-show="loading" x-cloak>⏳ Memvalidasi File Excel...</span>
                </button>
            </div>
        </div>

        <!-- STEP 2: Preview & Validasi Interaktif -->
        <div x-show="step === 2" x-cloak class="mt-4 space-y-4">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] text-slate-500">Total Baris Item</div>
                    <div class="text-lg font-extrabold text-slate-800" x-text="previewData?.summary?.total ?? 0"></div>
                </div>
                <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200">
                    <div class="text-[11px] text-emerald-700 font-semibold">Baris Valid</div>
                    <div class="text-lg font-extrabold text-emerald-700" x-text="previewData?.summary?.valid ?? 0"></div>
                </div>
                <div class="p-3 rounded-2xl bg-sky-50 border border-sky-200">
                    <div class="text-[11px] text-sky-700 font-semibold">Dokumen STB Terbentuk</div>
                    <div class="text-lg font-extrabold text-sky-700" x-text="previewData?.summary?.stb_count ?? 0"></div>
                </div>
                <div class="p-3 rounded-2xl bg-rose-50 border border-rose-200">
                    <div class="text-[11px] text-rose-700 font-semibold">Error / Tidak Valid</div>
                    <div class="text-lg font-extrabold text-rose-700" x-text="previewData?.summary?.error ?? 0"></div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 text-xs">
                    <button type="button" @click="rowFilter = 'all'"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="rowFilter === 'all' ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-600 border-slate-200'">
                        Semua (<span x-text="previewData?.summary?.total ?? 0"></span>)
                    </button>
                    <button type="button" @click="rowFilter = 'valid'"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="rowFilter === 'valid' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-emerald-700 border-emerald-200'">
                        Valid (<span x-text="previewData?.summary?.valid ?? 0"></span>)
                    </button>
                    <button type="button" @click="rowFilter = 'error'"
                        class="px-3 py-1.5 rounded-xl font-bold border transition cursor-pointer"
                        :class="rowFilter === 'error' ? 'bg-rose-600 text-white border-rose-600' : 'bg-white text-rose-700 border-rose-200'">
                        Error (<span x-text="previewData?.summary?.error ?? 0"></span>)
                    </button>
                </div>

                <label x-show="(previewData?.summary?.error ?? 0) > 0 && (previewData?.summary?.valid ?? 0) > 0"
                    class="inline-flex items-center gap-2 text-xs text-slate-700 font-semibold cursor-pointer bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-xl">
                    <input type="checkbox" x-model="ignoreErrors" class="accent-[#134E5E]">
                    <span>Tetap proses hanya baris yang valid (abaikan baris error)</span>
                </label>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200 max-h-[45vh]">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-700 sticky top-0 z-10">
                        <tr>
                            <th class="px-2.5 py-2 text-center w-12">Baris</th>
                            <th class="px-2.5 py-2 text-left">No. STB</th>
                            <th class="px-2.5 py-2 text-left">Tanggal</th>
                            <th class="px-2.5 py-2 text-left">Penyalur</th>
                            <th class="px-2.5 py-2 text-left">Produk</th>
                            <th class="px-2.5 py-2 text-left">Cetak Kemasan Atas</th>
                            <th class="px-2.5 py-2 text-right">Qty Masuk QC (POS)</th>
                            <th class="px-2.5 py-2 text-left">Status &amp; Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="row in filteredRows()" :key="row.row_number">
                            <tr :class="row.status === 'error' ? 'bg-rose-50/50' : 'hover:bg-slate-50'">
                                <td class="px-2.5 py-2 text-center font-mono text-slate-500" x-text="row.row_number"></td>
                                <td class="px-2.5 py-2 font-mono font-bold text-[#134E5E]" x-text="row.display?.no_stb || '-'"></td>
                                <td class="px-2.5 py-2 whitespace-nowrap text-slate-600" x-text="row.display?.tanggal || '-'"></td>
                                <td class="px-2.5 py-2" x-text="row.display?.penyalur || '-'"></td>
                                <td class="px-2.5 py-2 font-medium text-slate-800" x-text="row.display?.produk || '-'"></td>
                                <td class="px-2.5 py-2 text-slate-600" x-text="row.display?.kemasan_atas || '-'"></td>
                                <td class="px-2.5 py-2 text-right font-extrabold text-[#134E5E] whitespace-nowrap" x-text="row.display?.qty_pos || '-'"></td>
                                <td class="px-2.5 py-2">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold mb-0.5"
                                        :class="row.status === 'valid' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'"
                                        x-text="row.status === 'valid' ? 'Valid' : 'Error'"></span>
                                    <div class="text-[11px]" :class="row.status === 'error' ? 'text-rose-700 font-semibold' : 'text-slate-600'" x-text="row.message"></div>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="filteredRows().length === 0">
                            <td colspan="8" class="px-4 py-6 text-center text-slate-400">Tidak ada baris pada filter ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="p-3 rounded-xl bg-sky-50 border border-sky-200 text-[11px] text-sky-900">
                <strong>Alur Stok Otomatis:</strong> Seluruh dokumen STB yang diimpor masuk ke daftar STB dengan status <strong>Menunggu QC</strong> (`qc_status = pending`), lalu diverifikasi di menu <strong>QC Droping &amp; Gudang</strong> sebelum menambah Stok Gudang dan dipindahkan ke Etalase POS.
            </div>

            <div class="pt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100">
                <button type="button" @click="step = 1; errorMessage = ''" :disabled="loading"
                    class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                    ← Ganti File
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" @click="closeModal()" :disabled="loading"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                        Batal
                    </button>
                    <button type="button" @click="runCommit()" :disabled="loading || !canCommit()"
                        class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        <span x-show="!loading">✅ Konfirmasi &amp; Simpan STB ke Antrean QC</span>
                        <span x-show="loading" x-cloak>⏳ Menyimpan ke Database...</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- STEP 3: Hasil & Download log.txt -->
        <div x-show="step === 3" x-cloak class="mt-4 space-y-4">
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 text-center space-y-2">
                <div class="text-3xl">🎉</div>
                <h4 class="text-base font-extrabold text-emerald-900" x-text="commitResult?.message || 'Import STB Berhasil'"></h4>
                <p class="text-xs text-emerald-800">Seluruh dokumen STB sudah tercatat dan siap diperiksa pada menu <strong>QC Droping &amp; Gudang</strong>.</p>
            </div>

            <div class="grid grid-cols-3 gap-3 text-center">
                <div class="p-3 rounded-2xl bg-sky-50 border border-sky-200">
                    <div class="text-[11px] text-sky-700">Dokumen STB Dibuat</div>
                    <div class="text-xl font-extrabold text-sky-800" x-text="commitResult?.result?.created_stbs ?? 0"></div>
                </div>
                <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200">
                    <div class="text-[11px] text-emerald-700">Item Barang Masuk</div>
                    <div class="text-xl font-extrabold text-emerald-800" x-text="commitResult?.result?.created_items ?? 0"></div>
                </div>
                <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200">
                    <div class="text-[11px] text-amber-700">Baris Dilewati</div>
                    <div class="text-xl font-extrabold text-amber-800" x-text="commitResult?.result?.skipped ?? 0"></div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100">
                <a x-show="commitResult?.result?.log_url" :href="commitResult?.result?.log_url"
                    class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold shadow-xs transition">
                    📄 Download <span class="font-mono" x-text="commitResult?.result?.log_filename || 'log.txt'"></span>
                </a>
                <button type="button" @click="window.location.reload()"
                    class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer ml-auto">
                    🔄 Tutup &amp; Muat Ulang Tabel STB
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    if (!window.Alpine) return;
    window.Alpine.data('stbExcelImportModal', () => ({
        open: false,
        step: 1,
        previewUrl: '{{ route('stb.import.preview') }}',
        commitUrl: '{{ route('stb.import.commit') }}',
        templateUrl: '{{ route('stb.template') }}',
        mode: 'skip_existing',
        selectedFile: null,
        selectedFileName: '',
        loading: false,
        errorMessage: '',
        previewData: null,
        rowFilter: 'all',
        ignoreErrors: false,
        commitResult: null,

        openModal() {
            this.resetState();
            this.open = true;
        },
        closeModal() {
            if (this.loading) return;
            this.open = false;
        },
        resetState() {
            this.step = 1;
            this.mode = 'skip_existing';
            this.selectedFile = null;
            this.selectedFileName = '';
            this.loading = false;
            this.errorMessage = '';
            this.previewData = null;
            this.rowFilter = 'all';
            this.ignoreErrors = false;
            this.commitResult = null;
            if (this.$refs.fileInput) this.$refs.fileInput.value = '';
        },
        onFileChange(e) {
            const file = e.target.files?.[0] || null;
            this.selectedFile = file;
            this.selectedFileName = file ? file.name : '';
            this.errorMessage = '';
        },
        async runPreview() {
            if (!this.selectedFile) {
                this.errorMessage = 'Pilih file Excel (.xlsx) terlebih dahulu.';
                return;
            }
            this.loading = true;
            this.errorMessage = '';
            try {
                const fd = new FormData();
                fd.append('file', this.selectedFile);
                fd.append('mode', this.mode);

                const res = await fetch(this.previewUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: fd
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.errorMessage = json.message || (json.errors?.file?.[0]) || 'Gagal memvalidasi file Excel STB.';
                    return;
                }
                this.previewData = json;
                this.rowFilter = 'all';
                this.ignoreErrors = false;
                this.step = 2;
            } catch (err) {
                this.errorMessage = 'Terjadi kesalahan jaringan saat membaca file Excel.';
            } finally {
                this.loading = false;
            }
        },
        filteredRows() {
            if (!this.previewData?.rows) return [];
            if (this.rowFilter === 'valid') {
                return this.previewData.rows.filter(r => r.status === 'valid');
            }
            if (this.rowFilter === 'error') {
                return this.previewData.rows.filter(r => r.status === 'error');
            }
            return this.previewData.rows;
        },
        canCommit() {
            const sum = this.previewData?.summary;
            if (!sum) return false;
            const validCount = sum.valid || 0;
            if (validCount <= 0) return false;
            if ((sum.error || 0) > 0 && !this.ignoreErrors) return false;
            return true;
        },
        async runCommit() {
            if (!this.canCommit() || !this.previewData?.token) return;
            this.loading = true;
            this.errorMessage = '';
            try {
                const res = await fetch(this.commitUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: JSON.stringify({
                        token: this.previewData.token,
                        ignore_errors: this.ignoreErrors
                    })
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.errorMessage = json.message || 'Gagal menyimpan data import STB ke database.';
                    return;
                }
                this.commitResult = json;
                this.step = 3;
                window.showToast?.('success', json.message || 'Import STB berhasil!');
            } catch (err) {
                this.errorMessage = 'Terjadi kesalahan saat menyimpan data import STB.';
            } finally {
                this.loading = false;
            }
        }
    }));
});
</script>
@endpush

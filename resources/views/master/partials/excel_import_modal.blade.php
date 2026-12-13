@php
    $importType = $type ?? 'barang';
    $importTitle = $importType === 'barang' ? 'Master Barang' : 'Master Warga';
    $eventName = "open-excel-import-{$importType}";
@endphp

<div
    x-data="{
        open: false,
        step: 1,
        type: '{{ $importType }}',
        previewUrl: '{{ route('master.import.preview', ['type' => $importType]) }}',
        commitUrl: '{{ route('master.import.commit', ['type' => $importType]) }}',
        templateUrl: '{{ route('master.template', ['type' => $importType]) }}',
        mode: 'insert_only',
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
            this.mode = 'insert_only';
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
                    this.errorMessage = json.message || (json.errors?.file?.[0]) || 'Gagal memvalidasi file Excel.';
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
                return this.previewData.rows.filter(r => r.status === 'new' || r.status === 'update');
            }
            if (this.rowFilter === 'error') {
                return this.previewData.rows.filter(r => r.status === 'error');
            }
            return this.previewData.rows;
        },
        canCommit() {
            const sum = this.previewData?.summary;
            if (!sum) return false;
            const validCount = (sum.new || 0) + (sum.update || 0);
            if (validCount <= 0) return false;
            if ((sum.error || 0) > 0 && !this.ignoreErrors) return false;
            return !this.loading;
        },
        async runCommit() {
            if (!this.canCommit()) return;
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
                    this.errorMessage = json.message || 'Gagal menyimpan data import ke database.';
                    return;
                }
                this.commitResult = json.result;
                this.step = 3;
                if (typeof window.showToast === 'function') {
                    window.showToast('success', json.message);
                }
            } catch (err) {
                this.errorMessage = 'Terjadi kesalahan jaringan saat menyimpan data.';
            } finally {
                this.loading = false;
            }
        }
    }"
    x-on:{{ $eventName }}.window="openModal()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-5"
>
    <div @click.away="closeModal()" class="bg-white w-full max-w-5xl rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[92vh]">
        <!-- Header -->
        <div class="px-5 py-4 bg-gradient-to-r from-[#134E5E] to-[#1D6A7B] text-white flex items-center justify-between">
            <div>
                <h2 class="text-sm sm:text-base font-extrabold">Import Excel (.xlsx) — {{ $importTitle }}</h2>
                <p class="text-[11px] text-teal-100 mt-0.5">Validasi interaktif 2 tahap: Preview seluruh baris sebelum disimpan ke database.</p>
            </div>
            <button type="button" @click="closeModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-white text-sm font-bold cursor-pointer">✕</button>
        </div>

        <!-- Step Indicator -->
        <div class="px-5 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center gap-3 text-[11px] font-bold">
            <span :class="step === 1 ? 'text-[#134E5E]' : 'text-emerald-600'">1. Pilih File & Mode</span>
            <span class="text-slate-300">→</span>
            <span :class="step === 2 ? 'text-[#134E5E]' : (step > 2 ? 'text-emerald-600' : 'text-slate-400')">2. Preview & Validasi Baris</span>
            <span class="text-slate-300">→</span>
            <span :class="step === 3 ? 'text-emerald-700' : 'text-slate-400'">3. Hasil & Log Audit</span>
        </div>

        <!-- Body -->
        <div class="p-5 overflow-y-auto flex-1 space-y-4">
            <template x-if="errorMessage">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold flex items-start gap-2">
                    <span>⚠️</span>
                    <span x-text="errorMessage"></span>
                </div>
            </template>

            <!-- STEP 1: Upload & Mode -->
            <div x-show="step === 1" class="space-y-4">
                <div class="p-3.5 rounded-xl bg-teal-50/70 border border-teal-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div class="text-xs text-teal-900">
                        <p class="font-bold">Belum punya format Excel-nya?</p>
                        <p class="text-[11px] text-teal-700">Gunakan template resmi agar kolom wajib, format Text (@) 16-digit NIK/Barcode, dan panduan pengisian sudah sesuai.</p>
                    </div>
                    <a :href="templateUrl" class="shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-teal-300 text-teal-800 hover:bg-teal-100 text-xs font-bold shadow-2xs">
                        📥 Unduh Template .xlsx
                    </a>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">1. Pilih File Excel (`.xlsx` / `.xls`, maks. 5 MB)</label>
                    <label class="flex flex-col items-center justify-center border-2 border-dashed border-slate-300 hover:border-[#134E5E] rounded-2xl p-6 cursor-pointer bg-slate-50/50 transition">
                        <input type="file" x-ref="fileInput" accept=".xlsx,.xls" @change="onFileChange($event)" class="hidden">
                        <span class="text-2xl mb-1.5">📊</span>
                        <span class="text-xs font-bold text-slate-700" x-text="selectedFileName || 'Klik untuk memilih file .xlsx dari komputer'"></span>
                        <span class="text-[11px] text-slate-400 mt-0.5">Baris pertama harus berupa header kolom</span>
                    </label>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-2">2. Mode Penanganan Data Duplikat ({{ $importType === 'barang' ? 'Kode / Barcode' : 'NIK Warga' }})</label>
                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition" :class="mode === 'insert_only' ? 'border-[#134E5E] bg-teal-50/40' : 'border-slate-200'">
                            <input type="radio" x-model="mode" value="insert_only" class="mt-0.5 text-[#134E5E]">
                            <div class="text-xs">
                                <p class="font-bold text-slate-800">Lewati jika sudah ada (Insert Only)</p>
                                <p class="text-[11px] text-slate-500">Hanya menambah data baru. Jika Kode/NIK sudah terdaftar, baris ditandai duplikat & dilewati.</p>
                            </div>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition" :class="mode === 'upsert' ? 'border-[#134E5E] bg-teal-50/40' : 'border-slate-200'">
                            <input type="radio" x-model="mode" value="upsert" class="mt-0.5 text-[#134E5E]">
                            <div class="text-xs">
                                <p class="font-bold text-slate-800">Perbarui data jika sudah ada (Upsert)</p>
                                <p class="text-[11px] text-slate-500">Menambah data baru sekaligus memperbarui data lama yang cocok dengan Kode/NIK.</p>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- STEP 2: Interactive Preview Table -->
            <div x-show="step === 2" class="space-y-4">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <p class="text-[11px] text-slate-500 font-semibold">Total Baris Dibaca</p>
                        <p class="text-xl font-extrabold text-slate-800" x-text="previewData?.summary?.total ?? 0"></p>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                        <p class="text-[11px] text-emerald-700 font-semibold">Siap Masuk / Baru</p>
                        <p class="text-xl font-extrabold text-emerald-700" x-text="previewData?.summary?.new ?? 0"></p>
                    </div>
                    <div class="p-3 rounded-xl bg-sky-50 border border-sky-200">
                        <p class="text-[11px] text-sky-700 font-semibold">Akan Di-update</p>
                        <p class="text-xl font-extrabold text-sky-700" x-text="previewData?.summary?.update ?? 0"></p>
                    </div>
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200">
                        <p class="text-[11px] text-rose-700 font-semibold">Gagal / Tidak Valid</p>
                        <p class="text-xl font-extrabold text-rose-700" x-text="previewData?.summary?.error ?? 0"></p>
                    </div>
                </div>

                <!-- Quick Filter Tabs -->
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex rounded-xl bg-slate-100 p-1 text-xs font-bold">
                        <button type="button" @click="rowFilter = 'all'" :class="rowFilter === 'all' ? 'bg-white text-slate-800 shadow-2xs' : 'text-slate-500'" class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                            Semua Baris (<span x-text="previewData?.summary?.total ?? 0"></span>)
                        </button>
                        <button type="button" @click="rowFilter = 'valid'" :class="rowFilter === 'valid' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-slate-500'" class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                            Hanya Valid (<span x-text="(previewData?.summary?.new ?? 0) + (previewData?.summary?.update ?? 0)"></span>)
                        </button>
                        <button type="button" @click="rowFilter = 'error'" :class="rowFilter === 'error' ? 'bg-white text-rose-700 shadow-2xs' : 'text-slate-500'" class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                            Hanya Error (<span x-text="previewData?.summary?.error ?? 0"></span>)
                        </button>
                    </div>
                    <span class="text-[11px] text-slate-500">File: <strong x-text="previewData?.filename"></strong></span>
                </div>

                <!-- Preview Table -->
                <div class="overflow-x-auto border border-slate-200 rounded-xl max-h-72">
                    <table class="w-full text-[11px] text-left">
                        <thead class="bg-slate-100 text-slate-700 sticky top-0 z-10">
                            <tr>
                                <th class="px-2.5 py-2 font-bold">Baris</th>
                                <th class="px-2.5 py-2 font-bold">Status & Keterangan</th>
                                <template x-for="col in (previewData?.columns || [])" :key="col.key">
                                    <th class="px-2.5 py-2 font-bold whitespace-nowrap" x-text="col.label"></th>
                                </template>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="row in filteredRows()" :key="row.row_number">
                                <tr :class="row.status === 'error' ? 'bg-rose-50/40' : (row.status === 'update' ? 'bg-sky-50/30' : 'hover:bg-slate-50')">
                                    <td class="px-2.5 py-2 font-mono font-bold text-slate-600" x-text="row.row_number"></td>
                                    <td class="px-2.5 py-2 min-w-[230px]">
                                        <span x-show="row.status === 'new'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">🟢 Valid (Data Baru)</span>
                                        <span x-show="row.status === 'update'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-bold text-[10px]">🔵 Valid (Update Data)</span>
                                        <span x-show="row.status === 'error'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]">🔴 Error</span>
                                        <p class="mt-0.5 text-[10px]" :class="row.status === 'error' ? 'text-rose-700 font-semibold' : 'text-slate-500'" x-text="row.message"></p>
                                    </td>
                                    <template x-for="col in (previewData?.columns || [])" :key="col.key">
                                        <td class="px-2.5 py-2 whitespace-nowrap text-slate-700" x-text="row.display?.[col.key] ?? '-'"></td>
                                    </template>
                                </tr>
                            </template>
                            <tr x-show="filteredRows().length === 0">
                                <td colspan="12" class="px-4 py-6 text-center text-slate-400">Tidak ada baris pada filter ini.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Ignore error confirmation -->
                <div x-show="(previewData?.summary?.error ?? 0) > 0" class="p-3 rounded-xl bg-amber-50 border border-amber-200 flex items-center gap-2.5">
                    <input type="checkbox" id="ignoreErrors_{{ $importType }}" x-model="ignoreErrors" class="rounded border-amber-400 text-[#134E5E]">
                    <label for="ignoreErrors_{{ $importType }}" class="text-xs font-semibold text-amber-900 cursor-pointer">
                        Tetap proses hanya baris yang valid (abaikan <span x-text="previewData?.summary?.error ?? 0"></span> baris error/duplikat)
                    </label>
                </div>
            </div>

            <!-- STEP 3: Commit Result & Download log.txt -->
            <div x-show="step === 3" class="py-6 text-center space-y-4">
                <div class="w-14 h-14 mx-auto rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-2xl">✅</div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-800">Proses Import Selesai & Tersimpan!</h3>
                    <p class="text-xs text-slate-500 mt-1">
                        Berhasil menambahkan <strong class="text-emerald-700" x-text="commitResult?.inserted ?? 0"></strong> data baru,
                        memperbarui <strong class="text-sky-700" x-text="commitResult?.updated ?? 0"></strong> data,
                        dan melewati <strong class="text-rose-700" x-text="commitResult?.skipped ?? 0"></strong> baris bermasalah.
                    </p>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
                    <a :href="commitResult?.log_url || '#'" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold shadow-xs">
                        📄 Download log.txt Hasil Import
                    </a>
                    <button type="button" @click="window.location.reload()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer">
                        🔄 Selesai & Muat Ulang Tabel
                    </button>
                </div>
            </div>
        </div>

        <!-- Footer Controls -->
        <div x-show="step !== 3" class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-3">
            <div>
                <button x-show="step === 2" type="button" @click="step = 1; errorMessage = ''" class="px-3.5 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-white text-xs font-bold cursor-pointer">
                    ← Ganti File
                </button>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-600 hover:bg-white text-xs font-bold cursor-pointer">
                    Batal
                </button>
                <button x-show="step === 1" type="button" @click="runPreview()" :disabled="loading || !selectedFile" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 text-white text-xs font-bold shadow-xs cursor-pointer">
                    <span x-show="!loading">🔍 Preview & Validasi Data</span>
                    <span x-show="loading">Memeriksa file Excel...</span>
                </button>
                <button x-show="step === 2" type="button" @click="runCommit()" :disabled="!canCommit()" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs cursor-pointer">
                    <span x-show="!loading">💾 Simpan Data Valid ke Database</span>
                    <span x-show="loading">Menyimpan transaksi...</span>
                </button>
            </div>
        </div>
    </div>
</div>

<div
    x-data="kdkmpAiKtpKkScanner()"
    x-on:open-ai-ktp-kk.window="openModal($event.detail || {})"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[95] flex items-center justify-center p-3 sm:p-5 bg-slate-900/65 backdrop-blur-xs overflow-y-auto"
>
    <div @click.outside="closeModal()" class="bg-white w-full max-w-3xl rounded-3xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[92vh]">
        <!-- Header -->
        <div class="px-5 py-4 bg-gradient-to-r from-[#134E5E] to-[#1D6A7B] text-white flex items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm sm:text-base font-extrabold">🪪 Scan KTP / Kartu Keluarga Otomatis (Gemini AI)</h3>
                    <span class="px-2 py-0.5 rounded-full bg-white/15 border border-white/25 text-[10px] font-mono font-bold text-amber-200">{{ kdkmp_ai_model() }}</span>
                </div>
                <p class="text-[11px] text-teal-100 mt-0.5">Ekstrak NIK, No. KK, Nama, TTL, RT/RW &amp; Alamat, cek duplikat DB, dan proses 1 per 1 untuk KK.</p>
            </div>
            <button type="button" @click="closeModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold cursor-pointer">✕</button>
        </div>

        <div class="p-5 overflow-y-auto flex-1 space-y-4 text-xs">
            <div class="rounded-xl border border-amber-300 bg-amber-50/90 p-3 text-[11px] text-amber-950">
                <strong>Catatan Privasi &amp; Akurasi:</strong> Foto KTP/KK dikompres ringan (&le; 1 MB) lalu <strong>langsung dihapus permanen dari server</strong> segera setelah dibaca. Periksa ejaan Nama &amp; 16 digit NIK sebelum menyimpan.
            </div>

            <template x-if="errorMsg">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold" x-text="errorMsg"></div>
            </template>

            <!-- Upload Foto + Pilihan Jenis Dokumen -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-2">
                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border cursor-pointer font-bold"
                               :class="docType === 'auto' ? 'border-[#134E5E] bg-teal-50 text-[#134E5E]' : 'border-slate-200 bg-white text-slate-600'">
                            <input type="radio" x-model="docType" value="auto" class="text-[#134E5E]">
                            <span>Auto Deteksi</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border cursor-pointer font-bold"
                               :class="docType === 'ktp' ? 'border-[#134E5E] bg-teal-50 text-[#134E5E]' : 'border-slate-200 bg-white text-slate-600'">
                            <input type="radio" x-model="docType" value="ktp" class="text-[#134E5E]">
                            <span>e-KTP</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border cursor-pointer font-bold"
                               :class="docType === 'kk' ? 'border-[#134E5E] bg-teal-50 text-[#134E5E]' : 'border-slate-200 bg-white text-slate-600'">
                            <input type="radio" x-model="docType" value="kk" class="text-[#134E5E]">
                            <span>Kartu Keluarga (KK — Banyak Orang)</span>
                        </label>
                    </div>

                    <label class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">
                        <span>📁 Pilih / Ambil Foto KTP / KK</span>
                        <input type="file" x-ref="fileInput" accept="image/*" capture="environment" @change="onFilePicked($event)" class="hidden">
                    </label>
                </div>

                <div x-show="previewUrl" class="flex flex-col sm:flex-row items-center gap-3 pt-1">
                    <img :src="previewUrl" class="w-40 h-28 object-contain rounded-xl border border-slate-200 bg-white">
                    <div class="space-y-2 text-[11px]">
                        <div class="font-bold text-slate-700" x-text="fileName"></div>
                        <button
                            type="button"
                            @click="runScan()"
                            :disabled="scanning"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-50 text-white font-extrabold cursor-pointer transition"
                        >
                            <span x-show="!scanning">✨ Ekstrak Data &amp; Cek Duplikat NIK</span>
                            <span x-show="scanning" x-cloak>⏳ Memproses via Gemini AI...</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Antrean Multi-Orang (Khusus KK dengan > 1 orang) -->
            <template x-if="people.length > 1">
                <div class="rounded-2xl border border-teal-200 bg-teal-50/50 p-3.5 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-extrabold text-[#134E5E]">
                            Antrean Anggota KK (<span x-text="selectedIdx + 1"></span> dari <span x-text="people.length"></span>)
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 text-[10.5px] font-bold">
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">Tersimpan: <span x-text="savedCount"></span></span>
                            <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700">Dilewati: <span x-text="skippedCount"></span></span>
                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Sisa: <span x-text="pendingCount"></span></span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="(p, idx) in people" :key="idx">
                            <button
                                type="button"
                                @click="selectedIdx = idx; errorMsg = ''"
                                class="px-2.5 py-1.5 rounded-xl border text-left text-[11px] font-bold transition cursor-pointer flex items-center gap-1.5"
                                :class="selectedIdx === idx
                                    ? 'bg-[#134E5E] text-white border-[#134E5E]'
                                    : (p.queue_status === 'saved'
                                        ? 'bg-emerald-50 text-emerald-800 border-emerald-300'
                                        : (p.queue_status === 'skipped'
                                            ? 'bg-slate-100 text-slate-400 border-slate-200 line-through'
                                            : (p.queue_status === 'filled'
                                                ? 'bg-sky-50 text-sky-800 border-sky-300'
                                                : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50')))"
                            >
                                <span x-show="p.queue_status === 'saved'">✓</span>
                                <span x-show="p.queue_status === 'filled'">📋</span>
                                <span x-text="(idx + 1) + '. ' + (p.nama_lengkap || 'Tanpa Nama')"></span>
                                <span x-show="p.status_hubungan" class="opacity-80" x-text="'(' + p.status_hubungan + ')'"></span>
                                <span x-show="p.duplicate?.has_duplicate" class="px-1.5 py-0.5 rounded bg-rose-500 text-white text-[9px]">NIK ADA</span>
                            </button>
                        </template>
                    </div>
                </div>
            </template>

            <!-- Banner Selesai Semua Antrean KK -->
            <div x-show="people.length > 1 && pendingCount === 0" x-cloak class="rounded-2xl border-2 border-emerald-400 bg-emerald-50 p-4 text-center space-y-1.5">
                <div class="text-sm font-extrabold text-emerald-900">🎉 Seluruh Anggota KK (<span x-text="people.length"></span> Orang) Sudah Diproses!</div>
                <div class="text-[11px] text-emerald-800">
                    <span x-text="savedCount"></span> data tersimpan ke database, <span x-text="skippedCount"></span> dilewati. Klik salah satu chip di atas bila ingin meninjau ulang, atau tekan <strong>Selesai &amp; Tutup</strong>.
                </div>
            </div>

            <!-- Preview Orang Terpilih + Alert Duplikat -->
            <template x-if="activePerson">
                <div class="rounded-2xl border border-slate-200 p-4 space-y-3 bg-white">
                    <div x-show="activePerson.queue_status === 'saved'" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
                        ✓ Data anggota keluarga ini sudah berhasil disimpan ke database. Anda bisa lanjut memilih atau menyimpan anggota lainnya.
                    </div>

                    <div x-show="activePerson.duplicate?.has_duplicate" class="p-3 rounded-xl border-2 border-rose-500 bg-rose-50 text-rose-900 text-[11px] font-bold space-y-1.5">
                        <div x-text="activePerson.duplicate?.message"></div>
                        <template x-if="isCustomerQueueMode() && activePerson.customer_dup_id">
                            <div class="flex flex-wrap items-center gap-2 pt-1 text-[10.5px]">
                                <label class="inline-flex items-center gap-1 cursor-pointer">
                                    <input type="radio" :name="'sm_' + selectedIdx" value="update" x-model="activePerson.save_mode">
                                    <span>Perbarui Data Konsumen Terdaftar</span>
                                </label>
                                <label class="inline-flex items-center gap-1 cursor-pointer">
                                    <input type="radio" :name="'sm_' + selectedIdx" value="create" x-model="activePerson.save_mode">
                                    <span>Simpan Baru Tetap Cek NIK</span>
                                </label>
                            </div>
                        </template>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">NIK (16 Digit)</label>
                            <input type="text" x-model="activePerson.nik" maxlength="16" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">No. KK (Opsional)</label>
                            <input type="text" x-model="activePerson.no_kk" maxlength="16" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 font-mono">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Nama Lengkap *</label>
                            <input type="text" x-model="activePerson.nama_lengkap" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 font-semibold">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tempat / Tanggal Lahir</label>
                            <div class="grid grid-cols-2 gap-1.5">
                                <input type="text" x-model="activePerson.tempat_lahir" placeholder="Kota Lahir" class="rounded-xl border border-slate-300 px-2.5 py-1.5">
                                <input type="date" x-model="activePerson.tanggal_lahir" class="rounded-xl border border-slate-300 px-2.5 py-1.5">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Kelamin &amp; RT/RW</label>
                            <div class="grid grid-cols-3 gap-1.5">
                                <select x-model="activePerson.jenis_kelamin" class="rounded-xl border border-slate-300 px-2 py-1.5">
                                    <option value="Laki-laki">Laki-laki</option>
                                    <option value="Perempuan">Perempuan</option>
                                </select>
                                <input type="text" x-model="activePerson.rt" maxlength="3" placeholder="RT 001" class="rounded-xl border border-slate-300 px-2 py-1.5 font-mono">
                                <input type="text" x-model="activePerson.rw" maxlength="3" placeholder="RW 005" class="rounded-xl border border-slate-300 px-2 py-1.5 font-mono">
                            </div>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Alamat &amp; Wilayah</label>
                            <input type="text" x-model="activePerson.alamat" class="w-full rounded-xl border border-slate-300 px-3 py-1.5">
                            <div class="text-[10.5px] text-slate-500 mt-1" x-text="`Desa/Kel: ${activePerson.kel_desa || '-'} • Kec: ${activePerson.kecamatan || '-'} • Kab/Kota: ${activePerson.kab_kota || '-'}`"></div>
                            <template x-if="activePerson.wilayah_check && activePerson.wilayah_check.badge_message">
                                <div class="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10.5px] font-bold border"
                                     :class="activePerson.wilayah_check.matched ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-900 border-amber-200'"
                                     x-text="activePerson.wilayah_check.badge_message"></div>
                            </template>
                        </div>

                        <!-- Opsi Tambahan Customer saat mode Antrean KK Multi-Orang maupun KTP Tunggal -->
                        <template x-if="isCustomerContext()">
                            <div class="sm:col-span-2 pt-2 border-t border-slate-100 grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Asal Wilayah *</label>
                                    <select x-model="activePerson.asal_wilayah" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                                        <option value="Warga Desa">Warga Desa</option>
                                        <option value="Luar Desa">Luar Desa</option>
                                    </select>
                                    <template x-if="activePerson.wilayah_check && activePerson.wilayah_check.short_badge">
                                        <div class="mt-1 text-[10px] font-bold"
                                             :class="activePerson.wilayah_check.matched ? 'text-emerald-700' : 'text-amber-700'"
                                             x-text="activePerson.wilayah_check.short_badge"></div>
                                    </template>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">No. WhatsApp (Opsional)</label>
                                    <input type="text" x-model="activePerson.no_whatsapp" placeholder="08..." class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                                </div>
                                <div class="sm:col-span-2 flex flex-wrap items-center gap-4 text-[11px] font-semibold">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer text-[#134E5E]">
                                        <input type="checkbox" x-model="activePerson.is_anggota_koperasi" class="rounded border-slate-300">
                                        <span>Anggota Koperasi</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer text-amber-800">
                                        <input type="checkbox" x-model="activePerson.is_petani_erdkk" class="rounded border-slate-300">
                                        <span>Petani e-RDKK</span>
                                    </label>
                                    <input x-show="activePerson.is_petani_erdkk" type="text" x-model="activePerson.nama_poktan" placeholder="Nama Poktan" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs">
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <button type="button" @click="finishAndClose()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer"
                    x-text="savedCount > 0 ? '✅ Selesai &amp; Tutup (' + savedCount + ' Tersimpan)' : 'Tutup'"></button>

            <div class="flex flex-wrap items-center gap-2" x-show="activePerson">
                <!-- Tombol Lewati (saat KK banyak orang) -->
                <button
                    type="button"
                    x-show="people.length > 1"
                    @click="skipActiveAndNext()"
                    class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer"
                >
                    ⏭️ Lewati &amp; Lanjut
                </button>

                <!-- Simpan langsung per orang ke DB (untuk KTP tunggal maupun antrean KK di Customer / Quick Customer) -->
                <button
                    type="button"
                    x-show="isCustomerContext()"
                    @click="savePersonAndContinue()"
                    :disabled="savingOne"
                    class="px-4 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-extrabold shadow-xs cursor-pointer transition"
                >
                    <span x-show="!savingOne" x-text="people.length > 1 ? (hasMorePendingAfterCurrent ? '💾 Simpan & Lanjut Orang Berikutnya →' : '💾 Simpan Orang Ini') : '💾 Simpan Langsung ke Database'"></span>
                    <span x-show="savingOne" x-cloak>Menyimpan...</span>
                </button>

                <!-- Isi ke form target (UMKM / SDM / single KTP / edit manual di form) -->
                <button
                    type="button"
                    @click="applyToTargetForm()"
                    class="px-4 py-2.5 rounded-xl text-white text-xs font-bold shadow-xs cursor-pointer transition"
                    :class="isCustomerContext() ? 'bg-[#134E5E] hover:bg-[#0F3D4C]' : 'bg-[#16A34A] hover:bg-emerald-700'"
                    x-text="people.length > 1 ? '📋 Pakai Data Ini di Form' : '📋 Masukkan Data ke Form'"
                ></button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window._aiKtpKkCallback = null;
window._aiKtpKkSavedCallback = null;
window._aiKtpKkSavedQueues = window._aiKtpKkSavedQueues || {};

window.openAiKtpKkModal = function (opts = {}) {
    window._aiKtpKkCallback = typeof opts.onSelect === 'function' ? opts.onSelect : null;
    window._aiKtpKkSavedCallback = typeof opts.onSaved === 'function' ? opts.onSaved : null;
    window.dispatchEvent(new CustomEvent('open-ai-ktp-kk', { detail: opts }));
};

function kdkmpAiKtpKkScanner() {
    return {
        open: false,
        context: 'all',
        docType: 'auto',
        file: null,
        previewUrl: '',
        fileName: '',
        scanning: false,
        savingOne: false,
        errorMsg: '',
        people: [],
        selectedIdx: 0,
        savedCount: 0,

        get activePerson() {
            return this.people[this.selectedIdx] || null;
        },
        get skippedCount() {
            return this.people.filter(p => p.queue_status === 'skipped').length;
        },
        get pendingCount() {
            return this.people.filter(p => p.queue_status === 'pending').length;
        },
        get hasMorePendingAfterCurrent() {
            return this.people.some((p, idx) => idx !== this.selectedIdx && p.queue_status === 'pending');
        },
        isCustomerContext() {
            return this.context === 'customer' || this.context === 'quick_customer';
        },
        isCustomerQueueMode() {
            return this.people.length > 1 && this.isCustomerContext();
        },
        persistQueueState() {
            if (!this.context) return;
            window._aiKtpKkSavedQueues[this.context] = {
                people: this.people,
                selectedIdx: this.selectedIdx,
                previewUrl: this.previewUrl,
                fileName: this.fileName,
                docType: this.docType,
                savedCount: this.savedCount,
            };
        },
        openModal(detail) {
            this.context = detail.context || 'all';
            this.errorMsg = '';

            // Pulihkan antrean KK yang belum selesai apabila user baru kembali dari form induk (UMKM/SDM/Customer)
            const prev = !detail.forceFresh ? window._aiKtpKkSavedQueues[this.context] : null;
            if (prev && Array.isArray(prev.people) && prev.people.length > 1 && prev.people.some(p => p.queue_status === 'pending')) {
                this.people = prev.people;
                this.selectedIdx = prev.selectedIdx || 0;
                this.previewUrl = prev.previewUrl || '';
                this.fileName = prev.fileName || '';
                this.docType = prev.docType || 'kk';
                this.savedCount = prev.savedCount || 0;
                this.open = true;
                return;
            }

            this.docType = detail.docType || 'auto';
            this.people = [];
            this.selectedIdx = 0;
            this.savedCount = 0;
            this.file = null;
            this.previewUrl = '';
            this.fileName = '';
            if (this.$refs.fileInput) this.$refs.fileInput.value = '';
            this.open = true;
        },
        closeModal() {
            const totalSaved = this.savedCount;
            const ctx = this.context;
            if (this.people.length > 1 && this.pendingCount > 0) {
                this.persistQueueState();
            } else {
                delete window._aiKtpKkSavedQueues[ctx];
            }
            this.open = false;
            if (totalSaved > 0 && ctx === 'customer') {
                window.location.reload();
            }
        },
        finishAndClose() {
            delete window._aiKtpKkSavedQueues[this.context];
            const totalSaved = this.savedCount;
            const ctx = this.context;
            this.open = false;
            if (totalSaved > 0 && ctx === 'customer') {
                window.location.reload();
            }
        },
        onFilePicked(e) {
            const f = e?.target?.files?.[0];
            if (!f) return;
            this.file = f;
            this.fileName = f.name;
            this.previewUrl = URL.createObjectURL(f);
            this.errorMsg = '';
            this.people = [];
            this.savedCount = 0;
            delete window._aiKtpKkSavedQueues[this.context];
        },
        normalizePersonForQueue(raw) {
            const custMatch = raw.duplicate?.matches?.find(m => m.table === 'customer') || null;
            const detected = raw.asal_wilayah || raw.wilayah_check?.asal_wilayah || '';
            return {
                ...raw,
                queue_status: 'pending',
                detected_asal_wilayah: detected,
                asal_wilayah: detected || 'Warga Desa',
                no_whatsapp: raw.no_whatsapp || '',
                is_anggota_koperasi: false,
                is_petani_erdkk: false,
                nama_poktan: '',
                customer_dup_id: custMatch ? custMatch.id : null,
                save_mode: custMatch ? 'update' : 'create',
            };
        },
        async runScan() {
            if (this.scanning || !this.file) return;
            this.scanning = true;
            this.errorMsg = '';
            try {
                const fd = new FormData();
                fd.append('photo', this.file);
                fd.append('doc_type', this.docType);
                fd.append('context', this.context);
                const res = await fetch('{{ route('ai.scan-ktp-kk') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                        'Accept': 'application/json',
                    },
                    body: fd,
                });
                const json = await res.json();
                if (res.status === 429 && json.quota_exhausted) {
                    this.closeModal();
                    window.showGeminiQuotaExhaustedModal?.(json.exhausted_until_iso, json.message, json.reset_time_wib);
                    return;
                }
                if (!res.ok || !json.ok) {
                    this.errorMsg = json.message || 'Gagal memindai dokumen KTP/KK.';
                    return;
                }
                const list = Array.isArray(json.people) ? json.people : [];
                this.people = list.map(p => this.normalizePersonForQueue(p));
                this.selectedIdx = 0;
                this.savedCount = 0;
                if (this.people.length === 0) {
                    this.errorMsg = 'Tidak ada identitas KTP/KK yang terbaca dari foto. Pastikan foto jelas dan tidak buram.';
                } else {
                    if (this.people.length > 1) {
                        this.persistQueueState();
                    }
                    window.showToast?.('success', `${this.people.length} data KTP/KK berhasil dibaca AI.`);
                }
            } catch (e) {
                this.errorMsg = 'Gangguan jaringan saat memindai KTP/KK.';
            } finally {
                this.scanning = false;
            }
        },
        moveToNextPending() {
            const after = this.people.findIndex((p, idx) => idx > this.selectedIdx && p.queue_status === 'pending');
            if (after !== -1) {
                this.selectedIdx = after;
                return true;
            }
            const before = this.people.findIndex(p => p.queue_status === 'pending');
            if (before !== -1) {
                this.selectedIdx = before;
                return true;
            }
            return false;
        },
        skipActiveAndNext() {
            if (!this.activePerson) return;
            this.activePerson.queue_status = 'skipped';
            this.errorMsg = '';
            this.moveToNextPending();
            this.persistQueueState();
        },
        async savePersonAndContinue() {
            if (this.savingOne || !this.activePerson) return;
            const p = this.activePerson;
            this.errorMsg = '';

            if (!String(p.nama_lengkap || '').trim()) {
                this.errorMsg = 'Nama lengkap wajib diisi.';
                return;
            }

            const rtClean = String(p.rt || '').replace(/\D/g, '').padStart(3, '0');
            const rwClean = String(p.rw || '').replace(/\D/g, '').padStart(3, '0');
            const useRtRw = (String(p.rt || '').trim() !== '' && String(p.rw || '').trim() !== '');

            if ((p.asal_wilayah || 'Warga Desa') === 'Warga Desa' && (!useRtRw || rtClean === '000' || rwClean === '000')) {
                this.errorMsg = 'RT & RW wajib diisi 3 digit (001–999) untuk Warga Desa.';
                return;
            }

            this.savingOne = true;
            try {
                const nikDigits = p.nik ? String(p.nik).replace(/\D/g, '').slice(0, 16) : '';
                const kkDigits = p.no_kk ? String(p.no_kk).replace(/\D/g, '').slice(0, 16) : '';
                const payload = {
                    save_mode: p.save_mode === 'update' && p.customer_dup_id ? 'update' : 'create',
                    target_customer_id: p.save_mode === 'update' ? p.customer_dup_id : null,
                    nama_lengkap: p.nama_lengkap,
                    asal_wilayah: p.asal_wilayah || 'Warga Desa',
                    rt: useRtRw ? rtClean : null,
                    rw: useRtRw ? rwClean : null,
                    no_whatsapp: p.no_whatsapp || null,
                    nik: nikDigits !== '' ? nikDigits : null,
                    kk: kkDigits !== '' ? kkDigits : null,
                    alamat_singkat: [p.alamat, p.kel_desa ? 'Desa/Kel. ' + p.kel_desa : '', p.kecamatan ? 'Kec. ' + p.kecamatan : ''].filter(Boolean).join(', '),
                    is_anggota_koperasi: !!p.is_anggota_koperasi,
                    is_petani_erdkk: !!p.is_petani_erdkk,
                    nama_poktan: p.nama_poktan || null,
                };

                const res = await fetch('{{ route('master.konsumen.scan.save') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(payload),
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                    this.errorMsg = firstErr || json.message || 'Gagal menyimpan data ke database.';
                    return;
                }

                p.queue_status = 'saved';
                this.savedCount++;
                if (typeof window._aiKtpKkSavedCallback === 'function' && json.customer) {
                    window._aiKtpKkSavedCallback(json.customer);
                }

                window.showToast?.('success', json.message || `${p.nama_lengkap} tersimpan ke database!`);
                if (this.people.length <= 1) {
                    delete window._aiKtpKkSavedQueues[this.context];
                    this.open = false;
                    if (this.context === 'customer') {
                        window.location.reload();
                    }
                    return;
                }
                this.moveToNextPending();
                this.persistQueueState();
            } catch (e) {
                this.errorMsg = 'Terjadi kesalahan jaringan saat menyimpan anggota KK.';
            } finally {
                this.savingOne = false;
            }
        },
        applyToTargetForm() {
            if (!this.activePerson) return;
            const snapshot = JSON.parse(JSON.stringify(this.activePerson));
            if (typeof window._aiKtpKkCallback === 'function') {
                window._aiKtpKkCallback(snapshot);
            }
            if (this.people.length > 1) {
                this.activePerson.queue_status = 'filled';
                const hasMore = this.moveToNextPending();
                this.persistQueueState();
                if (hasMore) {
                    window.showToast?.('success', `${snapshot.nama_lengkap} masuk ke form! Buka kembali Scan KTP/KK (AI) untuk langsung lanjut ke anggota KK berikutnya.`);
                }
                this.open = false;
                return;
            }
            if (snapshot.duplicate?.has_duplicate) {
                window.showToast?.('warning', snapshot.duplicate.message);
            } else {
                window.showToast?.('success', 'Data KTP/KK diisikan ke form — silakan periksa ejaan sebelum menyimpan.');
            }
            this.open = false;
        },
    };
}
</script>
@endpush

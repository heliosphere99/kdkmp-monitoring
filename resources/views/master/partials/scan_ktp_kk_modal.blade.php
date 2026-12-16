<div
    x-data="ktpKkScanModal"
    x-on:open-ktp-kk-scan.window="openModal()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs overflow-y-auto"
>
    <div @click.outside="closeModal()" class="bg-white w-full max-w-4xl rounded-3xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[92vh]">
        <!-- Header -->
        <div class="px-5 py-4 bg-gradient-to-r from-[#134E5E] to-[#1D6A7B] text-white flex items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm sm:text-base font-extrabold">📷 Scan KTP / Kartu Keluarga (Verifikasi 1 per 1)</h2>
                    @if(kdkmp_ai_enabled())
                        <span class="px-2 py-0.5 rounded-full bg-white/15 border border-white/25 text-[10px] font-mono font-bold text-amber-200">AI: {{ kdkmp_ai_model() }}</span>
                    @endif
                </div>
                <p class="text-[11px] text-teal-100 mt-0.5">Baca teks KTP/KK, cocokkan dengan database konsumen/anggota/petani, preview &amp; simpan satu per satu.</p>
            </div>
            <button type="button" @click="closeModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-white text-sm font-bold cursor-pointer">✕</button>
        </div>

        <!-- Stepper -->
        <div class="px-5 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-[11px] font-bold">
            <div class="flex items-center gap-2.5">
                <span :class="step === 1 ? 'text-[#134E5E]' : 'text-emerald-600'">1. Scan Foto / Teks KTP &amp; KK</span>
                <span class="text-slate-300">→</span>
                <span :class="step === 2 ? 'text-[#134E5E]' : (step > 2 ? 'text-emerald-600' : 'text-slate-400')">2. Cocokkan DB, Preview &amp; Simpan (1 per 1)</span>
                <span class="text-slate-300">→</span>
                <span :class="step === 3 ? 'text-emerald-700' : 'text-slate-400'">3. Selesai</span>
            </div>
            <template x-if="step === 2 && candidates.length > 0">
                <span class="px-2.5 py-0.5 rounded-full bg-teal-100 text-[#134E5E] font-extrabold"
                      x-text="`Data ${activeIdx + 1} dari ${candidates.length}`"></span>
            </template>
        </div>

        <!-- Body -->
        <div class="p-5 overflow-y-auto flex-1 space-y-4 text-xs">
            <template x-if="errorMsg">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold flex items-start gap-2">
                    <span>⚠️</span>
                    <span x-text="errorMsg"></span>
                </div>
            </template>

            <!-- STEP 1: Upload / Camera + OCR + Text Parse -->
            <div x-show="step === 1" class="space-y-4">
                <!-- Papan Informasi Kualitas Foto, CPU/RAM & Wajib Cek Ulang -->
                <div class="rounded-2xl border border-amber-300 bg-amber-50/90 p-3.5 text-amber-950">
                    <div class="flex items-start gap-2.5">
                        <span class="text-base leading-none shrink-0 mt-0.5">⚠️</span>
                        <div class="space-y-1 text-[11px] leading-relaxed">
                            <div class="font-extrabold text-amber-900">Petunjuk Penting Sebelum Memindai KTP / Kartu Keluarga</div>
                            <ul class="list-disc pl-4 space-y-0.5 text-amber-900/90">
                                <li>
                                    <strong>Foto Harus Jelas &amp; Terang:</strong> Pastikan tulisan tidak buram, tidak silau, dan posisinya lurus (gunakan tombol putar 90° bila miring). <strong>Sangat disarankan menggunakan hasil scan dari aplikasi pemindai (seperti CamScanner, Adobe Scan, atau Microsoft Lens)</strong> agar hasil baca jauh lebih akurat.
                                </li>
                                <li>
                                    <strong>Penggunaan CPU &amp; RAM Tinggi:</strong> Proses pembacaan teks otomatis (OCR) berjalan langsung di browser perangkat Anda dan <strong>menggunakan CPU dan RAM dalam jumlah banyak</strong>. Mohon tunggu hingga selesai &amp; hindari membuka banyak tab berat bersamaan.
                                </li>
                                <li>
                                    <strong>Wajib Cek Kembali Data yang Masuk:</strong> Hasil scan OCR hanya bersifat bantu awal. <strong>Periksa dan koreksi kembali seluruh data (terutama 16 digit NIK, No. KK, Nama Lengkap, &amp; Alamat)</strong> pada tahap preview 1 per 1 sebelum disimpan ke database.
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Jenis Dokumen yang Dipindai</label>
                    <div class="flex flex-wrap gap-2">
                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border cursor-pointer font-bold"
                               :class="docType === 'auto' ? 'border-[#134E5E] bg-teal-50 text-[#134E5E]' : 'border-slate-200 text-slate-600'">
                            <input type="radio" x-model="docType" value="auto" class="text-[#134E5E]">
                            <span>Auto Deteksi (KTP / KK)</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border cursor-pointer font-bold"
                               :class="docType === 'ktp' ? 'border-[#134E5E] bg-teal-50 text-[#134E5E]' : 'border-slate-200 text-slate-600'">
                            <input type="radio" x-model="docType" value="ktp" class="text-[#134E5E]">
                            <span>e-KTP (1 Orang)</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border cursor-pointer font-bold"
                               :class="docType === 'kk' ? 'border-[#134E5E] bg-teal-50 text-[#134E5E]' : 'border-slate-200 text-slate-600'">
                            <input type="radio" x-model="docType" value="kk" class="text-[#134E5E]">
                            <span>Kartu Keluarga (Per Anggota 1 per 1)</span>
                        </label>
                    </div>
                </div>

                <div class="grid md:grid-cols-2 gap-4">
                    <!-- Kolom Kiri: Upload / Kamera + Rotasi -->
                    <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-slate-700">Foto Dokumen KTP / KK</span>
                            <div class="flex gap-1.5">
                                <label class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:border-[#134E5E] text-slate-700 font-bold cursor-pointer">
                                    📁 Pilih Foto
                                    <input type="file" x-ref="scanFileInput" accept="image/*" capture="environment" @change="onFileSelected($event)" class="hidden">
                                </label>
                                <button type="button" @click="toggleCamera()"
                                        class="px-3 py-1.5 rounded-xl border font-bold cursor-pointer"
                                        :class="cameraOpen ? 'bg-rose-50 border-rose-300 text-rose-700' : 'bg-[#134E5E] border-[#134E5E] text-white'">
                                    <span x-text="cameraOpen ? '✕ Tutup Kamera' : '📸 Kamera'"></span>
                                </button>
                            </div>
                        </div>

                        <div x-show="cameraOpen" class="space-y-2">
                            <video x-ref="cameraVideo" autoplay playsinline class="w-full rounded-xl bg-black max-h-56 object-contain"></video>
                            <button type="button" @click="captureCameraPhoto()" class="w-full py-2 rounded-xl bg-[#16A34A] text-white font-bold cursor-pointer">
                                📷 Ambil Foto Dokumen Sekarang
                            </button>
                        </div>

                        <div x-show="!cameraOpen && imageDataUrl" class="space-y-2">
                            <img :src="imageDataUrl" class="w-full max-h-52 object-contain rounded-xl border border-slate-200 bg-white">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex gap-1">
                                    <button type="button" @click="rotatePreview(-90)" class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 font-bold cursor-pointer">↺ 90°</button>
                                    <button type="button" @click="rotatePreview(90)" class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 font-bold cursor-pointer">↻ 90°</button>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    @if(kdkmp_ai_enabled())
                                        <button type="button" @click="runGeminiAiOcr()" :disabled="ocrLoading || loading"
                                                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 disabled:opacity-50 text-white font-bold cursor-pointer">
                                            <span x-show="!loading">🤖 Baca Cepat via Gemini AI</span>
                                            <span x-show="!loading" class="px-1.5 py-0.5 rounded bg-white/20 font-mono text-[10px]">{{ kdkmp_ai_model() }}</span>
                                            <span x-show="loading" x-cloak>⏳ Memindai AI...</span>
                                        </button>
                                    @endif
                                    <button type="button" @click="runBrowserOcr()" :disabled="ocrLoading"
                                            class="px-3.5 py-1.5 rounded-xl bg-teal-700 hover:bg-teal-800 disabled:opacity-50 text-white font-bold cursor-pointer">
                                        <span x-show="!ocrLoading">📖 Baca Teks Foto (OCR)</span>
                                        <span x-show="ocrLoading" x-text="`Membaca (${ocrProgress}%)...`"></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div x-show="!cameraOpen && !imageDataUrl" class="py-10 text-center rounded-xl border-2 border-dashed border-slate-300 bg-white text-slate-400">
                            Pilih foto / foto langsung KTP atau Kartu Keluarga.<br>
                            <span class="text-[10px]">Pastikan tulisan NIK, No. KK &amp; Nama terlihat terang dan jelas.</span>
                        </div>

                        <div x-show="ocrStatusText" class="text-[11px] font-semibold text-[#134E5E]" x-text="ocrStatusText"></div>
                    </div>

                    <!-- Kolom Kanan: Teks OCR (Editable / Manual Paste) -->
                    <div class="p-4 rounded-2xl border border-slate-200 bg-white space-y-2 flex flex-col">
                        <div class="flex items-center justify-between gap-2">
                            <label class="font-bold text-slate-700">Teks Hasil OCR / Tempel Teks KTP atau KK</label>
                            <button type="button" x-show="rawText" @click="rawText = ''" class="text-[11px] text-rose-600 font-semibold cursor-pointer">Bersihkan</button>
                        </div>
                        <textarea
                            x-model="rawText"
                            rows="9"
                            placeholder="Hasil baca otomatis OCR akan muncul di sini.&#10;&#10;Anda juga dapat menempelkan teks KTP/KK langsung dari Google Lens atau ketik cepat, contoh:&#10;NIK : 3328105408850001&#10;Nama : SITI AMINAH&#10;Alamat : JL. RAYA LAWATAN&#10;RT/RW : 002/001&#10;Kel/Desa : LAWATAN"
                            class="w-full flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono leading-relaxed focus:border-[#134E5E] focus:outline-none"
                        ></textarea>
                        <p class="text-[10px] text-slate-500">Bila foto buram, perbaiki teks di atas sebelum menekan <strong>Ekstrak &amp; Cocokkan ke Database</strong>.</p>
                    </div>
                </div>
            </div>

            <!-- STEP 2: 1-by-1 Match & Preview Before Save -->
            <template x-if="step === 2 && activeItem()">
                <div class="space-y-4">
                    <!-- Queue Switcher (for KK multi-members or 1/1 clarity) -->
                    <div class="flex flex-wrap items-center justify-between gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] font-bold text-slate-600 mr-1">Antrean (1 per 1):</span>
                            <template x-for="(cand, idx) in candidates" :key="cand.uid || idx">
                                <button type="button" @click="activeIdx = idx; errorMsg = ''"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer flex items-center gap-1"
                                        :class="activeIdx === idx
                                            ? 'bg-[#134E5E] text-white border-[#134E5E]'
                                            : (cand.state === 'saved' ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : (cand.state === 'skipped' ? 'bg-slate-200 text-slate-500 border-slate-300' : 'bg-white text-slate-700 border-slate-300'))">
                                    <span x-text="`${idx + 1}. ${cand.nama_lengkap || 'Tanpa Nama'}`" class="max-w-[130px] truncate"></span>
                                    <span x-show="cand.state === 'saved'">✓</span>
                                    <span x-show="cand.state === 'skipped'">↷</span>
                                </button>
                            </template>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" @click="activeIdx = Math.max(0, activeIdx - 1)" :disabled="activeIdx <= 0" class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white disabled:opacity-40 cursor-pointer font-bold">‹</button>
                            <button type="button" @click="activeIdx = Math.min(candidates.length - 1, activeIdx + 1)" :disabled="activeIdx >= candidates.length - 1" class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white disabled:opacity-40 cursor-pointer font-bold">›</button>
                        </div>
                    </div>

                    <!-- Kartu Status Pencocokan Database -->
                    <div class="p-3.5 rounded-2xl border space-y-2.5"
                         :class="activeItem().db_match?.status === 'exact_nik'
                            ? 'bg-sky-50 border-sky-300'
                            : (activeItem().db_match?.status === 'name_similar' ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200')">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span x-show="activeItem().db_match?.status === 'exact_nik'" class="px-2.5 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-extrabold">🔵 NIK SUDAH TERDAFTAR DI DATABASE</span>
                                <span x-show="activeItem().db_match?.status === 'name_similar'" class="px-2.5 py-0.5 rounded-full bg-amber-600 text-white text-[10px] font-extrabold">🟡 DITEMUKAN NAMA MIRIP DI DATABASE</span>
                                <span x-show="activeItem().db_match?.status === 'new'" class="px-2.5 py-0.5 rounded-full bg-[#16A34A] text-white text-[10px] font-extrabold">🟢 DATA BARU — BELUM ADA DI DATABASE</span>
                            </div>
                            <span x-show="activeItem().state === 'saved'" class="px-2.5 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-extrabold">✅ SUDAH DISIMPAN</span>
                        </div>

                        <!-- Exact NIK match box -->
                        <template x-if="activeItem().db_match?.status === 'exact_nik' && activeItem().db_match?.matched">
                            <div class="p-3 rounded-xl bg-white border border-sky-200 space-y-2 text-[11px]">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <span class="text-slate-500">Terdaftar a.n.:</span>
                                        <strong class="text-slate-900" x-text="activeItem().db_match.matched.nama_lengkap"></strong>
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold" x-text="activeItem().db_match.matched.asal_wilayah"></span>
                                    </div>
                                    <span class="font-mono text-slate-500" x-text="`NIK DB: ${activeItem().db_match.matched.nik_masked}`"></span>
                                </div>
                                <div class="text-slate-500">
                                    Alamat DB: <span class="font-mono font-bold text-sky-800" x-text="activeItem().db_match.matched.rt_rw_label || '-'"></span> &bull; <span class="text-slate-700" x-text="activeItem().db_match.matched.alamat_singkat || '-'"></span>
                                    &bull; WA: <span class="text-slate-700" x-text="activeItem().db_match.matched.no_whatsapp || '-'"></span>
                                </div>
                                <div class="flex flex-wrap gap-3 pt-1">
                                    <label class="inline-flex items-center gap-1.5 font-bold text-sky-900 cursor-pointer">
                                        <input type="radio" x-model="activeItem().save_mode" value="update">
                                        <span>Perbarui Data Terdaftar Ini</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 font-semibold text-slate-600 cursor-pointer">
                                        <input type="radio" x-model="activeItem().save_mode" value="create">
                                        <span>Simpan Baru (harus ubah NIK jika berbeda)</span>
                                    </label>
                                </div>
                            </div>
                        </template>

                        <!-- Similar Name match list -->
                        <template x-if="activeItem().db_match?.status === 'name_similar'">
                            <div class="space-y-1.5 text-[11px]">
                                <div class="text-amber-900 font-semibold">Pilih kandidat jika orang ini sama dengan data yang sudah terdaftar:</div>
                                <div class="space-y-1">
                                    <template x-for="sim in (activeItem().db_match.similar || [])" :key="sim.id">
                                        <div class="p-2 rounded-xl bg-white border border-amber-200 flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <strong class="text-slate-900" x-text="sim.nama_lengkap"></strong>
                                                <span class="text-slate-500" x-text="`(${sim.asal_wilayah} • NIK: ${sim.nik_masked} • ${sim.alamat_singkat || '-'})`"></span>
                                            </div>
                                            <button type="button" @click="pickSimilarForUpdate(sim)"
                                                    class="px-2.5 py-1 rounded-lg text-[10px] font-bold cursor-pointer transition"
                                                    :class="activeItem().save_mode === 'update' && activeItem().target_customer_id === sim.id ? 'bg-sky-600 text-white' : 'bg-amber-100 hover:bg-amber-200 text-amber-900'">
                                                <span x-text="activeItem().save_mode === 'update' && activeItem().target_customer_id === sim.id ? '✓ Terpilih untuk Update' : 'Perbarui Data Ini'"></span>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                                <label class="inline-flex items-center gap-1.5 pt-1 font-bold text-emerald-800 cursor-pointer">
                                    <input type="radio" x-model="activeItem().save_mode" value="create" @change="activeItem().target_customer_id = null">
                                    <span>Orang Berbeda — Tetap Simpan Sebagai Data Baru</span>
                                </label>
                            </div>
                        </template>
                    </div>

                    <!-- Form Preview & Koreksi Data (1 Orang) -->
                    <div class="p-4 rounded-2xl border border-slate-200 bg-white space-y-3">
                        <div class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-[11px] text-amber-900 font-semibold">
                            🔍 Mohon cek kembali seluruh hasil baca di bawah ini (terutama <strong>16 digit NIK</strong>, <strong>No. KK</strong>, ejaan <strong>Nama Lengkap</strong>, dan <strong>Alamat</strong>) sebelum menekan tombol simpan.
                        </div>
                        <div class="grid sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold mb-1">Nama Lengkap *</label>
                                <input type="text" x-model="activeItem().nama_lengkap" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold mb-1">Asal Wilayah *</label>
                                <select x-model="activeItem().asal_wilayah" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                                    <option value="Warga Desa">Warga Desa</option>
                                    <option value="Luar Desa">Luar Desa</option>
                                </select>
                                <template x-if="activeItem().wilayah_check && activeItem().wilayah_check.badge_message">
                                    <div class="mt-1 px-2 py-1 rounded-lg text-[10px] font-bold border leading-tight"
                                         :class="activeItem().wilayah_check.matched ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-900 border-amber-200'"
                                         x-text="activeItem().wilayah_check.badge_message"></div>
                                </template>
                            </div>
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-[11px] font-bold">NIK (16 Digit)</label>
                                    <span class="text-[10px] font-bold"
                                          :class="(activeItem().nik || '').replace(/\D/g, '').length === 16 ? 'text-emerald-700' : 'text-amber-600'"
                                          x-text="`${(activeItem().nik || '').replace(/\D/g, '').length}/16 digit`"></span>
                                </div>
                                <div class="flex gap-1.5">
                                    <input type="text" maxlength="16" x-model="activeItem().nik" placeholder="16 digit angka" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                                    <button type="button" @click="recheckActiveMatch()" :disabled="loading"
                                            class="shrink-0 px-2.5 py-2 rounded-xl border border-teal-600 text-teal-800 hover:bg-teal-50 text-[11px] font-bold cursor-pointer"
                                            title="Cocokkan ulang NIK/Nama ke database">
                                        🔄 Cek DB
                                    </button>
                                </div>
                            </div>
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-[11px] font-bold">No. KK (16 Digit)</label>
                                    <span class="text-[10px] font-bold text-slate-400"
                                          x-text="`${(activeItem().kk || '').replace(/\D/g, '').length}/16 digit`"></span>
                                </div>
                                <input type="text" maxlength="16" x-model="activeItem().kk" placeholder="16 digit angka (opsional)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold mb-1">No. WhatsApp</label>
                                <input type="text" x-model="activeItem().no_whatsapp" placeholder="08... (opsional)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[11px] font-bold mb-1">
                                        RT (3 Digit) <span x-show="activeItem().asal_wilayah === 'Warga Desa'" class="text-rose-600">*</span>
                                    </label>
                                    <input type="text" maxlength="3" inputmode="numeric"
                                           x-model="activeItem().rt"
                                           @blur="activeItem().rt = padRtRw(activeItem().rt)"
                                           placeholder="001"
                                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold mb-1">
                                        RW (3 Digit) <span x-show="activeItem().asal_wilayah === 'Warga Desa'" class="text-rose-600">*</span>
                                    </label>
                                    <input type="text" maxlength="3" inputmode="numeric"
                                           x-model="activeItem().rw"
                                           @blur="activeItem().rw = padRtRw(activeItem().rw)"
                                           placeholder="005"
                                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                                </div>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold mb-1">Alamat / Dusun / Jalan</label>
                                <input type="text" x-model="activeItem().alamat_singkat" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                        </div>

                        <div class="grid sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                            <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
                                <label class="inline-flex items-center gap-2 font-bold text-[#134E5E] cursor-pointer">
                                    <input type="checkbox" x-model="activeItem().is_anggota_koperasi" class="rounded border-slate-300 text-[#134E5E]">
                                    <span>Anggota Koperasi</span>
                                </label>
                                <div x-show="activeItem().is_anggota_koperasi" class="grid grid-cols-2 gap-2">
                                    <input type="date" x-model="activeItem().tanggal_bergabung" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]" title="Tanggal Bergabung">
                                    <input type="text" x-model="activeItem().nomor_anggota" placeholder="No. Anggota" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]">
                                </div>
                            </div>
                            <div class="p-3 rounded-xl border border-amber-200 bg-amber-50/40 space-y-2">
                                <label class="inline-flex items-center gap-2 font-bold text-amber-800 cursor-pointer">
                                    <input type="checkbox" x-model="activeItem().is_petani_erdkk" class="rounded border-slate-300 text-amber-600">
                                    <span>Petani e-RDKK (Pupuk Subsidi)</span>
                                </label>
                                <div x-show="activeItem().is_petani_erdkk" class="grid grid-cols-2 gap-2">
                                    <input type="text" x-model="activeItem().nama_poktan" placeholder="Nama Poktan" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]">
                                    <input type="text" x-model="activeItem().no_reg_erdkk" placeholder="No. Reg e-RDKK" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]">
                                    <input type="number" step="0.01" x-model="activeItem().luas_lahan_ha" placeholder="Luas (Ha)" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]">
                                    <input type="number" step="0.01" x-model="activeItem().kuota_pupuk_kg" placeholder="Kuota (Kg)" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- STEP 3: Completion Summary -->
            <div x-show="step === 3" class="py-8 text-center space-y-4">
                <div class="w-14 h-14 mx-auto rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-2xl">✅</div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-800">Pemeriksaan &amp; Penyimpanan Scan Selesai!</h3>
                    <p class="text-xs text-slate-500 mt-1">
                        Total <strong class="text-emerald-700" x-text="savedCount"></strong> data konsumen/anggota/petani berhasil disimpan ke database.
                    </p>
                </div>
                <div class="flex flex-wrap justify-center gap-2.5 pt-2">
                    <button type="button" @click="resetAll()" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold cursor-pointer">
                        📷 Scan KTP / KK Lainnya
                    </button>
                    <button type="button" @click="window.location.reload()" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer">
                        🔄 Selesai &amp; Muat Ulang Tabel
                    </button>
                </div>
            </div>
        </div>

        <!-- Footer Controls -->
        <div x-show="step !== 3" class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div>
                <button x-show="step === 2" type="button" @click="step = 1; errorMsg = ''" class="px-3.5 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-white font-bold cursor-pointer">
                    ← Scan Ulang Foto / Teks
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-600 hover:bg-white font-bold cursor-pointer">
                    Tutup
                </button>
                <button x-show="step === 1" type="button" @click="parseAndMatchDb()" :disabled="loading || ocrLoading"
                        class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 text-white font-bold shadow-xs cursor-pointer">
                    <span x-show="!loading">🔍 Ekstrak &amp; Cocokkan ke Database</span>
                    <span x-show="loading">Mencocokkan data...</span>
                </button>
                <button x-show="step === 2" type="button" @click="skipCurrent()" :disabled="loading"
                        class="px-3.5 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 font-bold cursor-pointer">
                    Lewati Orang Ini ↷
                </button>
                <button x-show="step === 2" type="button" @click="saveCurrent()" :disabled="loading"
                        class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-50 text-white font-bold shadow-xs cursor-pointer">
                    <span x-show="!loading" x-text="activeIdx + 1 < candidates.length ? '💾 Simpan & Lanjut Berikutnya' : '💾 Simpan Data Ini'"></span>
                    <span x-show="loading">Menyimpan...</span>
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    window.Alpine.data('ktpKkScanModal', () => ({
        open: false,
        step: 1,
        docType: 'auto',
        imageDataUrl: '',
        rawText: '',
        ocrLoading: false,
        ocrProgress: 0,
        ocrStatusText: '',
        cameraOpen: false,
        cameraStream: null,
        loading: false,
        errorMsg: '',
        parseUrl: @js(route('master.konsumen.scan.parse')),
        matchUrl: @js(route('master.konsumen.scan.match')),
        saveUrl: @js(route('master.konsumen.scan.save')),
        candidates: [],
        activeIdx: 0,
        savedCount: 0,

        openModal() {
            this.resetAll();
            this.open = true;
        },
        closeModal() {
            if (this.loading || this.ocrLoading) return;
            this.stopCamera();
            const reloadNeeded = this.savedCount > 0;
            this.open = false;
            if (reloadNeeded) {
                window.location.reload();
            }
        },
        resetAll() {
            this.stopCamera();
            this.step = 1;
            this.docType = 'auto';
            this.imageDataUrl = '';
            this.rawText = '';
            this.ocrLoading = false;
            this.ocrProgress = 0;
            this.ocrStatusText = '';
            this.loading = false;
            this.errorMsg = '';
            this.candidates = [];
            this.activeIdx = 0;
            this.savedCount = 0;
            if (this.$refs.scanFileInput) this.$refs.scanFileInput.value = '';
        },
        onFileSelected(e) {
            const file = e.target.files?.[0];
            if (!file) return;
            this.errorMsg = '';
            const reader = new FileReader();
            reader.onload = (ev) => {
                this.imageDataUrl = String(ev.target?.result || '');
            };
            reader.readAsDataURL(file);
        },
        async toggleCamera() {
            if (this.cameraOpen) {
                this.stopCamera();
                return;
            }
            this.errorMsg = '';
            if (!navigator.mediaDevices?.getUserMedia) {
                this.errorMsg = 'Kamera browser tidak tersedia pada perangkat atau konteks ini. Silakan pilih foto langsung.';
                return;
            }
            try {
                this.cameraStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' }, width: { ideal: 1600 }, height: { ideal: 1200 } },
                    audio: false
                });
                this.cameraOpen = true;
                this.$nextTick(() => {
                    if (this.$refs.cameraVideo) {
                        this.$refs.cameraVideo.srcObject = this.cameraStream;
                    }
                });
            } catch (err) {
                this.errorMsg = 'Izin kamera ditolak atau tidak ditemukan. Gunakan tombol pilih file foto.';
            }
        },
        stopCamera() {
            if (this.cameraStream) {
                this.cameraStream.getTracks().forEach(t => t.stop());
                this.cameraStream = null;
            }
            this.cameraOpen = false;
        },
        captureCameraPhoto() {
            const video = this.$refs.cameraVideo;
            if (!video || !video.videoWidth) return;
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            this.imageDataUrl = canvas.toDataURL('image/jpeg', 0.92);
            this.stopCamera();
        },
        rotatePreview(deg) {
            if (!this.imageDataUrl) return;
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                const rad = (deg * Math.PI) / 180;
                const swap = Math.abs(deg) === 90;
                canvas.width = swap ? img.height : img.width;
                canvas.height = swap ? img.width : img.height;
                const ctx = canvas.getContext('2d');
                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate(rad);
                ctx.drawImage(img, -img.width / 2, -img.height / 2);
                this.imageDataUrl = canvas.toDataURL('image/jpeg', 0.92);
            };
            img.src = this.imageDataUrl;
        },
        preprocessImageForOcr(dataUrl) {
            return new Promise((resolve) => {
                const img = new Image();
                img.onload = () => {
                    const maxDim = 2000;
                    const scale = Math.min(2, Math.max(1, maxDim / Math.max(img.width, img.height)));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.round(img.width * scale);
                    canvas.height = Math.round(img.height * scale);
                    const ctx = canvas.getContext('2d');
                    ctx.filter = 'grayscale(100%) contrast(140%)';
                    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                    resolve(canvas.toDataURL('image/png'));
                };
                img.src = dataUrl;
            });
        },
        async ensureTesseract() {
            if (window.Tesseract) return window.Tesseract;
            await new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
                s.onload = resolve;
                s.onerror = () => reject(new Error('Gagal memuat library OCR Tesseract.js (periksa koneksi internet)'));
                document.head.appendChild(s);
            });
            return window.Tesseract;
        },
        async runGeminiAiOcr() {
            if (!this.imageDataUrl) {
                this.errorMsg = 'Pilih atau ambil foto KTP/KK terlebih dahulu.';
                return;
            }
            this.loading = true;
            this.errorMsg = '';
            this.ocrStatusText = 'Mengirim foto terkompresi ke Gemini AI...';
            try {
                const res = await fetch('{{ route('ai.scan-ktp-kk') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: JSON.stringify({
                        photo_data_url: this.imageDataUrl,
                        doc_type: this.docType,
                        context: 'customer'
                    })
                });
                const json = await res.json();
                if (res.status === 429 && json.quota_exhausted) {
                    this.closeModal();
                    window.showGeminiQuotaExhaustedModal?.(json.exhausted_until_iso, json.message, json.reset_time_wib);
                    return;
                }
                if (!res.ok || !json.ok) {
                    this.errorMsg = json.message || 'Gagal membaca KTP/KK via Gemini AI.';
                    return;
                }
                const people = Array.isArray(json.people) ? json.people : [];
                if (people.length === 0) {
                    this.errorMsg = 'Tidak ada data KTP/KK yang terbaca oleh AI. Gunakan foto yang lebih jelas.';
                    return;
                }
                if (json.doc_type) this.docType = json.doc_type;

                const mappedCandidates = await Promise.all(people.map(async (p, idx) => {
                    const nikDigits = p.nik ? String(p.nik).replace(/\D/g, '').slice(0, 16) : '';
                    const kkDigits = (p.no_kk || json.no_kk || '').replace(/\D/g, '').slice(0, 16);
                    let dbMatch = { status: 'new', label: 'Belum Terdaftar (Data Baru)', matched: null, similar: [] };
                    try {
                        const mRes = await fetch(this.matchUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                            },
                            body: JSON.stringify({ nik: nikDigits, nama_lengkap: p.nama_lengkap || '' })
                        });
                        const mJson = await mRes.json();
                        if (mRes.ok && mJson.ok && mJson.db_match) {
                            dbMatch = mJson.db_match;
                        }
                    } catch (err) {}

                    const isExact = dbMatch.status === 'exact_nik' && dbMatch.matched;
                    const matched = dbMatch.matched || null;
                    const alamatParts = [
                        p.alamat || '',
                        p.kel_desa ? ('Desa ' + p.kel_desa) : '',
                        p.kecamatan ? ('Kec. ' + p.kecamatan) : '',
                    ].filter(Boolean);

                    return {
                        uid: 'ai-cand-' + idx + '-' + Date.now(),
                        source_type: this.docType || 'ktp',
                        nama_lengkap: p.nama_lengkap || '',
                        nik: nikDigits,
                        kk: kkDigits,
                        asal_wilayah: p.asal_wilayah || 'Warga Desa',
                        wilayah_check: p.wilayah_check || null,
                        rt: this.padRtRw(p.rt || ''),
                        rw: this.padRtRw(p.rw || ''),
                        alamat_singkat: alamatParts.join(', '),
                        no_whatsapp: isExact ? (matched.no_whatsapp || '') : '',
                        is_anggota_koperasi: isExact ? !!matched.is_anggota_koperasi : false,
                        tanggal_bergabung: isExact ? (matched.tanggal_bergabung || '') : '',
                        nomor_anggota: isExact ? (matched.nomor_anggota || '') : '',
                        is_petani_erdkk: isExact ? !!matched.is_petani_erdkk : false,
                        nama_poktan: isExact ? (matched.nama_poktan || '') : '',
                        no_reg_erdkk: isExact ? (matched.no_reg_erdkk || '') : '',
                        luas_lahan_ha: isExact ? (matched.luas_lahan_ha || '') : '',
                        kuota_pupuk_kg: isExact ? (matched.kuota_pupuk_kg || '') : '',
                        db_match: dbMatch,
                        state: 'pending',
                        save_mode: isExact ? 'update' : 'create',
                        target_customer_id: isExact ? matched.id : null,
                    };
                }));

                this.candidates = mappedCandidates;
                this.activeIdx = 0;
                this.savedCount = 0;
                this.step = 2;
                window.showToast?.('success', `${mappedCandidates.length} data KTP/KK siap diverifikasi dan disimpan ke database.`);
            } catch (e) {
                this.errorMsg = 'Terjadi kesalahan jaringan saat memindai KTP/KK via AI.';
            } finally {
                this.loading = false;
            }
        },
        async runBrowserOcr() {
            if (!this.imageDataUrl) {
                this.errorMsg = 'Pilih atau ambil foto KTP/KK terlebih dahulu.';
                return;
            }
            this.ocrLoading = true;
            this.ocrProgress = 5;
            this.ocrStatusText = 'Mempersiapkan mesin OCR browser...';
            this.errorMsg = '';

            try {
                const Tesseract = await this.ensureTesseract();
                this.ocrStatusText = 'Meningkatkan kontras teks foto...';
                const processedDataUrl = await this.preprocessImageForOcr(this.imageDataUrl);
                const result = await Tesseract.recognize(processedDataUrl, 'ind+eng', {
                    logger: (m) => {
                        if (m.status === 'recognizing text' && typeof m.progress === 'number') {
                            this.ocrProgress = Math.max(10, Math.round(m.progress * 100));
                            this.ocrStatusText = `Membaca teks KTP/KK... ${this.ocrProgress}%`;
                        }
                    }
                });
                const text = (result?.data?.text || '').trim();
                if (!text) {
                    this.errorMsg = 'Teks tidak terbaca jelas dari foto. Coba putar/perjelas foto atau tempel teks manual dari Google Lens.';
                } else {
                    this.rawText = text;
                    this.ocrStatusText = 'Pembacaan OCR selesai! Silakan periksa atau langsung klik Ekstrak & Cocokkan.';
                }
            } catch (err) {
                this.errorMsg = (err?.message || 'OCR gagal dijalankan.') + ' Anda tetap bisa menempel teks KTP/KK secara manual di kotak bawah.';
            } finally {
                this.ocrLoading = false;
            }
        },
        async parseAndMatchDb() {
            if (!this.rawText || this.rawText.trim().length < 5) {
                this.errorMsg = 'Silakan jalankan "Baca Teks Foto (OCR)" atau isi/tempel teks KTP/KK terlebih dahulu.';
                return;
            }
            this.loading = true;
            this.errorMsg = '';
            try {
                const res = await fetch(this.parseUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: JSON.stringify({ raw_text: this.rawText, doc_type: this.docType })
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.errorMsg = json.message || 'Gagal mengekstrak data KTP/KK.';
                    return;
                }
                const list = json.data?.candidates || [];
                this.candidates = list.map((c) => {
                    const matched = c.db_match?.matched || null;
                    const isExact = c.db_match?.status === 'exact_nik';
                    return {
                        uid: c.uid,
                        state: 'pending',
                        nama_lengkap: c.nama_lengkap || '',
                        asal_wilayah: c.asal_wilayah || 'Warga Desa',
                        rt: c.rt || '',
                        rw: c.rw || '',
                        nik: c.nik || '',
                        kk: c.kk || '',
                        no_whatsapp: c.no_whatsapp || (isExact ? (matched?.no_whatsapp || '') : ''),
                        alamat_singkat: c.alamat_singkat || '',
                        is_anggota_koperasi: isExact ? !!matched?.is_anggota_koperasi : false,
                        tanggal_bergabung: isExact ? (matched?.tanggal_bergabung || '') : '',
                        nomor_anggota: isExact ? (matched?.nomor_anggota || '') : '',
                        is_petani_erdkk: isExact ? !!matched?.is_petani_erdkk : false,
                        nama_poktan: isExact ? (matched?.nama_poktan || '') : '',
                        no_reg_erdkk: isExact ? (matched?.no_reg_erdkk || '') : '',
                        luas_lahan_ha: isExact ? (matched?.luas_lahan_ha || '') : '',
                        kuota_pupuk_kg: isExact ? (matched?.kuota_pupuk_kg || '') : '',
                        db_match: c.db_match || { status: 'new', label: 'Belum Terdaftar', matched: null, similar: [] },
                        save_mode: isExact ? 'update' : 'create',
                        target_customer_id: isExact ? (matched?.id || null) : null,
                    };
                });
                this.activeIdx = 0;
                this.step = 2;
            } catch (e) {
                this.errorMsg = 'Terjadi kesalahan jaringan saat mencocokkan data ke database.';
            } finally {
                this.loading = false;
            }
        },
        padRtRw(val) {
            const digits = String(val || '').replace(/\D/g, '').slice(0, 3);
            if (!digits) return '';
            const num = parseInt(digits, 10);
            if (!num || num < 1) return '';
            return String(num).padStart(3, '0');
        },
        activeItem() {
            return this.candidates[this.activeIdx] || null;
        },
        async recheckActiveMatch() {
            const item = this.activeItem();
            if (!item) return;
            this.loading = true;
            this.errorMsg = '';
            try {
                const res = await fetch(this.matchUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: JSON.stringify({ nik: item.nik, nama_lengkap: item.nama_lengkap })
                });
                const json = await res.json();
                if (res.ok && json.ok) {
                    item.db_match = json.db_match;
                    if (json.db_match?.status === 'exact_nik' && json.db_match?.matched) {
                        item.save_mode = 'update';
                        item.target_customer_id = json.db_match.matched.id;
                    } else if (json.db_match?.status === 'new') {
                        item.save_mode = 'create';
                        item.target_customer_id = null;
                    }
                }
            } catch (e) {
                this.errorMsg = 'Gagal mengecek kecocokan database.';
            } finally {
                this.loading = false;
            }
        },
        pickSimilarForUpdate(matchedCustomer) {
            const item = this.activeItem();
            if (!item || !matchedCustomer) return;
            item.save_mode = 'update';
            item.target_customer_id = matchedCustomer.id;
            if (!item.no_whatsapp && matchedCustomer.no_whatsapp) item.no_whatsapp = matchedCustomer.no_whatsapp;
            if (!item.rt && matchedCustomer.rt) item.rt = matchedCustomer.rt;
            if (!item.rw && matchedCustomer.rw) item.rw = matchedCustomer.rw;
            if (!item.alamat_singkat && matchedCustomer.alamat_singkat) item.alamat_singkat = matchedCustomer.alamat_singkat;
            item.is_anggota_koperasi = !!matchedCustomer.is_anggota_koperasi;
            item.tanggal_bergabung = matchedCustomer.tanggal_bergabung || '';
            item.nomor_anggota = matchedCustomer.nomor_anggota || '';
            item.is_petani_erdkk = !!matchedCustomer.is_petani_erdkk;
            item.nama_poktan = matchedCustomer.nama_poktan || '';
            item.no_reg_erdkk = matchedCustomer.no_reg_erdkk || '';
            item.luas_lahan_ha = matchedCustomer.luas_lahan_ha || '';
            item.kuota_pupuk_kg = matchedCustomer.kuota_pupuk_kg || '';
        },
        moveNextPendingOrStep() {
            const nextPending = this.candidates.findIndex((c, idx) => idx > this.activeIdx && c.state === 'pending');
            if (nextPending !== -1) {
                this.activeIdx = nextPending;
                return;
            }
            const anyPending = this.candidates.findIndex(c => c.state === 'pending');
            if (anyPending !== -1) {
                this.activeIdx = anyPending;
                return;
            }
            if (this.activeIdx + 1 < this.candidates.length) {
                this.activeIdx++;
            } else {
                this.step = 3;
            }
        },
        skipCurrent() {
            const item = this.activeItem();
            if (item && item.state === 'pending') {
                item.state = 'skipped';
            }
            this.moveNextPendingOrStep();
        },
        async saveCurrent() {
            const item = this.activeItem();
            if (!item) return;
            if (!item.nama_lengkap || item.nama_lengkap.trim() === '') {
                this.errorMsg = 'Nama Lengkap wajib diisi sebelum menyimpan.';
                return;
            }
            this.loading = true;
            this.errorMsg = '';
            try {
                const res = await fetch(this.saveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: JSON.stringify({
                        save_mode: item.save_mode,
                        target_customer_id: item.target_customer_id,
                        nama_lengkap: item.nama_lengkap,
                        asal_wilayah: item.asal_wilayah,
                        rt: this.padRtRw(item.rt || '') || null,
                        rw: this.padRtRw(item.rw || '') || null,
                        no_whatsapp: item.no_whatsapp || null,
                        nik: (item.nik || '').replace(/\D/g, '').slice(0, 16) || null,
                        kk: (item.kk || '').replace(/\D/g, '').slice(0, 16) || null,
                        alamat_singkat: item.alamat_singkat,
                        is_anggota_koperasi: item.is_anggota_koperasi ? 1 : 0,
                        tanggal_bergabung: item.tanggal_bergabung || null,
                        nomor_anggota: item.nomor_anggota || null,
                        is_petani_erdkk: item.is_petani_erdkk ? 1 : 0,
                        nama_poktan: item.nama_poktan || null,
                        no_reg_erdkk: item.no_reg_erdkk || null,
                        luas_lahan_ha: item.luas_lahan_ha || null,
                        kuota_pupuk_kg: item.kuota_pupuk_kg || null,
                    })
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                    this.errorMsg = firstErr || json.message || 'Gagal menyimpan data.';
                    return;
                }
                item.state = 'saved';
                this.savedCount++;
                window.showToast?.('success', json.message || 'Data tersimpan.');
                this.moveNextPendingOrStep();
            } catch (e) {
                this.errorMsg = 'Terjadi kesalahan jaringan saat menyimpan data.';
            } finally {
                this.loading = false;
            }
        }
    }));
});
</script>
@endpush

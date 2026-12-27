    @auth
    <!-- MODAL 1: Form "+ Isi Buku Tamu" (Wajib Login + Kompresi Canvas + Honeypot) -->
    <div x-show="createOpen" x-cloak @keydown.escape.window="createOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/65 backdrop-blur-xs">
        <div @click.outside="createOpen = false"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                <div>
                    <h3 class="text-base font-extrabold text-[#0F4C5C]">Isi Buku Tamu &amp; Dokumentasi</h3>
                    <p class="text-[11px] text-slate-500">Catat kedatangan Anda. Foto dokumentasi otomatis dikompresi (&le; 1 MB) ke Telegram Cloud.</p>
                </div>
                <button type="button" @click="createOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-200 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>

            <form action="{{ route('buku-tamu.store') }}" method="POST" enctype="multipart/form-data"
                  @submit="submitting = true"
                  @kdkmp-modal-ajax-error.window="submitting = false"
                  class="p-5 overflow-y-auto space-y-4 text-xs">
                @csrf
                <!-- Honeypot tersembunyi anti-spam bot -->
                <div class="hidden" aria-hidden="true">
                    <label>Jangan isi kolom ini</label>
                    <input type="text" name="website_hp" tabindex="-1" autocomplete="off" value="">
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tanggal Kunjungan</label>
                        <input type="date" name="visit_date" value="{{ old('visit_date', $nowWib->toDateString()) }}"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Jam Kedatangan (WIB)</label>
                        <input type="time" name="visit_time" value="{{ old('visit_time', $nowWib->format('H:i')) }}"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama Lengkap Tamu <span class="text-rose-500">*</span></label>
                        <input type="text" name="guest_name" value="{{ old('guest_name') }}" required placeholder="Nama lengkap..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        @error('guest_name') <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Jabatan / Posisi</label>
                        <input type="text" name="position" value="{{ old('position') }}" placeholder="Contoh: Babinsa / PIC Lapangan"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>

                    <div class="sm:col-span-2 space-y-2">
                        <label class="block font-bold text-slate-700">Asal Instansi / Lembaga / Perusahaan</label>
                        <input type="text" name="institution" x-model="institutionInput" placeholder="Pilih saran di bawah atau ketik instansi..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($institutions as $inst)
                                <button type="button" @click="institutionInput = @js($inst)"
                                        :class="institutionInput === @js($inst) ? 'bg-[#0F4C5C] text-white border-[#0F4C5C]' : 'bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200'"
                                        class="px-2.5 py-1 rounded-full border text-[11px] font-semibold transition cursor-pointer">
                                    {{ $inst }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" placeholder="08..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Diterima Oleh (Petugas KDKMP)</label>
                        <input type="text" name="host_received_by" value="{{ old('host_received_by') }}" placeholder="Nama petugas penerima..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Maksud &amp; Tujuan Kunjungan <span class="text-rose-500">*</span></label>
                        <textarea name="purpose" rows="2" required placeholder="Tuliskan maksud dan tujuan kunjungan..."
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">{{ old('purpose') }}</textarea>
                        @error('purpose') <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Catatan Tindak Lanjut <span class="font-normal text-slate-400">(Opsional)</span></label>
                        <textarea name="notes" rows="2" placeholder="Hasil koordinasi / catatan tambahan..."
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">{{ old('notes') }}</textarea>
                    </div>

                    <!-- Unggah Foto Dokumentasi (Canvas Max 1600px, Maks 5 Foto) -->
                    <div class="sm:col-span-2 p-3.5 rounded-2xl bg-slate-50 border border-dashed border-slate-300 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <div class="font-bold text-slate-700">Foto Dokumentasi Kunjungan (Opsional, Maks. 5 Foto)</div>
                                <div class="text-[11px] text-slate-500">Dikompresi otomatis (maks 1600px, &le; 1 MB/foto) dan disimpan aman ke Telegram Cloud.</div>
                            </div>
                            <label class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-[#0F4C5C] font-bold text-[11px] cursor-pointer flex-shrink-0">
                                + Pilih Foto
                                <input type="file" accept="image/*" multiple class="hidden" @change="handlePhotoSelect($event)">
                            </label>
                        </div>

                        <div x-show="compressingPhotos" x-cloak class="text-[11px] text-[#0F4C5C] font-semibold">Mengompresi foto di browser...</div>

                        <div x-show="previewPhotos.length > 0" x-cloak class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                            <template x-for="(p, i) in previewPhotos" :key="'gbp-' + i">
                                <div class="relative rounded-xl overflow-hidden border border-slate-200 bg-white aspect-square">
                                    <img :src="p.dataUrl" alt="Preview" class="w-full h-full object-cover">
                                    <button type="button" @click="removePhoto(i)"
                                            class="absolute top-1 right-1 w-5 h-5 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center cursor-pointer">
                                        &times;
                                    </button>
                                    <input type="hidden" name="canvas_photos[]" :value="p.dataUrl">
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="createOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-600 font-bold cursor-pointer">Batal</button>
                    <button type="submit" :disabled="submitting || compressingPhotos"
                            class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-[#15803d] disabled:opacity-50 text-white font-extrabold cursor-pointer">
                        <span x-show="!submitting">Simpan Buku Tamu</span>
                        <span x-show="submitting" x-cloak>Menyimpan...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endauth

    <!-- MODAL 2: Detail Kunjungan & Galeri Foto -->
    <div x-show="detailOpen" x-cloak @keydown.escape.window="detailOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/65 backdrop-blur-xs">
        <div @click.outside="detailOpen = false"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <div>
                    <h3 class="text-base font-extrabold text-[#0F4C5C]">Detail Kunjungan Tamu</h3>
                    <p class="text-[11px] text-slate-500 font-mono" x-text="(detailItem.visit_date_fmt || '-') + ' • ' + (detailItem.visit_time || '-') + ' WIB'"></p>
                </div>
                <button type="button" @click="detailOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>
            <div class="p-5 space-y-4 text-xs">
                <div class="grid sm:grid-cols-2 gap-3">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Nama Tamu &amp; Jabatan</div>
                        <div class="font-extrabold text-slate-800 mt-0.5" x-text="detailItem.guest_name || '-'"></div>
                        <div class="text-slate-500 mt-0.5" x-text="detailItem.position || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Instansi &amp; Kontak</div>
                        <div class="font-bold text-[#0F4C5C] mt-0.5" x-text="detailItem.institution || '-'"></div>
                        <div class="text-slate-500 mt-0.5 font-mono" x-text="detailItem.phone || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 sm:col-span-2">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Maksud &amp; Tujuan Kunjungan</div>
                        <div class="text-slate-800 mt-1 whitespace-pre-line leading-relaxed" x-text="detailItem.purpose || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Diterima Oleh</div>
                        <div class="font-bold text-slate-800 mt-0.5" x-text="detailItem.host_received_by || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Catatan Tindak Lanjut</div>
                        <div class="text-slate-700 mt-0.5 whitespace-pre-line" x-text="detailItem.notes || '-'"></div>
                    </div>
                </div>

                <div>
                    <div class="text-[10px] font-bold uppercase text-slate-400 mb-2">Dokumentasi Foto Kunjungan</div>
                    <template x-if="(detailItem.photos || []).length > 0">
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                            <template x-for="(ph, idx) in (detailItem.photos || [])" :key="'gbd-' + idx">
                                <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-100 aspect-[4/3] cursor-zoom-in"
                                     @click="window.openLightbox(ph.url, (detailItem.guest_name || 'Foto') + ' #' + (idx + 1))">
                                    <img :src="ph.url" alt="Dokumentasi Buku Tamu" class="w-full h-full object-cover">
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="(detailItem.photos || []).length === 0">
                        <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center text-slate-400">
                            Tidak ada foto dokumentasi pada kunjungan ini.
                        </div>
                    </template>
                </div>

                <div class="pt-2 border-t border-slate-100 flex justify-end">
                    <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl bg-[#0F4C5C] text-white font-bold cursor-pointer">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    @auth
        <!-- MODAL 3: Edit Data Tamu -->
        <div x-show="editOpen" x-cloak @keydown.escape.window="editOpen = false"
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/65 backdrop-blur-xs">
            <div @click.outside="editOpen = false"
                 class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-xl max-h-[90vh] overflow-y-auto">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                    <h3 class="text-base font-extrabold text-[#0F4C5C]">Edit Data Buku Tamu</h3>
                    <button type="button" @click="editOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
                </div>
                <form :action="editItem.update_url || '#'" method="POST" class="p-5 space-y-3 text-xs">
                    @csrf
                    @method('PUT')
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold mb-1">Tanggal</label>
                            <input type="date" name="visit_date" x-model="editItem.visit_date" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Jam (WIB)</label>
                            <input type="time" name="visit_time" x-model="editItem.visit_time" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Nama Lengkap *</label>
                            <input type="text" name="guest_name" x-model="editItem.guest_name" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Jabatan</label>
                            <input type="text" name="position" x-model="editItem.raw_position" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Instansi</label>
                            <input type="text" name="institution" x-model="editItem.raw_institution" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">No. HP / WA</label>
                            <input type="text" name="phone" x-model="editItem.raw_phone" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold mb-1">Diterima Oleh</label>
                            <input type="text" name="host_received_by" x-model="editItem.raw_host" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold mb-1">Tujuan Kunjungan *</label>
                            <textarea name="purpose" x-model="editItem.purpose" rows="2" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold mb-1">Catatan</label>
                            <textarea name="notes" x-model="editItem.raw_notes" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                        </div>
                    </div>
                    <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" @click="editOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-600 cursor-pointer">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-[#0F4C5C] text-white font-bold cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    @endauth

    <script>
    function guestBookHomeManager(cfg) {
        return {
            createOpen: !!cfg.openCreateOnError,
            detailOpen: false,
            detailItem: {},
            editOpen: false,
            editItem: {},
            institutionInput: cfg.oldInstitution || '',
            previewPhotos: [],
            compressingPhotos: false,
            submitting: false,

            openDetail(payload) {
                this.detailItem = payload || {};
                this.detailOpen = true;
            },
            openEdit(payload) {
                this.editItem = Object.assign({}, payload || {});
                this.editOpen = true;
            },
            removePhoto(index) {
                this.previewPhotos.splice(index, 1);
            },
            async handlePhotoSelect(event) {
                const files = Array.from(event.target.files || []);
                if (!files.length) return;
                const availableSlots = 5 - this.previewPhotos.length;
                if (availableSlots <= 0) {
                    window.showToast && window.showToast('warning', 'Maksimal 5 foto dokumentasi.');
                    event.target.value = '';
                    return;
                }
                const picked = files.slice(0, availableSlots);
                if (files.length > availableSlots) {
                    window.showToast && window.showToast('warning', 'Hanya 5 foto pertama yang dapat dilampirkan.');
                }
                this.compressingPhotos = true;
                for (const file of picked) {
                    try {
                        const dataUrl = await this.compressWithCanvas(file, 1600, 0.82);
                        this.previewPhotos.push({ dataUrl, name: file.name });
                    } catch (e) {}
                }
                this.compressingPhotos = false;
                event.target.value = '';
            },
            compressWithCanvas(file, maxWidth, quality) {
                return new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onerror = reject;
                    reader.onload = (e) => {
                        const img = new Image();
                        img.onerror = reject;
                        img.onload = () => {
                            let w = img.width;
                            let h = img.height;
                            if (w > maxWidth && w > 0) {
                                h = Math.round((h / w) * maxWidth);
                                w = maxWidth;
                            }
                            const canvas = document.createElement('canvas');
                            canvas.width = w;
                            canvas.height = h;
                            const ctx = canvas.getContext('2d');
                            ctx.drawImage(img, 0, 0, w, h);
                            resolve(canvas.toDataURL('image/jpeg', quality));
                        };
                        img.src = e.target.result;
                    };
                    reader.readAsDataURL(file);
                });
            }
        };
    }
    </script>

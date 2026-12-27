@php
    $cfgService = app(\App\Services\DynamicConfigService::class);
    $logoPreviews = $cfgService->resolveShareLogos('both');
    $tzLabel = kdkmp_tz_label();
    $waShareTemplates = collect();
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('wa_templates')) {
            $waShareTemplates = \App\Models\WaTemplate::where('is_active', true)
                ->whereIn('kategori', ['stb', 'qc', 'kejadian', 'penerimaan_sarpras', 'setoran_agrinas', 'umum'])
                ->orderBy('kategori')
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama', 'kategori', 'isi_template']);
        }
    } catch (\Throwable) {}
@endphp

<div
    x-data="{
        open: false,
        loading: false,
        errorMsg: '',
        waExpanded: false,
        waCustomText: '',
        waTemplatesAll: @js($waShareTemplates->values()->all()),
        selectedWaTplId: '',
        share: {
            type: 'stb',
            stb_id: null,
            no_stb: '',
            supplier: '',
            supplier_wa: '',
            tanggal_terima: '',
            has_token: false,
            is_active: false,
            is_expired: false,
            url: '',
            views_count: 0,
            last_viewed_at_formatted: '',
            expiry_banner: '',
            remaining_label: '',
            wa_text: '',
            wa_vars: {},
            save_url: '',
            revoke_url: ''
        },
        get availableWaTemplates() {
            const targetCat = this.share.type === 'qc'
                ? 'qc'
                : (this.share.type === 'kejadian'
                    ? 'kejadian'
                    : (this.share.type === 'penerimaan_sarpras'
                        ? 'penerimaan_sarpras'
                        : (this.share.type === 'setoran_agrinas' ? 'setoran_agrinas' : 'stb')));
            return (this.waTemplatesAll || []).filter(t => t.kategori === targetCat || t.kategori === 'umum');
        },
        pickDefaultWaTemplateId() {
            const prefKode = this.share.type === 'qc'
                ? 'qc-link-publik'
                : (this.share.type === 'kejadian'
                    ? 'kejadian-link-publik'
                    : (this.share.type === 'penerimaan_sarpras'
                        ? 'penerimaan-sarpras-link-publik'
                        : (this.share.type === 'setoran_agrinas' ? 'setoran-agrinas-link-publik' : 'stb-link-publik')));
            const pref = this.availableWaTemplates.find(t => t.kode === prefKode) || this.availableWaTemplates[0];
            return pref ? String(pref.id) : '';
        },
        renderWaTemplate() {
            const tpl = this.availableWaTemplates.find(t => String(t.id) === String(this.selectedWaTplId));
            if (!tpl) {
                this.waCustomText = this.share.wa_text || '';
                return;
            }
            let txt = tpl.isi_template || '';
            Object.entries(this.share.wa_vars || {}).forEach(([k, v]) => {
                txt = txt.split(k).join(String(v ?? ''));
            });
            this.waCustomText = txt;
        },
        form: {
            expiry_preset: '3',
            custom_mode: 'custom_days',
            custom_days: 3,
            custom_expires_at: '',
            show_notes: false,
            logo_mode: 'both'
        },
        openModal(payload) {
            this.errorMsg = '';
            this.waExpanded = false;
            this.share = { ...this.share, ...payload };
            this.selectedWaTplId = this.pickDefaultWaTemplateId();
            this.waCustomText = payload.wa_text || '';
            const preset = payload.preset_default || '3';
            this.form = {
                expiry_preset: (preset === 'custom_days' || preset === 'custom_date') ? 'custom' : preset,
                custom_mode: preset === 'custom_date' ? 'custom_date' : 'custom_days',
                custom_days: payload.custom_days_default || 3,
                custom_expires_at: payload.expires_at_input || '',
                show_notes: Boolean(payload.show_notes),
                logo_mode: payload.logo_mode || 'both'
            };
            this.open = true;
        },
        resolvedPreset() {
            if (this.form.expiry_preset === 'custom') {
                return this.form.custom_mode === 'custom_date' ? 'custom_date' : 'custom_days';
            }
            return this.form.expiry_preset;
        },
        async submitShare(actionMode = 'save') {
            if (this.loading || !this.share.save_url) return;
            this.loading = true;
            this.errorMsg = '';
            try {
                const token = document.querySelector('meta[name=csrf-token]')?.content || '';
                const res = await fetch(this.share.save_url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        expiry_preset: this.resolvedPreset(),
                        custom_days: this.form.custom_days,
                        custom_expires_at: this.form.custom_expires_at,
                        show_notes: this.form.show_notes ? 1 : 0,
                        logo_mode: this.form.logo_mode,
                        action_mode: actionMode
                    })
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                    this.errorMsg = firstErr || json.message || 'Gagal menyimpan pengaturan link.';
                    return;
                }
                if (json.share) {
                    this.share = { ...this.share, ...json.share };
                    if (!this.selectedWaTplId) {
                        this.selectedWaTplId = this.pickDefaultWaTemplateId();
                    }
                    this.renderWaTemplate();
                    window.dispatchEvent(new CustomEvent('stb-share-updated', { detail: json.share }));
                }
                window.showToast && window.showToast('success', json.message || 'Pengaturan link berhasil disimpan.');
            } catch (e) {
                this.errorMsg = 'Terjadi kesalahan jaringan saat menghubungi server.';
            } finally {
                this.loading = false;
            }
        },
        confirmRegenerate() {
            const run = () => this.submitShare('regenerate');
            if (window.Swal) {
                Swal.fire({
                    title: 'Buat Link Publik Baru?',
                    text: 'Link lama akan langsung tidak berlaku (410 Gone) dan penghitung jumlah pelihat akan direset ke 0.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d97706',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Buat Link Baru',
                    cancelButtonText: 'Batal'
                }).then(r => { if (r.isConfirmed) run(); });
            } else if (confirm('Buat link baru? Link lama akan langsung mati dan counter pelihat direset ke 0.')) {
                run();
            }
        },
        confirmRevoke() {
            const run = async () => {
                if (this.loading || !this.share.revoke_url) return;
                this.loading = true;
                this.errorMsg = '';
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.content || '';
                    const res = await fetch(this.share.revoke_url, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        this.errorMsg = json.message || 'Gagal mencabut link publik.';
                        return;
                    }
                    if (json.share) {
                        this.share = { ...this.share, ...json.share };
                        this.waCustomText = '';
                        window.dispatchEvent(new CustomEvent('stb-share-updated', { detail: json.share }));
                    }
                    window.showToast && window.showToast('success', json.message || 'Link berhasil dicabut.');
                } catch (e) {
                    this.errorMsg = 'Terjadi kesalahan jaringan.';
                } finally {
                    this.loading = false;
                }
            };
            if (window.Swal) {
                Swal.fire({
                    title: 'Cabut Link Publik?',
                    text: 'Semua pengunjung yang memegang tautan dan foto bukti langsung menerima halaman 410 Gone.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Cabut Link',
                    cancelButtonText: 'Batal'
                }).then(r => { if (r.isConfirmed) run(); });
            } else if (confirm('Cabut link publik ini sekarang?')) {
                run();
            }
        },
        async copyUrl() {
            if (!this.share.url) return;
            try {
                await navigator.clipboard.writeText(this.share.url);
                window.showToast && window.showToast('success', 'Tautan publik disalin ke clipboard!');
            } catch (e) {
                window.showToast && window.showToast('error', 'Gagal menyalin tautan.');
            }
        },
        async copyWaText() {
            if (!this.waCustomText) return;
            try {
                await navigator.clipboard.writeText(this.waCustomText);
                window.showToast && window.showToast('success', 'Pesan WhatsApp berhasil disalin!');
            } catch (e) {
                window.showToast && window.showToast('error', 'Gagal menyalin pesan.');
            }
        },
        sendWhatsApp() {
            const phone = (this.share.supplier_wa || '').replace(/[^0-9]/g, '');
            const encoded = encodeURIComponent(this.waCustomText || this.share.wa_text || this.share.url || '');
            const url = phone ? `https://wa.me/${phone}?text=${encoded}` : `https://wa.me/?text=${encoded}`;
            window.open(url, '_blank');
        }
    }"
    @open-stb-share.window="openModal($event.detail)"
    @keydown.escape.window="if (open) open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs overflow-y-auto"
>
    <div @click.outside="open = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[92vh] flex flex-col overflow-hidden my-auto">
        <!-- Header Modal -->
        <div class="px-5 py-4 bg-gradient-to-r from-[#134E5E] to-[#1D6A7B] text-white flex items-start justify-between gap-3 shrink-0">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm sm:text-base font-extrabold">🔗 Bagikan Link Publik</h3>
                    <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-white text-[10px] font-bold uppercase tracking-wide"
                          x-text="share.type === 'qc' ? 'Laporan Hasil QC Droping' : (share.type === 'kejadian' ? 'Berita Acara Kejadian SARPRAS' : (share.type === 'penerimaan_sarpras' ? 'BAST Penerimaan / Pengambilan SARPRAS' : (share.type === 'setoran_agrinas' ? 'Bukti Setoran Agrinas' : 'Laporan Penerimaan STB')))"></span>
                </div>
                <p class="text-[11px] text-teal-100 mt-1 truncate">
                    <strong x-text="share.no_stb" class="font-mono"></strong> &bull;
                    <span x-text="share.supplier"></span> &bull;
                    <span x-text="share.tanggal_terima"></span>
                </p>
            </div>
            <button type="button" @click="open = false" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-white text-sm font-bold shrink-0 cursor-pointer">✕</button>
        </div>

        <!-- Body -->
        <div class="p-5 overflow-y-auto flex-1 space-y-5 text-xs">
            <!-- Error Alert -->
            <div x-show="errorMsg" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-rose-800 font-semibold" x-text="errorMsg"></div>

            <!-- Statistik Pelihat & Status Link (Saat sudah ada token) -->
            <div x-show="share.has_token" x-cloak
                 class="rounded-2xl border p-3.5 space-y-2"
                 :class="share.is_active ? 'border-emerald-200 bg-emerald-50/70' : 'border-rose-200 bg-rose-50/70'">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold"
                              :class="share.is_active ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'"
                              x-text="share.is_active ? 'LINK AKTIF' : 'KEDALUWARSA'"></span>
                        <span class="font-bold text-slate-800" x-text="share.expiry_banner"></span>
                    </div>
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white border border-slate-200 text-slate-800 font-extrabold">
                        👁️ <span x-text="share.views_count || 0"></span> Pelihat
                    </span>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600">
                    <span>Sisa waktu: <strong x-text="share.remaining_label"></strong></span>
                    <span>Terakhir dilihat: <strong x-text="share.last_viewed_at_formatted || 'Belum pernah dibuka'"></strong></span>
                </div>
            </div>

            <!-- Panel URL + Salin + WhatsApp (Saat Link Aktif) -->
            <div x-show="share.has_token && share.is_active" x-cloak class="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 space-y-3">
                <div class="font-bold text-slate-700">Tautan Publik Siap Dibagikan</div>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input type="text" readonly :value="share.url" @focus="$event.target.select()"
                           class="flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-[11px] text-slate-700 select-all">
                    <div class="flex gap-1.5 shrink-0">
                        <button type="button" @click="copyUrl()"
                                class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-bold cursor-pointer">
                            📋 Salin Link
                        </button>
                        <a :href="share.url" target="_blank"
                           class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold inline-flex items-center">
                            🌐 Buka
                        </a>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <button type="button" @click="sendWhatsApp()"
                            class="px-3.5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white font-bold cursor-pointer">
                        💬 Kirim via WhatsApp
                    </button>
                    <button type="button" @click="copyWaText()"
                            class="px-3 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold cursor-pointer">
                        📄 Salin Teks WA
                    </button>
                    <button type="button" @click="waExpanded = !waExpanded"
                            class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 font-semibold cursor-pointer">
                        <span x-text="waExpanded ? 'Sembunyikan Preview WA' : 'Edit / Preview Pesan WA'"></span>
                    </button>
                </div>

                <div x-show="waExpanded" x-cloak class="pt-1 space-y-2">
                    <div x-show="availableWaTemplates.length > 0">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Template WA (Pengaturan &rarr; Format WhatsApp)</label>
                        <select x-model="selectedWaTplId" @change="renderWaTemplate()" class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-[11px] font-semibold">
                            <template x-for="tpl in availableWaTemplates" :key="tpl.id">
                                <option :value="String(tpl.id)" x-text="tpl.nama"></option>
                            </template>
                        </select>
                    </div>
                    <textarea x-model="waCustomText" rows="7" class="w-full rounded-xl border border-emerald-200 bg-white p-2.5 text-[11px] leading-relaxed"></textarea>
                </div>
            </div>

            <!-- 1. Masa Berlaku Link -->
            <div class="space-y-2">
                <label class="block font-extrabold text-slate-800">1. Masa Berlaku Link</label>
                <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                    <template x-for="opt in [
                        {val: '1', label: '1 Hari'},
                        {val: '3', label: '3 Hari'},
                        {val: '7', label: '7 Hari'},
                        {val: '30', label: '30 Hari'},
                        {val: 'custom', label: 'Custom'},
                        {val: 'unlimited', label: 'Tanpa Batas'}
                    ]" :key="opt.val">
                        <button type="button" @click="form.expiry_preset = opt.val"
                                class="px-2.5 py-2 rounded-xl border text-center font-bold transition cursor-pointer"
                                :class="form.expiry_preset === opt.val ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                                x-text="opt.label"></button>
                    </template>
                </div>

                <!-- Input Custom Hari / Tanggal -->
                <div x-show="form.expiry_preset === 'custom'" x-cloak class="mt-2.5 p-3 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                    <div class="flex flex-wrap gap-3">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer font-semibold">
                            <input type="radio" x-model="form.custom_mode" value="custom_days" class="text-[#134E5E]">
                            <span>Input Jumlah Hari</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer font-semibold">
                            <input type="radio" x-model="form.custom_mode" value="custom_date" class="text-[#134E5E]">
                            <span>Pilih Tanggal &amp; Jam Berakhir ({{ $tzLabel }})</span>
                        </label>
                    </div>
                    <div x-show="form.custom_mode === 'custom_days'">
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" max="3650" x-model.number="form.custom_days" class="w-28 rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold">
                            <span class="text-slate-600 font-semibold">hari sejak disimpan</span>
                        </div>
                    </div>
                    <div x-show="form.custom_mode === 'custom_date'">
                        <input type="datetime-local" x-model="form.custom_expires_at" class="w-full sm:w-72 rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold">
                    </div>
                </div>
            </div>

            <!-- 2. Opsi Tampilkan Catatan -->
            <div class="space-y-1.5">
                <label class="block font-extrabold text-slate-800">2. Opsi Catatan</label>
                <label class="flex items-start gap-2.5 p-3 rounded-2xl border border-slate-200 bg-slate-50/70 hover:bg-slate-50 cursor-pointer">
                    <input type="checkbox" x-model="form.show_notes" class="mt-0.5 rounded border-slate-300 text-[#134E5E] focus:ring-[#134E5E]">
                    <div>
                        <div class="font-bold text-slate-800">Tampilkan Catatan di Halaman Publik &amp; PDF A4</div>
                        <div class="text-[11px] text-slate-500">Jika tidak dicentang, kolom catatan internal/penerimaan atau catatan QC akan disembunyikan.</div>
                    </div>
                </label>
            </div>

            <!-- 3. Pilihan Logo Header -->
            <div class="space-y-2">
                <label class="block font-extrabold text-slate-800">3. Pilihan Logo Header (Sesuai Kop PDF A4 di Pengaturan)</label>
                <div class="grid sm:grid-cols-3 gap-2.5">
                    <label class="p-3 rounded-2xl border cursor-pointer flex items-center gap-2.5 transition"
                           :class="form.logo_mode === 'logo_1' ? 'border-[#134E5E] bg-teal-50/70' : 'border-slate-200 bg-white hover:bg-slate-50'">
                        <input type="radio" x-model="form.logo_mode" value="logo_1" class="text-[#134E5E]">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800">Logo 1 (Kiri)</div>
                            <div class="text-[10px] text-slate-500 truncate">Logo Kiri Kop / Utama</div>
                        </div>
                        @if(!empty($logoPreviews['logo_1_url']))
                            <img src="{{ $logoPreviews['logo_1_url'] }}" alt="Logo 1" class="h-7 w-7 object-contain rounded border border-slate-200 bg-white p-0.5 shrink-0">
                        @endif
                    </label>

                    <label class="p-3 rounded-2xl border cursor-pointer flex items-center gap-2.5 transition"
                           :class="form.logo_mode === 'logo_2' ? 'border-[#134E5E] bg-teal-50/70' : 'border-slate-200 bg-white hover:bg-slate-50'">
                        <input type="radio" x-model="form.logo_mode" value="logo_2" class="text-[#134E5E]">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800">Logo 2 (Kanan)</div>
                            <div class="text-[10px] text-slate-500 truncate">Logo Kanan Kop PDF</div>
                        </div>
                        @if(!empty($logoPreviews['logo_2_url']))
                            <img src="{{ $logoPreviews['logo_2_url'] }}" alt="Logo 2" class="h-7 w-7 object-contain rounded border border-slate-200 bg-white p-0.5 shrink-0">
                        @endif
                    </label>

                    <label class="p-3 rounded-2xl border cursor-pointer flex items-center gap-2.5 transition"
                           :class="form.logo_mode === 'both' ? 'border-[#134E5E] bg-teal-50/70' : 'border-slate-200 bg-white hover:bg-slate-50'">
                        <input type="radio" x-model="form.logo_mode" value="both" class="text-[#134E5E]">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800">Keduanya</div>
                            <div class="text-[10px] text-slate-500 truncate">Logo Kiri &amp; Kanan</div>
                        </div>
                    </label>
                </div>
            </div>
        </div>

        <!-- Footer Tombol Aksi -->
        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 shrink-0">
            <div class="flex flex-wrap gap-2">
                <template x-if="share.has_token">
                    <div class="flex flex-wrap gap-2">
                        <button type="button" @click="confirmRegenerate()" :disabled="loading"
                                class="px-3.5 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs font-bold cursor-pointer disabled:opacity-50">
                            🔄 Buat Link Baru
                        </button>
                        <button type="button" @click="confirmRevoke()" :disabled="loading"
                                class="px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white text-xs font-bold cursor-pointer disabled:opacity-50 transition">
                            🚫 Cabut Link
                        </button>
                    </div>
                </template>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" @click="open = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer">
                    Tutup
                </button>
                <button type="button" @click="submitShare('save')" :disabled="loading"
                        class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50 transition">
                    <span x-show="!loading" x-text="share.has_token ? '💾 Simpan Pengaturan / Perpanjang' : '✨ Aktifkan Link Publik'"></span>
                    <span x-show="loading" x-cloak>Memproses...</span>
                </button>
            </div>
        </div>
    </div>
</div>

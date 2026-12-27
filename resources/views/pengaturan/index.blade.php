@extends('layouts.app')
@section('title', 'Master Pengaturan')

@section('subtabs')
    @include('pengaturan.partials.subtabs', ['tab' => $tab])
@endsection

@section('content')
@if($tab === 'identitas')
    <form
        action="{{ route('pengaturan.general') }}"
        method="POST"
        x-data="{
            provinces: [], kabs: [], kecs: [], kels: [],
            w: {
                prov_kode: @js($settings['gerai_provinsi_kode'] ?? '33'),
                prov_nama: @js($settings['gerai_provinsi_nama'] ?? 'Jawa Tengah'),
                kab_kode: @js($settings['gerai_kabupaten_kode'] ?? '3328'),
                kab_nama: @js($settings['gerai_kabupaten_nama'] ?? 'Kabupaten Tegal'),
                kec_kode: @js($settings['gerai_kecamatan_kode'] ?? '332813'),
                kec_nama: @js($settings['gerai_kecamatan_nama'] ?? 'Dukuhturi'),
                kel_kode: @js($settings['gerai_kelurahan_kode'] ?? '3328132007'),
                kel_nama: @js($settings['gerai_kelurahan_nama'] ?? 'Lawatan'),
            },
            async fetchW(path) {
                try { const r = await fetch(window.appUrl(path)); return (await r.json()).data || []; }
                catch (e) { return []; }
            },
            async init() {
                this.provinces = await this.fetchW('/wilayah/provinces');
                if (this.w.prov_kode) this.kabs = await this.fetchW(`/wilayah/regencies/${this.w.prov_kode}`);
                if (this.w.kab_kode) this.kecs = await this.fetchW(`/wilayah/districts/${this.w.kab_kode}`);
                if (this.w.kec_kode) this.kels = await this.fetchW(`/wilayah/villages/${this.w.kec_kode}`);
            },
            async onProv() {
                this.w.kab_kode = ''; this.w.kab_nama = '';
                this.w.kec_kode = ''; this.w.kec_nama = '';
                this.w.kel_kode = ''; this.w.kel_nama = '';
                this.kabs = this.w.prov_kode ? await this.fetchW(`/wilayah/regencies/${this.w.prov_kode}`) : [];
                this.kecs = []; this.kels = [];
            },
            async onKab() {
                this.w.kec_kode = ''; this.w.kec_nama = '';
                this.w.kel_kode = ''; this.w.kel_nama = '';
                this.kecs = this.w.kab_kode ? await this.fetchW(`/wilayah/districts/${this.w.kab_kode}`) : [];
                this.kels = [];
            },
            async onKec() {
                this.w.kel_kode = ''; this.w.kel_nama = '';
                this.kels = this.w.kec_kode ? await this.fetchW(`/wilayah/villages/${this.w.kec_kode}`) : [];
            }
        }"
        class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs space-y-5"
    >
        @csrf
        <input type="hidden" name="group" value="identitas">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <h1 class="text-lg font-extrabold text-[#134E5E]">Identitas Gerai, Wilayah Alamat Koperasi, Kop Surat & Media Sosial</h1>
            <a href="{{ route('kop-surat.index') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-xs font-bold transition">
                Lihat Preview Kop Surat Otomatis →
            </a>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1">Nama Aplikasi</label>
                    <input type="text" name="settings[app_name]" value="{{ $settings['app_name'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Versi Aplikasi</label>
                    <div class="flex items-center gap-2 w-full rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-sm font-mono font-bold text-slate-600 cursor-not-allowed select-all">
                        <span class="px-2 py-0.5 rounded-md bg-[#134E5E]/10 text-[#134E5E] text-xs font-extrabold">v{{ kdkmp_app_version() }}</span>
                        <span class="text-[10px] font-sans font-semibold text-slate-500 ml-auto">Read-Only</span>
                    </div>
                    <p class="text-[10px] text-slate-500 mt-1">Diperbarui otomatis oleh sistem saat melakukan Update Aplikasi.</p>
                </div>
            </div>
            <div><label class="block text-xs font-bold mb-1">Nama Gerai / Koperasi</label><input type="text" name="settings[gerai_name]" value="{{ $settings['gerai_name'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-xs font-bold mb-1">Badan Hukum / SK AHU</label><input type="text" name="settings[badan_hukum]" value="{{ $settings['badan_hukum'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-xs font-bold mb-1">Telepon / WhatsApp Gerai</label><input type="text" name="settings[telepon_wa]" value="{{ $settings['telepon_wa'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>

            <!-- Wilayah Alamat Koperasi (API kodewilayah.web.id + Select2 UI) -->
            <div class="sm:col-span-2 p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                <div class="text-xs font-extrabold text-[#134E5E]">Wilayah Alamat Koperasi (API Kode Wilayah Indonesia)</div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <x-select2-wilayah
                        label="Provinsi"
                        codeModel="w.prov_kode"
                        nameModel="w.prov_nama"
                        codeInput="settings[gerai_provinsi_kode]"
                        nameInput="settings[gerai_provinsi_nama]"
                        optionsExpr="provinces"
                        placeholder="-- Pilih Provinsi --"
                        onChange="onProv()"
                    />
                    <x-select2-wilayah
                        label="Kabupaten / Kota"
                        codeModel="w.kab_kode"
                        nameModel="w.kab_nama"
                        codeInput="settings[gerai_kabupaten_kode]"
                        nameInput="settings[gerai_kabupaten_nama]"
                        optionsExpr="kabs"
                        placeholder="-- Pilih Kab/Kota --"
                        disabledExpr="!w.prov_kode"
                        onChange="onKab()"
                    />
                    <x-select2-wilayah
                        label="Kecamatan"
                        codeModel="w.kec_kode"
                        nameModel="w.kec_nama"
                        codeInput="settings[gerai_kecamatan_kode]"
                        nameInput="settings[gerai_kecamatan_nama]"
                        optionsExpr="kecs"
                        placeholder="-- Pilih Kecamatan --"
                        disabledExpr="!w.kab_kode"
                        onChange="onKec()"
                    />
                    <x-select2-wilayah
                        label="Kelurahan / Desa"
                        codeModel="w.kel_kode"
                        nameModel="w.kel_nama"
                        codeInput="settings[gerai_kelurahan_kode]"
                        nameInput="settings[gerai_kelurahan_nama]"
                        optionsExpr="kels"
                        placeholder="-- Pilih Desa/Kel --"
                        disabledExpr="!w.kec_kode"
                    />
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Detail Jalan / Dusun / RT / RW Gerai</label>
                    <input type="text" name="settings[alamat_gerai]" value="{{ $settings['alamat_gerai'] }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                </div>
            </div>

            <div><label class="block text-xs font-bold mb-1">Kop Surat Header PDF A4</label><input type="text" name="settings[kop_surat_header]" value="{{ $settings['kop_surat_header'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>
            @php
                $fontOptions = \App\Services\DynamicConfigService::availableFonts();
                $currentFont = $settings['google_font'] ?? 'Plus Jakarta Sans';
            @endphp
            <div
                x-data="{
                    open: false,
                    search: '',
                    filterType: 'all',
                    selected: @js($currentFont),
                    fonts: @js($fontOptions),
                    get selectedObj() {
                        return this.fonts.find(f => f.name === this.selected) || this.fonts[0];
                    },
                    get filteredFonts() {
                        const q = this.search.trim().toLowerCase();
                        return this.fonts.filter(f => {
                            if (this.filterType !== 'all' && f.type !== this.filterType) return false;
                            if (!q) return true;
                            return (f.name + ' ' + f.category + ' ' + f.style_hint).toLowerCase().includes(q);
                        });
                    },
                    choose(name) {
                        this.selected = name;
                        this.open = false;
                        this.search = '';
                    }
                }"
                @click.outside="open = false"
                @keydown.escape.window="open = false"
                class="relative"
            >
                <label class="block text-xs font-bold mb-1">Pilihan Font Aplikasi &amp; Cetak A4 (20 Google Fonts + 12 Font Klasik)</label>
                <input type="hidden" name="settings[google_font]" :value="selected">

                <!-- Trigger Select2 -->
                <button
                    type="button"
                    @click="open = !open; if (open) { $nextTick(() => $refs.fontSearch?.focus()); }"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-left flex items-center justify-between gap-2 hover:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/15 cursor-pointer"
                >
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="font-semibold text-slate-800 truncate" :style="`font-family: ${selectedObj.stack}`" x-text="selectedObj.name"></span>
                        <span
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold flex-shrink-0"
                            :class="selectedObj.type === 'google' ? 'bg-teal-50 text-[#134E5E]' : 'bg-amber-50 text-amber-800'"
                            x-text="selectedObj.category"
                        ></span>
                    </div>
                    <svg class="w-4 h-4 text-slate-400 flex-shrink-0 transition-transform" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>
                <div class="text-[11px] text-slate-500 mt-1" :style="`font-family: ${selectedObj.stack}`">
                    Pratinjau: <span class="font-semibold text-slate-700" x-text="`${selectedObj.name} — ${selectedObj.style_hint} (Rp 125.000)`"></span>
                </div>

                <!-- Dropdown Select2 -->
                <div
                    x-show="open"
                    x-cloak
                    class="absolute left-0 right-0 mt-1 z-[70] bg-white rounded-xl border border-slate-200 shadow-xl overflow-hidden"
                >
                    <div class="p-2 border-b border-slate-100 bg-slate-50 space-y-2">
                        <input
                            x-ref="fontSearch"
                            type="text"
                            x-model="search"
                            placeholder="🔍 Ketik nama font (mis. Inter, Arial, Times New Roman, Tahoma)..."
                            class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none"
                        >
                        <div class="flex flex-wrap gap-1.5 text-[10px] font-bold">
                            <button type="button" @click="filterType = 'all'" class="px-2.5 py-1 rounded-lg cursor-pointer" :class="filterType === 'all' ? 'bg-[#134E5E] text-white' : 'bg-white border border-slate-200 text-slate-600'">Semua (<span x-text="fonts.length"></span>)</button>
                            <button type="button" @click="filterType = 'google'" class="px-2.5 py-1 rounded-lg cursor-pointer" :class="filterType === 'google' ? 'bg-[#134E5E] text-white' : 'bg-white border border-slate-200 text-slate-600'">Google Fonts (20)</button>
                            <button type="button" @click="filterType = 'classic'" class="px-2.5 py-1 rounded-lg cursor-pointer" :class="filterType === 'classic' ? 'bg-[#134E5E] text-white' : 'bg-white border border-slate-200 text-slate-600'">Font Klasik (12)</button>
                        </div>
                    </div>

                    <div class="max-h-60 overflow-y-auto py-1">
                        <template x-for="f in filteredFonts" :key="f.name">
                            <button
                                type="button"
                                @click="choose(f.name)"
                                class="w-full text-left px-3 py-2 text-xs hover:bg-[#134E5E] hover:text-white transition flex items-center justify-between gap-2 cursor-pointer"
                                :class="selected === f.name ? 'bg-teal-50 text-[#134E5E] font-bold' : 'text-slate-700'"
                            >
                                <div>
                                    <div class="font-bold" :style="`font-family: ${f.stack}`" x-text="f.name"></div>
                                    <div class="text-[10px] opacity-75" x-text="f.style_hint"></div>
                                </div>
                                <span
                                    class="px-2 py-0.5 rounded-full text-[9px] font-bold flex-shrink-0"
                                    :class="f.type === 'google' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                    x-text="f.category"
                                ></span>
                            </button>
                        </template>
                        <div x-show="filteredFonts.length === 0" class="px-3 py-4 text-xs text-slate-400 text-center">
                            Font tidak ditemukan.
                        </div>
                    </div>
                </div>
            </div>
            <div class="sm:col-span-2"><label class="block text-xs font-bold mb-1">Footer Dokumen PDF A4</label><input type="text" name="settings[kop_surat_footer]" value="{{ $settings['kop_surat_footer'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>
        </div>

        <div class="pt-4 border-t border-slate-100">
            <h2 class="text-sm font-extrabold text-slate-800 mb-3">Media Sosial Resmi Gerai (Opsional)</h2>
            <div class="grid sm:grid-cols-3 gap-3">
                <div><label class="block text-xs font-bold mb-1">Instagram URL</label><input type="url" name="settings[social_instagram]" value="{{ $settings['social_instagram'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                <div><label class="block text-xs font-bold mb-1">TikTok URL</label><input type="url" name="settings[social_tiktok]" value="{{ $settings['social_tiktok'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                <div><label class="block text-xs font-bold mb-1">Facebook URL</label><input type="url" name="settings[social_facebook]" value="{{ $settings['social_facebook'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                <div><label class="block text-xs font-bold mb-1">YouTube URL</label><input type="url" name="settings[social_youtube]" value="{{ $settings['social_youtube'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                <div><label class="block text-xs font-bold mb-1">WhatsApp Resmi (https://wa.me/...)</label><input type="url" name="settings[social_whatsapp]" value="{{ $settings['social_whatsapp'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                <div><label class="block text-xs font-bold mb-1">Website Resmi</label><input type="url" name="settings[social_website]" value="{{ $settings['social_website'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
            </div>
        </div>

        <div class="text-right"><button type="submit" class="px-6 py-2.5 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Identitas & Medsos</button></div>
    </form>

@elseif($tab === 'waktu')
    <form action="{{ route('pengaturan.general') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs space-y-5" x-data="{ mode: '{{ $settings['age_reference_mode'] }}' }">
        @csrf
        <input type="hidden" name="group" value="waktu">
        <h1 class="text-lg font-extrabold text-[#134E5E]">Zona Waktu, Acuan Umur Karyawan & Format Penomoran</h1>

        <div class="grid sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold mb-1">Zona Waktu Aktif</label>
                <select name="settings[timezone]" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="Asia/Jakarta" @selected($settings['timezone'] === 'Asia/Jakarta')>Asia/Jakarta (WIB)</option>
                    <option value="Asia/Makassar" @selected($settings['timezone'] === 'Asia/Makassar')>Asia/Makassar (WITA)</option>
                    <option value="Asia/Jayapura" @selected($settings['timezone'] === 'Asia/Jayapura')>Asia/Jayapura (WIT)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold mb-1">Acuan Tanggal Hitung Umur Karyawan</label>
                <select name="settings[age_reference_mode]" x-model="mode" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="today">Per Hari Ini / Otomatis</option>
                    <option value="cutoff">Acuan Tanggal Cut-Off Tertentu</option>
                </select>
            </div>
            <div x-show="mode === 'cutoff'">
                <label class="block text-xs font-bold mb-1">Tanggal Cut-Off Umur</label>
                <input type="date" name="settings[age_cutoff_date]" value="{{ $settings['age_cutoff_date'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-4 pt-3 border-t border-slate-100">
            <div><label class="block text-xs font-bold mb-1">Prefix No. Pegawai</label><input type="text" name="settings[prefix_pegawai]" value="{{ $settings['prefix_pegawai'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono"></div>
            <div><label class="block text-xs font-bold mb-1">Prefix No. STB</label><input type="text" name="settings[prefix_stb]" value="{{ $settings['prefix_stb'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono"></div>
            <div><label class="block text-xs font-bold mb-1">Prefix No. Retur</label><input type="text" name="settings[prefix_retur]" value="{{ $settings['prefix_retur'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono"></div>
            <div><label class="block text-xs font-bold mb-1">Prefix Nota Penjualan</label><input type="text" name="settings[prefix_penjualan]" value="{{ $settings['prefix_penjualan'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono"></div>
            <div><label class="block text-xs font-bold mb-1">Prefix Kode Dokumen</label><input type="text" name="settings[prefix_dokumen]" value="{{ $settings['prefix_dokumen'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono"></div>
            <div><label class="block text-xs font-bold mb-1">Batas Default Stok Kritis</label><input type="number" name="settings[stok_kritis_default]" value="{{ $settings['stok_kritis_default'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-xs font-bold mb-1">Ambang Peringatan Kedaluwarsa (Hari)</label><input type="number" min="1" name="settings[expired_threshold_days]" value="{{ $settings['expired_threshold_days'] ?? 30 }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>
        </div>

        <div class="text-right"><button type="submit" class="px-6 py-2.5 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Pengaturan Waktu & Penomoran</button></div>
    </form>

@elseif($tab === 'wa')
    @php
        $waInitTemplates = $waTemplates->values();
        $firstTpl = $waInitTemplates->first();
        $geraiAlamatSample = kdkmp_alamat_lengkap() ?: ($settings['alamat_gerai'] ?? 'Desa Lawatan, Kec. Dukuhturi, Kab. Tegal');
        $geraiTelpSample = $settings['telepon_wa'] ?? '0812-0000-0000';
    @endphp
    <div x-data="waTemplateManager()" class="space-y-4">
        <!-- Panduan Ringkas Collapsible (Default Tertutup) -->
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 overflow-hidden text-xs text-emerald-950 shadow-2xs">
            <button type="button" @click="guideOpen = !guideOpen"
                    class="w-full px-4 py-3 flex items-center justify-between gap-2 text-left hover:bg-emerald-100/50 transition cursor-pointer">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span class="font-extrabold text-xs sm:text-sm text-[#134E5E]">💬 Panduan Template &amp; Variabel Laporan WhatsApp Lengkap</span>
                    <span class="px-2 py-0.5 rounded-full bg-white border border-emerald-200 text-[10px] font-bold text-emerald-800 whitespace-nowrap">
                        Penjualan • STB • QC • Retur • Kejadian
                    </span>
                </div>
                <span class="inline-flex items-center gap-1 text-[11px] font-bold text-[#134E5E] shrink-0">
                    <span x-text="guideOpen ? 'Tutup Panduan' : 'Lihat Panduan'"></span>
                    <svg class="w-4 h-4 transition-transform" :class="{ 'rotate-180': guideOpen }" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                    </svg>
                </span>
            </button>
            <div x-show="guideOpen" x-cloak class="px-4 pb-4 pt-1 border-t border-emerald-200/70">
                <div class="grid md:grid-cols-3 gap-2.5 text-[11px] leading-relaxed text-emerald-900/90 pt-2">
                    <div class="p-2.5 rounded-xl bg-white/90 border border-emerald-100">
                        <strong>1. Kategori Template:</strong> Pilih <strong>Penjualan</strong> untuk rekap transaksi &amp; omzet; <strong>STB</strong> untuk penerimaan barang; <strong>Hasil QC Droping</strong> untuk pemeriksaan fisik; <strong>Retur</strong> untuk klaim retur; <strong>Kejadian / SARPRAS</strong> untuk berita acara kerusakan; <strong>BAST SARPRAS</strong> untuk penerimaan/pengambilan aset; atau <strong>Umum</strong>.
                    </div>
                    <div class="p-2.5 rounded-xl bg-white/90 border border-emerald-100">
                        <strong>2. Link Publik &amp; Masa Berlaku:</strong> Sisipkan <code class="bg-emerald-100 px-1 rounded">{LINK_PUBLIK}</code>, <code class="bg-emerald-100 px-1 rounded">{MASA_BERLAKU_LINK}</code>, dan <code class="bg-emerald-100 px-1 rounded">{APLIKASI_BRANDING}</code> pada template STB / QC / Kejadian agar penerima dapat langsung mengunduh PDF A4 &amp; foto bukti.
                    </div>
                    <div class="p-2.5 rounded-xl bg-white/90 border border-emerald-100">
                        <strong>3. Format WhatsApp &amp; List Barang:</strong> Gunakan <code class="bg-emerald-100 px-1 rounded">*teks*</code> (tebal), <code class="bg-emerald-100 px-1 rounded">_teks_</code> (miring), serta <code class="bg-emerald-100 px-1 rounded">{TOTAL_NOMINAL}</code>, <code class="bg-emerald-100 px-1 rounded">{RINCIAN_PEMBAYARAN}</code>, dan <code class="bg-emerald-100 px-1 rounded">{DAFTAR_BARANG}</code>.
                    </div>
                </div>
            </div>
        </div>

        <!-- Card Utama Editor Split-View -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
            <!-- Header & Tombol Preset -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <h1 class="text-lg font-extrabold text-[#134E5E]">Custom Multi-Template Pesan WhatsApp</h1>
                    <p class="text-xs text-slate-500">Pilih template untuk mengedit atau buat baru — simpan, edit, dan hapus berjalan langsung via AJAX tanpa reload.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="loadStbLinkPreset()" class="px-3 py-1.5 rounded-xl border border-teal-200 bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-xs font-bold transition cursor-pointer">
                        📦 STB + Link
                    </button>
                    <button type="button" @click="loadQcLinkPreset()" class="px-3 py-1.5 rounded-xl border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-900 text-xs font-bold transition cursor-pointer">
                        ✓ Hasil QC + Link
                    </button>
                    <button type="button" @click="loadKejadianLinkPreset()" class="px-3 py-1.5 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs font-bold transition cursor-pointer">
                        ⚠️ Kejadian + Link
                    </button>
                    <button type="button" @click="loadSalesPreset()" class="px-3 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition cursor-pointer">
                        📊 Penjualan
                    </button>
                    <button type="button" @click="newTemplate()" class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        + Template Baru
                    </button>
                </div>
            </div>

            <!-- Filter Kategori Cepat (Pills) + Daftar Template Reaktif -->
            <div class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 space-y-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <template x-for="tabCat in templateCategoryTabs" :key="tabCat.key">
                        <button type="button"
                                @click="tplCategoryFilter = tabCat.key"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                                :class="tplCategoryFilter === tabCat.key
                                    ? 'bg-[#134E5E] text-white border-[#134E5E] shadow-2xs'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'">
                            <span x-text="tabCat.label"></span>
                            <span class="px-1.5 py-0.5 rounded-full text-[10px]"
                                  :class="tplCategoryFilter === tabCat.key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'"
                                  x-text="countTemplatesByCategory(tabCat.key)"></span>
                        </button>
                    </template>
                </div>

                <div class="flex flex-wrap gap-2">
                    <span class="sr-only">{{ $waInitTemplates->pluck('nama')->implode(', ') }}</span>
                    <template x-for="tpl in filteredTemplates" :key="tpl.id">
                        <div class="inline-flex items-center rounded-xl border bg-white overflow-hidden text-xs transition max-w-full"
                             :class="String(selectedId) === String(tpl.id) ? 'border-[#134E5E] ring-2 ring-[#134E5E]/20 bg-teal-50/60' : 'border-slate-200 hover:border-slate-300'">
                            <button type="button" @click="selectTemplate(tpl)"
                                    class="px-3 py-1.5 font-semibold hover:bg-[#134E5E] hover:text-white transition flex items-center gap-1.5 cursor-pointer min-w-0">
                                <span class="truncate max-w-[190px] sm:max-w-[260px]" x-text="tpl.nama"></span>
                                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase shrink-0"
                                      :class="categoryBadgeClass(tpl.kategori)"
                                      x-text="categoryShortLabel(tpl.kategori)"></span>
                            </button>
                            <button type="button" @click="confirmDeleteTemplate(tpl)"
                                    :disabled="deletingId === tpl.id"
                                    class="px-2 py-1.5 text-rose-600 hover:bg-rose-50 disabled:opacity-40 cursor-pointer shrink-0 border-l border-slate-100"
                                    title="Hapus Template">✕</button>
                        </div>
                    </template>
                    <div x-show="filteredTemplates.length === 0" class="text-xs text-slate-400 py-1">
                        Belum ada template pada kategori ini. Klik <strong>+ Template Baru</strong> untuk menambahkannya.
                    </div>
                </div>
            </div>

            <!-- Split-View Editor & Live WhatsApp Preview -->
            <div class="grid lg:grid-cols-12 gap-5 items-start">
                <!-- Left Editor (7 col) -->
                <form @submit.prevent="submitTemplate()" class="lg:col-span-7 space-y-3.5 min-w-0">
                    <!-- Inline Validation Error Box (tanpa reload & tanpa menghapus teks) -->
                    <div x-show="formErrors.length > 0" x-cloak class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 space-y-1">
                        <div class="font-extrabold">Gagal menyimpan template — periksa isian berikut:</div>
                        <ul class="list-disc pl-4 space-y-0.5">
                            <template x-for="(err, idx) in formErrors" :key="idx">
                                <li x-text="err"></li>
                            </template>
                        </ul>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div x-show="!editMode">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Kode Unik *</label>
                            <input type="text" name="kode" x-model="kode" :required="!editMode" placeholder="penjualan-harian"
                                   class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs font-mono focus:border-[#134E5E] focus:outline-none">
                        </div>
                        <div :class="editMode ? 'sm:col-span-2' : ''">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Nama Template *</label>
                            <input type="text" name="nama" x-model="nama" required placeholder="Contoh: Rekap Penjualan Harian"
                                   class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Kategori *</label>
                            <select name="kategori" x-model="kategori" class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold">
                                <option value="penjualan">Penjualan</option>
                                <option value="stb">STB (Penerimaan Barang)</option>
                                <option value="qc">Hasil QC Droping</option>
                                <option value="kejadian">Laporan Kejadian / SARPRAS</option>
                                <option value="penerimaan_sarpras">BAST Penerimaan / Pengambilan SARPRAS</option>
                                <option value="setoran_agrinas">Bukti Setoran Agrinas</option>
                                <option value="retur">Retur Barang</option>
                                <option value="umum">Umum (Semua Modul)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Variabel Cepat per Kelompok (dengan tab pilihan kelompok supaya ringkas!) -->
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[11px] font-extrabold text-slate-700">Sisip Cepat Variabel ke Posisi Kursor:</span>
                            <span class="text-[10px] font-semibold text-slate-500" x-text="`Total ${allVarsList.length} variabel`"></span>
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" @click="quickGroupKey = 'all'"
                                    class="px-2 py-1 rounded-lg text-[10px] font-bold border transition cursor-pointer"
                                    :class="quickGroupKey === 'all' ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'">
                                Semua
                            </button>
                            <template x-for="grp in varGroups" :key="'chip-tab-' + grp.key">
                                <button type="button" @click="quickGroupKey = grp.key"
                                        class="px-2 py-1 rounded-lg text-[10px] font-bold border transition cursor-pointer"
                                        :class="quickGroupKey === grp.key ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                                        x-text="grp.shortTitle"></button>
                            </template>
                        </div>

                        <div class="space-y-2 max-h-52 overflow-y-auto pr-1">
                            <template x-for="grp in displayedQuickGroups" :key="grp.key">
                                <div class="space-y-1">
                                    <div class="text-[10px] font-extrabold uppercase tracking-wider" :class="grp.titleClass" x-text="grp.title"></div>
                                    <div class="flex flex-wrap gap-1.5">
                                        <template x-for="item in grp.items" :key="item.token">
                                            <button type="button"
                                                @click="insertVar(item.token)"
                                                :title="`${item.desc} — Contoh: ${item.sample}`"
                                                class="px-2 py-1 rounded-lg border font-mono text-[10px] font-bold transition cursor-pointer"
                                                :class="grp.btnClass"
                                                x-text="item.token"></button>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Isi Template Pesan *</label>
                        <textarea x-ref="tplTextarea" name="isi_template" x-model="isi" rows="12" required
                                  class="w-full rounded-xl border border-slate-300 p-3 text-xs font-mono leading-relaxed focus:border-[#134E5E] focus:outline-none"></textarea>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <span class="text-[11px] text-slate-500" x-text="editMode ? `Sedang mengedit: ${nama}` : 'Mode: Buat Template Baru'"></span>
                        <button type="submit" :disabled="saving"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-60 text-white text-xs font-bold shadow-xs cursor-pointer transition">
                            <span x-show="saving" x-cloak class="w-3.5 h-3.5 rounded-full border-2 border-white border-t-transparent animate-spin"></span>
                            <span x-text="saving ? 'Menyimpan...' : (editMode ? 'Simpan Perubahan Template' : 'Simpan Template Baru')"></span>
                        </button>
                    </div>
                </form>

                <!-- Right Live WhatsApp Bubble Preview (5 col, sticky di desktop) -->
                <div class="lg:col-span-5 lg:sticky lg:top-20 rounded-2xl bg-[#ECE5DD] p-4 sm:p-5 border border-slate-200 flex flex-col justify-between min-h-[340px]">
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-3">
                            <div class="text-xs font-extrabold text-[#075E54]">Live WhatsApp Bubble Preview</div>
                            <span class="px-2 py-0.5 rounded-full bg-white/90 text-[10px] font-bold text-[#075E54] uppercase" x-text="`Simulasi: ${categoryShortLabel(kategori)}`"></span>
                        </div>
                        <div class="bg-[#DCF8C6] text-slate-800 rounded-2xl rounded-tr-xs p-4 shadow-sm text-xs whitespace-pre-wrap break-words leading-relaxed font-sans" x-text="liveBubble || 'Mulai ketik atau sisipkan variabel di editor sebelah kiri untuk melihat pratinjau pesan WhatsApp...'"></div>
                    </div>
                    <div class="text-[10px] text-slate-500 mt-4 text-right">Simulasi data contoh otomatis ✓✓</div>
                </div>
            </div>
        </div>

        <!-- Tabel Referensi Lengkap Variabel (Paginasi, Live Search, Filter Kelompok, & Loading "Memuat data...") -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#134E5E]">Referensi Lengkap Variabel Template WhatsApp</h2>
                    <p class="text-[11px] text-slate-500">
                        Menampilkan <strong x-text="filteredVarReference.length"></strong> dari <strong x-text="allVarsList.length"></strong> variabel — klik <strong>+ Sisip</strong> untuk memasukkan ke posisi kursor editor.
                    </p>
                </div>
            </div>

            <!-- Toolbar Filter Tabel Variabel -->
            <div class="p-3 rounded-2xl bg-slate-50/80 border border-slate-200/70 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
                <div class="lg:col-span-5 relative min-w-0">
                    <input type="text" x-model="varSearch" @input="onVarSearchInput()"
                           placeholder="Cari kode variabel, keterangan, kelompok, atau contoh..."
                           class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-8 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
                    <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
                </div>
                <select x-model="varGroupFilter" @change="applyVarFilter()" class="lg:col-span-3 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium">
                    <option value="">Semua Kelompok</option>
                    <template x-for="grp in varGroups" :key="'flt-' + grp.key">
                        <option :value="grp.key" x-text="grp.shortTitle"></option>
                    </template>
                </select>
                <div class="lg:col-span-2 flex items-center gap-1.5 min-w-0">
                    <label class="text-[11px] text-slate-500 font-semibold shrink-0">Baris:</label>
                    <select x-model.number="varPerPage" @change="applyVarFilter()" class="flex-1 min-w-0 rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs font-bold">
                        <option value="10">10</option>
                        <option value="15">15</option>
                        <option value="25">25</option>
                    </select>
                </div>
                <div class="lg:col-span-2 flex justify-end">
                    <button type="button" @click="resetVarFilter()"
                            x-show="varSearch !== '' || varGroupFilter !== '' || varPerPage !== 10"
                            x-cloak
                            class="w-full lg:w-auto px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 text-xs font-bold cursor-pointer transition">
                        Reset Filter
                    </button>
                </div>
            </div>

            <!-- Tabel Variabel dengan Loading Overlay "Memuat data..." -->
            <div class="relative">
                <div x-show="varLoading" x-cloak class="absolute inset-0 z-20 flex items-center justify-center rounded-xl bg-white/60 backdrop-blur-[1px]">
                    <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                        <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                        Memuat data...
                    </div>
                </div>

                <div class="overflow-x-auto rounded-xl border border-slate-200 transition-opacity duration-150" :class="varLoading ? 'opacity-55 pointer-events-none' : ''">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2.5 text-left">Variabel</th>
                                <th class="px-3 py-2.5 text-left">Kelompok</th>
                                <th class="px-3 py-2.5 text-left">Keterangan Fungsi</th>
                                <th class="px-3 py-2.5 text-left">Contoh Hasil Output</th>
                                <th class="px-3 py-2.5 text-center w-24">Sisip</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="item in paginatedVarReference" :key="item.token">
                                <tr>
                                    <td class="px-3 py-2.5 font-mono font-bold text-[#134E5E] whitespace-nowrap" x-text="item.token"></td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="item.badgeClass" x-text="item.shortGroup"></span>
                                    </td>
                                    <td class="px-3 py-2.5 text-slate-700" x-text="item.desc"></td>
                                    <td class="px-3 py-2.5 text-slate-500 whitespace-pre-line font-mono text-[11px]" x-text="item.sample"></td>
                                    <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                        <button type="button" @click="insertVar(item.token)" class="px-2.5 py-1 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-[10px] font-bold transition cursor-pointer">
                                            + Sisip
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="paginatedVarReference.length === 0">
                                <td colspan="5" class="px-4 py-8 text-center text-slate-400">
                                    <div class="space-y-2">
                                        <div>Tidak ada variabel yang cocok dengan kata kunci pencarian / kelompok yang dipilih.</div>
                                        <button type="button" @click="resetVarFilter()" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">
                                            Reset Pencarian
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Bar Paginasi Tabel Variabel -->
            <div x-show="filteredVarReference.length > 0" class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 pt-1 text-xs">
                <div class="text-slate-500" x-text="varPaginationInfo"></div>
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" @click="goToVarPage(varPage - 1)" :disabled="varPage <= 1"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-semibold cursor-pointer">
                        ← Sebelumnya
                    </button>
                    <template x-for="p in varTotalPages" :key="'vp-' + p">
                        <button type="button" @click="goToVarPage(p)"
                                class="min-w-[32px] px-2.5 py-1.5 rounded-lg border font-bold cursor-pointer transition"
                                :class="varPage === p ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                x-text="p"></button>
                    </template>
                    <button type="button" @click="goToVarPage(varPage + 1)" :disabled="varPage >= varTotalPages"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-semibold cursor-pointer">
                        Berikutnya →
                    </button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    const KDKMP_WA_CONFIG = {
        storeUrl: @js(route('pengaturan.wa.store')),
        templates: @js($waInitTemplates),
        firstTemplate: @js($firstTpl),
        appName: @js($settings['app_name'] ?? config('app.name', 'KDKMP Monitoring')),
        appVersion: @js('v'.kdkmp_app_version()),
        appBranding: @js(kdkmp_app_branding()),
        sampleStbLink: @js(url('/bukti-stb/9a2c4f80-12ab-4cde-9012-abcdef123456')),
        sampleQcLink: @js(url('/bukti-qc/7b3d8e10-56cd-4ef0-8910-abcdef654321')),
        sampleIncidentLink: @js(url('/bukti-kejadian/4f1a9c20-34ef-4abc-8123-abcdef987654')),
        geraiName: @js($settings['gerai_name'] ?? 'KDKMP Desa Lawatan'),
        geraiAlamat: @js($geraiAlamatSample),
        geraiTelp: @js($geraiTelpSample),
        userName: @js(auth()->user()->name ?? 'Manajer KDKMP'),
    };

    document.addEventListener('alpine:init', () => {
        if (!window.Alpine) return;
        window.Alpine.data('waTemplateManager', () => ({
            guideOpen: false,
            templates: Array.isArray(KDKMP_WA_CONFIG.templates) ? KDKMP_WA_CONFIG.templates : [],
            tplCategoryFilter: 'all',
            quickGroupKey: 'all',
            editUrl: KDKMP_WA_CONFIG.storeUrl,
            editMode: false,
            selectedId: null,
            kode: '',
            nama: '',
            kategori: 'penjualan',
            isi: '',
            saving: false,
            deletingId: null,
            formErrors: [],

            // Tabel Referensi Variabel (Live Search + Filter + Paginasi + Loading)
            varSearch: '',
            varGroupFilter: '',
            varPerPage: 10,
            varPage: 1,
            varLoading: false,
            varDebounceTimer: null,
            varLoadingTimer: null,

            templateCategoryTabs: [
                { key: 'all', label: 'Semua' },
                { key: 'umum', label: 'Umum' },
                { key: 'penjualan', label: 'Penjualan' },
                { key: 'stb', label: 'STB' },
                { key: 'qc', label: 'Hasil QC' },
                { key: 'retur', label: 'Retur' },
                { key: 'kejadian', label: 'Kejadian / SARPRAS' },
                { key: 'penerimaan_sarpras', label: 'BAST SARPRAS' },
                { key: 'setoran_agrinas', label: 'Setoran Agrinas' },
            ],

            varGroups: [
                {
                    key: 'umum',
                    shortTitle: 'Identitas Gerai & Waktu',
                    title: 'Identitas Gerai & Waktu',
                    titleClass: 'text-slate-600',
                    btnClass: 'bg-white border-slate-300 text-slate-700 hover:bg-[#134E5E] hover:text-white hover:border-[#134E5E]',
                    items: [
                        { token: '{NAMA_KDKMP}', desc: 'Nama koperasi / gerai aktif dari Master Pengaturan', sample: KDKMP_WA_CONFIG.geraiName, badgeClass: 'bg-slate-100 text-slate-700' },
                        { token: '{ALAMAT_KDKMP}', desc: 'Alamat lengkap gerai koperasi', sample: KDKMP_WA_CONFIG.geraiAlamat, badgeClass: 'bg-slate-100 text-slate-700' },
                        { token: '{TELEPON_WA}', desc: 'Nomor telepon / WhatsApp resmi gerai', sample: KDKMP_WA_CONFIG.geraiTelp, badgeClass: 'bg-slate-100 text-slate-700' },
                        { token: '{TANGGAL}', desc: 'Tanggal transaksi / shift / STB / retur', sample: '13 Des 2026', badgeClass: 'bg-slate-100 text-slate-700' },
                        { token: '{JAM_WIB}', desc: 'Jam pencatatan sesuai zona waktu gerai', sample: '17:30 WIB', badgeClass: 'bg-slate-100 text-slate-700' },
                        { token: '{PERIODE}', desc: 'Rentang tanggal laporan yang dipilih', sample: '13 Des 2026', badgeClass: 'bg-slate-100 text-slate-700' },
                        { token: '{CATATAN}', desc: 'Catatan tambahan transaksi / shift / penerimaan', sample: 'Operasional berjalan lancar', badgeClass: 'bg-slate-100 text-slate-700' },
                    ]
                },
                {
                    key: 'link_branding',
                    shortTitle: 'Link Publik & Branding Aplikasi',
                    title: 'Link Publik & Branding Aplikasi',
                    titleClass: 'text-indigo-700',
                    btnClass: 'bg-indigo-50 border-indigo-200 text-indigo-800 hover:bg-indigo-700 hover:text-white',
                    items: [
                        { token: '{LINK_PUBLIK}', desc: 'Tautan publik aman (PDF A4 & foto bukti STB / Hasil QC)', sample: KDKMP_WA_CONFIG.sampleStbLink, badgeClass: 'bg-indigo-100 text-indigo-800' },
                        { token: '{MASA_BERLAKU_LINK}', desc: 'Keterangan durasi & batas akhir aktif link publik', sample: 'Link ini hanya berlaku selama 3 hari (aktif hingga 21 Des 2026, 17:30 WIB).', badgeClass: 'bg-indigo-100 text-indigo-800' },
                        { token: '{NAMA_APLIKASI}', desc: 'Nama aplikasi dari Master Pengaturan', sample: KDKMP_WA_CONFIG.appName, badgeClass: 'bg-indigo-100 text-indigo-800' },
                        { token: '{VERSI_APLIKASI}', desc: 'Versi aplikasi dari Master Pengaturan', sample: KDKMP_WA_CONFIG.appVersion, badgeClass: 'bg-indigo-100 text-indigo-800' },
                        { token: '{APLIKASI_BRANDING}', desc: 'Gabungan Nama & Versi Aplikasi otomatis', sample: KDKMP_WA_CONFIG.appBranding, badgeClass: 'bg-indigo-100 text-indigo-800' },
                    ]
                },
                {
                    key: 'penjualan',
                    shortTitle: 'Penjualan',
                    title: 'Laporan Penjualan, Jumlah Transaksi & Nominal',
                    titleClass: 'text-emerald-700',
                    btnClass: 'bg-emerald-50 border-emerald-200 text-emerald-800 hover:bg-emerald-700 hover:text-white',
                    items: [
                        { token: '{NAMA_SHIFT}', desc: 'Nama sesi atau periode laporan penjualan', sample: 'Rekap Penjualan Harian — 18 Des 2026', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{KASIR}', desc: 'Nama petugas kasir / penanggung jawab laporan', sample: KDKMP_WA_CONFIG.userName, badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_TRANSAKSI}', desc: 'Total jumlah transaksi / nota penjualan', sample: '24', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_QTY_TERJUAL}', desc: 'Total kuantitas seluruh barang terjual', sample: '118 unit', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_NOMINAL}', desc: 'Total nominal omzet penjualan (Rp)', sample: 'Rp 4.850.000', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_TUNAI}', desc: 'Total nominal pembayaran Tunai (Rp)', sample: 'Rp 3.100.000', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_NON_TUNAI}', desc: 'Total nominal pembayaran Non-Tunai / QRIS / Transfer (Rp)', sample: 'Rp 1.750.000', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_AGRINAS}', desc: 'Total omzet barang segmen Agrinas (Rp)', sample: 'Rp 3.400.000', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_UMKM}', desc: 'Total omzet barang segmen UMKM lokal (Rp)', sample: 'Rp 1.450.000', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_KEUNTUNGAN}', desc: 'Estimasi total laba kotor penjualan (Rp)', sample: 'Rp 625.000', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TUNAI_FISIK_LACI}', desc: 'Uang tunai fisik di laci (opsional) (Rp)', sample: 'Rp 3.100.000', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{SELISIH_KAS}', desc: 'Selisih kas fisik vs sistem (opsional) (Rp)', sample: 'Rp 0', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{RINCIAN_PEMBAYARAN}', desc: 'Rincian jumlah transaksi & nominal per metode bayar', sample: '• Tunai: 16x (Rp 3.100.000)\n• QRIS: 8x (Rp 1.750.000)', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{NO_NOTA}', desc: 'Nomor nota transaksi (khusus struk satuan)', sample: 'INV-20261218-024', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{PEMBELI}', desc: 'Nama pembeli / konsumen', sample: 'Budi Santoso (Warga Desa)', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{METODE_BAYAR}', desc: 'Metode pembayaran yang dipakai', sample: 'Tunai / QRIS', badgeClass: 'bg-emerald-100 text-emerald-800' },
                    ]
                },
                {
                    key: 'stb_retur',
                    shortTitle: 'STB / QC / Retur',
                    title: 'Penerimaan Barang (STB), Hasil QC Droping & Retur',
                    titleClass: 'text-[#134E5E]',
                    btnClass: 'bg-teal-50 border-teal-200 text-[#134E5E] hover:bg-[#134E5E] hover:text-white',
                    items: [
                        { token: '{NO_STB}', desc: 'Nomor Surat Terima Barang (STB)', sample: 'STB-20261218-001', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{NO_DO}', desc: 'Nomor Delivery Order (DO)', sample: 'DO-2026-081', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{NO_PO}', desc: 'Nomor Purchase Order (PO)', sample: 'PO-0091', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{PENYALUR}', desc: 'Nama penyalur / agen / pemasok', sample: 'PT. Agrinas Pangan Nusantara', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{PENERIMA}', desc: 'Nama petugas penerima barang', sample: KDKMP_WA_CONFIG.userName, badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{JUMLAH_ITEM}', desc: 'Jumlah baris jenis barang pada STB', sample: '3 Jenis', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{TOTAL_QTY}', desc: 'Total kuantitas barang masuk / retur', sample: '70', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{TOTAL_NILAI_STB}', desc: 'Estimasi total nilai harga beli pada STB (Rp)', sample: 'Rp 3.140.000', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{JUMLAH_FOTO}', desc: 'Jumlah lampiran bukti foto', sample: '3', badgeClass: 'bg-teal-100 text-[#134E5E]' },
                        { token: '{TANGGAL_QC}', desc: 'Tanggal & jam pemeriksaan fisik QC (WIB)', sample: '18 Des 2026, 17:45 WIB', badgeClass: 'bg-indigo-100 text-indigo-800' },
                        { token: '{PETUGAS_QC}', desc: 'Nama petugas pemeriksa QC gudang', sample: KDKMP_WA_CONFIG.userName, badgeClass: 'bg-indigo-100 text-indigo-800' },
                        { token: '{TOTAL_BAIK}', desc: 'Total kuantitas barang lolos QC (Baik)', sample: '68', badgeClass: 'bg-emerald-100 text-emerald-800' },
                        { token: '{TOTAL_RUSAK}', desc: 'Total kuantitas barang rusak / retur hasil QC', sample: '2', badgeClass: 'bg-rose-100 text-rose-800' },
                        { token: '{NO_RETUR}', desc: 'Nomor dokumen klaim retur barang', sample: 'RTR-20261218-001', badgeClass: 'bg-rose-100 text-rose-800' },
                        { token: '{ALASAN_RETUR}', desc: 'Alasan kerusakan / pengajuan retur', sample: 'Kemasan sobek 2 sak', badgeClass: 'bg-rose-100 text-rose-800' },
                    ]
                },
                {
                    key: 'kejadian',
                    shortTitle: 'Kejadian / SARPRAS',
                    title: 'Laporan Kejadian, Kerusakan & Berita Acara SARPRAS',
                    titleClass: 'text-amber-800',
                    btnClass: 'bg-amber-50 border-amber-300 text-amber-900 hover:bg-amber-600 hover:text-white',
                    items: [
                        { token: '{NO_LAPORAN}', desc: 'Nomor laporan kejadian / kerusakan SARPRAS', sample: 'KJD-20261219-001', badgeClass: 'bg-amber-100 text-amber-900' },
                        { token: '{OBJEK_KEJADIAN}', desc: 'Nama aset SARPRAS atau lokasi fasilitas kejadian', sample: 'Freezer Box 200L (SRP-2026-001)', badgeClass: 'bg-amber-100 text-amber-900' },
                        { token: '{JENIS_KEJADIAN}', desc: 'Jenis kejadian / kerusakan / bencana', sample: 'Kerusakan Berat', badgeClass: 'bg-amber-100 text-amber-900' },
                        { token: '{PRIORITAS}', desc: 'Prioritas penanganan kejadian', sample: 'DARURAT', badgeClass: 'bg-amber-100 text-amber-900' },
                        { token: '{STATUS_KEJADIAN}', desc: 'Status penanganan berita acara kejadian', sample: 'Dalam Penanganan / Perbaikan', badgeClass: 'bg-amber-100 text-amber-900' },
                    ]
                },
                {
                    key: 'penerimaan_sarpras',
                    shortTitle: 'BAST SARPRAS',
                    title: 'Berita Acara Penerimaan / Pengambilan Aset SARPRAS',
                    titleClass: 'text-teal-800',
                    btnClass: 'bg-teal-50 border-teal-300 text-teal-900 hover:bg-[#134E5E] hover:text-white',
                    items: [
                        { token: '{NO_BAST}', desc: 'Nomor dokumen Berita Acara Serah Terima SARPRAS', sample: 'BAST-SRP-20261224-001', badgeClass: 'bg-teal-100 text-teal-900' },
                        { token: '{JENIS_AKTIVITAS}', desc: 'Jenis aktivitas (Penerimaan / Droping Masuk atau Pengambilan)', sample: 'Penerimaan / Droping Masuk', badgeClass: 'bg-teal-100 text-teal-900' },
                        { token: '{STATUS_QC}', desc: 'Status pemeriksaan fisik (Belum di-QC / Sudah di-QC beserta tanggal & pemeriksa)', sample: 'Sudah di-QC — 24 Des 2026, 14:10 WIB oleh Wahyu Handika', badgeClass: 'bg-teal-100 text-teal-900' },
                        { token: '{PERUSAHAAN_PENGIRIM}', desc: 'Nama perusahaan pengirim, logistik, atau vendor', sample: 'PT. Agrinas Logistik Nusantara', badgeClass: 'bg-teal-100 text-teal-900' },
                        { token: '{NAMA_KURIR}', desc: 'Nama kurir atau petugas pengantar barang', sample: 'Agus Setiawan', badgeClass: 'bg-teal-100 text-teal-900' },
                        { token: '{NAMA_PENERIMA}', desc: 'Nama penerima barang di gerai KDKMP', sample: KDKMP_WA_CONFIG.userName, badgeClass: 'bg-teal-100 text-teal-900' },
                        { token: '{NO_REFERENSI}', desc: 'Nomor Surat Jalan / DO / Resi pengantar', sample: 'SJ-2026-019', badgeClass: 'bg-teal-100 text-teal-900' },
                    ]
                },
                {
                    key: 'setoran_agrinas',
                    shortTitle: 'Setoran Agrinas',
                    title: 'Bukti Setoran Penjualan Agrinas & Rekonsiliasi AI',
                    titleClass: 'text-emerald-800',
                    btnClass: 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-[#134E5E] hover:text-white',
                    items: [
                        { token: '{NOMOR_SETORAN}', desc: 'Nomor dokumen setoran Agrinas', sample: 'STR-AGR-20261227-001', badgeClass: 'bg-emerald-100 text-emerald-900' },
                        { token: '{TANGGAL_SETORAN}', desc: 'Tanggal & jam transfer setoran', sample: '27 Des 2026 15:00 WIB', badgeClass: 'bg-emerald-100 text-emerald-900' },
                        { token: '{SHIFT_INFO}', desc: 'Informasi shift atau tanggal penjualan acuan', sample: 'kdkmp_pagi (2026-12-27 07:00 s/d 14:30)', badgeClass: 'bg-emerald-100 text-emerald-900' },
                        { token: '{BANK_TUJUAN}', desc: 'Nama bank, nomor rekening, & atas nama Agrinas', sample: 'BRI — 012345678901 (a.n. PT. Agrinas)', badgeClass: 'bg-emerald-100 text-emerald-900' },
                        { token: '{NOMINAL_PENJUALAN}', desc: 'Nominal setoran penjualan Agrinas (Rp)', sample: 'Rp 407.800', badgeClass: 'bg-emerald-100 text-emerald-900' },
                        { token: '{STATUS_REKONSILIASI_AI}', desc: 'Status hasil pencocokan AI 3-arah', sample: 'COCOK (3-Arah)', badgeClass: 'bg-emerald-100 text-emerald-900' },
                        { token: '{JUMLAH_LAMPIRAN}', desc: 'Total jumlah dokumen & lampiran terunggah', sample: '4 file', badgeClass: 'bg-emerald-100 text-emerald-900' },
                    ]
                },
                {
                    key: 'barang',
                    shortTitle: 'List Barang',
                    title: 'List / Daftar Barang Lengkap',
                    titleClass: 'text-amber-700',
                    btnClass: 'bg-amber-50 border-amber-300 text-amber-900 hover:bg-amber-600 hover:text-white',
                    items: [
                        { token: '{DAFTAR_BARANG}', desc: 'List lengkap barang terjual (qty & nominal Rp) / barang masuk STB / barang retur', sample: '• Beras SPHP 5 Kg — 40 Sak = Rp 2.500.000\n• Gas LPG 3 Kg — 30 Tabung = Rp 600.000\n• Pupuk Urea Subsidi — 15 Sak = Rp 1.750.000', badgeClass: 'bg-amber-100 text-amber-800' },
                    ]
                }
            ],

            init() {
                if (KDKMP_WA_CONFIG.firstTemplate) {
                    this.selectTemplate(KDKMP_WA_CONFIG.firstTemplate);
                }
            },

            categoryBadgeClass(cat) {
                return {
                    penjualan: 'bg-emerald-100 text-emerald-800',
                    qc: 'bg-indigo-100 text-indigo-800',
                    kejadian: 'bg-amber-100 text-amber-900',
                    penerimaan_sarpras: 'bg-teal-100 text-teal-900',
                    setoran_agrinas: 'bg-emerald-100 text-emerald-900',
                    retur: 'bg-rose-100 text-rose-800',
                    umum: 'bg-sky-100 text-sky-800',
                    stb: 'bg-teal-100 text-[#134E5E]',
                }[cat] || 'bg-slate-100 text-slate-700';
            },

            categoryShortLabel(cat) {
                return {
                    penjualan: 'Penjualan',
                    qc: 'Hasil QC',
                    kejadian: 'Kejadian',
                    penerimaan_sarpras: 'BAST SARPRAS',
                    setoran_agrinas: 'Setoran Agrinas',
                    retur: 'Retur',
                    umum: 'Umum',
                    stb: 'STB',
                }[cat] || String(cat || '').toUpperCase();
            },

            countTemplatesByCategory(cat) {
                if (cat === 'all') return this.templates.length;
                return this.templates.filter(t => t.kategori === cat).length;
            },

            get filteredTemplates() {
                if (this.tplCategoryFilter === 'all') return this.templates;
                return this.templates.filter(t => t.kategori === this.tplCategoryFilter);
            },

            get displayedQuickGroups() {
                if (this.quickGroupKey === 'all') return this.varGroups;
                return this.varGroups.filter(g => g.key === this.quickGroupKey);
            },

            get allVarsList() {
                return this.varGroups.flatMap(g => g.items.map(it => ({
                    ...it,
                    groupKey: g.key,
                    group: g.title,
                    shortGroup: g.shortTitle,
                })));
            },

            get filteredVarReference() {
                const q = (this.varSearch || '').toLowerCase().trim();
                return this.allVarsList.filter(v => {
                    if (this.varGroupFilter && v.groupKey !== this.varGroupFilter) return false;
                    if (!q) return true;
                    return v.token.toLowerCase().includes(q)
                        || v.desc.toLowerCase().includes(q)
                        || v.group.toLowerCase().includes(q)
                        || String(v.sample || '').toLowerCase().includes(q);
                });
            },

            get varTotalPages() {
                return Math.max(1, Math.ceil(this.filteredVarReference.length / Number(this.varPerPage || 10)));
            },

            get paginatedVarReference() {
                const per = Number(this.varPerPage || 10);
                const start = (this.varPage - 1) * per;
                return this.filteredVarReference.slice(start, start + per);
            },

            get varPaginationInfo() {
                const total = this.filteredVarReference.length;
                if (total === 0) return '0 variabel';
                const per = Number(this.varPerPage || 10);
                const start = (this.varPage - 1) * per + 1;
                const end = Math.min(total, this.varPage * per);
                return `Menampilkan ${start}–${end} dari ${total} variabel (Halaman ${this.varPage}/${this.varTotalPages})`;
            },

            triggerVarLoading() {
                this.varLoading = true;
                clearTimeout(this.varLoadingTimer);
                this.varLoadingTimer = setTimeout(() => {
                    this.varLoading = false;
                }, 150);
            },

            onVarSearchInput() {
                clearTimeout(this.varDebounceTimer);
                this.varLoading = true;
                this.varDebounceTimer = setTimeout(() => {
                    this.varPage = 1;
                    this.triggerVarLoading();
                }, 300);
            },

            applyVarFilter() {
                this.varPage = 1;
                this.triggerVarLoading();
            },

            resetVarFilter() {
                this.varSearch = '';
                this.varGroupFilter = '';
                this.varPerPage = 10;
                this.varPage = 1;
                this.triggerVarLoading();
            },

            goToVarPage(p) {
                const target = Math.max(1, Math.min(this.varTotalPages, Number(p)));
                if (target === this.varPage) return;
                this.varPage = target;
                this.triggerVarLoading();
            },

            insertVar(token) {
                const el = this.$refs.tplTextarea;
                if (el && typeof el.selectionStart === 'number') {
                    const start = el.selectionStart;
                    const end = el.selectionEnd;
                    const val = this.isi || '';
                    const needsSpace = start > 0 && !/\s/.test(val.charAt(start - 1));
                    const insertStr = (needsSpace ? ' ' : '') + token;
                    this.isi = val.slice(0, start) + insertStr + val.slice(end);
                    this.$nextTick(() => {
                        el.focus();
                        const pos = start + insertStr.length;
                        el.setSelectionRange(pos, pos);
                    });
                } else {
                    this.isi = (this.isi || '') + ' ' + token;
                }
            },

            selectTemplate(t) {
                this.formErrors = [];
                this.editMode = true;
                this.selectedId = t.id;
                this.editUrl = window.appUrl(`/pengaturan/wa-template/${t.id}`);
                this.kode = t.kode;
                this.nama = t.nama;
                this.kategori = t.kategori;
                this.isi = t.isi_template;
            },

            newTemplate() {
                this.formErrors = [];
                this.editMode = false;
                this.selectedId = null;
                this.editUrl = KDKMP_WA_CONFIG.storeUrl;
                this.kode = '';
                this.nama = '';
                this.kategori = this.tplCategoryFilter !== 'all' ? this.tplCategoryFilter : 'penjualan';
                this.isi = '';
            },

            async submitTemplate() {
                if (this.saving) return;
                this.saving = true;
                this.formErrors = [];
                try {
                    const fd = new FormData();
                    if (this.editMode) {
                        fd.append('_method', 'PUT');
                    } else {
                        fd.append('kode', this.kode);
                    }
                    fd.append('nama', this.nama);
                    fd.append('kategori', this.kategori);
                    fd.append('isi_template', this.isi);

                    const res = await fetch(this.editUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        },
                        body: fd,
                    });

                    const json = await res.json().catch(() => null);
                    if (!res.ok || !json || !json.ok) {
                        const msgs = [];
                        if (json?.errors && typeof json.errors === 'object') {
                            Object.values(json.errors).forEach(arr => {
                                if (Array.isArray(arr)) arr.forEach(m => msgs.push(String(m)));
                            });
                        }
                        if (msgs.length === 0) {
                            msgs.push(json?.message || `Gagal menyimpan template (HTTP ${res.status}).`);
                        }
                        this.formErrors = msgs;
                        window.showToast?.('error', msgs[0], 'Validasi Gagal');
                        return;
                    }

                    if (Array.isArray(json.templates)) {
                        this.templates = json.templates;
                    }
                    if (json.template) {
                        this.selectTemplate(json.template);
                    }
                    window.showToast?.('success', json.message || 'Template WA berhasil disimpan.');
                } catch (e) {
                    const msg = 'Terjadi kesalahan jaringan saat menyimpan template.';
                    this.formErrors = [msg];
                    window.showToast?.('error', msg);
                } finally {
                    this.saving = false;
                }
            },

            async confirmDeleteTemplate(tpl) {
                if (!tpl || this.deletingId === tpl.id) return;
                let confirmed = false;
                if (window.Swal) {
                    const ask = await Swal.fire({
                        title: `Hapus template "${tpl.nama}"?`,
                        text: 'Template yang dihapus tidak dapat dikembalikan.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#e11d48',
                        cancelButtonColor: '#64748b',
                        confirmButtonText: 'Ya, Hapus',
                        cancelButtonText: 'Batal',
                    });
                    confirmed = Boolean(ask.isConfirmed);
                } else {
                    confirmed = window.confirm(`Hapus template "${tpl.nama}"?`);
                }
                if (!confirmed) return;

                this.deletingId = tpl.id;
                try {
                    const fd = new FormData();
                    fd.append('_method', 'DELETE');
                    const res = await fetch(window.appUrl(`/pengaturan/wa-template/${tpl.id}`), {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        },
                        body: fd,
                    });
                    const json = await res.json().catch(() => null);
                    if (!res.ok || !json || !json.ok) {
                        window.showToast?.('error', json?.message || `Gagal menghapus template (HTTP ${res.status}).`);
                        return;
                    }

                    if (Array.isArray(json.templates)) {
                        this.templates = json.templates;
                    } else {
                        this.templates = this.templates.filter(item => Number(item.id) !== Number(tpl.id));
                    }

                    if (Number(this.selectedId) === Number(tpl.id)) {
                        if (this.templates.length > 0) {
                            this.selectTemplate(this.templates[0]);
                        } else {
                            this.newTemplate();
                        }
                    }
                    window.showToast?.('success', json.message || 'Template WA berhasil dihapus.');
                } catch (e) {
                    window.showToast?.('error', 'Terjadi kesalahan jaringan saat menghapus template.');
                } finally {
                    this.deletingId = null;
                }
            },

            loadStbLinkPreset() {
                this.formErrors = [];
                this.editMode = false;
                this.selectedId = null;
                this.editUrl = KDKMP_WA_CONFIG.storeUrl;
                this.kode = 'stb-link-custom-' + Math.floor(100 + Math.random() * 899);
                this.nama = 'Laporan Penerimaan Barang (STB) + Link Publik';
                this.kategori = 'stb';
                this.isi = "*LAPORAN PENERIMAAN BARANG (STB)*\n"
                    + "{NAMA_KDKMP}\n\n"
                    + "No. STB: *{NO_STB}*\n"
                    + "Tanggal: {TANGGAL} ({JAM_WIB})\n"
                    + "Penyalur: {PENYALUR}\n"
                    + "No. DO / PO: {NO_DO} / {NO_PO}\n"
                    + "Penerima: {PENERIMA}\n\n"
                    + "*Daftar Barang:*\n"
                    + "{DAFTAR_BARANG}\n\n"
                    + "Silakan buka & unduh PDF A4 / foto bukti melalui tautan resmi berikut:\n"
                    + "{LINK_PUBLIK}\n\n"
                    + "⏳ {MASA_BERLAKU_LINK}\n"
                    + "— Dikirim melalui {APLIKASI_BRANDING}";
            },

            loadQcLinkPreset() {
                this.formErrors = [];
                this.editMode = false;
                this.selectedId = null;
                this.editUrl = KDKMP_WA_CONFIG.storeUrl;
                this.kode = 'qc-link-custom-' + Math.floor(100 + Math.random() * 899);
                this.nama = 'Laporan Hasil QC Droping + Link Publik';
                this.kategori = 'qc';
                this.isi = "*LAPORAN HASIL QC DROPING*\n"
                    + "{NAMA_KDKMP}\n\n"
                    + "No. STB: *{NO_STB}*\n"
                    + "Tanggal Terima: {TANGGAL} ({JAM_WIB})\n"
                    + "Penyalur: {PENYALUR}\n"
                    + "Tanggal QC: {TANGGAL_QC}\n"
                    + "Petugas QC: {PETUGAS_QC}\n"
                    + "Ringkasan: Baik {TOTAL_BAIK} | Rusak {TOTAL_RUSAK}\n\n"
                    + "Silakan buka & unduh PDF A4 / foto bukti QC melalui tautan resmi berikut:\n"
                    + "{LINK_PUBLIK}\n\n"
                    + "⏳ {MASA_BERLAKU_LINK}\n"
                    + "— Dikirim melalui {APLIKASI_BRANDING}";
            },

            loadKejadianLinkPreset() {
                this.formErrors = [];
                this.editMode = false;
                this.selectedId = null;
                this.editUrl = KDKMP_WA_CONFIG.storeUrl;
                this.kode = 'kejadian-link-custom-' + Math.floor(100 + Math.random() * 899);
                this.nama = 'Berita Acara Kejadian SARPRAS + Link Publik';
                this.kategori = 'kejadian';
                this.isi = "*BERITA ACARA KEJADIAN / KERUSAKAN SARPRAS*\n"
                    + "{NAMA_KDKMP}\n\n"
                    + "No. Laporan: *{NO_LAPORAN}*\n"
                    + "Waktu Kejadian: {TANGGAL} ({JAM_WIB})\n"
                    + "Objek / Lokasi: {OBJEK_KEJADIAN}\n"
                    + "Jenis & Prioritas: {JENIS_KEJADIAN} ({PRIORITAS})\n"
                    + "Status: {STATUS_KEJADIAN}\n\n"
                    + "Silakan buka Berita Acara & unduh PDF A4 / foto bukti melalui tautan resmi berikut:\n"
                    + "{LINK_PUBLIK}\n\n"
                    + "⏳ {MASA_BERLAKU_LINK}\n"
                    + "— Dikirim melalui {APLIKASI_BRANDING}";
            },

            loadSalesPreset() {
                this.formErrors = [];
                this.editMode = false;
                this.selectedId = null;
                this.editUrl = KDKMP_WA_CONFIG.storeUrl;
                this.kode = 'penjualan-custom-' + Math.floor(100 + Math.random() * 899);
                this.nama = 'Laporan Penjualan Lengkap (Transaksi, Nominal & Barang)';
                this.kategori = 'penjualan';
                this.isi = "*LAPORAN PENJUALAN HARIAN*\n"
                    + "Gerai: {NAMA_KDKMP}\n"
                    + "Alamat: {ALAMAT_KDKMP}\n"
                    + "Periode: {NAMA_SHIFT}\n"
                    + "Tanggal: {TANGGAL} ({JAM_WIB})\n"
                    + "Kasir / Petugas: {KASIR}\n\n"
                    + "*Ringkasan Transaksi & Nominal:*\n"
                    + "• Total Jumlah Transaksi: {TOTAL_TRANSAKSI} Nota\n"
                    + "• Total Item Terjual: {TOTAL_QTY_TERJUAL}\n"
                    + "• Total Nominal Penjualan: {TOTAL_NOMINAL}\n"
                    + "• Tunai: {TOTAL_TUNAI} | Non-Tunai: {TOTAL_NON_TUNAI}\n"
                    + "• Agrinas: {TOTAL_AGRINAS} | UMKM: {TOTAL_UMKM}\n"
                    + "• Estimasi Keuntungan: {TOTAL_KEUNTUNGAN}\n\n"
                    + "*Rincian Metode Pembayaran:*\n"
                    + "{RINCIAN_PEMBAYARAN}\n\n"
                    + "*List Barang Terjual:*\n"
                    + "{DAFTAR_BARANG}\n\n"
                    + "Catatan: {CATATAN}\n"
                    + "— Dikirim melalui {APLIKASI_BRANDING}";
            },

            get liveBubble() {
                let txt = this.isi || '';
                const daftarSample = this.kategori === 'penjualan'
                    ? '• Beras SPHP 5 Kg — 40 Sak = Rp 2.500.000\n• Gas LPG 3 Kg — 30 Tabung = Rp 600.000\n• Pupuk Urea Subsidi — 15 Sak = Rp 1.750.000'
                    : (this.kategori === 'retur'
                        ? '• Beras SPHP 5 Kg: 2 Sak (Kemasan Sobek)'
                        : '• Beras SPHP 5 Kg: 40 Sak\n• Gas LPG 3 Kg: 30 Tabung [Tabung Isi]');

                const sample = {};
                this.allVarsList.forEach(v => { sample[v.token] = v.sample; });
                sample['{DAFTAR_BARANG}'] = daftarSample;
                sample['{LINK_PUBLIK}'] = this.kategori === 'qc'
                    ? KDKMP_WA_CONFIG.sampleQcLink
                    : (this.kategori === 'kejadian' ? KDKMP_WA_CONFIG.sampleIncidentLink : KDKMP_WA_CONFIG.sampleStbLink);

                Object.entries(sample).forEach(([k, v]) => {
                    txt = txt.split(k).join(v);
                });
                return txt;
            }
        }));
    });
    </script>
    @endpush

@elseif($tab === 'logo')
    @php
        $cfgService = app(\App\Services\DynamicConfigService::class);
        $logoSlots = [
            'logo_utama' => ['label' => '1. Logo Utama & Favicon', 'hint' => 'Tampil di Sidebar, Login, & Favicon.'],
            'logo_kop_kiri' => ['label' => '2. Logo Kiri Kop PDF A4', 'hint' => 'Tampil di sudut kiri kop surat PDF.'],
            'logo_kop_kanan' => ['label' => '3. Logo Kanan Kop PDF A4', 'hint' => 'Tampil di sudut kanan kop surat PDF.'],
        ];
        $slotPaths = collect($logoSlots)->mapWithKeys(fn($meta, $k) => [$k => $cfgService->localPathFromSetting($k)]);
        $slotInit = fn($k) => ($p = $slotPaths[$k] ?? null) ? [['local_path' => $p, 'name' => $k]] : [];
    @endphp

    @foreach($logoSlots as $slotKey => $slotMeta)
        @if(!empty($slotPaths[$slotKey]))
            <form id="delete-logo-{{ $slotKey }}" action="{{ route('pengaturan.logo.destroy', $slotKey) }}" method="POST" data-confirm="Hapus {{ $slotMeta['label'] }}?">
                @csrf
                @method('DELETE')
            </form>
        @endif
    @endforeach

    <form action="{{ route('pengaturan.logo-galeri') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs space-y-6">
        @csrf
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h1 class="text-lg font-extrabold text-[#134E5E]">Manajemen 3 Slot Logo (Aplikasi/Favicon & Kop PDF) + Galeri Gerai</h1>
                <p class="text-xs text-slate-500 mt-0.5">Mendukung PNG transparan, JPEG, & WebP. Klik <strong>Ganti Foto</strong> untuk mengganti langsung atau <strong>Hapus Logo</strong> untuk mengosongkan slot.</p>
            </div>
            <a href="{{ route('kop-surat.index') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-xs font-bold transition self-start sm:self-auto">
                Lihat Preview Kop Surat Otomatis →
            </a>
        </div>

        <div class="grid md:grid-cols-3 gap-4">
            @foreach($logoSlots as $slotKey => $slotMeta)
                <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between gap-3">
                    <x-photo-uploader
                        :name="$slotKey"
                        :max-files="1"
                        :initial="$slotInit($slotKey)"
                        :label="$slotMeta['label']"
                        :hint="$slotMeta['hint']"
                    />
                    @if(!empty($slotPaths[$slotKey]))
                        <div class="pt-2 border-t border-slate-200/80 flex items-center justify-between gap-2">
                            <span class="text-[11px] text-emerald-700 font-semibold">● Terpasang</span>
                            <button
                                type="submit"
                                form="delete-logo-{{ $slotKey }}"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white text-[11px] font-bold transition cursor-pointer"
                            >
                                <x-action-icon name="delete" class="w-3.5 h-3.5" />
                                <span>Hapus Logo</span>
                            </button>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="pt-4 border-t border-slate-100 space-y-3">
            <h2 class="text-sm font-extrabold text-slate-800">Tambah Foto Galeri Gerai KDKMP (Untuk Beranda)</h2>
            <div class="grid sm:grid-cols-2 gap-3">
                <div><label class="block text-xs font-bold mb-1">Judul Foto Galeri</label><input type="text" name="gallery_judul" placeholder="Contoh: Tampak Depan Gerai" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                <div><label class="block text-xs font-bold mb-1">Keterangan Singkat</label><input type="text" name="gallery_keterangan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
            </div>
            <x-photo-uploader name="gallery_photos" :max-files="5" label="Upload Foto Galeri (Maks. 5 Foto / Batch)" />
        </div>

        <div class="text-right"><button type="submit" class="px-6 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">Simpan Logo & Unggah Galeri</button></div>
    </form>

    @if($galleryPhotos->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs mt-5">
            <h3 class="text-sm font-bold text-slate-800 mb-3">Galeri Terpasang</h3>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach($galleryPhotos as $gp)
                    @php $p = $gp->photo['local_path'] ?? ''; @endphp
                    <div class="rounded-xl border overflow-hidden">
                        @if($p)<img src="{{ asset($p) }}" class="h-28 w-full object-cover">@endif
                        <div class="p-2 flex items-center justify-between text-xs">
                            <span class="truncate font-semibold">{{ $gp->judul }}</span>
                            <form action="{{ route('pengaturan.galeri.destroy', $gp) }}" method="POST" data-confirm="Hapus foto galeri ini?">
                                @csrf @method('DELETE')
                                <button type="submit" title="Hapus Foto Galeri" aria-label="Hapus Foto Galeri" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

@elseif($tab === 'akses')
    <div class="space-y-5">
        <form
            action="{{ route('pengaturan.permissions') }}"
            method="POST"
            x-data="{
                getCheckboxes(selector = 'input[data-perm-box]') {
                    return Array.from(this.$refs.roleMatrixTable?.querySelectorAll(selector) || []);
                },
                toggleAll(checked) {
                    this.getCheckboxes().forEach(cb => { cb.checked = checked; });
                    this.syncHeaders();
                },
                toggleRoleColumn(role, checked) {
                    this.getCheckboxes().filter(cb => cb.dataset.role === role).forEach(cb => { cb.checked = checked; });
                    this.syncHeaders();
                },
                toggleRoleAbility(role, ability, checked) {
                    this.getCheckboxes().filter(cb => cb.dataset.role === role && cb.dataset.ability === ability).forEach(cb => { cb.checked = checked; });
                    this.syncHeaders();
                },
                toggleModuleRow(modKey, checked) {
                    this.getCheckboxes().filter(cb => cb.dataset.module === modKey).forEach(cb => { cb.checked = checked; });
                    this.syncHeaders();
                },
                syncHeaderBox(headerEl, boxes) {
                    if (!headerEl || boxes.length === 0) return;
                    const checkedCount = boxes.filter(b => b.checked).length;
                    headerEl.checked = checkedCount === boxes.length;
                    headerEl.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
                },
                syncHeaders() {
                    const allBoxes = this.getCheckboxes();
                    const rootEl = this.$refs.roleMatrixWrap;
                    if (!rootEl) return;
                    rootEl.querySelectorAll('input[data-role-master]').forEach(h => {
                        const role = h.dataset.roleMaster;
                        this.syncHeaderBox(h, allBoxes.filter(b => b.dataset.role === role));
                    });
                    rootEl.querySelectorAll('input[data-role-ability-master]').forEach(h => {
                        const [role, ab] = (h.dataset.roleAbilityMaster || '').split('|');
                        this.syncHeaderBox(h, allBoxes.filter(b => b.dataset.role === role && b.dataset.ability === ab));
                    });
                    rootEl.querySelectorAll('input[data-module-row-master]').forEach(h => {
                        const mod = h.dataset.moduleRowMaster;
                        this.syncHeaderBox(h, allBoxes.filter(b => b.dataset.module === mod));
                    });
                    this.syncHeaderBox(this.$refs.roleGlobalMaster, allBoxes);
                },
                init() {
                    this.$nextTick(() => this.syncHeaders());
                }
            }"
            x-ref="roleMatrixWrap"
            class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4"
        >
            @csrf
            <input type="hidden" name="scope_type" value="role">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg font-extrabold text-[#134E5E]">Matriks Hak Akses per Jabatan (Khusus Manajer)</h1>
                    <p class="text-xs text-slate-500">Jabatan Manajer selalu memiliki akses penuh ke seluruh modul. Centang di header kolom untuk pilih/hapus semua izin pada jabatan tersebut.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button type="button" @click="toggleAll(true)" class="px-3 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-bold transition cursor-pointer">
                        ☑ Centang Semua
                    </button>
                    <button type="button" @click="toggleAll(false)" class="px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition cursor-pointer">
                        ☐ Hapus Semua
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">Simpan Matriks Jabatan</button>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200" x-ref="roleMatrixTable">
                <table class="w-full text-xs simkop-table">
                    <thead>
                        <tr>
                            <th class="px-3 py-2.5 text-left align-top">
                                <div class="flex items-center justify-between gap-2">
                                    <span>Modul Aplikasi</span>
                                    <label class="inline-flex items-center gap-1 text-[10px] font-semibold cursor-pointer opacity-90 hover:opacity-100" title="Centang / Hapus Semua Matriks Jabatan">
                                        <input type="checkbox" x-ref="roleGlobalMaster" @change="toggleAll($event.target.checked)" class="rounded border-slate-300 text-[#16A34A]">
                                        <span>Semua</span>
                                    </label>
                                </div>
                            </th>
                            @foreach($roles as $role)
                                <th class="px-2.5 py-2 text-center align-top">
                                    <div class="font-extrabold text-xs">{{ $role }}</div>
                                    <label class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white/15 hover:bg-white/25 text-[10px] font-bold cursor-pointer transition" title="Centang / Hapus Semua Akses untuk {{ $role }}">
                                        <input type="checkbox" data-role-master="{{ $role }}" @change="toggleRoleColumn(@js($role), $event.target.checked)" class="rounded border-white/50 text-[#16A34A]">
                                        <span>Pilih Semua</span>
                                    </label>
                                    <div class="mt-1.5 inline-flex items-center gap-1.5 pt-1 border-t border-white/15">
                                        @foreach(['can_view' => 'V', 'can_create' => 'C', 'can_edit' => 'E', 'can_delete' => 'D', 'can_export' => 'X'] as $ab => $lbl)
                                            <label class="inline-flex flex-col items-center text-[9px] font-bold cursor-pointer opacity-90 hover:opacity-100" title="Centang / Hapus semua {{ $lbl }} untuk {{ $role }}">
                                                <input type="checkbox" data-role-ability-master="{{ $role }}|{{ $ab }}" @change="toggleRoleAbility(@js($role), @js($ab), $event.target.checked)" class="rounded border-white/50 text-[#16A34A]">
                                                <span>{{ $lbl }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($modules as $modKey => $modLabel)
                            <tr>
                                <td class="px-3 py-2.5 font-bold text-slate-700">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>{{ $modLabel }}</span>
                                        <input type="checkbox" data-module-row-master="{{ $modKey }}" @change="toggleModuleRow(@js($modKey), $event.target.checked)" title="Centang / Hapus semua jabatan untuk modul {{ $modLabel }}" class="rounded border-slate-300 text-[#134E5E] cursor-pointer">
                                    </div>
                                </td>
                                @foreach($roles as $role)
                                    @php
                                        $perm = ($rolePermissions[$role] ?? collect())->firstWhere('module_key', $modKey);
                                    @endphp
                                    <td class="px-2 py-2.5 text-center">
                                        <div class="inline-flex items-center gap-1.5">
                                            @foreach(['can_view' => 'V', 'can_create' => 'C', 'can_edit' => 'E', 'can_delete' => 'D', 'can_export' => 'X'] as $ab => $lbl)
                                                <label class="inline-flex flex-col items-center text-[9px] cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        name="perms[{{ $role }}][{{ $modKey }}][{{ $ab }}]"
                                                        value="1"
                                                        data-perm-box
                                                        data-role="{{ $role }}"
                                                        data-module="{{ $modKey }}"
                                                        data-ability="{{ $ab }}"
                                                        @change="syncHeaders()"
                                                        @checked($perm && $perm->{$ab})
                                                        class="rounded border-slate-300 text-[#134E5E]"
                                                    >
                                                    <span>{{ $lbl }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>

        <!-- Override Per Individu -->
        @if($employeesUsers->isNotEmpty())
            <form
                action="{{ route('pengaturan.permissions') }}"
                method="POST"
                x-data="{
                    getBoxes() {
                        return Array.from(this.$refs.userMatrixTable?.querySelectorAll('input[data-user-perm-box]') || []);
                    },
                    toggleAll(checked) {
                        this.getBoxes().forEach(cb => { cb.checked = checked; });
                        this.syncHeaders();
                    },
                    toggleModuleColumn(modKey, checked) {
                        this.getBoxes().filter(cb => cb.dataset.module === modKey).forEach(cb => { cb.checked = checked; });
                        this.syncHeaders();
                    },
                    toggleUserRow(userId, checked) {
                        this.getBoxes().filter(cb => cb.dataset.userId === String(userId)).forEach(cb => { cb.checked = checked; });
                        this.syncHeaders();
                    },
                    syncBox(headerEl, boxes) {
                        if (!headerEl || boxes.length === 0) return;
                        const cnt = boxes.filter(b => b.checked).length;
                        headerEl.checked = cnt === boxes.length;
                        headerEl.indeterminate = cnt > 0 && cnt < boxes.length;
                    },
                    syncHeaders() {
                        const boxes = this.getBoxes();
                        const wrap = this.$refs.userMatrixWrap;
                        if (!wrap) return;
                        wrap.querySelectorAll('input[data-user-mod-master]').forEach(h => {
                            const mod = h.dataset.userModMaster;
                            this.syncBox(h, boxes.filter(b => b.dataset.module === mod));
                        });
                        wrap.querySelectorAll('input[data-user-row-master]').forEach(h => {
                            const uid = h.dataset.userRowMaster;
                            this.syncBox(h, boxes.filter(b => b.dataset.userId === String(uid)));
                        });
                        this.syncBox(this.$refs.userGlobalMaster, boxes);
                    },
                    init() {
                        this.$nextTick(() => this.syncHeaders());
                    }
                }"
                x-ref="userMatrixWrap"
                class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4"
            >
                @csrf
                <input type="hidden" name="scope_type" value="user">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-800">Override Hak Akses Spesifik Per Individu Karyawan</h2>
                        <p class="text-xs text-slate-500">Jika dicentang di sini, izin individu menimpa preset jabatannya. Gunakan kotak centang di header kolom modul untuk pilih/hapus semua.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <button type="button" @click="toggleAll(true)" class="px-3 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-bold transition cursor-pointer">
                            ☑ Centang Semua
                        </button>
                        <button type="button" @click="toggleAll(false)" class="px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition cursor-pointer">
                            ☐ Hapus Semua
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">Simpan Override Individu</button>
                    </div>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200" x-ref="userMatrixTable">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2.5 text-left align-top">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>Karyawan</span>
                                        <label class="inline-flex items-center gap-1 text-[10px] font-semibold cursor-pointer opacity-90 hover:opacity-100" title="Centang / Hapus Semua Override">
                                            <input type="checkbox" x-ref="userGlobalMaster" @change="toggleAll($event.target.checked)" class="rounded border-slate-300 text-[#16A34A]">
                                            <span>Semua</span>
                                        </label>
                                    </div>
                                </th>
                                @foreach($modules as $modKey => $modLabel)
                                    <th class="px-2 py-2 text-center align-top">
                                        <div>{{ $modLabel }}</div>
                                        <label class="mt-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-white/15 hover:bg-white/25 text-[9px] font-bold cursor-pointer transition" title="Centang / Hapus semua karyawan pada modul {{ $modLabel }}">
                                            <input type="checkbox" data-user-mod-master="{{ $modKey }}" @change="toggleModuleColumn(@js($modKey), $event.target.checked)" class="rounded border-white/50 text-[#16A34A]">
                                            <span>Semua</span>
                                        </label>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($employeesUsers as $eu)
                                <tr>
                                    <td class="px-3 py-2 font-bold">
                                        <div class="flex items-center justify-between gap-2">
                                            <div>
                                                <div>{{ $eu->name }}</div>
                                                <div class="text-[10px] font-normal text-slate-500">{{ $eu->role_jabatan }}</div>
                                            </div>
                                            <input type="checkbox" data-user-row-master="{{ $eu->id }}" @change="toggleUserRow({{ $eu->id }}, $event.target.checked)" title="Centang / Hapus semua modul untuk {{ $eu->name }}" class="rounded border-slate-300 text-[#16A34A] cursor-pointer">
                                        </div>
                                    </td>
                                    @foreach($modules as $modKey => $modLabel)
                                        @php $up = ($userPermissions[(string)$eu->id] ?? collect())->firstWhere('module_key', $modKey); @endphp
                                        <td class="px-2 py-2 text-center">
                                            <label class="inline-flex items-center gap-1 text-[10px] cursor-pointer" title="Akses Lihat">
                                                <input type="checkbox" name="perms[{{ $eu->id }}][{{ $modKey }}][can_view]" value="1" data-user-perm-box data-user-id="{{ $eu->id }}" data-module="{{ $modKey }}" @change="syncHeaders()" @checked($up ? $up->can_view : app(\App\Services\AccessControlService::class)->can($eu, $modKey, 'can_view'))> V
                                            </label>
                                            <label class="inline-flex items-center gap-1 text-[10px] cursor-pointer" title="Buat/Edit">
                                                <input type="checkbox" name="perms[{{ $eu->id }}][{{ $modKey }}][can_create]" value="1" data-user-perm-box data-user-id="{{ $eu->id }}" data-module="{{ $modKey }}" @change="syncHeaders()" @checked($up ? $up->can_create : app(\App\Services\AccessControlService::class)->can($eu, $modKey, 'can_create'))> C
                                            </label>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
        @endif
    </div>

@elseif($tab === 'peta')
    @php
        $polyMeta = json_decode((string) ($settings['gerai_polygon_meta'] ?? ''), true) ?: [];
    @endphp
    <div
        x-data="{
            lat: @js($settings['gerai_lat']),
            lng: @js($settings['gerai_lng']),
            radius: @js($settings['gerai_radius_meter']),
            geojson: @js($settings['gerai_polygon_geojson']),
            luasM2: @js($settings['gerai_luas_m2'] ?? ''),
            kelilingM: @js($settings['gerai_keliling_m'] ?? ''),
            meta: @js($polyMeta),
            uploading: false,
            autoSaveOnUpload: true,
            layerMode: 'osm',
            map: null,
            osmLayer: null,
            satLayer: null,
            marker: null,
            circle: null,
            polyLayer: null,
            init() {
                this.$nextTick(() => this.initMap());
            },
            initMap() {
                if (!window.L || !document.getElementById('peta-preview-map')) return;
                const cLat = parseFloat(this.lat) || -6.91523;
                const cLng = parseFloat(this.lng) || 109.11341;
                this.map = window.L.map('peta-preview-map').setView([cLat, cLng], 18);
                this.osmLayer = window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(this.map);
                this.satLayer = window.L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { attribution: '© Esri World Imagery' });

                this.marker = window.L.marker([cLat, cLng], { draggable: true }).addTo(this.map)
                    .bindPopup('Titik Pusat / Centroid Gerai (Geser untuk ubah)')
                    .on('dragend', (e) => {
                        const pos = e.target.getLatLng();
                        this.lat = pos.lat.toFixed(7);
                        this.lng = pos.lng.toFixed(7);
                        this.redrawOverlays(false);
                    });

                this.redrawOverlays(true);
            },
            switchLayer(mode) {
                this.layerMode = mode;
                if (!this.map) return;
                if (mode === 'sat') {
                    this.map.removeLayer(this.osmLayer);
                    this.satLayer.addTo(this.map);
                } else {
                    this.map.removeLayer(this.satLayer);
                    this.osmLayer.addTo(this.map);
                }
            },
            redrawOverlays(fitBounds = false) {
                if (!this.map) return;
                const cLat = parseFloat(this.lat);
                const cLng = parseFloat(this.lng);
                const rad = parseFloat(this.radius) || 150;
                if (!isNaN(cLat) && !isNaN(cLng)) {
                    this.marker?.setLatLng([cLat, cLng]);
                    if (this.circle) this.map.removeLayer(this.circle);
                    this.circle = window.L.circle([cLat, cLng], { radius: rad, color: '#134E5E', weight: 1.5, fillOpacity: 0.08 }).addTo(this.map);
                }
                if (this.polyLayer) {
                    this.map.removeLayer(this.polyLayer);
                    this.polyLayer = null;
                }
                if (this.geojson) {
                    try {
                        const parsed = JSON.parse(this.geojson);
                        this.polyLayer = window.L.geoJSON(parsed, {
                            style: { color: '#16A34A', weight: 3, fillColor: '#16A34A', fillOpacity: 0.25 }
                        }).addTo(this.map);
                        if (fitBounds && this.polyLayer.getBounds().isValid()) {
                            this.map.fitBounds(this.polyLayer.getBounds(), { padding: [30, 30] });
                        }
                    } catch (e) {}
                } else if (fitBounds && !isNaN(cLat) && !isNaN(cLng)) {
                    this.map.setView([cLat, cLng], 18);
                }
            },
            async handlePolygonUpload(event) {
                const files = Array.from(event.target.files || []);
                event.target.value = '';
                if (!files.length) return;

                const fd = new FormData();
                files.forEach(f => fd.append('polygon_files[]', f));
                if (this.autoSaveOnUpload) fd.append('auto_save', '1');

                this.uploading = true;
                try {
                    const res = await fetch('{{ route('pengaturan.parse-polygon') }}', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            'Accept': 'application/json'
                        },
                        body: fd
                    });
                    const json = await res.json();
                    if (!res.ok || !json.ok) {
                        window.showToast('error', json.message || 'Gagal membaca file polygon.');
                    } else {
                        const d = json.data;
                        this.lat = String(d.centroid_lat);
                        this.lng = String(d.centroid_lng);
                        this.geojson = d.geojson;
                        this.luasM2 = String(d.luas_m2);
                        this.kelilingM = String(d.keliling_m);
                        this.meta = d.meta || {};
                        this.redrawOverlays(true);
                        window.showToast('success', json.message + ` Centroid (${this.lat}, ${this.lng}), Luas ${this.luasM2} m²`);
                    }
                } catch (e) {
                    window.showToast('error', 'Terjadi kesalahan saat mengunggah shapefile.');
                }
                this.uploading = false;
            }
        }"
        class="space-y-5"
    >
        <!-- Upload Shapefile OSS-RBA / SIMKOPDES -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg font-extrabold text-[#134E5E]">Upload Polygon OSS-RBA / SIMKOPDES (`.zip` / `.shp+.dbf+.prj`)</h1>
                    <p class="text-xs text-slate-500">Unggah arsip ZIP polygon koperasi (atau pilih file `.shp`, `.dbf`, `.shx`, `.prj`, `.cpg` bersamaan). Sistem otomatis menghitung <strong>Luas</strong>, <strong>Batas Wilayah</strong>, dan <strong>Centroid → Latitude/Longitude</strong> (tetap bisa diedit manual).</p>
                </div>
                <label class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer transition flex-shrink-0">
                    <span x-show="!uploading">📁 Upload Polygon (.zip / .shp)</span>
                    <span x-show="uploading" class="animate-pulse">Memproses Shapefile...</span>
                    <input type="file" multiple accept=".zip,.shp,.dbf,.shx,.prj,.cpg,.geojson,.json" @change="handlePolygonUpload($event)" class="hidden">
                </label>
            </div>

            <!-- Ringkasan Luas, Batas & Metadata DBF -->
            <div x-show="luasM2 || geojson" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-2">
                <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200 text-xs">
                    <div class="text-slate-500">Luas Area Tapak</div>
                    <div class="text-lg font-black text-[#134E5E]" x-text="luasM2 ? `${Number(luasM2).toLocaleString('id-ID')} m²` : '-'"></div>
                    <div class="text-[11px] text-emerald-700" x-text="luasM2 ? `≈ ${(Number(luasM2)/10000).toFixed(4)} Ha` : ''"></div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                    <div class="text-slate-500">Keliling Batas & Titik</div>
                    <div class="text-lg font-black text-slate-800" x-text="kelilingM ? `${Number(kelilingM).toLocaleString('id-ID')} m` : '-'"></div>
                    <div class="text-[11px] text-slate-500" x-text="meta.jumlah_titik ? `${meta.jumlah_titik} titik batas (${meta.crs || 'WGS 84'})` : ''"></div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                    <div class="text-slate-500">Centroid (Titik Tengah)</div>
                    <div class="font-mono font-bold text-[#134E5E] mt-1" x-text="`${lat}, ${lng}`"></div>
                    <div class="text-[11px] text-slate-400">Otomatis mengisi Lat/Lng</div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                    <div class="text-slate-500">Batas Koordinat (BBox)</div>
                    <template x-if="meta.bbox">
                        <div class="font-mono text-[10px] text-slate-700 mt-1 space-y-0.5">
                            <div>Lat: <span x-text="meta.bbox.min_lat"></span> .. <span x-text="meta.bbox.max_lat"></span></div>
                            <div>Lng: <span x-text="meta.bbox.min_lng"></span> .. <span x-text="meta.bbox.max_lng"></span></div>
                        </div>
                    </template>
                    <div x-show="!meta.bbox" class="text-slate-400 mt-1">-</div>
                </div>
            </div>

            <div x-show="meta.pemrakarsa || meta.kegiatan || meta.keterangan" class="p-3.5 rounded-xl bg-[#134E5E]/5 border border-[#134E5E]/20 text-xs grid sm:grid-cols-3 gap-3">
                <div><span class="text-slate-500">Pemrakarsa (.dbf):</span><div class="font-bold text-slate-800" x-text="meta.pemrakarsa || '-'"></div></div>
                <div><span class="text-slate-500">Kegiatan (.dbf):</span><div class="font-semibold text-slate-700" x-text="meta.kegiatan || '-'"></div></div>
                <div><span class="text-slate-500">Keterangan / Alamat (.dbf):</span><div class="text-slate-700" x-text="meta.alamat || meta.keterangan || '-'"></div></div>
            </div>
        </div>

        <!-- Form Edit & Peta Preview -->
        <form action="{{ route('pengaturan.general') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs space-y-4">
            @csrf
            <input type="hidden" name="group" value="peta">
            <input type="hidden" name="settings[gerai_luas_m2]" x-model="luasM2">
            <input type="hidden" name="settings[gerai_keliling_m]" x-model="kelilingM">
            <input type="hidden" name="settings[gerai_polygon_meta]" :value="JSON.stringify(meta)">

            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-extrabold text-[#134E5E]">Koordinat Pusat, Geofencing & Jadwal Jam Kerja Absensi</h2>
                <div class="inline-flex rounded-xl border border-slate-200 p-0.5 bg-slate-50 text-xs font-semibold">
                    <button type="button" @click="switchLayer('osm')" :class="layerMode === 'osm' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-3 py-1 rounded-lg">Peta Jalan</button>
                    <button type="button" @click="switchLayer('sat')" :class="layerMode === 'sat' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-3 py-1 rounded-lg">Citra Satelit</button>
                </div>
            </div>

            <div id="peta-preview-map" class="w-full h-80 rounded-2xl border border-slate-200 z-10"></div>
            <p class="text-[11px] text-slate-500">Tip: Anda dapat menggeser pin marker biru di peta atau mengubah nilai Latitude/Longitude di bawah ini secara manual.</p>

            <div class="grid sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold mb-1">Latitude Pusat Gerai (Centroid)</label>
                    <input type="text" name="settings[gerai_lat]" x-model="lat" @input="redrawOverlays(false)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Longitude Pusat Gerai (Centroid)</label>
                    <input type="text" name="settings[gerai_lng]" x-model="lng" @input="redrawOverlays(false)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Radius Toleransi Absen (Meter)</label>
                    <input type="number" name="settings[gerai_radius_meter]" x-model="radius" @input="redrawOverlays(false)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Jam Masuk Standar</label>
                    <input type="time" name="settings[jam_masuk_standar]" value="{{ $settings['jam_masuk_standar'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Jam Pulang Standar</label>
                    <input type="time" name="settings[jam_pulang_standar]" value="{{ $settings['jam_pulang_standar'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold mb-1">Batas Poligon GeoJSON Gerai (Otomatis dari Shapefile / Edit Manual)</label>
                <textarea name="settings[gerai_polygon_geojson]" x-model="geojson" @input="redrawOverlays(true)" rows="4" placeholder='{"type":"FeatureCollection","features":[...]}' class="w-full rounded-xl border border-slate-300 p-3 text-xs font-mono"></textarea>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pt-2">
                <a href="{{ route('pengaturan.index', ['tab' => 'jadwal']) }}" class="text-xs font-bold text-[#134E5E] hover:underline">
                    Atur Jadwal Buka Harian, Off Karyawan & Libur Resmi →
                </a>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold">Simpan Peta, Polygon & Jadwal</button>
            </div>
        </form>
    </div>

@elseif($tab === 'jadwal')
    @include('pengaturan.partials.jadwal')

@elseif($tab === 'integrasi')
    @php
        $hasTelegramToken = trim((string) ($settings['telegram_bot_token'] ?? '')) !== '';
        $maskedTelegramToken = \App\Services\SecuritySanitizer::maskForInput($settings['telegram_bot_token'] ?? '');
        $hasSmtpPassword = trim((string) ($settings['smtp_password'] ?? '')) !== '';
        $maskedSmtpPassword = \App\Services\SecuritySanitizer::maskForInput($settings['smtp_password'] ?? '');
    @endphp
    <div class="grid lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <h2 class="text-base font-extrabold text-[#134E5E]">Integrasi Telegram Bot API (Backup Foto & Dokumen)</h2>
            <form action="{{ route('pengaturan.general') }}" method="POST" class="space-y-3">
                @csrf
                <input type="hidden" name="group" value="telegram">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-bold">Bot Token</label>
                        @if($hasTelegramToken)
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-full px-2 py-0.5">Tersimpan ({{ $maskedTelegramToken }})</span>
                        @endif
                    </div>
                    <input type="password" name="settings[telegram_bot_token]" value="" autocomplete="new-password" placeholder="{{ $hasTelegramToken ? 'Biarkan kosong untuk tetap memakai token tersimpan ('.$maskedTelegramToken.')' : 'Masukkan Bot Token dari @BotFather' }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                </div>
                <div><label class="block text-xs font-bold mb-1">Chat ID Tujuan</label><input type="text" name="settings[telegram_chat_id]" value="{{ $settings['telegram_chat_id'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono"></div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Konfigurasi Telegram</button>
            </form>
            <form action="{{ route('pengaturan.test-telegram') }}" method="POST" class="pt-3 border-t border-slate-100">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl border border-[#16A34A] text-[#16A34A] hover:bg-emerald-50 text-xs font-bold">✈ Tes Koneksi Telegram</button>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <h2 class="text-base font-extrabold text-[#134E5E]">Konfigurasi SMTP Email (Lupa Password & Notifikasi)</h2>
            <form action="{{ route('pengaturan.general') }}" method="POST" class="space-y-3">
                @csrf
                <input type="hidden" name="group" value="smtp">
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="block text-xs font-bold mb-1">SMTP Host</label><input type="text" name="settings[smtp_host]" value="{{ $settings['smtp_host'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div><label class="block text-xs font-bold mb-1">Port</label><input type="text" name="settings[smtp_port]" value="{{ $settings['smtp_port'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div><label class="block text-xs font-bold mb-1">Enkripsi</label><select name="settings[smtp_encryption]" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"><option value="tls" @selected($settings['smtp_encryption']==='tls')>TLS</option><option value="ssl" @selected($settings['smtp_encryption']==='ssl')>SSL</option><option value="none" @selected($settings['smtp_encryption']==='none')>None</option></select></div>
                    <div><label class="block text-xs font-bold mb-1">Username</label><input type="text" name="settings[smtp_username]" value="{{ $settings['smtp_username'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold">Password SMTP</label>
                            @if($hasSmtpPassword)
                                <span class="text-[10px] font-bold text-emerald-700">Tersimpan</span>
                            @endif
                        </div>
                        <input type="password" name="settings[smtp_password]" value="" autocomplete="new-password" placeholder="{{ $hasSmtpPassword ? 'Biarkan kosong (tersimpan: '.$maskedSmtpPassword.')' : 'Masukkan password / app password SMTP' }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div><label class="block text-xs font-bold mb-1">From Email</label><input type="email" name="settings[smtp_from_email]" value="{{ $settings['smtp_from_email'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                </div>
                <div><label class="block text-xs font-bold mb-1">From Name</label><input type="text" name="settings[smtp_from_name]" value="{{ $settings['smtp_from_name'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan SMTP Email</button>
            </form>
            <form action="{{ route('pengaturan.test-email') }}" method="POST" class="pt-3 border-t border-slate-100 flex gap-2">
                @csrf
                <input type="email" name="test_email" required placeholder="email-tujuan@gmail.com" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs">
                <button type="submit" class="px-4 py-2 rounded-xl border border-[#134E5E] text-[#134E5E] text-xs font-bold">✉ Tes Kirim Email</button>
            </form>
        </div>
    </div>

@elseif($tab === 'sistem')
    @php
        $isMaintenanceOn = ($settings['maintenance_mode'] ?? '0') === '1';
        $isRackOn = ($settings['enable_rack_module'] ?? '1') === '1';
        $isPortalOn = ($settings['enable_public_portal'] ?? '0') === '1';
        $isPortalStockOn = ($settings['portal_show_public_stock'] ?? '1') === '1';
        $isAiOn = ($settings['ai_enabled'] ?? '0') === '1';
    @endphp
    <div class="space-y-5">
        <!-- Ringkasan Status Sistem & Pintasan Cepat -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-extrabold text-[#134E5E]">Ringkasan Status Sistem &amp; Utilitas</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[11px] font-extrabold">
                            v{{ kdkmp_app_version() }}
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 mt-0.5">Pantau saklar fitur utama gerai, status integrasi kecerdasan buatan, dan pintasan pemeliharaan sistem.</p>
                </div>

                @if(auth()->user()?->isManager())
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('pengaturan.gemini-ai.index') }}" class="px-3 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 text-xs font-bold transition">
                            🤖 Gemini AI
                        </a>
                        <a href="{{ route('pengaturan.storage-telegram.index') }}" class="px-3 py-1.5 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-900 border border-sky-200 text-xs font-bold transition">
                            💾 Storage &amp; Telegram
                        </a>
                        <a href="{{ route('log-aktivitas.index') }}" class="px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition">
                            🛡️ Log Aktivitas
                        </a>
                        <a href="{{ route('pengaturan.reset-data.index') }}" class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 text-xs font-bold transition">
                            ⚠️ Reset Data
                        </a>
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                    <div class="text-[11px] text-slate-500 font-semibold">Mode Akses Aplikasi</div>
                    <div class="mt-1 font-extrabold {{ $isMaintenanceOn ? 'text-amber-700' : 'text-emerald-700' }}">
                        {{ $isMaintenanceOn ? 'Maintenance (503)' : 'Normal / Operasional' }}
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                    <div class="text-[11px] text-slate-500 font-semibold">Portal Publik &amp; Stok</div>
                    <div class="mt-1 font-extrabold {{ $isPortalOn ? 'text-emerald-700' : 'text-slate-700' }}">
                        {{ $isPortalOn ? ($isPortalStockOn ? 'ON (Stok Tampil)' : 'ON (Stok Disembunyikan)') : 'OFF (Redirect Login)' }}
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                    <div class="text-[11px] text-slate-500 font-semibold">Modul Rak &amp; Display</div>
                    <div class="mt-1 font-extrabold {{ $isRackOn ? 'text-emerald-700' : 'text-slate-500' }}">
                        {{ $isRackOn ? 'Aktif' : 'Dinonaktifkan' }}
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                    <div class="text-[11px] text-slate-500 font-semibold">Google Gemini AI</div>
                    <div class="mt-1 font-extrabold truncate {{ $isAiOn ? 'text-indigo-700' : 'text-slate-500' }}">
                        {{ $isAiOn ? 'Aktif (' . ($settings['gemini_model'] ?? 'gemini-2.5-flash') . ')' : 'Nonaktif' }}
                    </div>
                </div>
            </div>
        </div>

        <!-- Monitoring Sesi Online -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h2 class="text-base font-extrabold text-[#134E5E]">Monitoring Sesi Akun Online Real-Time</h2>
                <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                    {{ $onlineSessions->count() }} sesi tercatat
                </span>
            </div>
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs simkop-table">
                    <thead><tr><th class="px-3 py-2.5 text-left">User &amp; Jabatan</th><th class="px-3 py-2.5 text-left">Halaman Dibuka</th><th class="px-3 py-2.5 text-left">IP &amp; Perangkat</th><th class="px-3 py-2.5 text-left">Jaringan</th><th class="px-3 py-2.5 text-center">Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($onlineSessions as $os)
                            <tr>
                                <td class="px-3 py-2 font-bold">{{ $os->user?->name }} <span class="font-normal text-slate-500">({{ $os->user?->role_jabatan }})</span></td>
                                <td class="px-3 py-2">{{ $os->current_page_title ?: 'Beranda' }}</td>
                                <td class="px-3 py-2 font-mono text-[11px]">{{ $os->ip_address }} &bull; {{ $os->device_type }} ({{ $os->os_name }}/{{ $os->browser_name }})</td>
                                <td class="px-3 py-2">{{ $os->network_type }}</td>
                                <td class="px-3 py-2 text-center">
                                    @if($os->session_id !== session()->getId())
                                        <form action="{{ route('session.force-logout', $os) }}" method="POST" data-confirm="Putus paksa sesi {{ $os->user?->name }}?">
                                            @csrf
                                            <button type="submit" title="Putus Paksa Sesi (Force Logout)" aria-label="Putus Paksa Sesi" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="logout" /></button>
                                        </form>
                                    @else
                                        <span class="text-emerald-600 font-semibold">Sesi Ini</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-6 text-center text-slate-500">Belum ada sesi pengguna aktif yang tercatat saat ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-5">
            <!-- Mode Maintenance 503 -->
            <form action="{{ route('pengaturan.general') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
                @csrf
                <input type="hidden" name="group" value="sistem">
                <input type="hidden" name="maintenance_toggle_present" value="1">
                <h2 class="text-base font-extrabold text-[#134E5E]">Mode Maintenance (503)</h2>
                <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer p-3 rounded-xl bg-amber-50 border border-amber-200 w-full">
                    <input type="checkbox" name="settings[maintenance_mode]" value="1" @checked($isMaintenanceOn)>
                    <span>Aktifkan Mode Maintenance 503 (Non-Manajer diblokir sementara)</span>
                </label>
                <div><label class="block text-xs font-bold mb-1">Pesan Layar Maintenance</label><textarea name="settings[maintenance_message]" rows="2" class="w-full rounded-xl border border-slate-300 p-2.5 text-xs">{{ $settings['maintenance_message'] }}</textarea></div>
                <div><label class="block text-xs font-bold mb-1">Token Bypass Link</label><input type="text" name="settings[maintenance_bypass_token]" value="{{ $settings['maintenance_bypass_token'] }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                    <div class="text-[11px] text-slate-400 mt-1 break-all">URL Bypass: <code>{{ url('/maintenance-bypass/'.$settings['maintenance_bypass_token']) }}</code></div>
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition cursor-pointer">Simpan Status Maintenance</button>
            </form>

            <!-- Saklar Opsional Modul Rak & Barang Display -->
            <form action="{{ route('pengaturan.general') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3 flex flex-col justify-between">
                @csrf
                <input type="hidden" name="group" value="sistem">
                <input type="hidden" name="rack_module_toggle_present" value="1">
                <div class="space-y-3">
                    <h2 class="text-base font-extrabold text-[#134E5E]">Modul Opsional: Manajemen Rak &amp; Barang Display</h2>
                    <p class="text-[11px] text-slate-500">Jika dinonaktifkan, menu <strong>Manajemen Rak</strong> dan <strong>Display &amp; SO Rak</strong> disembunyikan dari sidebar dan seluruh akses ke modul rak ditutup. Jika aktif, hak akses otomatis mengikuti Matriks Hak Akses Karyawan.</p>
                    <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer p-3 rounded-xl bg-emerald-50 border border-emerald-200 w-full">
                        <input type="checkbox" name="settings[enable_rack_module]" value="1" @checked($isRackOn)>
                        <span>Aktifkan Modul Rak &amp; Barang Display (<code>enable_rack_module</code>)</span>
                    </label>
                </div>
                <div>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition cursor-pointer">Simpan Pengaturan Modul Rak</button>
                </div>
            </form>

            <!-- Saklar Master On/Off Portal Publik (Halaman Depan) -->
            <form action="{{ route('pengaturan.general') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
                @csrf
                <input type="hidden" name="group" value="portal">
                <input type="hidden" name="public_portal_toggle_present" value="1">
                <input type="hidden" name="portal_stock_toggle_present" value="1">
                <input type="hidden" name="portal_feedback_notify_present" value="1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-extrabold text-[#134E5E]">🌐 Portal Publik &amp; Halaman Depan (<code>enable_public_portal</code>)</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $isPortalOn ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700' }}">
                        {{ $isPortalOn ? 'AKTIF (PUBLIK)' : 'NONAKTIF (OFF)' }}
                    </span>
                </div>
                <p class="text-[11px] text-slate-500">
                    Jika <strong>OFF</strong> (bawaan instalasi baru), URL <code>/</code> tetap masuk ke halaman Jam WIB &amp; Buku Tamu internal, dan halaman publik (<code>/tentang</code>, <code>/stok</code>, <code>/artikel</code>, <code>/infografis</code>, <code>/unduhan</code>) otomatis dialihkan ke Login/Dashboard. Jika <strong>ON</strong>, seluruh halaman Portal Publik aktif dan Buku Tamu tampil di navbar atas.
                </p>
                <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer p-3 rounded-xl {{ $isPortalOn ? 'bg-emerald-50 border-emerald-200' : 'bg-slate-50 border-slate-200' }} border w-full">
                    <input type="checkbox" name="settings[enable_public_portal]" value="1" @checked($isPortalOn)>
                    <span>Aktifkan Portal Publik di Halaman Depan (<code>/</code>, <code>/tentang</code>, <code>/stok</code>, <code>/artikel</code>, <code>/infografis</code>, <code>/unduhan</code>)</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer p-3 rounded-xl bg-teal-50/70 border border-teal-200 w-full">
                    <input type="checkbox" name="settings[portal_show_public_stock]" value="1" @checked($isPortalStockOn)>
                    <span>Tampilkan Menu &amp; Cuplikan Ketersediaan Stok Barang di Halaman Publik (<code>/stok</code> &amp; Beranda)</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer p-3 rounded-xl bg-sky-50/60 border border-sky-200 w-full">
                    <input type="checkbox" name="settings[portal_feedback_notify_telegram]" value="1" @checked(($settings['portal_feedback_notify_telegram'] ?? '0') === '1')>
                    <span>Kirim Notifikasi Telegram Opsional saat ada Kritik &amp; Saran Baru (dibatasi jeda anti-flood 60 detik)</span>
                </label>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition cursor-pointer">Simpan Status Portal Publik</button>
            </form>

            <!-- Backup & Restore JSON + Media ZIP + Telegram Resync -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-base font-extrabold text-[#134E5E]">Backup &amp; Restore (Pure PHP JSON + Media ZIP &mdash; Tanpa mysqldump)</h2>
                    <p class="text-[11px] text-slate-500 mt-1">Cadangkan dan pulihkan seluruh tabel aplikasi (termasuk POS, STB, QC, SARPRAS, Utilitas &amp; Pengaturan) secara portabel untuk shared hosting cPanel.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('pengaturan.backup.json') }}" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition">⬇ Unduh Backup DB (.json)</a>
                    <a href="{{ route('pengaturan.backup.zip') }}" class="px-4 py-2 rounded-xl border border-[#134E5E] text-[#134E5E] hover:bg-teal-50 text-xs font-bold transition">📦 Unduh Arsip Media (.zip)</a>
                </div>

                <form action="{{ route('pengaturan.restore.json') }}" method="POST" enctype="multipart/form-data" class="pt-3 border-t border-slate-100 space-y-2" data-confirm="Restore database JSON akan menimpa seluruh data saat ini. Lanjutkan?">
                    @csrf
                    <label class="block text-xs font-bold">Restore Database dari File Backup (.json)</label>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input type="file" name="backup_file" accept=".json,application/json" required class="flex-1 min-w-0 text-xs border border-slate-300 rounded-xl p-1.5">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shrink-0 transition cursor-pointer">Restore JSON</button>
                    </div>
                </form>

                <form action="{{ route('pengaturan.resync-telegram') }}" method="POST" class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer">🔄 Sinkronisasi Ulang Foto/Dokumen dari Telegram</button>
                    @if(auth()->user()?->isManager())
                        <a href="{{ route('pengaturan.update-app.index') }}" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition">
                            ⬆ Pembaruan Aplikasi (.zip) &rarr;
                        </a>
                    @endif
                </form>
            </div>
        </div>
    </div>

@elseif($tab === 'keamanan')
    @php
        $ts = $turnstileStatus ?? [];
        $tsRl = $ts['rate_limit'] ?? ['enabled' => true, 'max_user' => 5, 'max_ip' => 20, 'decay_minutes' => 1];
        $tsEnabled = (bool) old('turnstile_enabled', ($ts['enabled'] ?? false) ? '1' : '0');
        $tsRlEnabled = (bool) old('login_rate_limit_enabled', ($tsRl['enabled'] ?? true) ? '1' : '0');
        $tsTheme = old('turnstile_theme', $ts['theme'] ?? 'auto');
        if (!empty($ts['decrypt_error'])) {
            $tsBadge = ['label' => 'ERROR DEKRIPSI KEY', 'cls' => 'bg-rose-100 text-rose-800 border-rose-300'];
        } elseif (!empty($ts['is_active'])) {
            $tsBadge = ['label' => 'AKTIF', 'cls' => 'bg-emerald-100 text-emerald-800 border-emerald-300'];
        } elseif (!empty($ts['enabled'])) {
            $tsBadge = ['label' => 'AUTO-BYPASS (Key Kosong)', 'cls' => 'bg-amber-100 text-amber-800 border-amber-300'];
        } else {
            $tsBadge = ['label' => 'NONAKTIF', 'cls' => 'bg-slate-100 text-slate-600 border-slate-200'];
        }
    @endphp

    <div
        x-data="turnstileSettingsManager({ testUrl: @js(route('pengaturan.turnstile.test')) })"
        class="w-full space-y-5"
    >
        <form action="{{ route('pengaturan.turnstile.save') }}" method="POST" class="space-y-5 text-xs">
            @csrf

            <!-- Header Full-Width (Selaras dengan Tab Sistem & Lainnya) -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-extrabold text-[#134E5E]">🛡️ Keamanan Login &amp; Anti-Bot (Cloudflare Turnstile)</h2>
                            <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-extrabold {{ $tsBadge['cls'] }}">{{ $tsBadge['label'] }}</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">
                            Melindungi halaman <code>/login</code> menggunakan <strong>Honeypot</strong>, <strong>Rate Limiter Berlapis</strong>, dan verifikasi ketat <strong>Cloudflare Turnstile</strong> (<code>action=login</code> &amp; validasi <code>hostname</code>).
                        </p>
                    </div>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-extrabold shadow-xs cursor-pointer transition shrink-0 self-start sm:self-auto">
                        Simpan Pengaturan Keamanan
                    </button>
                </div>

                @if(!empty($ts['decrypt_error']))
                    <div class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs text-rose-900">
                        <strong>Peringatan:</strong> <code>turnstile_secret_key</code> di database gagal didekripsi (kemungkinan <code>APP_KEY</code> berubah). Silakan masukkan ulang Secret Key yang valid lalu simpan.
                    </div>
                @endif

                @if($errors->any())
                    <div class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs text-rose-900 space-y-1">
                        @foreach($errors->all() as $err)
                            <div>&bull; {{ $err }}</div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Grid 2 Kolom Full-Width di Desktop (Selaras dengan Tab Integrasi) -->
            <div class="grid lg:grid-cols-2 gap-5 items-start">
                <!-- Kolom Kiri: Cloudflare Turnstile -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                    <div class="pb-3 border-b border-slate-100">
                        <h3 class="text-sm font-extrabold text-[#134E5E]">Cloudflare Turnstile Widget</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Verifikasi anti-bot ketat di sisi server dengan <em>fail-closed</em> saat koneksi timeout.</p>
                    </div>

                    <label class="flex items-start gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                        <input type="checkbox" name="turnstile_enabled" value="1" @checked($tsEnabled) class="mt-0.5 rounded border-slate-400 text-[#16A34A] focus:ring-[#16A34A]">
                        <div>
                            <div class="font-extrabold text-slate-800">Aktifkan Cloudflare Turnstile di Halaman Login</div>
                            <div class="text-[11px] text-slate-500">Default <strong>OFF</strong>. Hanya aktif bila toggle ON dan Site Key + Secret Key terisi lengkap (jika key kosong, otomatis <em>auto-bypass</em> agar admin tidak terkunci).</div>
                        </div>
                    </label>

                    <div class="space-y-3.5">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Site Key (Publik)</label>
                            <input
                                type="text"
                                name="turnstile_site_key"
                                value="{{ old('turnstile_site_key', $ts['site_key'] ?? '') }}"
                                placeholder="0x4AAAAAAA..."
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-xs focus:border-[#134E5E] focus:outline-none"
                            >
                            <div class="text-[10px] text-slate-400 mt-1">Fallback opsional: <code>env('TURNSTILE_SITE_KEY')</code>.</div>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">
                                Secret Key (Terenkripsi)
                                @if(!empty($ts['has_secret_key']))
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9.5px] font-bold">
                                        Tersimpan ({{ ($ts['secret_source'] ?? '') === 'env' ? 'ENV' : 'DB' }})
                                    </span>
                                @endif
                            </label>
                            <div class="relative">
                                <input
                                    :type="showSecret ? 'text' : 'password'"
                                    x-model="secretInput"
                                    name="turnstile_secret_key"
                                    autocomplete="new-password"
                                    placeholder="{{ !empty($ts['has_secret_key']) ? 'Kosongkan untuk pertahankan Secret Key lama' : '0x4AAAAAAA...' }}"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 pr-14 font-mono text-xs focus:border-[#134E5E] focus:outline-none"
                                >
                                <button type="button" @click="showSecret = !showSecret"
                                        class="absolute inset-y-0 right-0 px-3 text-[11px] font-bold text-slate-500 hover:text-[#134E5E] cursor-pointer"
                                        x-text="showSecret ? 'Tutup' : 'Lihat'"></button>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-1">Disimpan terenkripsi (<code>Crypt::encryptString</code>). Tidak pernah dicetak di HTML.</div>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-end gap-3 pt-1">
                            <div class="flex-1 min-w-0">
                                <label class="block font-bold text-slate-700 mb-1">Theme Widget</label>
                                <select name="turnstile_theme" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                                    <option value="auto" @selected($tsTheme === 'auto')>Auto (Ikuti Browser)</option>
                                    <option value="light" @selected($tsTheme === 'light')>Light (Terang)</option>
                                    <option value="dark" @selected($tsTheme === 'dark')>Dark (Gelap)</option>
                                </select>
                            </div>

                            <button
                                type="button"
                                @click="runTest()"
                                :disabled="testing"
                                class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl border border-[#134E5E] text-[#134E5E] hover:bg-teal-50 disabled:opacity-50 font-bold transition cursor-pointer shrink-0"
                            >
                                <span x-show="!testing">🔌 Tes Koneksi Cloudflare</span>
                                <span x-show="testing" x-cloak>Menguji koneksi...</span>
                            </button>
                        </div>

                        <div x-show="testResult" x-cloak class="rounded-xl border px-3.5 py-2.5 text-xs font-semibold"
                             :class="testResult?.ok ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-rose-300 bg-rose-50 text-rose-900'">
                            <span x-text="testResult?.message"></span>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Rate Limiter Berlapis (Custom) & Info Darurat -->
                <div class="space-y-5">
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                        <div class="pb-3 border-b border-slate-100">
                            <h3 class="text-sm font-extrabold text-[#134E5E]">Rate Limiter Login Berlapis (Custom)</h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Membatasi percobaan login gagal agar kebal <em>brute-force</em> dengan rentang angka aman.</p>
                        </div>

                        <label class="flex items-start gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                            <input type="checkbox" name="login_rate_limit_enabled" value="1" @checked($tsRlEnabled) class="mt-0.5 rounded border-slate-400 text-[#16A34A] focus:ring-[#16A34A]">
                            <div>
                                <div class="font-extrabold text-slate-800">Aktifkan Rate Limiter Login Berlapis</div>
                                <div class="text-[11px] text-slate-500">Honeypot tersembunyi tetap aktif secara permanen meski limiter atau Turnstile sedang OFF.</div>
                            </div>
                        </label>

                        <div class="grid sm:grid-cols-3 gap-3.5">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Gagal / User + IP</label>
                                <input type="number" name="login_max_attempts_user" min="3" max="50" required
                                       value="{{ old('login_max_attempts_user', $tsRl['max_user'] ?? 5) }}"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold">
                                <div class="text-[10px] text-slate-400 mt-1">Min 3, maks 50 (default 5).</div>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Gagal / IP</label>
                                <input type="number" name="login_max_attempts_ip" min="5" max="100" required
                                       value="{{ old('login_max_attempts_ip', $tsRl['max_ip'] ?? 20) }}"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold">
                                <div class="text-[10px] text-slate-400 mt-1">Min 5, maks 100 (default 20).</div>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Blokir (Menit)</label>
                                <input type="number" name="login_decay_minutes" min="1" max="60" required
                                       value="{{ old('login_decay_minutes', $tsRl['decay_minutes'] ?? 1) }}"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold">
                                <div class="text-[10px] text-slate-400 mt-1">Min 1, maks 60 (default 1).</div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-xs text-amber-950 space-y-1.5">
                        <div class="font-extrabold text-amber-900">ℹ️ Catatan Penting &amp; Pemulihan Darurat</div>
                        <ul class="list-disc pl-5 space-y-1 text-[11.5px]">
                            <li><strong>Wizard <code>/install</code> tidak berubah</strong> dan tidak memerlukan penambahan key baru di file <code>.env</code>.</li>
                            <li>Jika koneksi keluar server ke Cloudflare terputus dan login tertahan (<em>fail-closed</em>), matikan lewat database:<br>
                                <code class="inline-block mt-1 px-1.5 py-0.5 rounded bg-white border border-amber-300 text-[10.5px] break-all">UPDATE app_settings SET value = '0' WHERE `key` = 'turnstile_enabled';</code>
                                lalu jalankan <code class="px-1.5 py-0.5 rounded bg-white border border-amber-300 text-[10.5px]">php artisan cache:clear</code>.
                            </li>
                            <li>Di environment <code>local</code>, dummy test key Cloudflare (<code>hostname: example.com</code>) otomatis diizinkan; di produksi wajib cocok persis dengan host domain aplikasi.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @push('scripts')
    <script>
    window.turnstileSettingsManager = function (config) {
        return {
            testUrl: config.testUrl,
            showSecret: false,
            secretInput: '',
            testing: false,
            testResult: null,
            async runTest() {
                this.testing = true;
                this.testResult = null;
                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const fd = new FormData();
                    fd.append('_token', csrf);
                    if (this.secretInput.trim() !== '') {
                        fd.append('turnstile_secret_key', this.secretInput.trim());
                    }
                    const res = await fetch(this.testUrl, {
                        method: 'POST',
                        body: fd,
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    const json = await res.json().catch(() => null);
                    this.testResult = json || { ok: false, message: 'Respons tidak valid dari server (HTTP ' + res.status + ').' };
                } catch (e) {
                    this.testResult = { ok: false, message: 'Gagal menghubungi server aplikasi untuk tes koneksi.' };
                } finally {
                    this.testing = false;
                }
            }
        };
    };
    </script>
    @endpush
@endif
@endsection

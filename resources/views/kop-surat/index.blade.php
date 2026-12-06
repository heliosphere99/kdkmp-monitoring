@extends('layouts.app')
@section('title', 'Kop Surat Otomatis')

@push('styles')
<style>
@media print {
    body * {
        visibility: hidden !important;
    }
    #kop-a4-preview-sheet, #kop-a4-preview-sheet * {
        visibility: visible !important;
    }
    #kop-a4-preview-sheet {
        position: fixed !important;
        inset: 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 14mm 16mm !important;
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
        background: #ffffff !important;
    }
}
</style>
@endpush

@section('content')
<div class="space-y-5"
    x-data="{
        alignment: @js($kopConfig['alignment']),
        borderStyle: @js($kopConfig['border_style']),
        accentColor: @js($kopConfig['accent_color']),
        logoSize: {{ (int) $kopConfig['logo_size'] }},
        showBadanHukum: {{ $kopConfig['show_badan_hukum'] ? 'true' : 'false' }},
        showTelepon: {{ $kopConfig['show_telepon'] ? 'true' : 'false' }},
        showWebsite: {{ $kopConfig['show_website'] ? 'true' : 'false' }},
        showLogoKanan: {{ $kopConfig['show_logo_kanan'] ? 'true' : 'false' }},
        showFooter: {{ $kopConfig['show_footer'] ? 'true' : 'false' }},

        nomorSurat: '001/KDKMP-LWT/{{ now()->format('m/Y') }}',
        tanggalSurat: '{{ format_tanggal_id(now()) }}',
        perihal: 'Pemberitahuan Resmi Operasional Gerai',
        kepada: 'Yth. Bapak/Ibu Anggota & Mitra KDKMP',
        isiSurat: `Dengan hormat,\n\nSehubungan dengan penyelenggaraan kegiatan operasional dan pelayanan koperasi, bersama surat ini kami sampaikan informasi resmi yang menggunakan Kop Surat otomatis dari data Master Identitas & Logo Gerai.\n\nDemikian surat ini kami sampaikan. Atas perhatian dan kerja sama yang baik, kami ucapkan terima kasih.`,
        jabatanTtd: @js(auth()->user()->role_jabatan ?? 'Manajer'),
        namaTtd: @js(auth()->user()->name ?? 'Pengurus KDKMP'),

        get contactLine() {
            const parts = [];
            const telp = @js($identitas['telepon_wa']);
            const email = @js($identitas['email']);
            const web = @js($identitas['website']);
            if (this.showTelepon && telp) parts.push('Telp/WA: ' + telp);
            if (this.showWebsite && email) parts.push('Email: ' + email);
            if (this.showWebsite && web) parts.push('Web: ' + web);
            return parts.join('  •  ');
        }
    }"
>
    <!-- Header Banner -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[11px] font-bold mb-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span>Tersinkron Otomatis dari Pengaturan Logo &amp; Identitas</span>
            </div>
            <h1 class="text-lg font-extrabold text-[#134E5E]">Kop Surat Otomatis &amp; Preview Dokumen A4</h1>
            <p class="text-xs text-slate-500 mt-0.5">Data logo kiri/kanan dan identitas gerai diambil otomatis dari Master Pengaturan. Setiap perubahan pada tab Identitas atau Logo langsung memperbarui kop surat di sini.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('pengaturan.index', ['tab' => 'logo']) }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-bold transition">
                🖼️ Edit Slot Logo
            </a>
            <a href="{{ route('pengaturan.index', ['tab' => 'identitas']) }}" class="px-3.5 py-2 rounded-xl border border-teal-200 bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-xs font-bold transition">
                🏢 Edit Identitas Kop
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        <!-- Left Column: Auto Sources + Layout Settings + Draft Simulator -->
        <div class="xl:col-span-5 space-y-5">
            <!-- 1. Ringkasan Sumber Data Otomatis -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-extrabold text-slate-800">1. Data Otomatis dari Pengaturan</h2>
                    <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold">Auto-Sync</span>
                </div>

                <!-- Logo Sources -->
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-1.5">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[11px] font-bold text-slate-700">Logo Kiri Kop</span>
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $logos['kiri_url'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                {{ $logos['kiri_url'] ? 'Aktif' : 'Kosong' }}
                            </span>
                        </div>
                        <div class="h-14 rounded-lg bg-white border border-slate-200 flex items-center justify-center p-1.5">
                            @if($logos['kiri_url'])
                                <img src="{{ $logos['kiri_url'] }}" alt="Logo Kiri Kop" class="max-h-full max-w-full object-contain">
                            @else
                                <span class="text-[10px] text-slate-400">Belum ada logo</span>
                            @endif
                        </div>
                        <p class="text-[10px] text-slate-500 leading-tight">{{ $logos['kiri_source'] }}</p>
                    </div>

                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-1.5">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[11px] font-bold text-slate-700">Logo Kanan Kop</span>
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $logos['has_kanan'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                {{ $logos['has_kanan'] ? 'Aktif' : 'Opsional' }}
                            </span>
                        </div>
                        <div class="h-14 rounded-lg bg-white border border-slate-200 flex items-center justify-center p-1.5">
                            @if($logos['kanan_url'])
                                <img src="{{ $logos['kanan_url'] }}" alt="Logo Kanan Kop" class="max-h-full max-w-full object-contain">
                            @else
                                <span class="text-[10px] text-slate-400">Kosong (Opsional)</span>
                            @endif
                        </div>
                        <p class="text-[10px] text-slate-500 leading-tight">Slot Logo Kanan Kop (tab=logo)</p>
                    </div>
                </div>

                <!-- Identity Sources -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 text-xs space-y-1.5">
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Header Kop:</span>
                        <span class="font-bold text-slate-800 text-right">{{ $identitas['kop_header'] ?: '-' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Nama Gerai:</span>
                        <span class="font-semibold text-slate-700 text-right">{{ $identitas['gerai_name'] ?: '-' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Badan Hukum:</span>
                        <span class="font-semibold text-slate-700 text-right">{{ $identitas['badan_hukum'] ?: '-' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Alamat:</span>
                        <span class="text-slate-700 text-right">{{ $identitas['alamat_lengkap'] ?: '-' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Telp / WA:</span>
                        <span class="text-slate-700 text-right">{{ $identitas['telepon_wa'] ?: '-' }}</span>
                    </div>
                </div>
            </div>

            <!-- 2. Pengaturan Tata Letak Kop Surat -->
            <form action="{{ route('kop-surat.settings.save') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                @csrf
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-extrabold text-slate-800">2. Tata Letak &amp; Gaya Kop Surat</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Ubah opsi di bawah untuk melihat perubahan langsung pada preview di sebelah kanan.</p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Perataan Teks Kop</label>
                        <select name="kop_layout_alignment" x-model="alignment" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                            <option value="center">Tengah Simetris</option>
                            <option value="left">Rata Kiri</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Garis Pemisah Kop</label>
                        <select name="kop_border_style" x-model="borderStyle" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                            <option value="double">Garis Ganda Resmi</option>
                            <option value="solid">Garis Tunggal Tebal</option>
                            <option value="modern">Garis Aksen 2 Warna</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 items-end">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Warna Aksen Kop</label>
                        <div class="flex items-center gap-2">
                            <input type="color" x-model="accentColor" class="h-9 w-11 rounded-lg border border-slate-300 p-0.5 cursor-pointer">
                            <input type="text" name="kop_accent_color" x-model="accentColor" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs font-mono uppercase">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Ukuran Logo (<span x-text="logoSize"></span> px)</label>
                        <input type="range" name="kop_logo_size" min="44" max="96" step="2" x-model="logoSize" class="w-full accent-[#134E5E] cursor-pointer">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1 text-xs">
                    <label class="flex items-center gap-2 p-2 rounded-xl bg-slate-50 border border-slate-200/80 cursor-pointer">
                        <input type="checkbox" name="kop_show_badan_hukum" value="1" x-model="showBadanHukum" class="w-4 h-4 rounded text-[#134E5E]">
                        <span class="font-semibold text-slate-700">Tampilkan Badan Hukum</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 rounded-xl bg-slate-50 border border-slate-200/80 cursor-pointer">
                        <input type="checkbox" name="kop_show_telepon" value="1" x-model="showTelepon" class="w-4 h-4 rounded text-[#134E5E]">
                        <span class="font-semibold text-slate-700">Tampilkan Telepon / WA</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 rounded-xl bg-slate-50 border border-slate-200/80 cursor-pointer">
                        <input type="checkbox" name="kop_show_website" value="1" x-model="showWebsite" class="w-4 h-4 rounded text-[#134E5E]">
                        <span class="font-semibold text-slate-700">Tampilkan Email &amp; Web</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 rounded-xl bg-slate-50 border border-slate-200/80 cursor-pointer">
                        <input type="checkbox" name="kop_show_logo_kanan" value="1" x-model="showLogoKanan" class="w-4 h-4 rounded text-[#134E5E]">
                        <span class="font-semibold text-slate-700">Tampilkan Logo Kanan</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 rounded-xl bg-slate-50 border border-slate-200/80 cursor-pointer sm:col-span-2">
                        <input type="checkbox" name="kop_show_footer" value="1" x-model="showFooter" class="w-4 h-4 rounded text-[#134E5E]">
                        <span class="font-semibold text-slate-700">Tampilkan Footer Dokumen</span>
                    </label>
                </div>

                @if(kdkmp_can('kop_surat', 'can_edit'))
                    <div class="text-right pt-1">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition cursor-pointer">
                            Simpan Tata Letak Kop Default
                        </button>
                    </div>
                @endif
            </form>

            <!-- 3. Simulasi Surat & Export PDF A4 -->
            <form action="{{ route('kop-surat.pdf') }}" method="POST" target="_blank" class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
                @csrf
                <input type="hidden" name="kop_layout_alignment" :value="alignment">
                <input type="hidden" name="kop_border_style" :value="borderStyle">
                <input type="hidden" name="kop_accent_color" :value="accentColor">
                <input type="hidden" name="kop_logo_size" :value="logoSize">
                <input type="hidden" name="kop_show_badan_hukum" :value="showBadanHukum ? 1 : 0">
                <input type="hidden" name="kop_show_telepon" :value="showTelepon ? 1 : 0">
                <input type="hidden" name="kop_show_website" :value="showWebsite ? 1 : 0">
                <input type="hidden" name="kop_show_logo_kanan" :value="showLogoKanan ? 1 : 0">
                <input type="hidden" name="kop_show_footer" :value="showFooter ? 1 : 0">

                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-extrabold text-slate-800">3. Simulasi Konten &amp; Cetak PDF A4</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Uji langsung tampilan kop surat bersama isi surat dan tanda tangan ke dokumen PDF A4.</p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Nomor Surat</label>
                        <input type="text" name="nomor_surat" x-model="nomorSurat" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal Surat</label>
                        <input type="text" name="tanggal_surat" x-model="tanggalSurat" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Perihal</label>
                    <input type="text" name="perihal" x-model="perihal" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Kepada / Tujuan</label>
                    <input type="text" name="kepada" x-model="kepada" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Isi Surat</label>
                    <textarea name="isi_surat" rows="4" x-model="isiSurat" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Jabatan TTD</label>
                        <input type="text" name="jabatan_ttd" x-model="jabatanTtd" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Nama Penandatangan</label>
                        <input type="text" name="nama_ttd" x-model="namaTtd" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 pt-2">
                    <button type="submit" class="flex-1 py-2.5 px-4 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition cursor-pointer">
                        📄 Preview PDF A4
                    </button>
                    <button type="submit" name="download" value="1" class="flex-1 py-2.5 px-4 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer">
                        ⬇️ Unduh PDF A4
                    </button>
                </div>
            </form>
        </div>

        <!-- Right Column: Live Interactive A4 Preview -->
        <div class="xl:col-span-7 xl:sticky xl:top-20 space-y-3">
            <div class="bg-white rounded-2xl border border-slate-200/80 px-4 py-3 shadow-2xs flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-extrabold">LIVE PREVIEW A4</span>
                    <span class="text-xs text-slate-500">Skala pratinjau dokumen cetak otomatis</span>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('kop-surat.pdf') }}" target="_blank" class="px-3 py-1.5 rounded-xl border border-slate-200 hover:bg-slate-50 text-xs font-bold text-slate-700 transition">
                        Buka PDF Cepat
                    </a>
                    <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition cursor-pointer">
                        🖨️ Cetak Preview
                    </button>
                </div>
            </div>

            <!-- A4 Preview Canvas -->
            <div class="bg-slate-200/70 rounded-2xl p-3 sm:p-6 border border-slate-300/60 overflow-x-auto">
                <div id="kop-a4-preview-sheet" class="bg-white mx-auto w-full max-w-[760px] min-h-[920px] shadow-xl rounded-sm border border-slate-200 p-7 sm:p-11 flex flex-col justify-between text-slate-800">
                    <div>
                        <!-- Kop Header Container -->
                        <div class="pb-3 transition-all"
                             :style="borderStyle === 'solid'
                                ? `border-bottom: 3px solid ${accentColor}; margin-bottom: 20px;`
                                : (borderStyle === 'modern'
                                    ? `border-bottom: 3px solid ${accentColor}; margin-bottom: 3px;`
                                    : `border-bottom: 4px double ${accentColor}; margin-bottom: 20px;`)">
                            <div class="flex items-center gap-4">
                                <!-- Logo Kiri -->
                                @if($logos['kiri_url'])
                                    <div class="flex-shrink-0 flex items-center justify-center" :style="`width:${logoSize}px; height:${logoSize}px;`">
                                        <img src="{{ $logos['kiri_url'] }}" alt="Logo Kiri" class="max-w-full max-h-full object-contain">
                                    </div>
                                @endif

                                <!-- Teks Identitas Otomatis -->
                                <div class="flex-1 min-w-0" :class="alignment === 'center' ? 'text-center' : 'text-left'">
                                    <div class="font-extrabold uppercase leading-snug text-sm sm:text-base tracking-wide" :style="`color: ${accentColor};`">
                                        {{ $identitas['kop_header'] ?: $identitas['gerai_name'] }}
                                    </div>
                                    @if(!empty($identitas['gerai_name']) && strcasecmp((string) $identitas['gerai_name'], (string) $identitas['kop_header']) !== 0)
                                        <div class="text-xs sm:text-sm font-bold text-slate-900 mt-0.5">
                                            {{ $identitas['gerai_name'] }}
                                        </div>
                                    @endif
                                    @if(!empty($identitas['badan_hukum']))
                                        <div x-show="showBadanHukum" class="text-[11px] font-semibold text-slate-600 mt-0.5">
                                            Badan Hukum: {{ $identitas['badan_hukum'] }}
                                        </div>
                                    @endif
                                    <div class="text-[11px] text-slate-700 mt-0.5">
                                        {{ $identitas['alamat_lengkap'] }}
                                    </div>
                                    <div x-show="contactLine" class="text-[10.5px] text-slate-500 mt-0.5" x-text="contactLine"></div>
                                </div>

                                <!-- Logo Kanan -->
                                @if($logos['kanan_url'])
                                    <div x-show="showLogoKanan" class="flex-shrink-0 flex items-center justify-center" :style="`width:${logoSize}px; height:${logoSize}px;`">
                                        <img src="{{ $logos['kanan_url'] }}" alt="Logo Kanan" class="max-w-full max-h-full object-contain">
                                    </div>
                                @elseif($logos['kiri_url'])
                                    <div x-show="alignment === 'center'" class="flex-shrink-0 hidden sm:block" :style="`width:${logoSize}px;`"></div>
                                @endif
                            </div>
                        </div>
                        <div x-show="borderStyle === 'modern'" class="border-b border-[#16A34A] mb-5"></div>

                        <!-- Meta & Isi Surat Preview -->
                        <div class="text-xs sm:text-[13px] space-y-4 leading-relaxed">
                            <div class="flex flex-col sm:flex-row sm:justify-between gap-2">
                                <div class="space-y-0.5">
                                    <div><span class="inline-block w-16 text-slate-500">Nomor</span>: <span class="font-semibold" x-text="nomorSurat"></span></div>
                                    <div><span class="inline-block w-16 text-slate-500">Perihal</span>: <strong x-text="perihal"></strong></div>
                                </div>
                                <div class="text-slate-700 sm:text-right">
                                    <span>{{ $settings['gerai_kelurahan_nama'] ?? 'Lawatan' }}, </span><span x-text="tanggalSurat"></span>
                                </div>
                            </div>

                            <div class="pt-2">
                                <div>Kepada Yth.</div>
                                <div class="font-bold" x-text="kepada"></div>
                                <div>Di Tempat</div>
                            </div>

                            <div class="whitespace-pre-line text-justify pt-1 text-slate-700" x-text="isiSurat"></div>

                            <div class="pt-8 flex justify-end">
                                <div class="w-56 text-center">
                                    <div>Hormat kami,</div>
                                    <div class="font-bold mt-0.5" :style="`color: ${accentColor};`" x-text="jabatanTtd"></div>
                                    <div class="h-16"></div>
                                    <div class="font-bold underline" x-text="namaTtd"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Dokumen Otomatis -->
                    <div x-show="showFooter" class="pt-3 mt-10 border-t border-slate-200 text-center text-[10px] text-slate-400">
                        {{ $identitas['kop_footer'] ?: 'Dokumen resmi ' . ($identitas['gerai_name'] ?: 'KDKMP') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

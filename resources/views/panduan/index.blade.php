@extends('layouts.app')
@section('title', 'Panduan Penggunaan Aplikasi')

@section('content')
@php
    $canMap = [
        'penjualan.index' => kdkmp_can('penjualan', 'can_view'),
        'master.index' => kdkmp_can('master', 'can_view'),
        'stb.index' => kdkmp_can('stb', 'can_view'),
        'sarpras.index' => kdkmp_can('sarpras', 'can_view'),
        'umkm.index' => kdkmp_can('umkm', 'can_view'),
        'laporan.index' => kdkmp_can('laporan', 'can_view'),
        'cek-subsidi.index' => kdkmp_can('penjualan', 'can_view') || kdkmp_can('master', 'can_view'),
    ];
@endphp

<div
    x-data="{
        q: '',
        activeRole: '{{ $rolePlaybooks[0]['role'] ?? 'Kasir' }}',
        matches(text) {
            const needle = (this.q || '').trim().toLowerCase();
            if (!needle) return true;
            return String(text || '').toLowerCase().includes(needle);
        }
    }"
    class="space-y-5"
>
    <!-- Header & Tombol Cetak PDF -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="space-y-1">
            <div class="inline-flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[11px] font-bold">
                    📘 SOP &amp; Buku Panduan Resmi Operasional
                </span>
                <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-extrabold">
                    Edisi Terbaru v{{ kdkmp_app_version() }}
                </span>
            </div>
            <h1 class="text-xl font-extrabold text-[#134E5E]">Cara Penggunaan Aplikasi {{ $geraiName }}</h1>
            <p class="text-xs text-slate-600 max-w-3xl">
                Panduan lengkap penggunaan sistem pendamping pelaporan agar seluruh pencatatan stok, transaksi harian (manual maupun Scan AI), Setoran Agrinas 3-arah (1 shift = 1 struk, 2 dokumen maks. 15 MB + lampiran bebas), SARPRAS &amp; utilitas/BBM, UMKM, catatan KaTeX, portal publik (Buku Tamu wajib login &amp; filter /stok), menu aksi ringkas (⋮), &amp; keamanan data tersusun rapi dan <strong>nol selisih</strong>.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            @if(auth()->user()?->isManager())
                <a
                    href="{{ route('panduan.gemini') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-amber-400 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs font-bold shadow-2xs transition"
                >
                    <span>🤖 Panduan Setup API Key Gemini</span>
                </a>
            @endif
            <a
                href="{{ route('panduan.pdf') }}"
                target="_blank"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition"
            >
                <span>🖨️ Preview &amp; Cetak Buku Panduan (PDF A4)</span>
            </a>
        </div>
    </div>

    <!-- Banner Wajib: Aturan Emas POS & Harga Hari Itu -->
    <div class="rounded-2xl border-2 border-rose-500 bg-rose-50/90 p-5 shadow-2xs space-y-2.5">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center text-lg font-black shrink-0">!</div>
            <div class="space-y-1.5 text-xs text-rose-950">
                <div class="text-sm sm:text-base font-black text-rose-800 uppercase tracking-wide">
                    ATURAN EMAS ANTI-SELISIH: HARUS SESUAI APLIKASI POS UTAMA &amp; HARGA PADA HARI ITU
                </div>
                <p class="leading-relaxed">
                    Karena aplikasi ini berfungsi sebagai sistem pendamping pelaporan &amp; audit, maka setiap petugas <strong>WAJIB</strong> memastikan bahwa:
                </p>
                <ul class="list-disc pl-5 space-y-1 font-medium">
                    <li><strong>Harga Jual &amp; Harga Beli di Master Produk</strong> sudah diperbarui mengikuti <strong>harga yang berlaku di aplikasi POS utama / iPubers / Pertamina pada hari transaksi tersebut</strong> sebelum kasir menginput penjualan.</li>
                    <li><strong>Qty, Tanggal Nota, &amp; Metode Bayar (Tunai vs Non-Tunai/QRIS)</strong> harus sama persis dengan nota POS utama pada hari yang sama.</li>
                    <li><strong>Jika terjadi perbedaan harga atau qty setelah nota tersimpan:</strong> koreksi melalui <strong>Penjualan → Edit / Koreksi Penjualan (ikon pensil)</strong> agar stok &amp; rekap harian Agrinas terhitung ulang otomatis (harga satuan selalu editable tanpa menimpa Master Produk).</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Pencarian Cepat & Navigasi Bab -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex-1">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Topik / Langkah Penggunaan</label>
                <input
                    type="text"
                    x-model="q"
                    placeholder="Ketik kata kunci: ukuran foto, resolusi foto, format gambar, batas upload, blangko umkm, daftar umkm, ping, cek subsidi, update log, cloudflare..."
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs focus:border-[#134E5E] focus:outline-none"
                >
            </div>
            <button
                type="button"
                x-show="q"
                @click="q = ''"
                class="sm:mt-5 px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
            >
                Reset Pencarian
            </button>
        </div>

        <div class="flex flex-wrap gap-1.5 pt-1">
            @foreach($sections as $sec)
                <a href="#bab-{{ $sec['id'] }}" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-[#134E5E] hover:text-white text-slate-700 text-[11px] font-bold transition">
                    Bab {{ $sec['no'] }}: {{ \Illuminate\Support\Str::before($sec['title'], ' (') }}
                </a>
                @if($sec['id'] === 'kecerdasan-buatan-ai' && !empty($turnstileGuide))
                    <a href="#panduan-{{ $turnstileGuide['id'] }}" class="px-2.5 py-1 rounded-full bg-amber-50 hover:bg-amber-600 hover:text-white text-amber-800 border border-amber-200 text-[11px] font-bold transition">
                        Cloudflare Turnstile
                    </a>
                @endif
            @endforeach
            <a href="#relasi-modul" class="px-2.5 py-1 rounded-full bg-indigo-50 hover:bg-indigo-700 hover:text-white text-indigo-800 text-[11px] font-bold transition">
                Peta Relasi Antar-Modul
            </a>
            <a href="#checklist-harian" class="px-2.5 py-1 rounded-full bg-emerald-50 hover:bg-emerald-700 hover:text-white text-emerald-800 text-[11px] font-bold transition">
                Checklist Harian Anti-Selisih
            </a>
            <a href="#ukuran-foto-publik" class="px-2.5 py-1 rounded-full bg-teal-50 hover:bg-[#134E5E] hover:text-white text-[#134E5E] text-[11px] font-bold transition">
                Standar Ukuran Foto Publik (px)
            </a>
            <a href="#panduan-jabatan" class="px-2.5 py-1 rounded-full bg-amber-50 hover:bg-amber-600 hover:text-white text-amber-800 text-[11px] font-bold transition">
                Tugas per Jabatan
            </a>
            <a href="#troubleshooting" class="px-2.5 py-1 rounded-full bg-sky-50 hover:bg-sky-700 hover:text-white text-sky-800 text-[11px] font-bold transition">
                Solusi Masalah Umum
            </a>
        </div>
    </div>

    <!-- Alur Bab Lengkap -->
    <div class="space-y-4">
        @foreach($sections as $sec)
            @php
                $badgeCls = match ($sec['badge_color'] ?? 'teal') {
                    'rose' => 'bg-rose-100 text-rose-800 border-rose-200',
                    'emerald' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                    'amber' => 'bg-amber-100 text-amber-800 border-amber-200',
                    'sky' => 'bg-sky-100 text-sky-800 border-sky-200',
                    'indigo' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                    default => 'bg-teal-50 text-[#134E5E] border-teal-200',
                };
                $searchableSec = $sec['title'] . ' ' . $sec['summary'] . ' ' . collect($sec['steps'])->map(fn($st) => $st['judul'] . ' ' . $st['detail'])->implode(' ');
            @endphp
            <section
                id="bab-{{ $sec['id'] }}"
                x-show="matches(@js($searchableSec))"
                class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4 scroll-mt-24"
            >
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 pb-3 border-b border-slate-100">
                    <div>
                        <div class="flex flex-wrap items-center gap-2 mb-1">
                            <span class="px-2 py-0.5 rounded-lg bg-[#134E5E] text-white text-[10px] font-extrabold">BAB {{ $sec['no'] }}</span>
                            <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-extrabold {{ $badgeCls }}">{{ $sec['badge'] }}</span>
                        </div>
                        <h2 class="text-base sm:text-lg font-extrabold text-slate-900">{{ $sec['title'] }}</h2>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $sec['summary'] }}</p>
                    </div>

                    @if(!empty($sec['route_name']) && !empty($canMap[$sec['route_name']]))
                        <a href="{{ route($sec['route_name']) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-[#134E5E]/30 bg-teal-50/70 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-[11px] font-bold transition shrink-0">
                            {{ $sec['route_label'] }} &rarr;
                        </a>
                    @endif
                </div>

                <div class="grid md:grid-cols-2 gap-3">
                    @foreach($sec['steps'] as $sIdx => $step)
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 space-y-1.5">
                            <div class="flex items-start gap-2.5">
                                <span class="w-6 h-6 rounded-lg bg-[#134E5E]/10 text-[#134E5E] text-[11px] font-extrabold flex items-center justify-center shrink-0">
                                    {{ $sec['no'] }}.{{ $sIdx + 1 }}
                                </span>
                                <div>
                                    <h3 class="text-xs sm:text-[13px] font-extrabold text-slate-800">{{ $step['judul'] }}</h3>
                                    <p class="text-xs text-slate-600 mt-1 leading-relaxed">{{ $step['detail'] }}</p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            @if($sec['id'] === 'kecerdasan-buatan-ai' && !empty($turnstileGuide))
                @php
                    $turnstileSearchable = $turnstileGuide['title'] . ' ' . $turnstileGuide['summary'] . ' ' . collect($turnstileGuide['groups'])
                        ->map(fn ($grp) => $grp['judul'] . ' ' . collect($grp['items'])->map(fn ($it) => ($it['label'] ?? '') . ' ' . ($it['text'] ?? '') . ' ' . ($it['link_url'] ?? ''))->implode(' '))
                        ->implode(' ');
                @endphp
                <section
                    id="panduan-{{ $turnstileGuide['id'] }}"
                    x-data="{ open: false }"
                    x-show="matches(@js($turnstileSearchable))"
                    class="bg-white rounded-2xl border border-amber-200/90 shadow-2xs overflow-hidden scroll-mt-24"
                >
                    <button
                        type="button"
                        @click="open = !open"
                        :aria-expanded="(open || (q && q.trim().length > 0)) ? 'true' : 'false'"
                        class="w-full p-4 sm:p-5 flex items-start sm:items-center justify-between gap-3 text-left hover:bg-amber-50/40 transition cursor-pointer"
                    >
                        <div class="flex items-start gap-3 min-w-0">
                            <span class="w-9 h-9 rounded-xl bg-amber-100 text-amber-800 border border-amber-200 flex items-center justify-center text-base shrink-0">
                                🛡️
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2 mb-1">
                                    <span class="px-2 py-0.5 rounded-lg bg-[#134E5E] text-white text-[10px] font-extrabold">PENGATURAN &amp; INTEGRASI</span>
                                    <span class="px-2.5 py-0.5 rounded-full border border-amber-200 bg-amber-100 text-amber-800 text-[10px] font-extrabold">{{ $turnstileGuide['badge'] }}</span>
                                    <span class="px-2 py-0.5 rounded-full border border-slate-200 bg-slate-100 text-slate-700 text-[10px] font-bold">Akun Masing-Masing Manajer</span>
                                </div>
                                <h2 class="text-sm sm:text-base font-extrabold text-slate-900 leading-snug">
                                    {{ $turnstileGuide['title'] }}
                                </h2>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    {{ $turnstileGuide['summary'] }}
                                </p>
                            </div>
                        </div>

                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-[11px] font-bold shrink-0 self-center">
                            <span class="hidden sm:inline" x-text="(open || (q && q.trim().length > 0)) ? 'Tutup' : 'Buka Panduan'">Buka Panduan</span>
                            <svg
                                class="w-4 h-4 transition-transform duration-200"
                                :class="(open || (q && q.trim().length > 0)) ? 'rotate-180' : ''"
                                fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </span>
                    </button>

                    <div
                        x-show="open || (q && q.trim().length > 0)"
                        x-cloak
                        class="px-4 sm:px-5 pb-5 pt-1 border-t border-amber-100 space-y-4"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pt-3">
                            <div class="text-[11px] text-slate-600">
                                Setiap manajer disarankan memakai akun Cloudflare sendiri agar pengelolaan domain &amp; kunci tetap mandiri dan aman.
                            </div>
                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <a
                                    href="https://dash.cloudflare.com/sign-up"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 text-[11px] font-bold transition"
                                >
                                    🌐 Daftar Cloudflare ↗
                                </a>
                                @if(auth()->user()?->isManager())
                                    <a
                                        href="{{ route('pengaturan.index', ['tab' => 'keamanan']) }}"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-[#134E5E]/30 bg-teal-50/70 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-[11px] font-bold transition"
                                    >
                                        ⚙️ Buka Keamanan &amp; Anti-Bot &rarr;
                                    </a>
                                @endif
                            </div>
                        </div>

                        <div class="grid md:grid-cols-2 gap-3">
                            @foreach($turnstileGuide['groups'] as $grp)
                                @php $isNotes = ($grp['tipe'] ?? 'steps') === 'notes'; @endphp
                                <div class="rounded-xl border p-3.5 sm:p-4 space-y-2.5 {{ $isNotes ? 'border-amber-200 bg-amber-50/50' : 'border-slate-200 bg-slate-50/60' }}">
                                    <div class="flex items-start gap-2.5">
                                        <span class="w-6 h-6 rounded-lg text-[11px] font-extrabold flex items-center justify-center shrink-0 {{ $isNotes ? 'bg-amber-600 text-white' : 'bg-[#134E5E] text-white' }}">
                                            {{ $grp['no'] }}
                                        </span>
                                        <h3 class="text-xs sm:text-[13px] font-extrabold {{ $isNotes ? 'text-amber-950' : 'text-slate-900' }} leading-snug">
                                            {{ $grp['judul'] }}
                                        </h3>
                                    </div>
                                    <ul class="space-y-2 text-xs text-slate-700 leading-relaxed pl-1">
                                        @foreach($grp['items'] as $it)
                                            <li class="flex items-start gap-2">
                                                <span class="mt-1.5 w-1.5 h-1.5 rounded-full shrink-0 {{ $isNotes ? 'bg-amber-600' : 'bg-[#134E5E]' }}"></span>
                                                <div class="min-w-0">
                                                    <strong class="{{ $isNotes ? 'text-amber-950' : 'text-slate-900' }}">{{ $it['label'] }}:</strong>
                                                    <span>{{ $it['text'] }}</span>
                                                    @if(!empty($it['link_url']))
                                                        <a
                                                            href="{{ $it['link_url'] }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            class="inline-block ml-1 font-mono text-[11px] font-bold text-[#134E5E] underline break-all"
                                                        >{{ $it['link_label'] ?? $it['link_url'] }}</a>
                                                    @endif
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif
        @endforeach
    </div>

    <!-- Peta Alur & Relasi Antar-Modul -->
    <section id="relasi-modul" class="bg-white rounded-2xl border border-indigo-200 shadow-2xs p-4 sm:p-5 space-y-3 scroll-mt-24">
        <div>
            <h2 class="text-base sm:text-lg font-extrabold text-[#134E5E]">🔗 Peta Alur &amp; Relasi Antar-Modul</h2>
            <p class="text-xs text-slate-500">Ringkasan keterkaitan data, proteksi keamanan, dan sinkronisasi antar-modul sesuai versi terbaru aplikasi.</p>
        </div>

        <div class="grid md:grid-cols-2 gap-3">
            @foreach(($moduleRelations ?? []) as $rel)
                <div x-show="matches(@js($rel['alur'] . ' ' . $rel['komponen'] . ' ' . $rel['keterangan']))"
                     class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-1.5 text-xs">
                    <div class="font-extrabold text-[#134E5E] leading-snug">{{ $rel['alur'] }}</div>
                    <div class="text-[10.5px] font-mono text-indigo-700 break-words">{{ $rel['komponen'] }}</div>
                    <p class="text-slate-700 leading-relaxed">{{ $rel['keterangan'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Checklist Harian Anti-Selisih -->
    <section id="checklist-harian" class="bg-white rounded-2xl border border-emerald-200 shadow-2xs p-5 space-y-3 scroll-mt-24">
        <div>
            <h2 class="text-base sm:text-lg font-extrabold text-[#134E5E]">✅ Checklist Harian Anti-Selisih (Pagi s/d Tutup Gerai)</h2>
            <p class="text-xs text-slate-500">Gunakan tabel kontrol ini setiap hari agar omzet POS utama, stok, setoran Agrinas harian, dan rekap penjualan selalu sinkron.</p>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-2.5 text-left w-44">Waktu / Tahapan</th>
                        <th class="px-3.5 py-2.5 text-left">Tindakan Wajib Petugas</th>
                        <th class="px-3.5 py-2.5 text-left w-48">Target Verifikasi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($dailyChecklist as $row)
                        <tr>
                            <td class="px-3.5 py-2.5 font-bold text-[#134E5E]">{{ $row['waktu'] }}</td>
                            <td class="px-3.5 py-2.5 text-slate-700">{{ $row['cek'] }}</td>
                            <td class="px-3.5 py-2.5"><span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold">{{ $row['target'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <!-- Standar Ukuran, Format & Resolusi Foto Semua Modul -->
    <section id="ukuran-foto-publik" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-3 scroll-mt-24">
        <div>
            <h2 class="text-base sm:text-lg font-extrabold text-[#134E5E]">🖼️ Lampiran Standar Ukuran, Format &amp; Resolusi Foto Semua Modul</h2>
            <p class="text-xs text-slate-500">Acuan jumlah maksimal, batas ukuran file, format, serta rekomendasi resolusi agar tampilan web &amp; cetak PDF A4 tetap tajam sekaligus ringan dikirim ke Telegram Cloud.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-teal-50/70 text-[#134E5E] border-y border-teal-200">
                        <th class="px-3 py-2.5 text-left">Modul / Menu</th>
                        <th class="px-3 py-2.5 text-left">Jumlah Maks.</th>
                        <th class="px-3 py-2.5 text-left">Batas Ukuran File</th>
                        <th class="px-3 py-2.5 text-left">Format Diizinkan</th>
                        <th class="px-3 py-2.5 text-left">Rekomendasi Resolusi / Rasio</th>
                        <th class="px-3 py-2.5 text-left">Tips</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach(($photoSpecs ?? []) as $ps)
                        <tr x-show="matches(@js($ps['slot'] . ' ' . $ps['menu'] . ' ' . ($ps['maks'] ?? '') . ' ' . ($ps['batas'] ?? '') . ' ' . ($ps['format'] ?? '') . ' ' . $ps['ukuran'] . ' ' . $ps['rasio'] . ' ' . $ps['tips']))">
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-slate-900">{{ $ps['slot'] }}</div>
                                <div class="text-[10px] font-mono text-slate-400">{{ $ps['menu'] }}</div>
                            </td>
                            <td class="px-3 py-2.5 font-semibold text-slate-800 whitespace-nowrap">{{ $ps['maks'] ?? '-' }}</td>
                            <td class="px-3 py-2.5 text-[11px] font-semibold text-slate-700">{{ $ps['batas'] ?? ($ps['lokasi'] ?? '-') }}</td>
                            <td class="px-3 py-2.5 font-mono text-[10.5px] text-slate-600">{{ $ps['format'] ?? 'JPG/JPEG, PNG, WEBP' }}</td>
                            <td class="px-3 py-2.5">
                                <div class="font-mono font-bold text-[#134E5E]">{{ $ps['ukuran'] }}</div>
                                <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full bg-sky-50 text-sky-800 text-[10px] font-bold">{{ $ps['rasio'] }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-[11px] text-slate-600 leading-relaxed">
                                <div>{{ $ps['tips'] }}</div>
                                <div class="text-[10px] text-slate-400 mt-0.5">Simpan: {{ $ps['lokasi'] ?? '-' }}</div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-2.5 text-[11px] text-amber-950">
            <strong>Tips Upload &amp; Cetak:</strong> Gunakan pencahayaan cukup, hindari screenshot buram atau teks terpotong, dan sesuaikan resolusi/ukuran file agar proses unggah ke <strong>Telegram Cloud</strong> lebih cepat serta aman di shared hosting.
        </div>
    </section>

    <!-- Panduan Per Jabatan -->
    <section id="panduan-jabatan" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4 scroll-mt-24">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="text-base sm:text-lg font-extrabold text-slate-900">👥 Pembagian Tugas Harian per Jabatan</h2>
                <p class="text-xs text-slate-500">Pilih peran untuk melihat ringkasan tanggung jawab utamanya.</p>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @foreach($rolePlaybooks as $rp)
                    <button
                        type="button"
                        @click="activeRole = @js($rp['role'])"
                        :class="activeRole === @js($rp['role']) ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                        class="px-3 py-1.5 rounded-xl border text-xs font-bold transition cursor-pointer"
                    >
                        {{ $rp['role'] }}
                    </button>
                @endforeach
            </div>
        </div>

        @foreach($rolePlaybooks as $rp)
            <div x-show="activeRole === @js($rp['role'])" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-2.5">
                <div class="text-xs font-bold text-[#134E5E]">
                    Fokus Utama ({{ $rp['role'] }}): <span class="text-slate-700 font-semibold">{{ $rp['fokus'] }}</span>
                </div>
                <ul class="space-y-1.5 text-xs text-slate-700">
                    @foreach($rp['tugas'] as $tIdx => $t)
                        <li class="flex items-start gap-2">
                            <span class="w-5 h-5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold flex items-center justify-center shrink-0">{{ $tIdx + 1 }}</span>
                            <span>{{ $t }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </section>

    <!-- Solusi Masalah Umum -->
    <section id="troubleshooting" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-3 scroll-mt-24">
        <div>
            <h2 class="text-base sm:text-lg font-extrabold text-slate-900">🛠️ Solusi Masalah Umum (Troubleshooting)</h2>
            <p class="text-xs text-slate-500">Langkah cepat apabila ditemukan kendala atau ketidaksamaan data saat pelaporan.</p>
        </div>
        <div class="space-y-2.5">
            @foreach($troubleshooting as $ts)
                <div x-show="matches(@js($ts['masalah'] . ' ' . $ts['solusi']))" class="rounded-xl border border-slate-200 p-3.5 bg-slate-50/50 space-y-1 text-xs">
                    <div class="font-extrabold text-rose-800">Kendala: {{ $ts['masalah'] }}</div>
                    <div class="text-slate-700 leading-relaxed"><strong class="text-emerald-700">Solusi:</strong> {{ $ts['solusi'] }}</div>
                </div>
            @endforeach
        </div>
    </section>
</div>
@endsection

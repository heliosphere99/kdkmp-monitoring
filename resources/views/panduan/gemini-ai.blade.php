@extends('layouts.app')
@section('title', 'Panduan API Gemini AI (Gratis)')

@section('content')
<div class="space-y-5">
    <!-- Header & Aksi Cepat -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="space-y-1.5">
            <div class="inline-flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[11px] font-bold">
                    📘 Dokumentasi Khusus Manajer • Google AI Studio Free Tier
                </span>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold {{ $hasApiKey && $aiEnabled ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ $hasApiKey && $aiEnabled ? 'Status: AI Aktif ('.$aiModel.')' : ($hasApiKey ? 'Status: Kunci Tersimpan (Nonaktif)' : 'Status: API Key Belum Diatur') }}
                </span>
            </div>
            <h1 class="text-xl font-extrabold text-[#134E5E]">Panduan Mendapatkan API Key Google Gemini AI (Gratis Permanen)</h1>
            <p class="text-xs text-slate-600 max-w-3xl leading-relaxed">
                Ikuti langkah resmi di bawah ini untuk menghubungkan aplikasi <strong>{{ $geraiName }}</strong> dengan <strong>Google Gemini API Free Tier</strong> guna mendukung automasi cerdas di gerai koperasi tanpa biaya berlangganan.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a
                href="https://aistudio.google.com/"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition"
            >
                <span>🌐 Buka Google AI Studio (Tab Baru) &rarr;</span>
            </a>
            <a
                href="{{ route('pengaturan.gemini-ai.index') }}"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition"
            >
                <span>⚙️ Buka Pengaturan AI &rarr;</span>
            </a>
        </div>
    </div>

    <!-- Jaminan Gratis -->
    <div class="rounded-2xl border-2 border-emerald-500 bg-emerald-50/90 p-5 shadow-2xs">
        <div class="flex items-start gap-3.5">
            <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center text-lg font-black shrink-0">Rp 0</div>
            <div class="space-y-1 text-xs text-emerald-950">
                <h2 class="text-sm sm:text-base font-black text-emerald-900">JAMINAN GRATIS (GOOGLE AI STUDIO FREE TIER — TANPA TAGIHAN)</h2>
                <p class="leading-relaxed">
                    Integrasi kecerdasan buatan pada aplikasi ini menggunakan <strong>Google AI Studio Free Tier (Rp 0 / Gratis)</strong> dan <strong>tidak akan menyedot biaya apa pun</strong> selama Anda tidak menautkan kartu kredit maupun mengaktifkan <em>Google Cloud Billing</em>. Apabila batas harian tercapai, Google hanya menolak permintaan sementara (tanpa memungut biaya), dan sistem otomatis mematikan fitur AI sampai waktu reset.
                </p>
            </div>
        </div>
    </div>

    <!-- 5 Langkah Visual -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5">
        <div>
            <h2 class="text-base sm:text-lg font-extrabold text-[#134E5E]">Langkah-Langkah Mendapatkan &amp; Memasang Gemini API Key</h2>
            <p class="text-xs text-slate-500 mt-0.5">Estimasi waktu penyiapan hanya 2–3 menit dan cukup dilakukan satu kali oleh Manajer Koperasi.</p>
        </div>

        <div class="grid gap-4">
            <!-- Langkah 1 -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start gap-3.5">
                    <span class="w-8 h-8 rounded-xl bg-[#134E5E] text-white text-sm font-black flex items-center justify-center shrink-0">1</span>
                    <div class="space-y-1 text-xs">
                        <h3 class="text-sm font-extrabold text-slate-900">Buka Google AI Studio &amp; Login Akun Google Koperasi</h3>
                        <p class="text-slate-600 leading-relaxed">
                            Buka <a href="https://aistudio.google.com/" target="_blank" rel="noopener noreferrer" class="text-[#134E5E] font-bold underline">https://aistudio.google.com/</a> lalu login menggunakan <strong>akun Google/Gmail resmi koperasi</strong> (disarankan memakai email resmi koperasi agar akun tidak berganti saat pergantian staf).
                        </p>
                    </div>
                </div>
                <a href="https://aistudio.google.com/" target="_blank" rel="noopener noreferrer" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:border-[#134E5E] text-[#134E5E] text-xs font-bold shrink-0 text-center">
                    Buka AI Studio ↗
                </a>
            </div>

            <!-- Langkah 2 -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 flex items-start gap-3.5">
                <span class="w-8 h-8 rounded-xl bg-[#134E5E] text-white text-sm font-black flex items-center justify-center shrink-0">2</span>
                <div class="space-y-1.5 text-xs">
                    <h3 class="text-sm font-extrabold text-slate-900">Buat API Key Baru</h3>
                    <p class="text-slate-600 leading-relaxed">
                        Di panel navigasi sebelah kiri, klik menu <strong>Get API key</strong>, lalu tekan tombol <strong>Create API key</strong> &rarr; pilih <strong>Create API key in new project</strong>.
                    </p>
                    <div class="inline-flex flex-wrap items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-semibold text-slate-700">
                        <span>Get API key</span> <span>&rarr;</span> <span>Create API key</span> <span>&rarr;</span> <span class="text-[#134E5E]">Create API key in new project</span>
                    </div>
                </div>
            </div>

            <!-- Langkah 3 -->
            <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 flex items-start gap-3.5">
                <span class="w-8 h-8 rounded-xl bg-amber-600 text-white text-sm font-black flex items-center justify-center shrink-0">3</span>
                <div class="space-y-1 text-xs">
                    <h3 class="text-sm font-extrabold text-amber-950">Pastikan Berstatus Free Tier (Jangan Aktifkan Billing!)</h3>
                    <p class="text-amber-900 leading-relaxed">
                        Periksa kolom <strong>Plan / Billing</strong> pada daftar API Key Anda dan pastikan tertulis <strong><code>Free tier</code></strong> atau <strong><code>Free of charge</code></strong>. <strong>Jangan klik <em>Set up billing</em></strong> agar akun tetap gratis permanen dan bebas risiko tagihan.
                    </p>
                </div>
            </div>

            <!-- Langkah 4 -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 flex items-start gap-3.5">
                <span class="w-8 h-8 rounded-xl bg-[#134E5E] text-white text-sm font-black flex items-center justify-center shrink-0">4</span>
                <div class="space-y-1 text-xs">
                    <h3 class="text-sm font-extrabold text-slate-900">Salin Kode API Key</h3>
                    <p class="text-slate-600 leading-relaxed">
                        Klik tombol <strong>Copy</strong> di sebelah API Key yang baru dibuat. Kode API Key Google Gemini umumnya diawali huruf <code class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-bold text-[#134E5E]">AIzaSy...</code>. Simpan dengan rahasia (jangan dibagikan ke grup umum).
                    </p>
                </div>
            </div>

            <!-- Langkah 5 -->
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start gap-3.5">
                    <span class="w-8 h-8 rounded-xl bg-[#16A34A] text-white text-sm font-black flex items-center justify-center shrink-0">5</span>
                    <div class="space-y-1 text-xs">
                        <h3 class="text-sm font-extrabold text-emerald-950">Pasang di Pengaturan, Muat Model &amp; Uji Koneksi</h3>
                        <p class="text-emerald-900 leading-relaxed">
                            Buka menu <strong>Master Pengaturan &rarr; Integrasi AI (Gemini)</strong>, tempel API Key pada kolom <strong>Google Gemini API Key</strong>, centang saklar aktifkan AI, tekan <strong>Simpan Konfigurasi AI</strong>, lalu klik tombol <strong>🔄 Muat Daftar Model Resmi</strong> dan <strong>🧪 Uji Coba Koneksi AI &amp; Database</strong> hingga status tampil <code>HTTP 200 OK</code> dan identitas KDKMP terkonfirmasi.
                        </p>
                    </div>
                </div>
                <a href="{{ route('pengaturan.gemini-ai.index') }}" class="px-4 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shrink-0 text-center shadow-2xs">
                    Ke Pengaturan AI &rarr;
                </a>
            </div>
        </div>
    </div>

    <!-- Informasi Kuota, Auto-Shutoff & Keamanan Data -->
    <div class="grid md:grid-cols-2 gap-5">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-2.5 text-xs">
            <h3 class="text-sm font-extrabold text-[#134E5E]">🛡️ Keamanan Data &amp; File Foto Sementara</h3>
            <ul class="list-disc pl-5 space-y-1.5 text-slate-600 leading-relaxed">
                <li><strong>Enkripsi API Key:</strong> Kunci Gemini dienkripsi di database menggunakan <code>Crypt::encryptString()</code> dan hanya dapat dibuka oleh akun role <strong>Manajer</strong>.</li>
                <li><strong>Bebas Penumpukan Disk Hosting:</strong> Setiap foto KTP, Kartu Keluarga, maupun struk yang nantinya dipindai AI akan langsung dihapus permanen dari disk server setelah diproses melalui helper <code>deleteTempFile()</code>.</li>
            </ul>
        </div>

        <div class="bg-white rounded-2xl border border-rose-200/80 p-5 shadow-2xs space-y-2.5 text-xs">
            <h3 class="text-sm font-extrabold text-rose-800">⏱️ Aturan Kuota Harian, Auto-Shutoff &amp; Reset (HH:MM)</h3>
            <ul class="list-disc pl-5 space-y-1.5 text-slate-600 leading-relaxed">
                <li><strong>Waktu Reset Resmi Google:</strong> Kuota harian Free Tier di-reset setiap <strong>00:00 waktu Pasifik (<code>America/Los_Angeles</code>)</strong>, setara sekitar <strong>pukul 15.00 WIB</strong> (atau 14.00 WIB saat *Daylight Saving*).</li>
                <li><strong>Pemutus Otomatis (Auto-Shutoff):</strong> Apabila Google mengembalikan status <code>429</code> / <code>RESOURCE_EXHAUSTED</code> atau batas pengaman lokal tercapai, sistem otomatis mematikan saklar AI, mengirim peringatan ke <strong>Telegram Manajer</strong>, serta memunculkan layar peringatan berisi hitung mundur <strong><code>HH:MM</code></strong>. Seluruh modul operasional tetap berjalan normal dalam mode manual.</li>
            </ul>
        </div>
    </div>
</div>
@endsection

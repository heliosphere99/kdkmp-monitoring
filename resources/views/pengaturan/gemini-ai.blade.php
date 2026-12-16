@extends('layouts.app')
@section('title', 'Integrasi AI (Gemini Free Tier)')

@section('subtabs')
    @include('pengaturan.partials.subtabs', ['tab' => 'gemini-ai'])
@endsection

@section('content')
<div
    x-data="geminiSettingsManager(@js($status))"
    x-init="init()"
    class="space-y-5"
>
    <!-- Banner Peringatan Keras & Hitung Mundur Kuota Habis -->
    <div
        x-show="status.is_quota_exhausted"
        x-cloak
        class="rounded-2xl border-2 border-rose-600 bg-rose-50 text-rose-950 p-5 shadow-xs space-y-3"
    >
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="flex items-start gap-3">
                <div class="w-11 h-11 rounded-xl bg-rose-600 text-white flex items-center justify-center text-xl font-black shrink-0">!</div>
                <div class="space-y-1">
                    <h2 class="text-sm sm:text-base font-black text-rose-800 uppercase tracking-wide">
                        KUOTA HARIAN AI HABIS — FITUR AI DIMATIKAN OTOMATIS
                    </h2>
                    <p class="text-xs leading-relaxed text-rose-900">
                        Batas pemakaian gratis Gemini API hari ini telah tercapai. Seluruh fitur AI dimatikan sementara untuk mencegah error berulang atau biaya tambahan dan dapat diaktifkan kembali dalam
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-rose-600 text-white font-mono font-extrabold text-xs" x-text="countdownHhMm"></span>
                        (<strong x-text="status.reset_time_wib || '15.00 WIB'"></strong> / 00:00 waktu Pasifik).
                    </p>
                    <p class="text-[11px] text-rose-800 font-medium">
                        Operasional aplikasi tetap berjalan normal menggunakan input manual.
                    </p>
                </div>
            </div>

            <form action="{{ route('pengaturan.gemini-ai.reactivate') }}" method="POST" @submit.prevent="reactivateManually()" class="shrink-0">
                @csrf
                <button
                    type="submit"
                    :disabled="reactivating"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-rose-700 hover:bg-rose-800 disabled:opacity-60 text-white text-xs font-bold shadow-xs cursor-pointer transition"
                >
                    <span x-show="!reactivating">⚡ Aktifkan Kembali Secara Manual</span>
                    <span x-show="reactivating" x-cloak>Mengaktifkan...</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Header & Ringkasan Status -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
        <div class="space-y-1 min-w-0">
            <div class="inline-flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[11px] font-bold">
                    🤖 Langkah 1: Pondasi Integrasi Google Gemini API (Free Tier)
                </span>
                <span
                    class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold"
                    :class="status.ai_ready ? 'bg-emerald-100 text-emerald-800' : (status.is_quota_exhausted ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700')"
                    x-text="status.ai_ready ? 'AI AKTIF & SIAP' : (status.is_quota_exhausted ? 'TERKUNCI (KUOTA HABIS)' : 'AI NONAKTIF')"
                ></span>
                <span class="px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 text-[11px] font-bold inline-flex items-center gap-1">
                    <span>⚡ Model Aktif:</span>
                    <code class="font-mono font-extrabold" x-text="status.gemini_model"></code>
                </span>
            </div>
            <h1 class="text-lg sm:text-xl font-extrabold text-[#134E5E]">Integrasi Kecerdasan Buatan (Google Gemini AI)</h1>
            <p class="text-xs text-slate-600 max-w-3xl">
                Konfigurasi terpusat dan terenkripsi eksklusif untuk <strong>Manajer</strong>. Menggunakan paket gratis Google AI Studio (<strong>Rp 0</strong> selama tidak menautkan billing), lengkap dengan sinkronisasi model resmi, uji baca konteks database, dan pemutus otomatis saat kuota harian habis.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <div class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                <div class="text-[10px] text-slate-500 font-semibold">Limit Pengaman Siklus Ini</div>
                <div class="font-extrabold text-[#134E5E]">
                    <span x-text="status.daily_request_count"></span> / <span x-text="status.daily_request_limit"></span> request
                </div>
            </div>
            <a
                href="{{ route('panduan.gemini') }}"
                class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-900 text-xs font-bold transition whitespace-nowrap"
            >
                <span>📘 Panduan Ambil API Key Gratis &rarr;</span>
            </a>
        </div>
    </div>

    <!-- Statistik Token Otomatis (usageMetadata) -->
    <div class="grid lg:grid-cols-2 gap-5">
        <!-- Kartu Siklus Hari Ini -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#134E5E] flex items-center gap-1.5">
                        <span>📊 Siklus Hari Ini</span>
                        <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[10px] font-bold">Reset 15.00 WIB</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Siklus tanggal <span class="font-semibold text-slate-700" x-text="status.today_stats?.date || status.daily_request_date"></span> • Reset berikutnya: <span class="font-semibold text-slate-700" x-text="status.cycle_reset_label || '15.00 WIB'"></span>
                    </p>
                </div>
                <span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-mono font-bold" x-text="status.gemini_model"></span>
            </div>

            <div class="grid grid-cols-3 gap-2.5">
                <div class="p-3 rounded-xl bg-teal-50/60 border border-teal-100">
                    <div class="text-[11px] text-slate-500 font-semibold">Total Requests</div>
                    <div class="text-lg font-extrabold text-[#134E5E] mt-0.5" x-text="formatNumber(status.today_stats?.requests ?? status.daily_request_count)"></div>
                </div>
                <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-100">
                    <div class="text-[11px] text-slate-500 font-semibold">Input Tokens</div>
                    <div class="text-lg font-extrabold text-sky-900 mt-0.5" x-text="formatNumber(status.today_stats?.input_tokens ?? 0)"></div>
                </div>
                <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100">
                    <div class="text-[11px] text-slate-500 font-semibold">Output Tokens</div>
                    <div class="text-lg font-extrabold text-indigo-900 mt-0.5" x-text="formatNumber(status.today_stats?.output_tokens ?? 0)"></div>
                </div>
            </div>

            <template x-if="(status.today_stats?.by_model || []).length > 0">
                <div class="pt-1 border-t border-slate-100 flex flex-wrap gap-1.5">
                    <template x-for="m in status.today_stats.by_model" :key="'today-' + m.model">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-700">
                            <code class="font-bold text-[#134E5E]" x-text="m.model"></code>
                            <span class="text-slate-400">•</span>
                            <span x-text="formatNumber(m.requests) + ' req'"></span>
                            <span class="text-slate-400">•</span>
                            <span x-text="formatNumber(m.total_tokens) + ' tok'"></span>
                        </span>
                    </template>
                </div>
            </template>
        </div>

        <!-- Kartu Akumulasi 28 Hari Terakhir -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#134E5E] flex items-center gap-1.5">
                        <span>📈 Akumulasi 28 Hari Terakhir</span>
                        <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">Kumulatif</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Rekap otomatis token <code>usageMetadata</code> dari seluruh permintaan sukses 28 siklus terakhir.
                    </p>
                </div>
                <span class="text-[11px] font-bold text-slate-600" x-text="formatNumber((status.cumulative_28d?.input_tokens || 0) + (status.cumulative_28d?.output_tokens || 0)) + ' total token'"></span>
            </div>

            <div class="grid grid-cols-3 gap-2.5">
                <div class="p-3 rounded-xl bg-teal-50/60 border border-teal-100">
                    <div class="text-[11px] text-slate-500 font-semibold">Total Requests</div>
                    <div class="text-lg font-extrabold text-[#134E5E] mt-0.5" x-text="formatNumber(status.cumulative_28d?.requests ?? 0)"></div>
                </div>
                <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-100">
                    <div class="text-[11px] text-slate-500 font-semibold">Input Tokens</div>
                    <div class="text-lg font-extrabold text-sky-900 mt-0.5" x-text="formatNumber(status.cumulative_28d?.input_tokens ?? 0)"></div>
                </div>
                <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100">
                    <div class="text-[11px] text-slate-500 font-semibold">Output Tokens</div>
                    <div class="text-lg font-extrabold text-indigo-900 mt-0.5" x-text="formatNumber(status.cumulative_28d?.output_tokens ?? 0)"></div>
                </div>
            </div>

            <template x-if="(status.cumulative_28d?.by_model || []).length > 0">
                <div class="overflow-x-auto rounded-xl border border-slate-100">
                    <table class="w-full text-left text-[11px]">
                        <thead class="bg-slate-50 text-slate-500 font-bold">
                            <tr>
                                <th class="px-2.5 py-1.5">Model AI</th>
                                <th class="px-2.5 py-1.5 text-right">Requests</th>
                                <th class="px-2.5 py-1.5 text-right">Input Tok</th>
                                <th class="px-2.5 py-1.5 text-right">Output Tok</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <template x-for="m in status.cumulative_28d.by_model" :key="'cum-' + m.model">
                                <tr>
                                    <td class="px-2.5 py-1.5 font-mono font-bold text-[#134E5E]" x-text="m.model"></td>
                                    <td class="px-2.5 py-1.5 text-right font-semibold" x-text="formatNumber(m.requests)"></td>
                                    <td class="px-2.5 py-1.5 text-right" x-text="formatNumber(m.input_tokens)"></td>
                                    <td class="px-2.5 py-1.5 text-right" x-text="formatNumber(m.output_tokens)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </template>
            <template x-if="(status.cumulative_28d?.by_model || []).length === 0">
                <div class="text-[11px] text-slate-400 italic border-t border-slate-100 pt-2">
                    Belum ada riwayat pemakaian token pada 28 siklus terakhir. Jalankan Uji Coba Koneksi atau fitur Scan AI untuk mulai mencatat.
                </div>
            </template>
        </div>
    </div>

    <div class="grid lg:grid-cols-12 gap-5 items-start">
        <!-- Kolom Kiri: Form Konfigurasi API Key & Model -->
        <div class="lg:col-span-7 min-w-0 bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-5">
            <div>
                <h2 class="text-base font-extrabold text-[#134E5E]">1. Konfigurasi API Key, Model &amp; Saklar Master</h2>
                <p class="text-xs text-slate-500 mt-0.5">API Key disimpan terenkripsi AES (<code>Crypt::encryptString</code>) di tabel <code>app_settings</code>.</p>
            </div>

            <form action="{{ route('pengaturan.gemini-ai.save') }}" method="POST" @submit.prevent="saveConfig()" class="space-y-4">
                @csrf

                <!-- Saklar Master -->
                <label class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition"
                       :class="form.ai_enabled ? 'bg-emerald-50/70 border-emerald-300' : 'bg-slate-50 border-slate-200'">
                    <input
                        type="checkbox"
                        name="ai_enabled"
                        value="1"
                        x-model="form.ai_enabled"
                        class="mt-0.5 rounded border-slate-300 text-[#16A34A] focus:ring-[#16A34A]"
                    >
                    <div class="text-xs">
                        <div class="font-extrabold text-slate-900">Aktifkan Fitur Kecerdasan Buatan (<code>ai_enabled</code>)</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">
                            Jika kuota harian habis (HTTP 429 / <code>RESOURCE_EXHAUSTED</code> / batas harian tercapai), saklar ini otomatis dimatikan sampai waktu reset kuota berikutnya.
                        </p>
                    </div>
                </label>

                <!-- Gemini API Key -->
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="block text-xs font-bold text-slate-700">Google Gemini API Key</label>
                        <span
                            class="text-[11px] font-bold px-2 py-0.5 rounded-full"
                            :class="status.has_api_key ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                            x-text="status.has_api_key ? '✓ Kunci Tersimpan (Terenkripsi)' : 'Belum Ada Kunci'"
                        ></span>
                    </div>

                    <div class="flex flex-col sm:flex-row lg:flex-col xl:flex-row gap-2">
                        <div class="relative w-full sm:flex-1 lg:flex-none xl:flex-1 min-w-0">
                            <input
                                :type="showKey ? 'text' : 'password'"
                                name="gemini_api_key"
                                x-model="form.gemini_api_key"
                                autocomplete="off"
                                :placeholder="status.has_api_key ? (status.masked_api_key + ' (biarkan jika tidak diganti)') : 'Tempel API Key Google AI Studio (awalan AIzaSy...)'"
                                class="w-full min-w-0 rounded-xl border border-slate-300 bg-white pl-3.5 pr-11 py-2.5 text-xs sm:text-sm font-mono focus:border-[#134E5E] focus:outline-none"
                            >
                            <button
                                type="button"
                                @click="toggleRevealKey()"
                                :title="showKey ? 'Sembunyikan API Key' : 'Lihat API Key Tersimpan'"
                                class="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-7 rounded-lg hover:bg-slate-100 text-slate-600 inline-flex items-center justify-center cursor-pointer"
                            >
                                <svg x-show="!showKey" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                <svg x-show="showKey" x-cloak class="w-4 h-4 text-amber-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                            </button>
                        </div>

                        <button
                            type="button"
                            x-show="status.has_api_key"
                            @click="deleteSavedKey()"
                            class="w-full sm:w-auto lg:w-full xl:w-auto px-3.5 py-2.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white text-xs font-bold transition cursor-pointer shrink-0 whitespace-nowrap"
                        >
                            🗑️ Hapus Kunci
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        Kosongkan kolom input jika tidak ingin mengganti kunci yang sudah tersimpan. Klik ikon mata untuk mengintip kunci tersimpan.
                    </p>
                </div>

                <!-- Pilihan Model Resmi & Tombol Sinkronisasi -->
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="block text-xs font-bold text-slate-700">Model Google Gemini Aktif</label>
                        <span class="text-[11px] text-slate-500">Tersedia <strong x-text="status.models.length"></strong> model</span>
                    </div>

                    <div class="flex flex-col sm:flex-row lg:flex-col xl:flex-row gap-2">
                        <select
                            name="gemini_model"
                            x-model="form.gemini_model"
                            class="w-full sm:flex-1 lg:flex-none xl:flex-1 min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-800 focus:border-[#134E5E] focus:outline-none truncate"
                        >
                            <template x-for="m in status.models" :key="m.id">
                                <option :value="m.id" :selected="m.id === form.gemini_model" x-text="m.id + (m.display_name && m.display_name !== m.id ? ' — ' + m.display_name : '')"></option>
                            </template>
                        </select>

                        <button
                            type="button"
                            @click="syncModels()"
                            :disabled="syncingModels"
                            class="w-full sm:w-auto lg:w-full xl:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-[#134E5E] bg-teal-50/70 hover:bg-[#134E5E] text-[#134E5E] hover:text-white disabled:opacity-60 text-xs font-bold transition cursor-pointer shrink-0 whitespace-nowrap"
                        >
                            <span x-show="!syncingModels">🔄 Muat Daftar Model Resmi</span>
                            <span x-show="syncingModels" x-cloak>Memuat Model...</span>
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        Mengambil model resmi yang mendukung <code>generateContent</code> langsung dari API Google dan menyimpannya ke cache database. Default disarankan: <code>gemini-2.5-flash</code>.
                    </p>
                </div>

                <!-- Batas Pengaman Harian Lokal -->
                <div class="grid sm:grid-cols-2 gap-4 pt-1">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Batas Pengaman Harian Lokal (Req/Hari)</label>
                        <input
                            type="number"
                            min="10"
                            max="10000"
                            name="ai_daily_request_limit"
                            x-model.number="form.ai_daily_request_limit"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs sm:text-sm font-mono focus:border-[#134E5E] focus:outline-none"
                        >
                    </div>
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-[11px] text-slate-600 flex flex-col justify-center">
                        <div>Jadwal Reset Kuota Google Free Tier:</div>
                        <div class="font-bold text-slate-800 mt-0.5">00:00 Pasifik (&plusmn; 14.00–15.00 WIB)</div>
                    </div>
                </div>

                <div class="pt-2 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100">
                    <div class="text-[11px] text-slate-500">
                        Perubahan API Key &amp; model langsung aktif setelah disimpan.
                    </div>
                    <button
                        type="submit"
                        :disabled="saving"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-60 text-white text-xs font-bold shadow-xs cursor-pointer transition"
                    >
                        <span x-show="!saving">💾 Simpan Konfigurasi AI</span>
                        <span x-show="saving" x-cloak>Menyimpan...</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Kolom Kanan: Uji Coba Koneksi & Pembacaan Database -->
        <div class="lg:col-span-5 min-w-0 bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-4">
            <div>
                <h2 class="text-base font-extrabold text-[#134E5E]">2. Uji Coba Koneksi AI &amp; Pembacaan Database</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Memverifikasi koneksi HTTPS ke server Google Gemini sekaligus memastikan AI dapat membaca konteks profil <strong>KDKMP</strong> &amp; <strong>User Aktif</strong> dari database lokal.
                </p>
            </div>

            <div class="rounded-xl bg-teal-50/60 border border-teal-200 p-3.5 text-xs space-y-1.5 text-slate-700">
                <div class="font-bold text-[#134E5E]">Konteks Database yang Akan Diuji:</div>
                <div>&bull; <strong>Gerai / KDKMP:</strong> {{ kdkmp_setting('gerai_name', 'KDKMP Monitoring') }}</div>
                <div>&bull; <strong>Wilayah:</strong> {{ kdkmp_setting('gerai_kelurahan_nama', '-') }}, Kec. {{ kdkmp_setting('gerai_kecamatan_nama', '-') }}, {{ kdkmp_setting('gerai_kabupaten_nama', '-') }}</div>
                <div>&bull; <strong>User Aktif:</strong> {{ auth()->user()?->name }} ({{ auth()->user()?->role_jabatan }})</div>
            </div>

            <button
                type="button"
                @click="testConnection()"
                :disabled="testing"
                class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-60 text-white text-xs sm:text-sm font-extrabold shadow-xs cursor-pointer transition"
            >
                <span x-show="!testing">🧪 Uji Coba Koneksi AI &amp; Database</span>
                <span x-show="testing" x-cloak>⏳ Menghubungi Google Gemini &amp; Memeriksa DB...</span>
            </button>

            <!-- Panel Hasil Uji Coba -->
            <template x-if="testResult">
                <div
                    class="rounded-2xl border p-4 text-xs space-y-3"
                    :class="testResult.ok ? 'bg-emerald-50/80 border-emerald-300 text-emerald-950' : 'bg-rose-50 border-rose-300 text-rose-950'"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b"
                         :class="testResult.ok ? 'border-emerald-200' : 'border-rose-200'">
                        <span class="font-extrabold" x-text="testResult.ok ? '✅ Koneksi &amp; Pembacaan Database Berhasil' : '❌ Uji Coba Gagal'"></span>
                        <template x-if="testResult.ok">
                            <span class="px-2 py-0.5 rounded-full bg-emerald-600 text-white font-mono text-[10px] font-bold"
                                  x-text="'HTTP ' + testResult.http_status + ' • ' + testResult.latency_ms + ' ms'"></span>
                        </template>
                    </div>

                    <template x-if="testResult.ok">
                        <div class="space-y-2.5">
                            <div class="grid grid-cols-2 gap-2 text-[11px]">
                                <div class="p-2.5 rounded-lg bg-white/90 border border-emerald-200">
                                    <div class="text-slate-500">Model Digunakan</div>
                                    <div class="font-mono font-bold text-[#134E5E]" x-text="testResult.model"></div>
                                </div>
                                <div class="p-2.5 rounded-lg bg-white/90 border border-emerald-200">
                                    <div class="text-slate-500">Token Pemakaian</div>
                                    <div class="font-mono font-bold text-slate-800" x-text="(testResult.usage?.totalTokenCount ?? '-') + ' token'"></div>
                                </div>
                            </div>

                            <div class="p-3 rounded-xl bg-white border border-emerald-200 space-y-1 text-[11px]">
                                <div class="font-extrabold text-[#134E5E]">Konfirmasi Pembacaan Database oleh AI:</div>
                                <div>
                                    <strong>KDKMP Terbaca:</strong>
                                    <span x-text="testResult.ai_confirmation?.kdkmp_name || testResult.kdkmp_context?.nama_kdkmp"></span>
                                    (<span x-text="testResult.ai_confirmation?.kdkmp_region || testResult.kdkmp_context?.kabupaten_kota"></span>)
                                </div>
                                <div>
                                    <strong>User Aktif Terbaca:</strong>
                                    <span x-text="testResult.ai_confirmation?.user_name || testResult.user_context?.name"></span>
                                    &bull;
                                    <span class="px-1.5 py-0.5 rounded bg-teal-50 text-[#134E5E] font-bold"
                                          x-text="testResult.ai_confirmation?.user_role || testResult.user_context?.role_jabatan"></span>
                                </div>
                                <template x-if="testResult.ai_confirmation?.confirmation_note">
                                    <div class="pt-1 text-slate-600 italic" x-text="testResult.ai_confirmation.confirmation_note"></div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <template x-if="!testResult.ok">
                        <div class="space-y-1.5 text-[11px]">
                            <div class="font-semibold text-rose-800 break-words" x-text="testResult.message"></div>
                            <p class="text-rose-700">
                                Periksa ketepatan API Key, koneksi internet / firewall server, atau sertifikat SSL cURL PHP bila menjalankan di localhost.
                            </p>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function geminiSettingsManager(initialStatus) {
    return {
        status: initialStatus,
        form: {
            ai_enabled: !!initialStatus.ai_enabled,
            gemini_api_key: '',
            gemini_model: initialStatus.gemini_model || 'gemini-2.5-flash',
            ai_daily_request_limit: Number(initialStatus.daily_request_limit || 1000),
        },
        showKey: false,
        saving: false,
        syncingModels: false,
        testing: false,
        reactivating: false,
        testResult: null,
        countdownHhMm: initialStatus.remaining_hhmm || '00:00',
        countdownTimer: null,

        init() {
            this.refreshCountdown();
            this.countdownTimer = setInterval(() => this.refreshCountdown(), 1000);
        },

        refreshCountdown() {
            if (!this.status.is_quota_exhausted || !this.status.exhausted_until_iso) {
                this.countdownHhMm = '00:00';
                return;
            }
            this.countdownHhMm = window.formatGeminiCountdown(this.status.exhausted_until_iso);
        },

        applyStatus(nextStatus) {
            if (!nextStatus) return;
            this.status = nextStatus;
            this.form.ai_enabled = !!nextStatus.ai_enabled;
            if (nextStatus.gemini_model) {
                this.form.gemini_model = nextStatus.gemini_model;
            }
            if (nextStatus.daily_request_limit) {
                this.form.ai_daily_request_limit = Number(nextStatus.daily_request_limit);
            }
            this.refreshCountdown();
        },

        csrf() {
            return document.querySelector('meta[name=csrf-token]')?.content || '';
        },

        formatNumber(val) {
            return Number(val || 0).toLocaleString('id-ID');
        },

        async toggleRevealKey() {
            if (this.showKey) {
                this.showKey = false;
                return;
            }
            if ((this.form.gemini_api_key || '').trim() !== '') {
                this.showKey = true;
                return;
            }
            if (!this.status.has_api_key) {
                window.showToast?.('warning', 'Belum ada API Key tersimpan.');
                return;
            }
            try {
                const res = await fetch('{{ route('pengaturan.gemini-ai.reveal') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrf(), 'Accept': 'application/json' },
                });
                const json = await res.json();
                if (res.ok && json.ok) {
                    this.form.gemini_api_key = json.api_key;
                    this.showKey = true;
                } else {
                    window.showToast?.('error', json.message || 'Gagal membuka API Key.');
                }
            } catch (e) {
                window.showToast?.('error', 'Terjadi gangguan jaringan saat mengambil API Key.');
            }
        },

        async deleteSavedKey() {
            const doDelete = async () => {
                try {
                    const res = await fetch('{{ route('pengaturan.gemini-ai.delete-key') }}', {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': this.csrf(), 'Accept': 'application/json' },
                    });
                    const json = await res.json();
                    if (res.ok && json.ok) {
                        this.form.gemini_api_key = '';
                        this.showKey = false;
                        this.testResult = null;
                        this.applyStatus(json.status);
                        window.showToast?.('success', json.message);
                    } else {
                        window.showToast?.('error', json.message || 'Gagal menghapus kunci.');
                    }
                } catch (e) {
                    window.showToast?.('error', 'Terjadi kesalahan saat menghapus kunci.');
                }
            };

            if (typeof Swal !== 'undefined') {
                const r = await Swal.fire({
                    icon: 'warning',
                    title: 'Hapus Gemini API Key?',
                    text: 'Fitur AI akan otomatis dinonaktifkan hingga Anda memasukkan kunci baru.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Hapus Kunci',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#DC2626',
                });
                if (r.isConfirmed) await doDelete();
            } else if (confirm('Hapus Gemini API Key?')) {
                await doDelete();
            }
        },

        async saveConfig() {
            if (this.saving) return;
            this.saving = true;
            try {
                const res = await fetch('{{ route('pengaturan.gemini-ai.save') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(this.form),
                });
                const json = await res.json();
                if (res.ok && json.ok) {
                    this.form.gemini_api_key = '';
                    this.showKey = false;
                    this.applyStatus(json.status);
                    window.showToast?.('success', json.message);
                } else {
                    window.showToast?.('error', json.message || 'Gagal menyimpan konfigurasi AI.');
                }
            } catch (e) {
                window.showToast?.('error', 'Terjadi kesalahan jaringan saat menyimpan konfigurasi.');
            } finally {
                this.saving = false;
            }
        },

        async syncModels() {
            if (this.syncingModels) return;
            this.syncingModels = true;
            try {
                const res = await fetch('{{ route('pengaturan.gemini-ai.models') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ gemini_api_key: this.form.gemini_api_key }),
                });
                const json = await res.json();
                if (json.status) {
                    this.applyStatus(json.status);
                }
                if (res.status === 429 && json.quota_exhausted) {
                    window.showGeminiQuotaExhaustedModal?.(json.exhausted_until_iso, json.message, json.reset_time_wib);
                    return;
                }
                if (res.ok && json.ok) {
                    if (Array.isArray(json.models) && json.models.length > 0) {
                        this.status.models = json.models;
                        const exists = json.models.some(m => m.id === this.form.gemini_model);
                        if (!exists) {
                            this.form.gemini_model = json.models[0].id;
                        }
                    }
                    window.showToast?.('success', json.message);
                } else {
                    window.showToast?.('error', json.message || 'Gagal memuat daftar model resmi.');
                }
            } catch (e) {
                window.showToast?.('error', 'Gagal menghubungi endpoint sinkronisasi model.');
            } finally {
                this.syncingModels = false;
            }
        },

        async testConnection() {
            if (this.testing) return;
            this.testing = true;
            this.testResult = null;
            try {
                const res = await fetch('{{ route('pengaturan.gemini-ai.test') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        gemini_api_key: this.form.gemini_api_key,
                        gemini_model: this.form.gemini_model,
                    }),
                });
                const json = await res.json();
                if (json.status) {
                    this.applyStatus(json.status);
                } else if (json.status_payload) {
                    this.applyStatus(json.status_payload);
                }

                if (res.status === 429 && json.quota_exhausted) {
                    this.testResult = { ok: false, message: json.message };
                    window.showGeminiQuotaExhaustedModal?.(json.exhausted_until_iso, json.message, json.reset_time_wib);
                    return;
                }

                this.testResult = json;

                if (res.ok && json.ok && typeof Swal !== 'undefined') {
                    const kdkmpName = json.ai_confirmation?.kdkmp_name || json.kdkmp_context?.nama_kdkmp || '-';
                    const userName = json.ai_confirmation?.user_name || json.user_context?.name || '-';
                    const userRole = json.ai_confirmation?.user_role || json.user_context?.role_jabatan || '-';
                    Swal.fire({
                        icon: 'success',
                        title: 'Koneksi Gemini AI & DB Terverifikasi',
                        html: `
                            <div class="text-left text-xs space-y-2 text-slate-700">
                                <div class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200">
                                    <div><strong>Status API:</strong> HTTP ${json.http_status} OK (${json.latency_ms} ms)</div>
                                    <div><strong>Model:</strong> <code>${json.model}</code></div>
                                </div>
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div><strong>KDKMP Terbaca:</strong> ${kdkmpName}</div>
                                    <div><strong>User Aktif Terbaca:</strong> ${userName} (${userRole})</div>
                                </div>
                            </div>
                        `,
                        confirmButtonText: 'Mantap, Lanjutkan',
                        confirmButtonColor: '#134E5E',
                    });
                } else if (!res.ok) {
                    window.showToast?.('error', json.message || 'Uji coba koneksi AI gagal.');
                }
            } catch (e) {
                this.testResult = { ok: false, message: 'Gagal terhubung ke server aplikasi saat menguji AI.' };
            } finally {
                this.testing = false;
            }
        },

        async reactivateManually() {
            if (this.reactivating) return;
            this.reactivating = true;
            try {
                const res = await fetch('{{ route('pengaturan.gemini-ai.reactivate') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrf(), 'Accept': 'application/json' },
                });
                const json = await res.json();
                if (res.ok && json.ok) {
                    this.applyStatus(json.status);
                    window.showToast?.('success', json.message);
                } else {
                    window.showToast?.('error', json.message || 'Gagal mengaktifkan kembali.');
                }
            } catch (e) {
                window.showToast?.('error', 'Terjadi kesalahan jaringan.');
            } finally {
                this.reactivating = false;
            }
        },
    };
}
</script>
@endpush

@extends('layouts.app')
@section('title', 'Pembaruan Aplikasi (Update App)')

@section('subtabs')
    @include('pengaturan.partials.subtabs', ['tab' => 'update-app'])
@endsection

@section('content')
@php
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
@endphp

<div class="space-y-5" x-data="appUpdaterRunner({
    initUrl: @js(route('pengaturan.update-app.init')),
    stepUrl: @js(route('pengaturan.update-app.step')),
    csrfToken: @js(csrf_token()),
    canRun: {{ $health['zip_extension'] && $health['root_writable'] ? 'true' : 'false' }},
})">
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-[#134E5E] to-[#1a687c] rounded-2xl p-5 sm:p-6 text-white shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-[11px] font-bold tracking-wide mb-2">
                <span>KHUSUS MANAJER</span>
                <span>&bull;</span>
                <span>OTOMATIS TANPA SSH</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Pembaruan Aplikasi via Paket ZIP</h1>
            <p class="text-xs sm:text-sm text-white/80 mt-1 max-w-2xl">
                Unggah paket pembaruan <code>.zip</code> langsung dari browser. Sistem otomatis mencadangkan database MySQL ke Telegram (Pure PHP PDO), mengaktifkan mode maintenance sementara, mengekstrak file dengan perlindungan path sensitif, menjalankan migrasi database, dan membersihkan cache.
            </p>
        </div>
        <div class="bg-white/10 border border-white/20 rounded-2xl px-4 py-3 text-left lg:text-right flex-shrink-0">
            <div class="text-[11px] uppercase tracking-wider text-white/70 font-bold">Versi Aplikasi Saat Ini</div>
            <div class="text-2xl font-extrabold font-mono mt-0.5">v{{ $health['current_version'] }}</div>
            <div class="text-[11px] text-emerald-300 font-semibold mt-0.5">PHP {{ $health['php_version'] }} &bull; Laravel {{ $health['laravel_version'] }}</div>
        </div>
    </div>

    <!-- Panel Info Versi & Status Sistem -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[11px] font-bold uppercase text-slate-400">Versi PHP & Laravel</div>
            <div class="text-base font-extrabold text-[#134E5E] mt-1 font-mono">{{ $health['php_version'] }}</div>
            <div class="text-xs text-slate-500 mt-0.5">Framework: Laravel {{ $health['laravel_version'] }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[11px] font-bold uppercase text-slate-400">Ekstensi PHP ZipArchive</div>
            <div class="mt-1.5 flex items-center gap-2">
                @if($health['zip_extension'])
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-extrabold">Aktif & Siap</span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 text-xs font-extrabold">Tidak Aktif (Wajib)</span>
                @endif
            </div>
            <div class="text-[11px] text-slate-500 mt-1">PHP PDO Driver: {{ $health['pdo_extension'] ? 'Aktif' : 'Nonaktif' }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[11px] font-bold uppercase text-slate-400">Izin Tulis Direktori Root</div>
            <div class="mt-1.5 flex items-center gap-2">
                @if($health['root_writable'])
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-extrabold">Writable (Siap Timpa)</span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 text-xs font-extrabold">Read-Only (Cek CHMOD)</span>
                @endif
            </div>
            <div class="text-[11px] text-slate-500 mt-1">Storage: {{ $health['storage_writable'] ? 'Writable' : 'Read-Only' }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-[11px] font-bold uppercase text-slate-400">Backup DB Pre-Update</div>
            <div class="mt-1.5 flex items-center gap-2">
                @if($health['telegram_configured'])
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-extrabold">Telegram Cloud Aktif</span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-extrabold">Telegram Belum Diatur</span>
                @endif
            </div>
            <div class="text-[11px] text-slate-500 mt-1">
                <a href="{{ route('pengaturan.index', ['tab' => 'integrasi']) }}" class="text-[#134E5E] font-semibold hover:underline">
                    Atur Bot Telegram &rarr;
                </a>
            </div>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-5 items-start">
        <!-- Form Upload Paket Pembaruan (.zip) -->
        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-[#134E5E]">Unggah Paket Pembaruan (.zip)</h2>
                    <p class="text-[11px] text-slate-500">Mendukung paket rilis standar atau hasil <em>Download ZIP</em> GitHub (folder pembungkus tunggal dikupas otomatis).</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-bold font-mono">Maks 50 MB</span>
            </div>

            <form action="{{ route('pengaturan.update-app.store') }}"
                  method="POST"
                  enctype="multipart/form-data"
                  @submit.prevent="confirmAndStart($event)"
                  class="space-y-4 text-xs">
                @csrf

                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">File Paket Pembaruan (<code>.zip</code>) <span class="text-rose-500">*</span></label>
                    <label class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-2xl border-2 border-dashed border-slate-300 hover:border-[#16A34A] bg-slate-50/70 cursor-pointer transition"
                           :class="running ? 'opacity-60 pointer-events-none' : ''">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-[#134E5E]/10 text-[#134E5E] flex items-center justify-center font-extrabold text-xs flex-shrink-0">
                                ZIP
                            </div>
                            <div class="min-w-0">
                                <div class="font-bold text-slate-800 truncate" x-text="fileName || 'Pilih file paket pembaruan (.zip)...'"></div>
                                <div class="text-[11px] text-slate-500">Maksimal 50 MB (51.200 KB). Dapat menyertakan <code>update.json</code> untuk versi &amp; daftar <code>delete_files</code>.</div>
                            </div>
                        </div>
                        <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 text-slate-700 font-bold text-[11px] flex-shrink-0">Pilih File</span>
                        <input type="file" name="update_zip" x-ref="zipInput" accept=".zip,application/zip" required class="hidden"
                               :disabled="running"
                               @change="fileName = $event.target.files?.[0]?.name || ''">
                    </label>
                    <p x-show="fieldErrors.update_zip" x-cloak x-text="fieldErrors.update_zip" class="text-rose-600 text-[11px] font-semibold mt-1"></p>
                    @error('update_zip')
                        <p class="text-rose-600 text-[11px] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Versi Aplikasi Saat Ini <span class="text-slate-400 font-normal">(Diperbarui otomatis dari <code>update.json</code>)</span></label>
                        <input type="text" value="v{{ $health['current_version'] }}" readonly tabindex="-1"
                               class="w-full rounded-xl border border-slate-200 bg-slate-100 text-slate-600 px-3 py-2 text-xs font-mono font-bold cursor-not-allowed">
                        <p class="text-[10px] text-slate-500 mt-1">Hanya diperbarui otomatis oleh updater dari <code>update.json</code> (hotfix versi sama diizinkan, downgrade ditolak).</p>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Konfirmasi Password Manajer <span class="text-rose-500">*</span></label>
                        <input type="password" name="password" x-model="password" :disabled="running" required autocomplete="current-password" placeholder="Masukkan password akun Manajer Anda"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] disabled:bg-slate-100">
                        <p x-show="fieldErrors.password" x-cloak x-text="fieldErrors.password" class="text-rose-600 text-[11px] font-semibold mt-1"></p>
                        @error('password')
                            <p class="text-rose-600 text-[11px] font-semibold mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Catatan Rilis / Changelog</label>
                    <textarea name="changelog" x-model="changelog" :disabled="running" rows="3" placeholder="Tuliskan ringkasan fitur baru atau perbaikan bug pada rilis ini (opsional)..."
                              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] disabled:bg-slate-100">{{ old('changelog') }}</textarea>
                    @error('changelog')
                        <p class="text-rose-600 text-[11px] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pt-2 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100">
                    <span class="text-[11px] text-slate-500">Proses dijalankan bertahap (AJAX) agar aman di shared hosting cPanel dan mencatat log <code>.txt</code> ter-sanitasi.</span>
                    <button type="submit"
                            :disabled="running || !canRun"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-[#15803d] disabled:opacity-50 text-white font-extrabold text-xs shadow-xs transition cursor-pointer">
                        <svg x-show="running" x-cloak class="w-3.5 h-3.5 animate-spin" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                            <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                        </svg>
                        <span x-show="!running">Mulai Pembaruan Aplikasi</span>
                        <span x-show="running" x-cloak>Memproses Pembaruan (<span x-text="percent"></span>%)...</span>
                    </button>
                </div>
            </form>

            <!-- Panel Progress Bar Step-by-Step + Checklist + Mini Log Expandable -->
            <div x-show="panelVisible" x-cloak class="mt-4 rounded-2xl border p-4 space-y-4 transition"
                 :class="{
                     'border-slate-200 bg-slate-50/80': overallStatus === 'running',
                     'border-emerald-300 bg-emerald-50/60': overallStatus === 'success' && !hasWarning,
                     'border-amber-300 bg-amber-50/60': overallStatus === 'success' && hasWarning,
                     'border-rose-300 bg-rose-50/60': overallStatus === 'failed',
                 }">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="space-y-0.5">
                        <div class="text-xs font-extrabold"
                             :class="{
                                 'text-[#134E5E]': overallStatus === 'running',
                                 'text-emerald-800': overallStatus === 'success' && !hasWarning,
                                 'text-amber-900': overallStatus === 'success' && hasWarning,
                                 'text-rose-800': overallStatus === 'failed',
                             }"
                             x-text="activeLabel"></div>
                        <p class="text-[11px] text-slate-600" x-text="statusMessage"></p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-xs font-extrabold font-mono"
                          :class="{
                              'bg-[#134E5E]/10 text-[#134E5E]': overallStatus === 'running',
                              'bg-emerald-600 text-white': overallStatus === 'success' && !hasWarning,
                              'bg-amber-500 text-white': overallStatus === 'success' && hasWarning,
                              'bg-rose-600 text-white': overallStatus === 'failed',
                          }"
                          x-text="percent + '%'"></span>
                </div>

                <!-- Dynamic Progress Bar -->
                <div class="w-full h-3 rounded-full bg-white border border-slate-200 overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-300"
                         :class="{
                             'bg-[#134E5E]': overallStatus === 'running',
                             'bg-emerald-600': overallStatus === 'success' && !hasWarning,
                             'bg-amber-500': overallStatus === 'success' && hasWarning,
                             'bg-rose-600': overallStatus === 'failed',
                         }"
                         :style="'width: ' + percent + '%'"></div>
                </div>

                <!-- Checklist 6 Tahap -->
                <ol class="grid sm:grid-cols-2 gap-2 text-[11px]">
                    <template x-for="st in steps" :key="st.key">
                        <li class="flex items-center gap-2.5 px-3 py-2 rounded-xl border bg-white/90"
                            :class="{
                                'border-slate-200 text-slate-500': st.state === 'pending',
                                'border-[#134E5E]/40 text-[#134E5E] font-bold shadow-2xs': st.state === 'running',
                                'border-emerald-200 text-emerald-800 font-semibold': st.state === 'success',
                                'border-amber-200 text-amber-900 font-semibold': st.state === 'warning',
                                'border-rose-300 text-rose-700 font-bold': st.state === 'failed',
                            }">
                            <span class="w-5 h-5 rounded-full flex items-center justify-center shrink-0">
                                <template x-if="st.state === 'pending'">
                                    <span class="w-2.5 h-2.5 rounded-full bg-slate-300"></span>
                                </template>
                                <template x-if="st.state === 'running'">
                                    <svg class="w-4 h-4 animate-spin text-[#134E5E]" viewBox="0 0 24 24" fill="none">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                        <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                    </svg>
                                </template>
                                <template x-if="st.state === 'success'">
                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/>
                                    </svg>
                                </template>
                                <template x-if="st.state === 'warning'">
                                    <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                                    </svg>
                                </template>
                                <template x-if="st.state === 'failed'">
                                    <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                </template>
                            </span>
                            <span class="min-w-0 truncate" x-text="st.label"></span>
                        </li>
                    </template>
                </ol>

                <!-- Error Banner -->
                <div x-show="overallStatus === 'failed' && errorMessage" x-cloak
                     class="rounded-xl border border-rose-200 bg-white px-3.5 py-2.5 text-xs text-rose-700 font-semibold"
                     x-text="errorMessage"></div>

                <!-- Mini Log Expandable -->
                <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                    <button type="button" @click="logExpanded = !logExpanded"
                            class="w-full px-3.5 py-2 flex items-center justify-between text-[11px] font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                        <span>Log Proses (WIB) &mdash; <span x-text="logs.length"></span> catatan</span>
                        <span x-text="logExpanded ? 'Tutup ▲' : 'Tampilkan ▼'"></span>
                    </button>
                    <div x-show="logExpanded" x-cloak class="border-t border-slate-100 bg-slate-950 text-slate-100 p-3 max-h-56 overflow-y-auto font-mono text-[10.5px] space-y-1">
                        <template x-if="logs.length === 0">
                            <div class="text-slate-400">Menunggu catatan proses...</div>
                        </template>
                        <template x-for="(entry, idx) in logs" :key="idx">
                            <div class="leading-relaxed break-words">
                                <span class="text-slate-400" x-text="'[' + entry.time + ']'"></span>
                                <span class="font-bold mx-1"
                                      :class="{
                                          'text-emerald-400': entry.level === 'INFO',
                                          'text-amber-400': entry.level === 'WARN',
                                          'text-rose-400': entry.level === 'ERROR',
                                      }"
                                      x-text="'[' + entry.level + ']'"></span>
                                <span class="text-sky-300" x-text="entry.step + ':'"></span>
                                <span x-text="entry.message"></span>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Tombol Aksi Panel Progres -->
                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <div class="text-[10.5px] text-slate-500">
                        <span x-show="running">Jangan tutup tab browser selama proses berlangsung.</span>
                        <span x-show="!running && overallStatus === 'success'">Pembaruan selesai. Muat ulang halaman untuk melihat versi terbaru.</span>
                        <span x-show="!running && overallStatus === 'failed'">Proses berhenti di tahap yang gagal. Anda dapat mengunduh log atau mencoba lagi.</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a x-show="logDownloadUrl" x-cloak
                           :href="logDownloadUrl"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:border-[#134E5E] text-slate-700 hover:text-[#134E5E] font-bold text-xs transition">
                            <x-action-icon name="download" class="w-3.5 h-3.5" />
                            <span>Download Log (.txt)</span>
                        </a>
                        <button type="button"
                                x-show="overallStatus === 'failed' && canRetry"
                                x-cloak
                                @click="retryFailedStep()"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs cursor-pointer transition">
                            Coba Lagi
                        </button>
                        <button type="button"
                                x-show="overallStatus === 'success'"
                                x-cloak
                                @click="window.location.reload()"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold text-xs cursor-pointer transition">
                            Muat Ulang Halaman
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Panel Proteksi Path & Alur Otomatis -->
        <div class="space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
                <h3 class="text-sm font-extrabold text-[#134E5E]">Protected Paths (Anti-Timpa)</h3>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    File &amp; folder berikut dikunci oleh <code>AppUpdaterService</code> agar tidak tertimpa ataupun terhapus saat paket ZIP diekstrak:
                </p>
                <ul class="space-y-1.5 text-xs">
                    @foreach($health['protected_paths'] as $protected)
                        <li class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 font-mono text-[11px] font-semibold">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#16A34A]"></span>
                            <span>{{ $protected }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-2.5 text-[11px] text-slate-600">
                <h3 class="text-sm font-extrabold text-[#134E5E]">Urutan Eksekusi Aman</h3>
                <ol class="list-decimal list-inside space-y-1.5 leading-relaxed">
                    <li>Upload &amp; validasi awal paket <code>.zip</code> dan password Manajer.</li>
                    <li>Ekstrak ZIP ke folder sementara, cek keamanan path, baca <code>update.json</code>, dan validasi versi.</li>
                    <li>Dump DB MySQL (pure PHP PDO) &rarr; kirim ke Telegram (lanjut dengan peringatan jika belum aktif).</li>
                    <li><code>artisan down</code> singkat &rarr; salin file &amp; <code>delete_files</code> &rarr; <code>artisan up</code>.</li>
                    <li>Jalankan <code>migrate --force</code> &amp; <code>optimize:clear</code>.</li>
                    <li>Simpan versi baru, riwayat <code>app_updates</code>, dan log <code>.txt</code> ter-sanitasi.</li>
                </ol>
            </div>
        </div>
    </div>

    <!-- Tabel Riwayat Pembaruan (Changelog History) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h2 class="text-base font-extrabold text-[#134E5E]">Riwayat Pembaruan Aplikasi (Changelog History)</h2>
                <p class="text-[11px] text-slate-500">Daftar seluruh proses pembaruan versi yang pernah dijalankan Manajer.</p>
            </div>
            <span class="px-3 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-bold">{{ $updates->total() }} riwayat</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-left">Waktu (WIB)</th>
                        <th class="px-4 py-3 text-left">Versi</th>
                        <th class="px-4 py-3 text-left">Paket ZIP</th>
                        <th class="px-4 py-3 text-right">File Diperbarui</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-left">Dieksekusi Oleh</th>
                        <th class="px-4 py-3 text-center">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($updates as $upd)
                        @php
                            $logUrl = $availableLogUrls[$upd->id] ?? null;
                            $detailPayload = [
                                'version' => 'v'.$upd->version,
                                'file_name' => $upd->file_name,
                                'files_updated_count' => number_format($upd->files_updated_count),
                                'changelog' => $upd->changelog ?: '',
                                'error_message' => $upd->error_message ?: '',
                                'status' => $upd->status,
                                'time_wib' => ($upd->created_at?->copy()->timezone($tz)->format('d/m/Y H:i:s') ?? '-').' WIB',
                                'updater_name' => $upd->updater?->name ?? 'Manajer',
                                'log_download_url' => $logUrl,
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 font-medium">
                                {{ $upd->created_at?->copy()->timezone($tz)->format('d/m/Y H:i') }} WIB
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-mono font-extrabold text-[11px]">
                                    v{{ $upd->version }}
                                </span>
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-700">{{ $upd->file_name }}</td>
                            <td class="px-4 py-3 text-right font-bold text-slate-800 whitespace-nowrap">
                                {{ number_format($upd->files_updated_count) }} file
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @if($upd->status === 'success')
                                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[11px]">Sukses</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 font-bold text-[11px]">Gagal</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap font-semibold text-slate-700">
                                {{ $upd->updater?->name ?? 'Manajer' }}
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1">
                                    <button type="button" @click="openDetail(@js($detailPayload))"
                                            title="Lihat Detail Perubahan" aria-label="Lihat Detail Perubahan"
                                            class="w-7 h-7 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white inline-flex items-center justify-center transition cursor-pointer">
                                        <x-action-icon name="detail" />
                                    </button>
                                    @if($logUrl)
                                        <a href="{{ $logUrl }}"
                                           title="Download Log (.txt)" aria-label="Download Log Pembaruan v{{ $upd->version }}"
                                           class="w-7 h-7 rounded-lg border border-slate-200 bg-white hover:border-[#134E5E] hover:bg-slate-50 text-slate-700 hover:text-[#134E5E] inline-flex items-center justify-center transition">
                                            <x-action-icon name="download" />
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                Belum ada riwayat pembaruan aplikasi. Aplikasi berjalan pada versi awal v{{ $health['current_version'] }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 border-t border-slate-100">
            {{ $updates->links('vendor.pagination.simkopdes') }}
        </div>
    </div>

    <!-- Modal Detail Perubahan Update -->
    <div x-show="detailOpen" x-cloak x-transition.opacity @click.self="detailOpen = false" @keydown.escape.window="detailOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white w-full max-w-xl rounded-2xl shadow-2xl border border-slate-200 max-h-[90vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]">Detail Riwayat Pembaruan Aplikasi</h3>
                    <p class="text-[11px] text-slate-500 font-mono" x-text="(detailItem.version || '-') + ' • ' + (detailItem.time_wib || '-')"></p>
                </div>
                <button type="button" @click="detailOpen = false" aria-label="Tutup Detail"
                        class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>

            <div class="p-5 space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Nama Paket ZIP</div>
                        <div class="font-mono font-bold text-slate-800 mt-0.5 break-all" x-text="detailItem.file_name || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Jumlah File &amp; Eksekutor</div>
                        <div class="font-bold text-slate-800 mt-0.5" x-text="(detailItem.files_updated_count || '0') + ' file • ' + (detailItem.updater_name || 'Manajer')"></div>
                    </div>
                </div>

                <div>
                    <div class="text-[10px] font-bold uppercase text-slate-400 mb-1.5">Catatan Rilis / Changelog</div>
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 leading-relaxed whitespace-pre-line"
                         x-text="detailItem.changelog || 'Tidak ada catatan perubahan.'"></div>
                </div>

                <template x-if="detailItem.error_message">
                    <div>
                        <div class="text-[10px] font-bold uppercase text-rose-500 mb-1.5">Detail Kendala / Error</div>
                        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 leading-relaxed whitespace-pre-line font-mono text-[11px]"
                             x-text="detailItem.error_message"></div>
                    </div>
                </template>

                <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                          :class="detailItem.status === 'success' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'"
                          x-text="detailItem.status === 'success' ? 'Status: Sukses' : 'Status: Gagal'"></span>
                    <div class="flex items-center gap-2">
                        <a x-show="detailItem.log_download_url" x-cloak
                           :href="detailItem.log_download_url"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:border-[#134E5E] text-slate-700 hover:text-[#134E5E] font-bold text-xs transition">
                            <x-action-icon name="download" class="w-3.5 h-3.5" />
                            <span>Download Log (.txt)</span>
                        </a>
                        <button type="button" @click="detailOpen = false"
                                class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold text-xs cursor-pointer">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function appUpdaterRunner(config) {
        const STEP_ORDER = ['extract_validate', 'backup_db', 'apply_files', 'migrate_cache', 'finalize'];
        const defaultSteps = () => ([
            { key: 'upload', label: '1. Upload & Validasi Paket', state: 'pending' },
            { key: 'extract_validate', label: '2. Ekstrak & Cek Versi', state: 'pending' },
            { key: 'backup_db', label: '3. Backup DB ke Telegram', state: 'pending' },
            { key: 'apply_files', label: '4. Terapkan File (Maintenance)', state: 'pending' },
            { key: 'migrate_cache', label: '5. Migrasi DB & Clear Cache', state: 'pending' },
            { key: 'finalize', label: '6. Verifikasi & Simpan Log', state: 'pending' },
        ]);

        return {
            initUrl: config.initUrl,
            stepUrl: config.stepUrl,
            csrfToken: config.csrfToken,
            canRun: Boolean(config.canRun),

            fileName: '',
            password: '',
            changelog: @js(old('changelog', '')),
            fieldErrors: {},

            running: false,
            panelVisible: false,
            overallStatus: 'idle',
            activeLabel: 'Menyiapkan pembaruan...',
            statusMessage: '',
            percent: 0,
            hasWarning: false,
            errorMessage: '',
            token: '',
            failedStep: '',
            canRetry: false,
            logExpanded: false,
            logs: [],
            logDownloadUrl: '',
            steps: defaultSteps(),

            detailOpen: false,
            detailItem: {},
            _unloadHandler: null,

            openDetail(payload) {
                this.detailItem = payload || {};
                this.detailOpen = true;
            },

            setBeforeUnload(active) {
                if (active && !this._unloadHandler) {
                    this._unloadHandler = (e) => {
                        e.preventDefault();
                        e.returnValue = 'Proses pembaruan aplikasi sedang berjalan. Menutup halaman dapat mengganggu proses.';
                        return e.returnValue;
                    };
                    window.addEventListener('beforeunload', this._unloadHandler);
                } else if (!active && this._unloadHandler) {
                    window.removeEventListener('beforeunload', this._unloadHandler);
                    this._unloadHandler = null;
                }
            },

            setStepState(key, state) {
                const found = this.steps.find(s => s.key === key);
                if (found) found.state = state;
            },

            async confirmAndStart() {
                this.fieldErrors = {};
                const fileEl = this.$refs.zipInput;
                if (!fileEl || !fileEl.files || !fileEl.files[0]) {
                    this.fieldErrors.update_zip = 'Paket pembaruan (.zip) wajib dipilih.';
                    return;
                }
                if (!this.password) {
                    this.fieldErrors.password = 'Password konfirmasi Manajer wajib diisi.';
                    return;
                }

                const message = 'Sistem akan menjalankan pembaruan secara bertahap: validasi paket ZIP, backup DB ke Telegram, penerapan file (maintenance singkat), migrasi database, dan pembersihan cache. Lanjutkan?';
                if (window.Swal) {
                    const res = await Swal.fire({
                        icon: 'warning',
                        title: 'Mulai Pembaruan Aplikasi?',
                        text: message,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Mulai Update',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#16A34A',
                    });
                    if (!res.isConfirmed) return;
                } else if (!window.confirm(message)) {
                    return;
                }

                await this.startFromInit(fileEl.files[0]);
            },

            async startFromInit(file) {
                this.steps = defaultSteps();
                this.logs = [];
                this.logDownloadUrl = '';
                this.errorMessage = '';
                this.token = '';
                this.failedStep = '';
                this.canRetry = false;
                this.hasWarning = false;
                this.percent = 5;
                this.panelVisible = true;
                this.overallStatus = 'running';
                this.running = true;
                this.activeLabel = 'Mengunggah & memvalidasi paket ZIP...';
                this.statusMessage = 'Mohon tunggu, jangan menutup tab browser.';
                this.setStepState('upload', 'running');
                this.setBeforeUnload(true);

                try {
                    const fd = new FormData();
                    fd.append('_token', this.csrfToken);
                    fd.append('update_zip', file);
                    fd.append('password', this.password);
                    fd.append('changelog', this.changelog || '');

                    const res = await fetch(this.initUrl, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: fd,
                    });
                    const json = await res.json().catch(() => null);

                    if (!res.ok || !json || !json.ok) {
                        if (json?.errors) {
                            Object.keys(json.errors).forEach(k => {
                                this.fieldErrors[k] = json.errors[k][0] || '';
                            });
                        }
                        this.setStepState('upload', 'failed');
                        this.overallStatus = 'failed';
                        this.errorMessage = json?.message || `Gagal mengunggah paket (HTTP ${res.status}).`;
                        this.activeLabel = 'Gagal pada tahap Upload & Validasi';
                        this.statusMessage = this.errorMessage;
                        this.logExpanded = true;
                        this.running = false;
                        this.setBeforeUnload(false);
                        return;
                    }

                    this.token = json.token || '';
                    this.logs = Array.isArray(json.logs) ? json.logs : [];
                    this.logDownloadUrl = json.log_download_url || '';
                    this.percent = Number(json.percent || 15);
                    this.setStepState('upload', 'success');
                    this.statusMessage = json.message || 'Paket tervalidasi.';

                    await this.runSequenceFrom(json.next_step || 'extract_validate');
                } catch (e) {
                    this.setStepState('upload', 'failed');
                    this.overallStatus = 'failed';
                    this.errorMessage = 'Koneksi bermasalah saat mengunggah paket pembaruan.';
                    this.activeLabel = 'Koneksi Terputus';
                    this.statusMessage = this.errorMessage;
                    this.logExpanded = true;
                    this.running = false;
                    this.setBeforeUnload(false);
                }
            },

            async retryFailedStep() {
                if (!this.token || !this.failedStep) {
                    const fileEl = this.$refs.zipInput;
                    if (fileEl?.files?.[0] && this.password) {
                        await this.startFromInit(fileEl.files[0]);
                    }
                    return;
                }
                this.overallStatus = 'running';
                this.running = true;
                this.errorMessage = '';
                this.setBeforeUnload(true);
                await this.runSequenceFrom(this.failedStep);
            },

            async runSequenceFrom(startStep) {
                let idx = STEP_ORDER.indexOf(startStep);
                if (idx < 0) idx = 0;

                for (let i = idx; i < STEP_ORDER.length; i++) {
                    const stepKey = STEP_ORDER[i];
                    const stepMeta = this.steps.find(s => s.key === stepKey);
                    this.setStepState(stepKey, 'running');
                    this.activeLabel = stepMeta ? stepMeta.label + '...' : stepKey;

                    try {
                        const res = await fetch(this.stepUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ token: this.token, step: stepKey }),
                        });
                        const json = await res.json().catch(() => null);

                        if (Array.isArray(json?.logs)) {
                            this.logs = json.logs;
                        }
                        if (json?.log_download_url) {
                            this.logDownloadUrl = json.log_download_url;
                        }

                        if (!res.ok || !json || !json.ok) {
                            this.setStepState(stepKey, 'failed');
                            this.overallStatus = 'failed';
                            this.failedStep = stepKey;
                            this.canRetry = Boolean(json?.can_retry);
                            this.errorMessage = json?.message || `Pembaruan gagal pada tahap ${stepKey} (HTTP ${res.status}).`;
                            this.activeLabel = 'Pembaruan terhenti pada ' + (stepMeta ? stepMeta.label : stepKey);
                            this.statusMessage = 'Periksa detail error di bawah atau unduh log .txt.';
                            this.logExpanded = true;
                            this.running = false;
                            this.setBeforeUnload(false);
                            return;
                        }

                        this.percent = Number(json.percent || this.percent);
                        const stState = json.step_status === 'warning' ? 'warning' : 'success';
                        this.setStepState(stepKey, stState);
                        if (stState === 'warning' || json.has_warning) {
                            this.hasWarning = true;
                        }
                        this.statusMessage = json.message || 'Tahap selesai.';

                        if (!json.next_step) {
                            this.overallStatus = 'success';
                            this.percent = 100;
                            this.failedStep = '';
                            this.canRetry = false;
                            this.password = '';
                            this.activeLabel = this.hasWarning
                                ? 'Pembaruan Selesai (dengan peringatan backup)'
                                : 'Pembaruan Berhasil Diterapkan';
                            this.running = false;
                            this.setBeforeUnload(false);
                            return;
                        }
                    } catch (e) {
                        this.setStepState(stepKey, 'failed');
                        this.overallStatus = 'failed';
                        this.failedStep = stepKey;
                        this.canRetry = true;
                        this.errorMessage = 'Koneksi terputus saat menjalankan tahap ' + (stepMeta ? stepMeta.label : stepKey) + '.';
                        this.activeLabel = 'Koneksi Terputus';
                        this.statusMessage = 'Klik Coba Lagi setelah koneksi stabil.';
                        this.logExpanded = true;
                        this.running = false;
                        this.setBeforeUnload(false);
                        return;
                    }
                }

                this.running = false;
                this.setBeforeUnload(false);
            },
        };
    }
</script>
@endsection

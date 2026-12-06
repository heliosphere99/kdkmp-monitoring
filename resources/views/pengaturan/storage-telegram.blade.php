@extends('layouts.app')
@section('title', 'Cek Storage & Telegram')

@section('subtabs')
    @include('pengaturan.partials.subtabs', ['tab' => 'storage-telegram'])
@endsection

@section('content')
@php
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
@endphp

<div class="space-y-5"
     x-data="{
        testingMessage: false,
        testingSql: false,
        sqlBackupsCount: {{ (int) $telegramArchive['sql_backups_count'] }},
        diagnosticResult: null,
        async runDiagnostic(url, mode) {
            if (this.testingMessage || this.testingSql) return;
            if (mode === 'message') this.testingMessage = true;
            if (mode === 'sql') this.testingSql = true;
            this.diagnosticResult = null;
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json'
                    }
                });
                const json = await res.json();
                this.diagnosticResult = {
                    ok: !!json.ok,
                    message: json.message || 'Selesai memproses permintaan.',
                    latency: json.latency_ms ?? null
                };
                if (mode === 'sql' && json.ok && typeof json.sql_backups_count !== 'undefined') {
                    this.sqlBackupsCount = json.sql_backups_count;
                    window.showToast && window.showToast('success', json.message || 'Backup SQL berhasil dikirim.');
                    setTimeout(() => window.location.reload(), 650);
                    return;
                }
                window.showToast && window.showToast(json.ok ? 'success' : 'error', json.message || 'Selesai.');
            } catch (e) {
                this.diagnosticResult = { ok: false, message: 'Gagal menghubungi server aplikasi.', latency: null };
                window.showToast && window.showToast('error', 'Gagal menghubungi server aplikasi.');
            } finally {
                this.testingMessage = false;
                this.testingSql = false;
            }
        }
     }">

    <!-- Banner Atas -->
    <div class="bg-gradient-to-r from-[#134E5E] to-[#1a687c] rounded-2xl p-5 sm:p-6 text-white shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-[11px] font-bold tracking-wide mb-2">
                <span>KHUSUS MANAJER</span>
                <span>&bull;</span>
                <span>DIAGNOSTIK STORAGE &amp; TELEGRAM CLOUD</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Cek Storage Hosting &amp; Telegram Cloud</h1>
            <p class="text-xs sm:text-sm text-white/80 mt-1 max-w-2xl">
                Pantau pemakaian disk shared hosting cPanel, ukuran database MySQL, bersihkan cache &amp; log lama, serta diagnosa kesehatan koneksi Telegram Bot API secara real-time.
            </p>
        </div>
        <div class="bg-white/10 border border-white/20 rounded-2xl px-4 py-3 text-left lg:text-right flex-shrink-0">
            <div class="text-[11px] uppercase tracking-wider text-white/70 font-bold">Total Terpakai (App + DB)</div>
            <div class="text-2xl font-extrabold font-mono mt-0.5">{{ $capacity['total_used_formatted'] }}</div>
            <div class="text-[11px] text-emerald-300 font-semibold mt-0.5">
                Kuota Acuan: {{ $capacity['quota_formatted'] }}
                ({{ $capacity['quota_source'] === 'manual' ? 'Paket Manual' : ($capacity['quota_source'] === 'server' ? 'Disk Server' : 'Tidak Terbatas') }})
            </div>
        </div>
    </div>

    <!-- Pengaturan Kuota Hosting & Kredensial Telegram -->
    <div class="grid lg:grid-cols-2 gap-5">
        <!-- Form Kuota Paket Hosting -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-[#134E5E]">Pengaturan Batas Kuota Paket Hosting</h2>
                    <p class="text-[11px] text-slate-500">Acuan persentase <em>progress bar</em> agar akurat sesuai kapasitas paket cPanel (mis. 5120 MB = 5 GB).</p>
                </div>
                <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-bold {{ $capacity['badge_class'] }}">
                    {{ $capacity['status_label'] }}
                </span>
            </div>

            <form action="{{ route('pengaturan.storage-telegram.quota') }}" method="POST" class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-end text-xs">
                @csrf
                <div class="flex-1">
                    <label class="block font-bold text-slate-700 mb-1">Batas Kuota Paket Hosting (MB) <span class="font-normal text-slate-400">(Opsional)</span></label>
                    <input type="number" name="hosting_quota_mb" min="100" step="1"
                           value="{{ old('hosting_quota_mb', $capacity['manual_quota_mb'] ? (int) $capacity['manual_quota_mb'] : '') }}"
                           placeholder="Kosongkan untuk fallback disk_total_space() server"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono text-xs focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A]">
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white font-bold text-xs cursor-pointer">
                    Simpan Kuota
                </button>
            </form>
            @error('hosting_quota_mb')
                <p class="text-rose-600 text-[11px] font-semibold">{{ $message }}</p>
            @enderror

            <!-- Progress Bar Kapasitas -->
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-slate-700">Pemakaian Gabungan (Aplikasi + Database)</span>
                    <span class="font-extrabold font-mono text-[#134E5E]">
                        {{ $capacity['total_used_formatted'] }}
                        @if($capacity['quota_bytes'])
                            / {{ $capacity['quota_formatted'] }} ({{ number_format($capacity['percent'], 2, ',', '.') }}%)
                        @endif
                    </span>
                </div>
                <div class="w-full h-3.5 rounded-full bg-slate-200 overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-500 {{ $capacity['bar_class'] }}"
                         style="width: {{ $capacity['bar_percent'] }}%"></div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 pt-1">
                    <span>Disk Bebas Server: <strong class="text-slate-700">{{ $capacity['server_free_formatted'] }}</strong></span>
                    <span>Total Disk Server: <strong class="text-slate-700">{{ $capacity['server_total_formatted'] }}</strong></span>
                </div>
            </div>
        </div>

        <!-- Ringkasan Kredensial Telegram Aktif -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-[#134E5E]">Kredensial Telegram Cloud Aktif</h2>
                    <p class="text-[11px] text-slate-500">Disensor sebagian demi keamanan kredensial Bot API.</p>
                </div>
                <a href="{{ route('pengaturan.index', ['tab' => 'integrasi']) }}"
                   class="px-3 py-1.5 rounded-xl border border-slate-300 hover:bg-slate-50 text-[#134E5E] font-bold text-[11px]">
                    Ubah Konfigurasi &rarr;
                </a>
            </div>

            <div class="grid sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10px] font-bold uppercase text-slate-400">TELEGRAM_BOT_TOKEN</div>
                    <div class="mt-1 font-mono font-extrabold text-sm text-slate-800">{{ $credentials['masked_token'] }}</div>
                    <div class="mt-1 text-[11px] {{ $credentials['has_token'] ? 'text-emerald-700' : 'text-rose-600' }} font-semibold">
                        {{ $credentials['has_token'] ? 'Token tersedia' : 'Belum diisi' }}
                    </div>
                </div>

                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10px] font-bold uppercase text-slate-400">TELEGRAM_CHAT_ID</div>
                    <div class="mt-1 font-mono font-extrabold text-sm text-slate-800">{{ $credentials['masked_chat_id'] }}</div>
                    <div class="mt-1 text-[11px] {{ $credentials['has_chat_id'] ? 'text-emerald-700' : 'text-rose-600' }} font-semibold">
                        {{ $credentials['has_chat_id'] ? 'Target Chat aktif' : 'Belum diisi' }}
                    </div>
                </div>
            </div>

            <!-- One-Click Cleanup -->
            <div class="pt-2 border-t border-slate-100 space-y-2">
                <div class="text-[11px] font-bold text-slate-600">Pembersihan Cepat Hosting (<em>One-Click Cleanup</em>)</div>
                <div class="flex flex-wrap gap-2">
                    <form action="{{ route('pengaturan.storage-telegram.clear-cache') }}" method="POST"
                          data-confirm="Bersihkan seluruh cache route, konfigurasi, dan compiled views (artisan optimize:clear)?">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white font-bold text-xs cursor-pointer transition">
                            🧹 Bersihkan Cache Sistem
                        </button>
                    </form>

                    <form action="{{ route('pengaturan.storage-telegram.clean-logs') }}" method="POST"
                          data-confirm="Hapus seluruh sisa folder pembaruan (storage/app/temp_update) serta file log Laravel yang berumur lebih dari 7 hari?">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs cursor-pointer transition">
                            🗑 Hapus Log Lama (&gt;7 Hari) &amp; temp_update
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Rincian Pemakaian Ruang per Direktori & Database MySQL -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-extrabold text-[#134E5E]">Rincian Pemakaian Ruang per Direktori &amp; Database</h2>
                <p class="text-[11px] text-slate-500">Perhitungan PHP rekursif langsung di server hosting tanpa perintah CLI.</p>
            </div>
            <span class="px-3 py-1 rounded-full bg-slate-100 text-slate-700 font-bold text-xs font-mono">
                Total: {{ $capacity['total_used_formatted'] }}
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-left">Direktori / Sumber Penyimpanan</th>
                        <th class="px-4 py-3 text-left">Keterangan</th>
                        <th class="px-4 py-3 text-right">Jumlah Item</th>
                        <th class="px-4 py-3 text-right">Ukuran Terpakai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($capacity['breakdown'] as $item)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono font-bold text-[#134E5E]">{{ $item['label'] }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $item['description'] }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-slate-700 whitespace-nowrap">
                                {{ number_format($item['files']) }} {{ $item['files_unit'] ?? 'file' }}
                            </td>
                            <td class="px-4 py-3 text-right font-extrabold text-slate-900 font-mono whitespace-nowrap">
                                {{ $item['formatted'] }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Panel Diagnostik & Monitor Telegram Cloud Storage -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-100 pb-3.5">
            <div>
                <h2 class="text-base font-extrabold text-[#134E5E]">Diagnostik &amp; Monitor Telegram Cloud Storage</h2>
                <p class="text-[11px] text-slate-500">Pemeriksaan langsung ke <code>https://api.telegram.org</code> (timeout 10 detik) dan rekap arsip metadata database.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button"
                        @click="runDiagnostic('{{ route('pengaturan.storage-telegram.test-message') }}', 'message')"
                        :disabled="testingMessage || testingSql"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-[#15803d] disabled:opacity-60 text-white font-bold text-xs cursor-pointer transition">
                    <span x-show="!testingMessage">⚡ Kirim Pesan Tes ke Telegram</span>
                    <span x-show="testingMessage" x-cloak>Mengirim Pesan Tes...</span>
                </button>
                <button type="button"
                        @click="runDiagnostic('{{ route('pengaturan.storage-telegram.test-sql-backup') }}', 'sql')"
                        :disabled="testingMessage || testingSql"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] disabled:opacity-60 text-white font-bold text-xs cursor-pointer transition">
                    <span x-show="!testingSql">🛡 Tes Backup Database (.sql) ke Telegram</span>
                    <span x-show="testingSql" x-cloak>Membuat Dump SQL &amp; Mengunggah...</span>
                </button>
            </div>
        </div>

        <!-- Hasil Uji Coba AJAX Interaktif -->
        <template x-if="diagnosticResult">
            <div class="p-3.5 rounded-xl border text-xs flex flex-wrap items-center justify-between gap-2"
                 :class="diagnosticResult.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-800'">
                <span class="font-bold" x-text="diagnosticResult.message"></span>
                <template x-if="diagnosticResult.latency !== null">
                    <span class="px-2.5 py-0.5 rounded-full bg-white/80 font-mono font-bold text-[11px]"
                          x-text="'Latency: ' + diagnosticResult.latency + ' ms'"></span>
                </template>
            </div>
        </template>

        <!-- Status Kesehatan Bot & Target Chat -->
        <div class="grid md:grid-cols-3 gap-4 text-xs">
            <div class="p-4 rounded-2xl border {{ $telegramHealth['bot_ok'] ? 'bg-emerald-50/50 border-emerald-200' : 'bg-rose-50/50 border-rose-200' }}">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase text-slate-500">Status Bot (<code>getMe</code>)</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $telegramHealth['bot_ok'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700' }}">
                        {{ $telegramHealth['bot_ok'] ? 'Terhubung' : 'Gagal' }}
                    </span>
                </div>
                @if($telegramHealth['bot_ok'])
                    <div class="text-sm font-extrabold text-slate-800 mt-2">{{ $telegramHealth['bot_name'] }}</div>
                    <div class="text-[11px] font-mono text-[#134E5E] mt-0.5">{{ $telegramHealth['bot_username'] ?: '-' }}</div>
                @else
                    <div class="text-xs font-semibold text-rose-700 mt-2">{{ $telegramHealth['bot_error'] ?: 'Tidak dapat menghubungi Bot Telegram.' }}</div>
                @endif
            </div>

            <div class="p-4 rounded-2xl border {{ $telegramHealth['chat_ok'] ? 'bg-emerald-50/50 border-emerald-200' : 'bg-rose-50/50 border-rose-200' }}">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase text-slate-500">Target Chat (<code>getChat</code>)</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $telegramHealth['chat_ok'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700' }}">
                        {{ $telegramHealth['chat_ok'] ? 'Valid & Terjangkau' : 'Gagal' }}
                    </span>
                </div>
                @if($telegramHealth['chat_ok'])
                    <div class="text-sm font-extrabold text-slate-800 mt-2 truncate">{{ $telegramHealth['chat_title'] }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5 uppercase font-semibold">Tipe: {{ $telegramHealth['chat_type'] }}</div>
                @else
                    <div class="text-xs font-semibold text-rose-700 mt-2">{{ $telegramHealth['chat_error'] ?: 'Chat ID tujuan tidak valid.' }}</div>
                @endif
            </div>

            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50">
                <div class="text-[11px] font-bold uppercase text-slate-500">Waktu Respons API (Latency)</div>
                <div class="text-2xl font-extrabold font-mono text-[#134E5E] mt-2">
                    {{ $telegramHealth['latency_ms'] !== null ? $telegramHealth['latency_ms'].' ms' : '-' }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Rata-rata round-trip ke <code>api.telegram.org</code></div>
            </div>
        </div>

        <!-- Rekap Arsip Tersimpan di Telegram (Metadata DB) -->
        <div class="pt-2">
            <h3 class="text-sm font-extrabold text-[#134E5E] mb-3">Rekap Arsip Tersimpan di Telegram Cloud (Metadata Database)</h3>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3.5 text-xs">
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] font-bold text-slate-500">Arsip Surat Masuk &amp; Keluar</div>
                    <div class="text-xl font-extrabold text-[#134E5E] mt-1">{{ number_format($telegramArchive['letters_count']) }} file PDF</div>
                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">Akumulasi: {{ $telegramArchive['letters_formatted'] }}</div>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] font-bold text-slate-500">Dokumentasi Foto Operasional</div>
                    <div class="text-xl font-extrabold text-[#134E5E] mt-1">{{ number_format($telegramArchive['operational_count']) }} media</div>
                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">Akumulasi: {{ $telegramArchive['operational_formatted'] }}</div>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] font-bold text-slate-500">Riwayat Backup DB SQL</div>
                    <div class="text-xl font-extrabold text-[#134E5E] mt-1">
                        <span x-text="sqlBackupsCount">{{ $telegramArchive['sql_backups_count'] }}</span> backup
                    </div>
                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">
                        Akumulasi: {{ $telegramArchive['sql_backups_formatted'] }}
                        @if($telegramArchive['last_sql_backup_at'])
                            &bull; {{ $telegramArchive['last_sql_backup_at']->copy()->timezone($tz)->format('d/m/Y H:i') }} WIB
                        @endif
                    </div>
                </div>

                <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200">
                    <div class="text-[11px] font-bold text-emerald-800">Total Tercatat di Telegram Cloud</div>
                    <div class="text-xl font-extrabold text-[#16A34A] mt-1">{{ number_format($telegramArchive['total_files']) }} arsip</div>
                    <div class="text-[11px] font-mono text-emerald-700 mt-0.5">Ukuran Metadata: {{ $telegramArchive['total_formatted'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Riwayat 10 Backup Database SQL Terakhir (Telegram Cloud) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-base font-extrabold text-[#134E5E]">Riwayat 10 Backup Database SQL Terakhir (Telegram Cloud)</h2>
                <p class="text-[11px] text-slate-500">Daftar file dump <code>.sql</code> tersimpan di grup Telegram beserta opsi unduh langsung atau hapus.</p>
            </div>
            <span class="px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
                Maksimal 10 backup terakhir disimpan otomatis &bull; File terlama dihapus otomatis dari Telegram
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-center w-12">No</th>
                        <th class="px-4 py-3 text-left">Waktu Backup (WIB)</th>
                        <th class="px-4 py-3 text-left">Nama File <code>.sql</code></th>
                        <th class="px-4 py-3 text-right">Ukuran File</th>
                        <th class="px-4 py-3 text-center">Pemicu</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($databaseBackups as $idx => $bkp)
                        @php
                            $triggerBadge = match($bkp->trigger_type) {
                                'pre_update' => ['label' => 'Pra-Update ZIP', 'class' => 'bg-indigo-100 text-indigo-800 border-indigo-200'],
                                'scheduled' => ['label' => 'Terjadwal', 'class' => 'bg-amber-100 text-amber-800 border-amber-200'],
                                default => ['label' => 'Manual', 'class' => 'bg-emerald-100 text-emerald-800 border-emerald-200'],
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 text-center text-slate-400 font-semibold">{{ $idx + 1 }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-slate-700 font-medium">
                                {{ $bkp->created_at?->copy()->timezone($tz)->format('d/m/Y H:i:s') }} WIB
                                @if($bkp->creator)
                                    <div class="text-[10px] text-slate-400">Oleh: {{ $bkp->creator->name }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono font-bold text-[#134E5E]">{{ $bkp->file_name }}</td>
                            <td class="px-4 py-3 text-right font-mono font-extrabold text-slate-800 whitespace-nowrap">
                                {{ app(\App\Services\StorageDiagnosticService::class)->formatBytes($bkp->file_size) }}
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $triggerBadge['class'] }}">
                                    {{ $triggerBadge['label'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('pengaturan.storage-telegram.backup.download', $bkp) }}"
                                       title="Unduh .sql dari Telegram"
                                       class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E]/20 text-[#134E5E] font-bold text-[11px] transition">
                                        <span>⬇ Unduh .sql</span>
                                    </a>
                                    <form action="{{ route('pengaturan.storage-telegram.backup.destroy', $bkp) }}" method="POST" class="inline"
                                          data-confirm="Hapus permanen backup {{ $bkp->file_name }} dari Telegram Cloud dan riwayat database?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="Hapus Backup" aria-label="Hapus Backup"
                                                class="w-7 h-7 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white inline-flex items-center justify-center transition cursor-pointer">
                                            <x-action-icon name="delete" />
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">
                                Belum ada riwayat backup database SQL di Telegram Cloud. Tekan tombol <strong>Tes Backup Database (.sql) ke Telegram</strong> di atas untuk memulai.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

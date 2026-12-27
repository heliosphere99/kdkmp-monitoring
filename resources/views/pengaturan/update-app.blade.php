@extends('layouts.app')
@section('title', 'Pembaruan Aplikasi (Update App)')

@section('subtabs')
    @include('pengaturan.partials.subtabs', ['tab' => 'update-app'])
@endsection

@section('content')
@php
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
@endphp

<div class="space-y-5" x-data="{
    updating: false,
    fileName: '',
    detailOpen: false,
    detailItem: {},
    openDetail(payload) {
        this.detailItem = payload || {};
        this.detailOpen = true;
    }
}">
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
                  data-confirm="Sebelum menimpa file aplikasi, sistem akan mencadangkan database SQL ke Telegram, mengaktifkan Maintenance Mode sementara, mengekstrak paket ZIP, dan menjalankan migrasi. Lanjutkan proses pembaruan?"
                  @submit="updating = true"
                  class="space-y-4 text-xs">
                @csrf

                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">File Paket Pembaruan (<code>.zip</code>) <span class="text-rose-500">*</span></label>
                    <label class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-2xl border-2 border-dashed border-slate-300 hover:border-[#16A34A] bg-slate-50/70 cursor-pointer transition">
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
                        <input type="file" name="update_zip" accept=".zip,application/zip" required class="hidden"
                               @change="fileName = $event.target.files?.[0]?.name || ''">
                    </label>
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
                        <input type="password" name="password" required autocomplete="current-password" placeholder="Masukkan password akun Manajer Anda"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A]">
                        @error('password')
                            <p class="text-rose-600 text-[11px] font-semibold mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Catatan Rilis / Changelog</label>
                    <textarea name="changelog" rows="3" placeholder="Tuliskan ringkasan fitur baru atau perbaikan bug pada rilis ini (opsional)..."
                              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A]">{{ old('changelog') }}</textarea>
                    @error('changelog')
                        <p class="text-rose-600 text-[11px] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pt-2 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100">
                    <span class="text-[11px] text-slate-500">Seluruh aktivitas pembaruan dicatat permanen ke riwayat <code>app_updates</code> dan Audit Log.</span>
                    <button type="submit"
                            :disabled="updating || {{ $health['zip_extension'] && $health['root_writable'] ? 'false' : 'true' }}"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-[#15803d] disabled:opacity-50 text-white font-extrabold text-xs shadow-xs transition cursor-pointer">
                        <span x-show="!updating">Mulai Pembaruan Aplikasi</span>
                        <span x-show="updating" x-cloak>Memproses Backup, Ekstrak &amp; Migrasi...</span>
                    </button>
                </div>
            </form>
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
                    <li>Dump DB MySQL (<code>.sql</code> murni PHP PDO) &rarr; kirim ke Telegram &rarr; hapus file sementara.</li>
                    <li>Aktifkan <code>maintenance mode</code> sementara (<code>artisan down</code>).</li>
                    <li>Ekstrak ZIP ke <code>temp_update</code>, kupas folder induk jika ada, salin file aman &amp; jalankan <code>delete_files</code> dari <code>update.json</code>.</li>
                    <li>Jalankan <code>migrate --force</code> &amp; <code>optimize:clear</code>.</li>
                    <li>Matikan maintenance (<code>artisan up</code>), bersihkan folder sementara, simpan log.</li>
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
                            $detailPayload = [
                                'version' => 'v'.$upd->version,
                                'file_name' => $upd->file_name,
                                'files_updated_count' => number_format($upd->files_updated_count),
                                'changelog' => $upd->changelog ?: '',
                                'error_message' => $upd->error_message ?: '',
                                'status' => $upd->status,
                                'time_wib' => ($upd->created_at?->copy()->timezone($tz)->format('d/m/Y H:i:s') ?? '-').' WIB',
                                'updater_name' => $upd->updater?->name ?? 'Manajer',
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
                                <button type="button" @click="openDetail(@js($detailPayload))"
                                        title="Lihat Detail Perubahan" aria-label="Lihat Detail Perubahan"
                                        class="w-8 h-8 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E]/20 text-[#134E5E] inline-flex items-center justify-center transition cursor-pointer">
                                    <x-action-icon name="detail" />
                                </button>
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

                <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                          :class="detailItem.status === 'success' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'"
                          x-text="detailItem.status === 'success' ? 'Status: Sukses' : 'Status: Gagal'"></span>
                    <button type="button" @click="detailOpen = false"
                            class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold text-xs cursor-pointer">Tutup</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

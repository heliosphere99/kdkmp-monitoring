@extends('layouts.app')
@section('title', 'Manajemen & Reset Data')
@section('page_title', 'Manajemen & Reset Data (Koperasi Baru)')

@section('subtabs')
    @include('pengaturan.partials.subtabs', ['tab' => 'reset-data'])
@endsection

@section('content')
@php
    $isProductionActive = (bool) ($metrics['is_production_active'] ?? false);
    $c = $metrics['counts'];
@endphp

<div
    class="space-y-5"
    x-data="kdkmpResetDataPage({
        isProductionActive: @js($isProductionActive),
        initialUnlocked: @js(! $isProductionActive || (bool) old('safety_acknowledged')),
    })"
>
    {{-- Pesan Error Validasi Server-Side --}}
    @if($errors->any())
        <div class="rounded-2xl border-2 border-red-400 bg-red-50 p-4 text-red-900">
            <div class="font-bold text-sm mb-1">Konfirmasi Reset Gagal:</div>
            <ul class="list-disc pl-5 text-xs space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Banner Informasi setelah Reset Pengaturan (Kartu 3) --}}
    @if(session('settings_reset_notice'))
        <div class="rounded-2xl border-2 border-emerald-500 bg-emerald-50 p-4 sm:p-5 text-emerald-950 shadow-sm">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-sm sm:text-base font-extrabold text-emerald-900 flex items-center gap-2">
                        <i class="fa-solid fa-circle-info text-emerald-600"></i>
                        Identitas Koperasi &amp; Koneksi Telegram Berhasil Dikosongkan
                    </h2>
                    <p class="text-xs sm:text-sm text-emerald-800 mt-1">
                        Nama gerai, alamat, kop surat/struk, serta Token Bot &amp; Chat ID Telegram telah dikosongkan. Anda dapat mengisinya sekarang atau kapan saja nanti melalui menu Pengaturan:
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('pengaturan.index', ['tab' => 'identitas']) }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold transition">
                        <i class="fa-solid fa-building"></i>
                        Atur Identitas Koperasi
                    </a>
                    <a href="{{ route('pengaturan.index', ['tab' => 'integrasi']) }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-emerald-100 text-emerald-900 border border-emerald-300 text-xs font-bold transition">
                        <i class="fa-brands fa-telegram"></i>
                        Atur Token &amp; Chat Telegram
                    </a>
                </div>
            </div>
        </div>
    @endif

    {{-- Header + Tombol Wajib Saran Backup SQL Sebelum Reset --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6 shadow-2xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold mb-2">
                <i class="fa-solid fa-database"></i>
                Eksklusif Manajer • Manajemen &amp; Reset Data
            </div>
            <h1 class="text-lg sm:text-xl font-extrabold text-slate-900">Manajemen &amp; Reset Data (Siap Pakai Koperasi Baru)</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Digunakan untuk membersihkan data dummy/uji coba sebelum dipakai koperasi baru, atau me-nol-kan riwayat transaksi uji coba. <strong>Wajib lakukan Backup SQL terlebih dahulu sebelum mengeksekusi reset.</strong>
            </p>
            <div class="mt-2.5 inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-amber-100 border border-amber-400 text-red-700 text-xs sm:text-sm font-extrabold">
                <i class="fa-solid fa-shield-exclamation text-amber-600 shrink-0"></i>
                <span>PENTING: Untuk berjaga-jaga, download juga file SQL (.sql) langsung melalui phpMyAdmin di cPanel sebelum melakukan reset!</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('pengaturan.reset-data.backup-download') }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0e3a46] text-white text-xs sm:text-sm font-bold shadow-sm transition">
                <i class="fa-solid fa-download"></i>
                <span>Download Backup SQL (.sql)</span>
            </a>
            <form method="POST" action="{{ route('pengaturan.reset-data.backup-telegram') }}">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs sm:text-sm font-bold shadow-sm transition cursor-pointer">
                    <i class="fa-brands fa-telegram"></i>
                    <span>Kirim Backup SQL ke Telegram</span>
                </button>
            </form>
        </div>
    </div>

    {{-- Banner Peringatan Keras & Safety Lock apabila database berisi >= 10 transaksi operasional aktif --}}
    @if($isProductionActive)
        <div class="rounded-2xl border-2 border-red-600 bg-red-50 p-4 sm:p-5 text-red-900 shadow-sm">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-red-600 text-white flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fa-solid fa-triangle-exclamation text-lg"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h2 class="text-sm sm:text-base font-extrabold text-red-800 tracking-tight">
                        PERINGATAN KERAS: DATABASE SUDAH BERISI DATA OPERASIONAL AKTIF!
                    </h2>
                    <p class="text-xs sm:text-sm text-red-900 mt-1 leading-relaxed">
                        Saat ini tercatat total <strong>{{ number_format($metrics['total_operational_records']) }} data operasional aktif</strong>:
                        <strong>{{ number_format($metrics['total_sales']) }} Transaksi POS</strong>,
                        <strong>{{ number_format($metrics['total_stb']) }} Dokumen STB</strong>, dan
                        <strong>{{ number_format($metrics['total_gas_circulations']) }} Sirkulasi Gas</strong>.
                        Modul reset ini <strong>dirancang khusus untuk membersihkan data dummy saat instalasi awal koperasi baru</strong>, bukan untuk gerai yang sudah berjalan aktif.
                    </p>

                    <label class="mt-3.5 flex items-start gap-2.5 p-3 rounded-xl bg-white/90 border border-red-300 cursor-pointer select-none">
                        <input type="checkbox"
                               x-model="safetyUnlocked"
                               class="mt-0.5 w-4 h-4 rounded border-red-400 text-red-600 focus:ring-red-500">
                        <span class="text-xs sm:text-sm font-bold text-red-900 leading-snug">
                            Saya memahami bahwa gerai ini sudah memiliki banyak transaksi aktif, bukan instalasi awal, dan saya sudah melakukan Backup SQL sebelum melanjutkan.
                        </span>
                    </label>
                </div>
            </div>
        </div>
    @else
        <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-900 text-xs sm:text-sm">
            <div class="font-bold flex items-center gap-2">
                <i class="fa-solid fa-circle-info text-amber-600"></i>
                Status Database: Mode Awal / Data Uji Coba ({{ number_format($metrics['total_operational_records']) }} catatan operasional)
            </div>
            <p class="mt-1 text-amber-800">
                Rincian saat ini: <strong>{{ number_format($metrics['total_sales']) }} Transaksi POS</strong>, <strong>{{ number_format($metrics['total_stb']) }} Dokumen STB</strong>, <strong>{{ number_format($metrics['total_gas_circulations']) }} Sirkulasi Gas</strong>. Tetap disarankan mengunduh Backup SQL sebelum melakukan reset.
            </p>
        </div>
    @endif

    {{-- Informasi Data yang Selalu Dipertahankan --}}
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs sm:text-sm text-emerald-950">
        <div class="font-extrabold text-emerald-900 flex items-center gap-2 mb-1.5">
            <i class="fa-solid fa-shield-check text-emerald-600"></i>
            Data yang Selalu Dipertahankan (Tidak Pernah Dihapus pada Semua Opsi Reset):
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs text-emerald-900">
            <div class="rounded-xl bg-white/80 border border-emerald-200 px-3 py-2">
                <strong>Data SDM &amp; Akun Pengguna</strong>
                <div class="text-emerald-700 mt-0.5">{{ number_format($c['users']) }} Akun Login (`users`) &amp; {{ number_format($c['employees']) }} Data Pegawai (`employees`)</div>
            </div>
            <div class="rounded-xl bg-white/80 border border-emerald-200 px-3 py-2">
                <strong>Master Kategori Barang, SARPRAS, Satuan &amp; Referensi UMKM</strong>
                <div class="text-emerald-700 mt-0.5">{{ number_format($c['categories']) }} Kategori Barang, {{ number_format($c['sarpras_categories'] ?? 0) }} Kategori SARPRAS (`sarpras_categories`), Satuan (`units`), {{ number_format($c['umkm_references'] ?? 0) }} Referensi UMKM, Metode Bayar &amp; Hak Akses</div>
            </div>
            <div class="rounded-xl bg-white/80 border border-emerald-200 px-3 py-2">
                <strong>Arsip Media di Telegram Cloud &amp; Log Audit</strong>
                <div class="text-emerald-700 mt-0.5">File lama di Telegram Cloud, riwayat backup (`database_backups`), &amp; Log Aktivitas User tetap aman</div>
            </div>
        </div>
    </div>

    {{-- 3 Kartu Opsi Reset Terpisah --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Kartu 1: Bersihkan Total untuk Koperasi Baru --}}
        <div class="bg-white rounded-2xl border border-rose-200 shadow-2xs p-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2 mb-3">
                    <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 text-[11px] font-extrabold">
                        KARTU 1 • INSTALASI BARU
                    </span>
                    <span class="text-xs font-bold text-rose-700">
                        {{ number_format($c['fresh_total']) }} baris aktif
                    </span>
                </div>
                <h3 class="text-base font-extrabold text-slate-900">Bersihkan Total untuk Koperasi Baru</h3>
                <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">
                    Menghapus seluruh Master Barang (termasuk dummy), Rak, Penyalur/Supplier, Master Warga, <strong>Data UMKM Desa (`umkms`)</strong>, <strong>Aset SARPRAS (`sarpras_assets`), Akun Utilitas (`utility_accounts`) &amp; Log Kejadian/Utilitas/BBM</strong>, Penjualan POS, Shift Kasir, STB, Sirkulasi Tabung Gas, Mutasi Stok, Buku Tamu, Presensi, Agenda Kalender, <strong>Catatan &amp; Akun (`notes_accounts`)</strong>, <strong>seluruh konten Portal Publik (Banner + file fisik, Artikel, Infografis, Unduhan, Testimoni, Struktur, FAQ, Kritik &amp; Saran, serta mengembalikan saklar Portal ke OFF)</strong>, serta Konten Galeri/Dokumen/Surat/TikTok.
                </p>

                <div class="mt-3 rounded-xl bg-slate-50 border border-slate-200 p-3 text-[11px] text-slate-700 space-y-1">
                    <div class="flex justify-between"><span>Produk / Barang:</span><strong>{{ number_format($c['products']) }}</strong></div>
                    <div class="flex justify-between"><span>Penyalur &amp; Warga:</span><strong>{{ number_format($c['suppliers'] + $c['customers']) }}</strong></div>
                    <div class="flex justify-between"><span>Data UMKM Desa (`umkms`):</span><strong>{{ number_format($c['umkms'] ?? 0) }}</strong></div>
                    <div class="flex justify-between"><span>Aset SARPRAS &amp; Akun Utilitas:</span><strong>{{ number_format(($c['sarpras_assets'] ?? 0) + ($c['utility_accounts'] ?? 0)) }}</strong></div>
                    <div class="flex justify-between"><span>Log Kejadian, Utilitas &amp; BBM:</span><strong>{{ number_format($c['sarpras_logs'] ?? 0) }}</strong></div>
                    <div class="flex justify-between"><span>POS + STB + Gas:</span><strong>{{ number_format($metrics['total_operational_records']) }}</strong></div>
                    <div class="flex justify-between"><span>Tamu, Presensi &amp; Agenda:</span><strong>{{ number_format($c['guest_books'] + $c['attendances'] + $c['agendas']) }}</strong></div>
                    <div class="flex justify-between"><span>Rak, Portal &amp; Catatan/Akun:</span><strong>{{ number_format($c['racks'] + $c['portal'] + ($c['notes_accounts'] ?? 0)) }}</strong></div>
                </div>

                <div class="mt-3 text-[11px] text-slate-500">
                    Kata kunci konfirmasi: <code class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 font-bold">KOPERASI BARU</code>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-100">
                <form id="form-reset-fresh" method="POST" action="{{ route('pengaturan.reset-data.fresh') }}" class="hidden">
                    @csrf
                    <input type="hidden" name="confirm_text" value="">
                    <input type="hidden" name="password" value="">
                    <input type="hidden" name="safety_acknowledged" value="0">
                </form>

                <button type="button"
                        :disabled="!safetyUnlocked"
                        :class="!safetyUnlocked ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-red-600 hover:bg-red-700 text-white cursor-pointer shadow-sm'"
                        @click="openResetConfirm('fresh')"
                        class="w-full py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold transition inline-flex items-center justify-center gap-2">
                    <i class="fa-solid" :class="!safetyUnlocked ? 'fa-lock' : 'fa-trash-can'"></i>
                    <span x-text="!safetyUnlocked ? 'Terkunci (Centang Persetujuan Risiko)' : 'Bersihkan Total Koperasi Baru'"></span>
                </button>
            </div>
        </div>

        {{-- Kartu 2: Reset Transaksi Uji Coba & Nol-kan Semua Stok --}}
        <div class="bg-white rounded-2xl border border-amber-200 shadow-2xs p-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2 mb-3">
                    <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] font-extrabold">
                        KARTU 2 • RESET TRANSAKSI
                    </span>
                    <span class="text-xs font-bold text-amber-700">
                        {{ number_format($c['trx_total']) }} baris aktif
                    </span>
                </div>
                <h3 class="text-base font-extrabold text-slate-900">Reset Transaksi Uji Coba &amp; Nol-kan Stok</h3>
                <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">
                    Menghapus riwayat Penjualan POS, Shift Kasir, STB, Sirkulasi Gas, Mutasi Stok, <strong>Log Kejadian, Utilitas &amp; BBM SARPRAS</strong>, Operasional, Buku Tamu, Presensi &amp; Agenda Kalender, serta mengubah seluruh saldo stok barang &amp; tabung gas menjadi <strong>0</strong>. Katalog Master Barang, Supplier, Warga, <strong>Data UMKM Desa (`umkms`)</strong>, <strong>Aset SARPRAS (`sarpras_assets`) &amp; Akun Utilitas (`utility_accounts`)</strong>, serta Rak tetap aman dipertahankan.
                </p>

                <div class="mt-3 rounded-xl bg-slate-50 border border-slate-200 p-3 text-[11px] text-slate-700 space-y-1">
                    <div class="flex justify-between"><span>POS + STB + Gas:</span><strong>{{ number_format($metrics['total_operational_records']) }}</strong></div>
                    <div class="flex justify-between"><span>Mutasi Kartu Stok:</span><strong>{{ number_format($c['movements']) }}</strong></div>
                    <div class="flex justify-between"><span>Log Kejadian, Utilitas &amp; BBM:</span><strong>{{ number_format($c['sarpras_logs'] ?? 0) }}</strong></div>
                    <div class="flex justify-between"><span>Tamu, Presensi &amp; Agenda:</span><strong>{{ number_format($c['guest_books'] + $c['attendances'] + $c['agendas']) }}</strong></div>
                    <div class="flex justify-between text-emerald-700"><span>Data UMKM Desa (Tetap Aman):</span><strong>{{ number_format($c['umkms'] ?? 0) }} UMKM</strong></div>
                    <div class="flex justify-between text-emerald-700"><span>Aset SARPRAS &amp; Akun Utilitas (Aman):</span><strong>{{ number_format(($c['sarpras_assets'] ?? 0) + ($c['utility_accounts'] ?? 0)) }} data</strong></div>
                    <div class="flex justify-between text-emerald-700"><span>Produk Di-nol-kan (Katalog Aman):</span><strong>{{ number_format($c['products']) }} produk → 0</strong></div>
                </div>

                <div class="mt-3 text-[11px] text-slate-500">
                    Kata kunci konfirmasi: <code class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 font-bold">NOLKAN TRANSAKSI</code>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-100">
                <form id="form-reset-transactions" method="POST" action="{{ route('pengaturan.reset-data.transactions') }}" class="hidden">
                    @csrf
                    <input type="hidden" name="confirm_text" value="">
                    <input type="hidden" name="password" value="">
                    <input type="hidden" name="safety_acknowledged" value="0">
                </form>

                <button type="button"
                        :disabled="!safetyUnlocked"
                        :class="!safetyUnlocked ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-amber-600 hover:bg-amber-700 text-white cursor-pointer shadow-sm'"
                        @click="openResetConfirm('transactions')"
                        class="w-full py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold transition inline-flex items-center justify-center gap-2">
                    <i class="fa-solid" :class="!safetyUnlocked ? 'fa-lock' : 'fa-eraser'"></i>
                    <span x-text="!safetyUnlocked ? 'Terkunci (Centang Persetujuan Risiko)' : 'Reset Transaksi & Nol-kan Stok'"></span>
                </button>
            </div>
        </div>

        {{-- Kartu 3: Reset Pengaturan Identitas Koperasi & Koneksi Telegram --}}
        <div class="bg-white rounded-2xl border border-sky-200 shadow-2xs p-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2 mb-3">
                    <span class="px-2.5 py-1 rounded-full bg-sky-100 text-sky-800 text-[11px] font-extrabold">
                        KARTU 3 • IDENTITAS &amp; BOT
                    </span>
                    <span class="text-xs font-bold text-sky-700">
                        {{ number_format($c['settings_filled']) }} setting terisi
                    </span>
                </div>
                <h3 class="text-base font-extrabold text-slate-900">Reset Identitas Koperasi &amp; Telegram</h3>
                <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">
                    Mengosongkan Nama Koperasi, Alamat/Wilayah, Nomor WhatsApp, Kop Surat/Struk, Media Sosial, Logo Upload, serta Token Bot &amp; Chat ID Telegram agar pengelola koperasi baru dapat mengisi identitas dan bot miliknya sendiri nanti.
                </p>

                <div class="mt-3 rounded-xl bg-slate-50 border border-slate-200 p-3 text-[11px] text-slate-700 space-y-1">
                    <div class="flex justify-between gap-2">
                        <span class="shrink-0">Nama Gerai:</span>
                        <strong class="truncate text-right">{{ $metrics['settings_preview']['gerai_name'] }}</strong>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span>Koneksi Telegram:</span>
                        <strong class="{{ $metrics['settings_preview']['telegram_configured'] ? 'text-emerald-700' : 'text-slate-400' }}">
                            {{ $metrics['settings_preview']['telegram_configured'] ? 'Terisi' : 'Kosong' }}
                        </strong>
                    </div>
                    <div class="pt-1 text-[10.5px] text-slate-500">
                        Tidak menghapus data transaksi maupun barang. Setelah reset, Anda tetap bisa mengatur identitas &amp; Telegram kapan saja.
                    </div>
                </div>

                <div class="mt-3 text-[11px] text-slate-500">
                    Kata kunci konfirmasi: <code class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-800 font-bold">HAPUS SETTING</code>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-100">
                <form id="form-reset-settings" method="POST" action="{{ route('pengaturan.reset-data.settings') }}" class="hidden">
                    @csrf
                    <input type="hidden" name="confirm_text" value="">
                    <input type="hidden" name="password" value="">
                </form>

                <button type="button"
                        @click="openResetConfirm('settings')"
                        class="w-full py-2.5 px-4 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs sm:text-sm font-bold shadow-sm transition inline-flex items-center justify-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-sliders"></i>
                    <span>Reset Identitas &amp; Telegram</span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.KDKMP_RESET_CARDS = @js([
    'salesCount' => number_format($metrics['total_sales']),
    'stbCount' => number_format($metrics['total_stb']),
    'gasCount' => number_format($metrics['total_gas_circulations']),
    'cards' => [
        'fresh' => [
            'formId' => 'form-reset-fresh',
            'title' => 'Bersihkan Total untuk Koperasi Baru?',
            'phrase' => 'KOPERASI BARU',
            'requireSafetyLock' => true,
            'confirmColor' => '#dc2626',
            'extraDangerLine' => '<strong>' . number_format($c['products']) . '</strong> Master Produk, Supplier, Warga, Aset SARPRAS/Utilitas &amp; Arsip Lokal DB',
            'summaryText' => 'Seluruh <strong>' . number_format($c['fresh_total']) . '</strong> baris barang, aset SARPRAS, akun utilitas, transaksi, warga, tamu, presensi, agenda &amp; portal akan dikosongkan. Akun SDM, Pegawai &amp; Kategori tetap aman.',
        ],
        'transactions' => [
            'formId' => 'form-reset-transactions',
            'title' => 'Reset Transaksi & Nol-kan Semua Stok?',
            'phrase' => 'NOLKAN TRANSAKSI',
            'requireSafetyLock' => true,
            'confirmColor' => '#d97706',
            'extraDangerLine' => 'Saldo stok <strong>' . number_format($c['products']) . '</strong> produk &amp; tabung gas akan di-nol-kan ke <strong>0</strong>',
            'summaryText' => 'Sebanyak <strong>' . number_format($c['trx_total']) . '</strong> baris riwayat transaksi, log SARPRAS (kejadian/utilitas/BBM), tamu, presensi &amp; agenda akan dihapus, dan stok <strong>' . number_format($c['products']) . '</strong> produk menjadi <strong>0</strong>. Master Barang &amp; Aset SARPRAS tetap aman.',
        ],
        'settings' => [
            'formId' => 'form-reset-settings',
            'title' => 'Reset Identitas Koperasi & Telegram?',
            'phrase' => 'HAPUS SETTING',
            'requireSafetyLock' => false,
            'confirmColor' => '#0284c7',
            'extraDangerLine' => '',
            'summaryText' => 'Identitas gerai, wilayah, kop surat/struk, serta <strong>Token Bot &amp; Chat ID Telegram</strong> akan dikosongkan. Anda dapat mengaturnya kembali nanti di menu Pengaturan.',
        ],
    ],
]);

window.kdkmpResetDataPage = function (opts) {
    return {
        isProductionActive: Boolean(opts.isProductionActive),
        safetyUnlocked: Boolean(opts.initialUnlocked),
        openResetConfirm(cardKey) {
            const meta = window.KDKMP_RESET_CARDS || {};
            const config = (meta.cards || {})[cardKey];
            if (!config) return;

            if (config.requireSafetyLock && !this.safetyUnlocked) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Tombol Masih Terkunci',
                    text: 'Centang kotak persetujuan risiko di atas terlebih dahulu sebelum melakukan reset.',
                    confirmButtonColor: '#dc2626',
                });
                return;
            }

            const extraLi = config.extraDangerLine ? '<li>' + config.extraDangerLine + '</li>' : '';
            const prodAlertHtml = (config.requireSafetyLock && this.isProductionActive)
                ? '<div style="text-align:left;background:#fef2f2;border:2px solid #dc2626;border-radius:12px;padding:12px 14px;margin-bottom:14px;color:#7f1d1d;font-size:12px;line-height:1.5;">'
                    + '<div style="font-weight:800;margin-bottom:6px;color:#b91c1c;">&#9888; PERINGATAN KERAS: DATA TRANSAKSI AKTIF TERDETEKSI!</div>'
                    + '<div>Data berikut akan <strong>DIHAPUS PERMANEN</strong> dari database:</div>'
                    + '<ul style="margin:6px 0 0 18px;padding:0;list-style:disc;">'
                        + '<li><strong>' + meta.salesCount + '</strong> Transaksi Penjualan POS</li>'
                        + '<li><strong>' + meta.stbCount + '</strong> Dokumen Penerimaan STB</li>'
                        + '<li><strong>' + meta.gasCount + '</strong> Log Sirkulasi Tabung Gas</li>'
                        + extraLi
                    + '</ul>'
                  + '</div>'
                : '<div style="text-align:left;background:#fff7ed;border:1px solid #fdba74;border-radius:10px;padding:10px 12px;margin-bottom:12px;color:#7c2d12;font-size:12px;">'
                    + config.summaryText
                  + '</div>';

            const phpmyadminWarningHtml = '<div style="text-align:left;background:#fef3c7;border:2px solid #f59e0b;border-radius:10px;padding:9px 12px;margin-bottom:12px;color:#b91c1c;font-size:12px;font-weight:800;line-height:1.4;">'
                + '&#9888; Untuk berjaga-jaga, pastikan Anda sudah download juga backup .sql via phpMyAdmin (cPanel) sebelum melanjutkan!'
                + '</div>';

            const self = this;
            Swal.fire({
                title: config.title,
                icon: 'warning',
                html: prodAlertHtml
                    + phpmyadminWarningHtml
                    + '<div style="text-align:left;font-size:12.5px;color:#334155;">'
                    + '<label style="display:block;font-weight:700;margin-bottom:4px;">1. Ketik persis: <span style="font-family:monospace;background:#fee2e2;color:#991b1b;padding:2px 6px;border-radius:4px;">' + config.phrase + '</span></label>'
                    + '<input id="swal-confirm-text" type="text" placeholder="' + config.phrase + '" autocomplete="off" style="width:100%;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:8px;padding:8px 10px;font-size:13px;font-family:monospace;margin-bottom:10px;">'
                    + '<label style="display:block;font-weight:700;margin-bottom:4px;">2. Password Akun Manajer Saat Ini</label>'
                    + '<input id="swal-confirm-password" type="password" placeholder="Masukkan password Manajer..." autocomplete="current-password" style="width:100%;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:8px;padding:8px 10px;font-size:13px;">'
                    + '</div>',
                showCancelButton: true,
                confirmButtonText: 'Ya, Eksekusi Reset Sekarang',
                cancelButtonText: 'Batal / Kembali',
                confirmButtonColor: config.confirmColor || '#dc2626',
                cancelButtonColor: '#64748b',
                focusCancel: true,
                preConfirm: () => {
                    const phraseInput = (document.getElementById('swal-confirm-text')?.value || '').trim();
                    const passInput = document.getElementById('swal-confirm-password')?.value || '';
                    if (phraseInput.toUpperCase() !== config.phrase) {
                        Swal.showValidationMessage('Ketik persis "' + config.phrase + '" untuk melanjutkan.');
                        return false;
                    }
                    if (!passInput) {
                        Swal.showValidationMessage('Password akun Manajer wajib diisi.');
                        return false;
                    }
                    return { confirm_text: phraseInput, password: passInput };
                }
            }).then((result) => {
                if (result.isConfirmed && result.value) {
                    const form = document.getElementById(config.formId);
                    if (!form) return;
                    form.querySelector('input[name=confirm_text]').value = result.value.confirm_text;
                    form.querySelector('input[name=password]').value = result.value.password;
                    const lockField = form.querySelector('input[name=safety_acknowledged]');
                    if (lockField) {
                        lockField.value = self.safetyUnlocked ? '1' : '0';
                    }
                    Swal.fire({
                        title: 'Memproses Reset Data...',
                        text: 'Mohon tunggu, jangan menutup halaman.',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });
                    form.submit();
                }
            });
        }
    };
};
</script>
@endpush

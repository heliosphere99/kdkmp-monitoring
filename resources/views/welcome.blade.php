@php
    $appName = kdkmp_setting('app_name', 'KDKMP Monitoring');
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $logoUrl = kdkmp_logo('logo_utama');
    $appVersion = kdkmp_setting('app_version', config('app.version', '1.2.0'));
    $fontConfig = \App\Services\DynamicConfigService::resolveFontConfig(kdkmp_setting('google_font', 'Plus Jakarta Sans'));
    $tz = $tz ?? (string) kdkmp_setting('timezone', 'Asia/Jakarta');
    $nowWib = now($tz);
    $institutions = \App\Models\GuestBook::INSTITUTION_SUGGESTIONS;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $appName }} — {{ $geraiName }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @if($fontConfig['is_google'] && $fontConfig['google_url'])
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="{{ $fontConfig['google_url'] }}" rel="stylesheet">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root { --kdkmp-font: {!! $fontConfig['stack'] !!}; }
        .simkop-bg-pattern {
            background-color: #F8FAFC;
            background-image:
                radial-gradient(circle at 20% 20%, rgba(15, 76, 92, 0.05) 0, transparent 45%),
                radial-gradient(circle at 80% 10%, rgba(22, 163, 74, 0.04) 0, transparent 40%),
                linear-gradient(to right, rgba(15, 76, 92, 0.03) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(15, 76, 92, 0.03) 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 32px 32px, 32px 32px;
        }
    </style>
</head>
<body class="simkop-bg-pattern text-slate-800 font-sans antialiased min-h-screen flex flex-col justify-between"
      x-data="guestBookHomeManager({
          openCreateOnError: {{ $errors->any() ? 'true' : 'false' }},
          oldInstitution: @js(old('institution', ''))
      })">

    <x-toast />
    <x-confirm-modal />
    <x-image-lightbox />

    <!-- Main Workspace -->
    <main class="flex-1 px-4 py-8 sm:py-12">
        <div class="w-full max-w-5xl mx-auto space-y-8">

            <!-- Identitas & Jam Digital Real-Time -->
            <div class="bg-white/95 backdrop-blur-xs rounded-3xl border border-slate-200/80 shadow-sm p-6 sm:p-10 text-center space-y-6">
                <!-- Logo & Identitas Koperasi -->
                <div class="flex flex-col items-center space-y-3">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="Logo {{ $geraiName }}" class="h-16 w-16 rounded-2xl object-contain bg-white p-1.5 border border-slate-200 shadow-xs">
                    @else
                        <div class="h-16 w-16 rounded-2xl bg-gradient-to-br from-[#0F4C5C] to-[#16A34A] text-white font-extrabold text-xl flex items-center justify-center shadow-sm">
                            KD
                        </div>
                    @endif

                    <div>
                        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-[#0F4C5C]">
                            KDKMP MONITORING
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                            Koperasi Desa/Kelurahan Merah Putih Desa Lawatan &bull; Kec. Dukuhturi, Kab. Tegal
                        </p>
                    </div>
                </div>

                <!-- Widget Jam Digital Real-Time (Asia/Jakarta WIB) -->
                <div
                    x-data="{
                        timeStr: '--:--:--',
                        dateStr: 'Memuat waktu WIB...',
                        updateClock() {
                            const now = new Date();
                            const timeParts = new Intl.DateTimeFormat('id-ID', {
                                timeZone: 'Asia/Jakarta',
                                hour: '2-digit',
                                minute: '2-digit',
                                second: '2-digit',
                                hour12: false
                            }).formatToParts(now);
                            const get = (t) => (timeParts.find(p => p.type === t) || {}).value || '00';
                            this.timeStr = `${get('hour')} : ${get('minute')} : ${get('second')}`;

                            this.dateStr = new Intl.DateTimeFormat('id-ID', {
                                timeZone: 'Asia/Jakarta',
                                weekday: 'long',
                                day: '2-digit',
                                month: 'long',
                                year: 'numeric'
                            }).format(now);
                        },
                        init() {
                            this.updateClock();
                            setInterval(() => this.updateClock(), 1000);
                        }
                    }"
                    class="inline-flex flex-col items-center px-6 py-4 rounded-2xl bg-slate-50/90 border border-slate-200/80"
                >
                    <div class="flex items-baseline justify-center gap-2">
                        <span class="text-3xl sm:text-5xl font-extrabold tracking-tight text-[#0F4C5C] tabular-nums" x-text="timeStr">-- : -- : --</span>
                        <span class="text-xs sm:text-sm font-extrabold px-2 py-0.5 rounded-md bg-[#0F4C5C]/10 text-[#0F4C5C]">WIB</span>
                    </div>
                    <div class="text-xs sm:text-sm font-semibold text-slate-500 mt-1.5" x-text="dateStr"></div>
                </div>

                <!-- Tombol Akses Utama (Status-Aware) -->
                <div class="pt-1 flex flex-col items-center gap-3">
                    @guest
                        <a href="{{ route('login') }}"
                           class="inline-flex items-center justify-center gap-2.5 px-8 py-3.5 rounded-2xl bg-[#16A34A] hover:bg-[#15803d] text-white font-extrabold text-sm sm:text-base shadow-md shadow-emerald-600/25 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                            <span>Masuk ke Sistem &rarr;</span>
                        </a>
                    @endguest

                    @auth
                        <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800">
                            <span class="w-2 h-2 rounded-full bg-[#16A34A]"></span>
                            <span>{{ auth()->user()->name }}</span>
                            <span class="text-emerald-600/70">&bull;</span>
                            <span class="font-bold">{{ auth()->user()->role_jabatan }}</span>
                        </div>
                        <a href="{{ route('dashboard') }}"
                           class="inline-flex items-center justify-center gap-2.5 px-8 py-3.5 rounded-2xl bg-[#16A34A] hover:bg-[#15803d] text-white font-extrabold text-sm sm:text-base shadow-md shadow-emerald-600/25 transition">
                            <span>Lanjut ke Dashboard &rarr;</span>
                        </a>
                    @endauth
                </div>
            </div>

            <!-- 3 Kartu Pintasan & Indikator Sistem -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-center flex-shrink-0">
                        <span class="relative flex h-3 w-3">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-3 w-3 bg-[#16A34A]"></span>
                        </span>
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-[#0F4C5C]">Status Sistem</div>
                        <p class="text-xs text-slate-600 font-medium mt-1 leading-relaxed">
                            Sistem Operasional Aktif &bull; Zona Waktu WIB
                        </p>
                    </div>
                </div>

                <a href="{{ route('penjualan.index') }}"
                   class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#0F4C5C]/40 p-5 shadow-2xs flex items-start gap-3.5 transition">
                    <div class="w-10 h-10 rounded-xl bg-[#0F4C5C]/10 text-[#0F4C5C] flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-[#0F4C5C] group-hover:underline">Kasir &amp; Penjualan</div>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            Pintasan langsung menuju modul transaksi penjualan harian.
                        </p>
                    </div>
                </a>

                <a href="{{ route('stb.index') }}"
                   class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#0F4C5C]/40 p-5 shadow-2xs flex items-start gap-3.5 transition">
                    <div class="w-10 h-10 rounded-xl bg-[#0F4C5C]/10 text-[#0F4C5C] flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-[#0F4C5C] group-hover:underline">Gudang &amp; STB</div>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            Pencatatan Surat Terima Barang, stok, dan pemantauan kedaluwarsa.
                        </p>
                    </div>
                </a>
            </div>

            <!-- Widget Agenda & Jadwal 7 Hari ke Depan -->
            <div class="bg-white/95 backdrop-blur-xs rounded-3xl border border-slate-200/80 shadow-sm p-5 sm:p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 pb-3 border-b border-slate-100">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-teal-50 border border-teal-200 text-[#0F4C5C] flex items-center justify-center text-base shrink-0">
                            📅
                        </div>
                        <div>
                            <h2 class="text-sm sm:text-base font-extrabold text-[#0F4C5C]">Agenda &amp; Jadwal 7 Hari ke Depan</h2>
                            <p class="text-[11px] text-slate-500">Jadwal operasional, hari libur gerai, pengiriman dropping, dan agenda penting KDKMP.</p>
                        </div>
                    </div>
                    <a href="{{ route('kalender.index') }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#0F4C5C]/10 hover:bg-[#0F4C5C] text-[#0F4C5C] hover:text-white text-xs font-bold transition shrink-0 self-start sm:self-auto">
                        <span>Lihat Kalender Lengkap &rarr;</span>
                    </a>
                </div>

                @if(!empty($upcomingAgendas))
                    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach($upcomingAgendas as $ag)
                            @php
                                $catStyle = match ($ag['category'] ?? 'lainnya') {
                                    'libur' => ['wrap' => 'border-rose-200 bg-rose-50/70', 'badge' => 'bg-rose-100 text-rose-800'],
                                    'dropping' => ['wrap' => 'border-amber-200 bg-amber-50/70', 'badge' => 'bg-amber-100 text-amber-800'],
                                    'rapat_kunjungan' => ['wrap' => 'border-sky-200 bg-sky-50/70', 'badge' => 'bg-sky-100 text-sky-900'],
                                    'stock_opname', 'pelaporan_keuangan' => ['wrap' => 'border-purple-200 bg-purple-50/70', 'badge' => 'bg-purple-100 text-purple-800'],
                                    default => ['wrap' => 'border-slate-200 bg-slate-50/70', 'badge' => 'bg-slate-200 text-slate-700'],
                                };
                            @endphp
                            <div class="rounded-2xl border p-3.5 space-y-1.5 {{ $catStyle['wrap'] }}">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $catStyle['badge'] }}">
                                        {{ $ag['category_label'] }}
                                    </span>
                                    @if(!empty($ag['is_today']))
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-bold">Hari Ini</span>
                                    @endif
                                </div>
                                <div class="text-xs font-extrabold text-slate-800 leading-snug">{{ $ag['title'] }}</div>
                                <div class="text-[11px] text-slate-600 space-y-0.5">
                                    <div>🗓️ <strong>{{ $ag['date_label'] }}</strong> &bull; {{ $ag['time_label'] }}</div>
                                    @if(!empty($ag['location']))
                                        <div>📍 {{ $ag['location'] }}</div>
                                    @endif
                                    @if(!empty($ag['is_closed_operational']))
                                        <div class="inline-block mt-1 px-2 py-0.5 rounded-md bg-rose-600 text-white text-[10px] font-extrabold">
                                            Tutup Operasional
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-2xl bg-slate-50 border border-slate-200/80 p-4 text-center text-xs text-slate-500">
                        Belum ada agenda atau hari libur terjadwal dalam 7 hari ke depan.
                        <a href="{{ route('kalender.index') }}" class="font-bold text-[#0F4C5C] hover:underline ml-1">Buka Kalender Operasional &rarr;</a>
                    </div>
                @endif
            </div>

            <!-- Section Terpadu: Buku Tamu & Kunjungan Operasional (Akses Publik di Home) -->
            <section class="bg-white/95 backdrop-blur-xs rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
                <!-- Header Section & Ringkasan KPI -->
                <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-[#0F4C5C]/10 text-[#0F4C5C] text-[10px] font-extrabold uppercase tracking-wider mb-1.5">
                            Buku Tamu Digital &bull; Tanpa Login
                        </div>
                        <h2 class="text-lg sm:text-xl font-extrabold text-[#0F4C5C]">Buku Tamu &amp; Kunjungan Operasional</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Pencatatan kedatangan mitra, pendamping, instansi, dan tamu gerai lengkap dengan dokumentasi foto terkompresi.</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @auth
                            <a href="{{ route('buku-tamu.print', array_filter(request()->except(['page', 'per_page']), fn($v) => $v !== null && $v !== '')) }}" target="_blank"
                               class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl border border-[#0F4C5C] text-[#0F4C5C] hover:bg-[#0F4C5C]/5 text-xs font-bold transition">
                                <span>🖨 Cetak / Export Rekap A4</span>
                            </a>
                        @endauth
                        <button type="button" @click="createOpen = true"
                                class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-[#15803d] text-white text-xs font-extrabold shadow-xs transition cursor-pointer">
                            <span>+ Isi Buku Tamu</span>
                        </button>
                    </div>
                </div>

                <!-- Ringkasan Cepat + Filter Pencarian -->
                <div class="px-5 sm:px-6 py-4 bg-slate-50/70 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="flex flex-wrap gap-2.5 text-xs">
                        <div class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs">
                            <span class="text-slate-500">Tamu Hari Ini:</span>
                            <strong class="text-[#0F4C5C] ml-1">{{ number_format($stats['today_count'] ?? 0) }}</strong>
                        </div>
                        <div class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs">
                            <span class="text-slate-500">Tamu Bulan Ini:</span>
                            <strong class="text-[#0F4C5C] ml-1">{{ number_format($stats['month_count'] ?? 0) }}</strong>
                        </div>
                        <div class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs">
                            <span class="text-slate-500">Total Dokumentasi:</span>
                            <strong class="text-[#16A34A] ml-1">{{ number_format($stats['total_photos'] ?? 0) }} foto</strong>
                        </div>
                    </div>

                    <form method="GET" action="{{ route('home') }}" class="flex flex-wrap items-center gap-2 text-xs">
                        <input type="text" name="q" value="{{ $filters['q'] ?? '' }}"
                               placeholder="Cari nama, instansi, tujuan..."
                               class="w-48 sm:w-56 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs focus:border-[#0F4C5C] focus:outline-none">
                        <input type="date" name="visit_date" value="{{ $filters['visit_date'] ?? '' }}"
                               class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs focus:border-[#0F4C5C] focus:outline-none">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F4C5C] hover:bg-[#0b3a47] text-white font-bold cursor-pointer">
                            Cari
                        </button>
                        @if(!empty($filters['q']) || !empty($filters['visit_date']))
                            <a href="{{ route('home') }}" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-600 font-semibold hover:bg-slate-50">
                                Reset
                            </a>
                        @endif
                    </form>
                </div>

                <!-- Tabel Rekap Kunjungan Terbaru -->
                <div class="overflow-x-auto">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3 text-center w-12">No</th>
                                <th class="px-4 py-3 text-left">Waktu (WIB)</th>
                                <th class="px-4 py-3 text-left">Nama &amp; Jabatan</th>
                                <th class="px-4 py-3 text-left">Instansi</th>
                                <th class="px-4 py-3 text-left">Tujuan Kunjungan</th>
                                <th class="px-4 py-3 text-left">Penerima</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($guestBooks as $idx => $gb)
                                @php
                                    $rowNo = ($guestBooks->firstItem() ?? 1) + $idx;
                                    $photoUrls = collect((array) ($gb->photos ?? []))->map(function ($p) {
                                        if (! is_array($p)) return null;
                                        $fid = $p['file_id'] ?? ($p['telegram_file_id'] ?? null);
                                        if ($fid) {
                                            return ['url' => route('buku-tamu.foto', $fid), 'size' => (int) ($p['file_size'] ?? 0)];
                                        }
                                        if (! empty($p['local_path'])) {
                                            return ['url' => asset($p['local_path']), 'size' => (int) ($p['file_size'] ?? 0)];
                                        }
                                        return null;
                                    })->filter()->values()->all();

                                    $detailPayload = [
                                        'id' => $gb->id,
                                        'visit_date' => $gb->visit_date?->format('Y-m-d') ?? '',
                                        'visit_date_fmt' => $gb->visit_date?->format('d/m/Y') ?? '-',
                                        'visit_time' => substr((string) $gb->visit_time, 0, 5),
                                        'guest_name' => $gb->guest_name,
                                        'institution' => $gb->institution ?: '-',
                                        'raw_institution' => $gb->institution ?: '',
                                        'position' => $gb->position ?: '-',
                                        'raw_position' => $gb->position ?: '',
                                        'phone' => $gb->phone ?: '-',
                                        'raw_phone' => $gb->phone ?: '',
                                        'purpose' => $gb->purpose,
                                        'host_received_by' => $gb->host_received_by ?: '-',
                                        'raw_host' => $gb->host_received_by ?: '',
                                        'notes' => $gb->notes ?: '-',
                                        'raw_notes' => $gb->notes ?: '',
                                        'photos' => $photoUrls,
                                        'update_url' => route('buku-tamu.update', $gb),
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3 text-center text-slate-400 font-semibold">{{ $rowNo }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-bold text-slate-800">{{ $gb->visit_date?->format('d/m/Y') }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">{{ substr((string) $gb->visit_time, 0, 5) }} WIB</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-slate-800">{{ $gb->guest_name }}</div>
                                        @if($gb->position)
                                            <div class="text-[11px] text-slate-500">{{ $gb->position }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($gb->institution)
                                            <span class="px-2.5 py-0.5 rounded-full bg-teal-50 border border-teal-200 text-[#0F4C5C] text-[11px] font-semibold">
                                                {{ $gb->institution }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-600 max-w-xs">
                                        <div class="line-clamp-2">{{ $gb->purpose }}</div>
                                        @if(count($photoUrls) > 0)
                                            <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded bg-sky-50 text-sky-700 text-[10px] font-bold">
                                                📷 {{ count($photoUrls) }} foto
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-700 font-medium whitespace-nowrap">{{ $gb->host_received_by ?: '-' }}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" @click="openDetail(@js($detailPayload))"
                                                    title="Lihat Detail Kunjungan" aria-label="Lihat Detail Kunjungan"
                                                    class="w-8 h-8 rounded-lg bg-[#0F4C5C]/10 hover:bg-[#0F4C5C]/20 text-[#0F4C5C] inline-flex items-center justify-center transition cursor-pointer">
                                                <x-action-icon name="detail" />
                                            </button>
                                            @auth
                                                <button type="button" @click="openEdit(@js($detailPayload))"
                                                        title="Edit Kunjungan" aria-label="Edit Kunjungan"
                                                        class="w-8 h-8 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 inline-flex items-center justify-center transition cursor-pointer">
                                                    <x-action-icon name="edit" />
                                                </button>
                                                <form action="{{ route('buku-tamu.destroy', $gb) }}" method="POST" class="inline"
                                                      data-confirm="Hapus catatan buku tamu atas nama {{ $gb->guest_name }} beserta seluruh fotonya di Telegram?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" title="Hapus Kunjungan" aria-label="Hapus Kunjungan"
                                                            class="w-8 h-8 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white inline-flex items-center justify-center transition cursor-pointer">
                                                        <x-action-icon name="delete" />
                                                    </button>
                                                </form>
                                            @endauth
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-10 text-center text-slate-400">
                                        Belum ada data kunjungan tercatat. Klik tombol <strong>+ Isi Buku Tamu</strong> di atas untuk mencatat kunjungan baru.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if(method_exists($guestBooks, 'links'))
                    <div class="px-5 py-3 border-t border-slate-100">
                        {{ $guestBooks->links('vendor.pagination.simkopdes') }}
                    </div>
                @endif
            </section>
        </div>
    </main>

    <!-- Footer Minimalis -->
    <footer class="border-t border-slate-200/70 bg-white/60 backdrop-blur-xs py-3.5 px-4">
        <div class="max-w-5xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-1 text-[11px] text-slate-500 text-center">
            <span>&copy; {{ date('Y') }} KDKMP Desa Lawatan &mdash; Sistem Monitoring Internal &amp; Kepatuhan Perlindungan Data</span>
            <span class="font-mono font-semibold text-[#0F4C5C]">v{{ $appVersion }}</span>
        </div>
    </footer>

    <!-- MODAL 1: Form "+ Isi Buku Tamu" (Publik Tanpa Login + Kompresi Canvas + Honeypot) -->
    <div x-show="createOpen" x-cloak @keydown.escape.window="createOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/65 backdrop-blur-xs">
        <div @click.outside="createOpen = false"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                <div>
                    <h3 class="text-base font-extrabold text-[#0F4C5C]">Isi Buku Tamu &amp; Dokumentasi</h3>
                    <p class="text-[11px] text-slate-500">Catat kedatangan Anda. Foto dokumentasi otomatis dikompresi (&le; 1 MB) ke Telegram Cloud.</p>
                </div>
                <button type="button" @click="createOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-200 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>

            <form action="{{ route('buku-tamu.store') }}" method="POST" enctype="multipart/form-data"
                  @submit="submitting = true"
                  class="p-5 overflow-y-auto space-y-4 text-xs">
                @csrf
                <!-- Honeypot tersembunyi anti-spam bot -->
                <div class="hidden" aria-hidden="true">
                    <label>Jangan isi kolom ini</label>
                    <input type="text" name="website_hp" tabindex="-1" autocomplete="off" value="">
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tanggal Kunjungan</label>
                        <input type="date" name="visit_date" value="{{ old('visit_date', $nowWib->toDateString()) }}"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Jam Kedatangan (WIB)</label>
                        <input type="time" name="visit_time" value="{{ old('visit_time', $nowWib->format('H:i')) }}"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama Lengkap Tamu <span class="text-rose-500">*</span></label>
                        <input type="text" name="guest_name" value="{{ old('guest_name') }}" required placeholder="Nama lengkap..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        @error('guest_name') <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Jabatan / Posisi</label>
                        <input type="text" name="position" value="{{ old('position') }}" placeholder="Contoh: Babinsa / PIC Lapangan"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>

                    <div class="sm:col-span-2 space-y-2">
                        <label class="block font-bold text-slate-700">Asal Instansi / Lembaga / Perusahaan</label>
                        <input type="text" name="institution" x-model="institutionInput" placeholder="Pilih saran di bawah atau ketik instansi..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($institutions as $inst)
                                <button type="button" @click="institutionInput = @js($inst)"
                                        :class="institutionInput === @js($inst) ? 'bg-[#0F4C5C] text-white border-[#0F4C5C]' : 'bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200'"
                                        class="px-2.5 py-1 rounded-full border text-[11px] font-semibold transition cursor-pointer">
                                    {{ $inst }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" placeholder="08..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Diterima Oleh (Petugas KDKMP)</label>
                        <input type="text" name="host_received_by" value="{{ old('host_received_by') }}" placeholder="Nama petugas penerima..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Maksud &amp; Tujuan Kunjungan <span class="text-rose-500">*</span></label>
                        <textarea name="purpose" rows="2" required placeholder="Tuliskan maksud dan tujuan kunjungan..."
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">{{ old('purpose') }}</textarea>
                        @error('purpose') <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Catatan Tindak Lanjut <span class="font-normal text-slate-400">(Opsional)</span></label>
                        <textarea name="notes" rows="2" placeholder="Hasil koordinasi / catatan tambahan..."
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">{{ old('notes') }}</textarea>
                    </div>

                    <!-- Unggah Foto Dokumentasi (Canvas Max 1600px, Maks 5 Foto) -->
                    <div class="sm:col-span-2 p-3.5 rounded-2xl bg-slate-50 border border-dashed border-slate-300 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <div class="font-bold text-slate-700">Foto Dokumentasi Kunjungan (Opsional, Maks. 5 Foto)</div>
                                <div class="text-[11px] text-slate-500">Dikompresi otomatis (maks 1600px, &le; 1 MB/foto) dan disimpan aman ke Telegram Cloud.</div>
                            </div>
                            <label class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-[#0F4C5C] font-bold text-[11px] cursor-pointer flex-shrink-0">
                                + Pilih Foto
                                <input type="file" accept="image/*" multiple class="hidden" @change="handlePhotoSelect($event)">
                            </label>
                        </div>

                        <div x-show="compressingPhotos" x-cloak class="text-[11px] text-[#0F4C5C] font-semibold">Mengompresi foto di browser...</div>

                        <div x-show="previewPhotos.length > 0" x-cloak class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                            <template x-for="(p, i) in previewPhotos" :key="'gbp-' + i">
                                <div class="relative rounded-xl overflow-hidden border border-slate-200 bg-white aspect-square">
                                    <img :src="p.dataUrl" alt="Preview" class="w-full h-full object-cover">
                                    <button type="button" @click="removePhoto(i)"
                                            class="absolute top-1 right-1 w-5 h-5 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center cursor-pointer">
                                        &times;
                                    </button>
                                    <input type="hidden" name="canvas_photos[]" :value="p.dataUrl">
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="createOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-600 font-bold cursor-pointer">Batal</button>
                    <button type="submit" :disabled="submitting || compressingPhotos"
                            class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-[#15803d] disabled:opacity-50 text-white font-extrabold cursor-pointer">
                        <span x-show="!submitting">Simpan Buku Tamu</span>
                        <span x-show="submitting" x-cloak>Menyimpan...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: Detail Kunjungan & Galeri Foto -->
    <div x-show="detailOpen" x-cloak @keydown.escape.window="detailOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/65 backdrop-blur-xs">
        <div @click.outside="detailOpen = false"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <div>
                    <h3 class="text-base font-extrabold text-[#0F4C5C]">Detail Kunjungan Tamu</h3>
                    <p class="text-[11px] text-slate-500 font-mono" x-text="(detailItem.visit_date_fmt || '-') + ' • ' + (detailItem.visit_time || '-') + ' WIB'"></p>
                </div>
                <button type="button" @click="detailOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>
            <div class="p-5 space-y-4 text-xs">
                <div class="grid sm:grid-cols-2 gap-3">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Nama Tamu &amp; Jabatan</div>
                        <div class="font-extrabold text-slate-800 mt-0.5" x-text="detailItem.guest_name || '-'"></div>
                        <div class="text-slate-500 mt-0.5" x-text="detailItem.position || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Instansi &amp; Kontak</div>
                        <div class="font-bold text-[#0F4C5C] mt-0.5" x-text="detailItem.institution || '-'"></div>
                        <div class="text-slate-500 mt-0.5 font-mono" x-text="detailItem.phone || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 sm:col-span-2">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Maksud &amp; Tujuan Kunjungan</div>
                        <div class="text-slate-800 mt-1 whitespace-pre-line leading-relaxed" x-text="detailItem.purpose || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Diterima Oleh</div>
                        <div class="font-bold text-slate-800 mt-0.5" x-text="detailItem.host_received_by || '-'"></div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Catatan Tindak Lanjut</div>
                        <div class="text-slate-700 mt-0.5 whitespace-pre-line" x-text="detailItem.notes || '-'"></div>
                    </div>
                </div>

                <div>
                    <div class="text-[10px] font-bold uppercase text-slate-400 mb-2">Dokumentasi Foto Kunjungan</div>
                    <template x-if="(detailItem.photos || []).length > 0">
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                            <template x-for="(ph, idx) in (detailItem.photos || [])" :key="'gbd-' + idx">
                                <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-100 aspect-[4/3] cursor-zoom-in"
                                     @click="window.openLightbox(ph.url, (detailItem.guest_name || 'Foto') + ' #' + (idx + 1))">
                                    <img :src="ph.url" alt="Dokumentasi Buku Tamu" class="w-full h-full object-cover">
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="(detailItem.photos || []).length === 0">
                        <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center text-slate-400">
                            Tidak ada foto dokumentasi pada kunjungan ini.
                        </div>
                    </template>
                </div>

                <div class="pt-2 border-t border-slate-100 flex justify-end">
                    <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl bg-[#0F4C5C] text-white font-bold cursor-pointer">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    @auth
        <!-- MODAL 3: Edit Data Tamu -->
        <div x-show="editOpen" x-cloak @keydown.escape.window="editOpen = false"
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/65 backdrop-blur-xs">
            <div @click.outside="editOpen = false"
                 class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-xl max-h-[90vh] overflow-y-auto">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                    <h3 class="text-base font-extrabold text-[#0F4C5C]">Edit Data Buku Tamu</h3>
                    <button type="button" @click="editOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
                </div>
                <form :action="editItem.update_url || '#'" method="POST" class="p-5 space-y-3 text-xs">
                    @csrf
                    @method('PUT')
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold mb-1">Tanggal</label>
                            <input type="date" name="visit_date" x-model="editItem.visit_date" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Jam (WIB)</label>
                            <input type="time" name="visit_time" x-model="editItem.visit_time" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Nama Lengkap *</label>
                            <input type="text" name="guest_name" x-model="editItem.guest_name" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Jabatan</label>
                            <input type="text" name="position" x-model="editItem.raw_position" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">Instansi</label>
                            <input type="text" name="institution" x-model="editItem.raw_institution" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold mb-1">No. HP / WA</label>
                            <input type="text" name="phone" x-model="editItem.raw_phone" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold mb-1">Diterima Oleh</label>
                            <input type="text" name="host_received_by" x-model="editItem.raw_host" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold mb-1">Tujuan Kunjungan *</label>
                            <textarea name="purpose" x-model="editItem.purpose" rows="2" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold mb-1">Catatan</label>
                            <textarea name="notes" x-model="editItem.raw_notes" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                        </div>
                    </div>
                    <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" @click="editOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-600 cursor-pointer">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-[#0F4C5C] text-white font-bold cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    @endauth

    <script>
    function guestBookHomeManager(cfg) {
        return {
            createOpen: !!cfg.openCreateOnError,
            detailOpen: false,
            detailItem: {},
            editOpen: false,
            editItem: {},
            institutionInput: cfg.oldInstitution || '',
            previewPhotos: [],
            compressingPhotos: false,
            submitting: false,

            openDetail(payload) {
                this.detailItem = payload || {};
                this.detailOpen = true;
            },
            openEdit(payload) {
                this.editItem = Object.assign({}, payload || {});
                this.editOpen = true;
            },
            removePhoto(index) {
                this.previewPhotos.splice(index, 1);
            },
            async handlePhotoSelect(event) {
                const files = Array.from(event.target.files || []);
                if (!files.length) return;
                const availableSlots = 5 - this.previewPhotos.length;
                if (availableSlots <= 0) {
                    window.showToast && window.showToast('warning', 'Maksimal 5 foto dokumentasi.');
                    event.target.value = '';
                    return;
                }
                const picked = files.slice(0, availableSlots);
                if (files.length > availableSlots) {
                    window.showToast && window.showToast('warning', 'Hanya 5 foto pertama yang dapat dilampirkan.');
                }
                this.compressingPhotos = true;
                for (const file of picked) {
                    try {
                        const dataUrl = await this.compressWithCanvas(file, 1600, 0.82);
                        this.previewPhotos.push({ dataUrl, name: file.name });
                    } catch (e) {}
                }
                this.compressingPhotos = false;
                event.target.value = '';
            },
            compressWithCanvas(file, maxWidth, quality) {
                return new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onerror = reject;
                    reader.onload = (e) => {
                        const img = new Image();
                        img.onerror = reject;
                        img.onload = () => {
                            let w = img.width;
                            let h = img.height;
                            if (w > maxWidth && w > 0) {
                                h = Math.round((h / w) * maxWidth);
                                w = maxWidth;
                            }
                            const canvas = document.createElement('canvas');
                            canvas.width = w;
                            canvas.height = h;
                            const ctx = canvas.getContext('2d');
                            ctx.drawImage(img, 0, 0, w, h);
                            resolve(canvas.toDataURL('image/jpeg', quality));
                        };
                        img.src = e.target.result;
                    };
                    reader.readAsDataURL(file);
                });
            }
        };
    }
    </script>
</body>
</html>

@php
    $appName = kdkmp_setting('app_name', 'KDKMP Monitoring');
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $logoUrl = kdkmp_logo('logo_utama');
    $appVersion = kdkmp_setting('app_version', config('app.version', '1.0.0'));
    $fontConfig = \App\Services\DynamicConfigService::resolveFontConfig(kdkmp_setting('google_font', 'Plus Jakarta Sans'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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
<body class="simkop-bg-pattern text-slate-800 font-sans antialiased min-h-screen flex flex-col justify-between">

    <!-- Main Center Workspace -->
    <main class="flex-1 flex items-center justify-center px-4 py-10 sm:py-14">
        <div class="w-full max-w-4xl mx-auto space-y-8">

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
                <!-- 1. Status Sistem & Zona Waktu -->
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

                <!-- 2. Akses Cepat Kasir & Penjualan -->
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

                <!-- 3. Akses Cepat Gudang & STB -->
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
        </div>
    </main>

    <!-- Footer Minimalis -->
    <footer class="border-t border-slate-200/70 bg-white/60 backdrop-blur-xs py-3.5 px-4">
        <div class="max-w-4xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-1 text-[11px] text-slate-500 text-center">
            <span>&copy; {{ date('Y') }} KDKMP Desa Lawatan &mdash; Sistem Monitoring Internal &amp; Kepatuhan Perlindungan Data</span>
            <span class="font-mono font-semibold text-[#0F4C5C]">v{{ $appVersion }}</span>
        </div>
    </footer>

</body>
</html>

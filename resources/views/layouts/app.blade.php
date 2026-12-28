@php
    $fontConfig = \App\Services\DynamicConfigService::resolveFontConfig(kdkmp_setting('google_font', 'Plus Jakarta Sans'));
    $font = $fontConfig['name'];
    $fontUrl = $fontConfig['google_url'];
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $appName = kdkmp_setting('app_name', 'KDKMP Monitoring');
    $logoUrl = kdkmp_logo('logo_utama');
    $user = auth()->user();
    $portalEnabled = kdkmp_setting('enable_public_portal', '0') === '1';
    $portalUnreadFeedback = 0;
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('portal_feedbacks')) {
            $portalUnreadFeedback = \App\Models\PortalFeedback::where('is_read', false)->count();
        }
    } catch (\Throwable) {}
    $portalMenuOpen = request()->is('portal*');
    $panduanMenuOpen = request()->is('panduan*');
    $portalSubMenus = [
        ['label' => 'Banner Beranda', 'route' => 'portal.banners.index', 'pattern' => 'portal/banner*'],
        ['label' => 'Artikel Publik', 'route' => 'portal.articles.index', 'pattern' => 'portal/artikel*'],
        ['label' => 'Infografis & Promo', 'route' => 'portal.infographics.index', 'pattern' => 'portal/infografis*'],
        ['label' => 'Pusat Unduhan', 'route' => 'portal.downloads.index', 'pattern' => 'portal/unduhan*'],
        ['label' => 'Testimoni Warga & Mitra', 'route' => 'portal.testimonials.index', 'pattern' => 'portal/testimoni*'],
        ['label' => 'Profil, Tentang & Struktur', 'route' => 'portal.about.index', 'pattern' => 'portal/tentang-struktur*'],
        ['label' => 'Kelola FAQ', 'route' => 'portal.faqs.index', 'pattern' => 'portal/faq*'],
        ['label' => 'Kritik & Saran Masuk', 'route' => 'portal.feedbacks.index', 'pattern' => 'portal/kritik-saran*', 'badge' => $portalUnreadFeedback],
    ];

    $navItems = [
        ['key' => 'dashboard', 'label' => 'Beranda', 'route' => 'dashboard', 'pattern' => 'dashboard*', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
        ['key' => 'absensi', 'label' => 'Absensi GPS', 'route' => 'absensi.index', 'pattern' => 'absensi*', 'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z'],
        ['key' => 'absensi', 'label' => 'Papan Kehadiran', 'route' => 'absensi.board', 'pattern' => 'papan-kehadiran*', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'],
        ['key' => 'sdm', 'label' => 'Kepegawaian / SDM', 'route' => 'sdm.index', 'pattern' => 'sdm*', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
        ['key' => 'master', 'label' => 'Master Data', 'route' => 'master.index', 'pattern' => 'master*', 'icon' => 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4'],
        ['key' => 'stb', 'label' => 'Penerimaan / STB', 'route' => 'stb.index', 'pattern' => 'stb*', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
        ['key' => 'qc_gudang', 'label' => 'QC, Stok & Gas', 'route' => 'qc.index', 'pattern' => 'qc-gudang*', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
        ...(kdkmp_setting('enable_rack_module', '1') === '1' ? [
            ['key' => 'rak', 'label' => 'Manajemen Rak', 'route' => 'rak.index', 'pattern' => 'rak', 'icon' => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'],
            ['key' => 'rak', 'label' => 'Display & SO Rak', 'route' => 'rak.display.index', 'pattern' => 'rak/display*', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'],
        ] : []),
        ['key' => 'riwayat_barang', 'label' => 'Riwayat Keluar Masuk', 'route' => 'riwayat-barang.index', 'pattern' => 'riwayat-barang*', 'icon' => 'M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4'],
        ['key' => 'penjualan', 'label' => 'Penjualan & Agrinas', 'route' => 'penjualan.index', 'pattern' => 'penjualan*', 'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
        ['key' => 'penjualan', 'any_can_keys' => ['penjualan', 'master'], 'label' => 'Cek Kuota Subsidi', 'route' => 'cek-subsidi.index', 'pattern' => 'cek-subsidi*', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
        ['key' => 'operasional', 'label' => 'Operasional & Mitra', 'route' => 'operasional.index', 'pattern' => 'operasional*', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['key' => 'sarpras', 'label' => 'SARPRAS & Utilitas', 'route' => 'sarpras.index', 'pattern' => 'sarpras*', 'icon' => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10'],
        ['key' => 'umkm', 'label' => 'Data UMKM Desa', 'route' => 'umkm.index', 'pattern' => 'umkm*', 'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
        ['key' => 'kalender', 'label' => 'Kalender Agenda', 'route' => 'kalender.index', 'pattern' => 'kalender*', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
        ['key' => 'dokumen', 'label' => 'Arsip Dokumen', 'route' => 'dokumen.index', 'pattern' => 'dokumen*', 'icon' => 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
        ['key' => 'catatan_akun', 'label' => 'Catatan & Akun', 'route' => 'catatan-akun.index', 'pattern' => 'catatan-akun*', 'icon' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
        ['key' => 'surat', 'label' => 'Surat Masuk & Keluar', 'route' => 'surat.index', 'pattern' => 'surat*', 'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
        ['key' => 'kop_surat', 'label' => 'Kop Surat Otomatis', 'route' => 'kop-surat.index', 'pattern' => 'kop-surat*', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
        ['key' => 'laporan', 'label' => 'Laporan & SHU', 'route' => 'laporan.index', 'pattern' => 'laporan*', 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
        ['key' => 'laporan_eksternal', 'label' => 'Laporan Eksternal', 'route' => 'laporan-eksternal.index', 'pattern' => 'laporan-eksternal*', 'icon' => 'M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14'],
        ['key' => 'analisis_tiktok', 'label' => 'Analisis TikTok', 'route' => 'analisis-tiktok.index', 'pattern' => 'analisis-tiktok*', 'icon' => 'M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z'],
        ['key' => 'log_aktivitas', 'label' => 'Log Aktivitas User', 'route' => 'log-aktivitas.index', 'pattern' => 'log-aktivitas*', 'manager_only' => true, 'icon' => 'M9 12h6m-6 4h6m-7 5h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z'],
        ['key' => 'pengaturan', 'label' => 'Master Pengaturan', 'route' => 'pengaturan.index', 'pattern' => 'pengaturan*', 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z'],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-base" content="{{ url('/') }}">
    <title>@yield('title', 'Beranda') - {{ $appName }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @if($fontConfig['is_google'] && $fontUrl)
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="{{ $fontUrl }}" rel="stylesheet">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>:root { --kdkmp-font: {!! $fontConfig['stack'] !!}; }</style>
    <script>
        try {
            if (localStorage.getItem('kdkmp_sidebar_hidden') === '1') {
                document.documentElement.classList.add('kdkmp-sidebar-hidden');
            }
        } catch (e) {}
    </script>
    @stack('styles')
</head>
<body class="bg-[#F4F7F6] text-slate-800 font-sans antialiased min-h-screen"
    :class="{ 'overflow-hidden lg:overflow-auto': sidebarOpen }"
    @keydown.escape.window="sidebarOpen = false; onlineOpen = false; userMenuOpen = false;"
    x-data="{
        sidebarOpen: false,
        sidebarHidden: (() => {
            try { return localStorage.getItem('kdkmp_sidebar_hidden') === '1'; }
            catch (e) { return false; }
        })(),
        onlineOpen: false,
        userMenuOpen: false,
        onlineCount: 1,
        sessions: [],
        toggleSidebar() {
            if (window.innerWidth >= 1024) {
                this.sidebarHidden = !this.sidebarHidden;
                document.documentElement.classList.toggle('kdkmp-sidebar-hidden', this.sidebarHidden);
                try {
                    localStorage.setItem('kdkmp_sidebar_hidden', this.sidebarHidden ? '1' : '0');
                } catch (e) {}
                this.$nextTick(() => window.dispatchEvent(new Event('resize')));
            } else {
                this.sidebarOpen = !this.sidebarOpen;
            }
        },
        async pingSession() {
            try {
                const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
                let netType = 'Unknown';
                if (conn && conn.type) {
                    netType = (conn.type === 'wifi' || conn.type === 'ethernet') ? 'WiFi' : 'Seluler';
                } else if (conn && conn.effectiveType) {
                    netType = conn.effectiveType === '4g' ? 'WiFi / 4G' : 'Seluler';
                }
                const res = await fetch('{{ route('session.heartbeat') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        current_url: window.location.href,
                        page_title: document.title.split(' - ')[0] || 'Beranda',
                        network_type: netType
                    })
                });
                if (res.status === 401) {
                    window.location.href = '{{ route('login') }}';
                    return;
                }
                if (res.ok) {
                    const json = await res.json();
                    this.onlineCount = json.online_count || 1;
                    this.sessions = json.sessions || [];
                }
            } catch (e) {}
        },
        init() {
            this.pingSession();
            setInterval(() => this.pingSession(), 30000);
        }
    }"
>
    <x-toast />
    <x-confirm-modal />
    <x-image-lightbox />
    @if(kdkmp_ai_enabled())
        @include('components.ai-ktp-kk-scanner')
    @endif

    <!-- Top Header -->
    <header class="sticky top-0 z-30 bg-[#F4F7F6]/90 backdrop-blur-md border-b border-slate-200/70">
        <div :class="sidebarHidden ? 'lg:max-w-[1800px]' : ''" class="kdkmp-header-wrap max-w-[1600px] mx-auto px-3 sm:px-5 lg:px-6 h-14 sm:h-16 flex items-center justify-between gap-2 sm:gap-4 transition-all duration-200">
            <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                <button
                    type="button"
                    @click="toggleSidebar()"
                    :title="sidebarHidden ? 'Tampilkan Sidebar' : 'Sembunyikan / Buka Sidebar'"
                    aria-label="Toggle Sidebar"
                    class="p-2 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-[#134E5E] hover:text-[#134E5E] transition cursor-pointer shrink-0"
                >
                    <svg class="w-5 h-5 lg:hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    <svg x-show="!sidebarHidden" class="w-5 h-5 hidden lg:block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h16"/></svg>
                    <svg x-show="sidebarHidden" x-cloak class="w-5 h-5 hidden lg:block text-[#134E5E]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>

                <a href="{{ route('dashboard') }}" class="flex items-center gap-2 sm:gap-2.5 min-w-0">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="Logo" class="h-8 w-8 sm:h-9 sm:w-9 rounded-xl object-contain bg-white p-1 border border-slate-200 shadow-2xs shrink-0">
                    @else
                        <div class="h-8 w-8 sm:h-9 sm:w-9 rounded-xl bg-gradient-to-br from-[#134E5E] to-[#16A34A] text-white font-extrabold text-xs sm:text-sm flex items-center justify-center shadow-xs shrink-0">
                            KD
                        </div>
                    @endif
                    <div class="leading-tight min-w-0">
                        <div class="font-extrabold text-[#134E5E] text-sm sm:text-base tracking-tight truncate max-w-[140px] sm:max-w-[260px] md:max-w-none">{{ $appName }}</div>
                        <div class="text-[11px] text-slate-500 font-medium hidden sm:block truncate">{{ $geraiName }}</div>
                    </div>
                </a>
            </div>

            <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
                <!-- Online Badge -->
                <div class="relative">
                    <button
                        type="button"
                        @click="onlineOpen = !onlineOpen"
                        class="inline-flex items-center gap-1.5 sm:gap-2 px-2.5 sm:px-3 py-1.5 rounded-full bg-white border border-slate-200 shadow-2xs hover:border-emerald-300 text-xs font-semibold text-slate-700 transition cursor-pointer"
                    >
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span class="hidden sm:inline">Online</span>
                        <span class="px-1.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold" x-text="onlineCount"></span>
                    </button>

                    <div
                        x-show="onlineOpen"
                        x-cloak
                        @click.outside="onlineOpen = false"
                        class="fixed inset-x-3 top-16 w-auto max-w-none z-50 sm:absolute sm:inset-x-auto sm:right-0 sm:left-auto sm:top-full sm:mt-2 sm:w-96 bg-white rounded-2xl shadow-xl border border-slate-200 p-4"
                    >
                        <div class="flex items-center justify-between pb-2.5 border-b border-slate-100">
                            <h4 class="text-sm font-bold text-slate-800">Pengguna Aktif Online</h4>
                            <span class="text-[11px] text-emerald-600 font-semibold">Real-time</span>
                        </div>
                        <div class="mt-2.5 max-h-[70vh] overflow-y-auto space-y-2.5 pr-0.5">
                            <template x-for="s in sessions" :key="s.session_id">
                                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-xs space-y-1.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-bold text-slate-900 truncate" x-text="s.user_name"></span>
                                                <span class="px-1.5 py-0.5 rounded bg-[#134E5E]/10 text-[#134E5E] text-[10px] font-semibold" x-text="s.jabatan"></span>
                                            </div>
                                            <div class="flex items-center gap-1.5 mt-0.5 text-[11px] text-emerald-700 font-semibold">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                <span>Online • <span class="text-slate-500 font-normal" x-text="s.last_seen || 'Baru saja'"></span></span>
                                            </div>
                                        </div>
                                        @if($user?->isManager())
                                            <form x-show="!s.is_current" :action="window.appUrl(`/session/${s.id}/force-logout`)" method="POST" data-confirm="Putus paksa sesi perangkat ini?">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 rounded-lg bg-rose-100 hover:bg-rose-600 text-rose-700 hover:text-white text-[10px] font-semibold transition shrink-0">
                                                    Force Logout
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                    <div class="text-slate-600 text-[11px]">Halaman: <strong class="text-slate-800" x-text="s.page_title"></strong></div>
                                    <div class="pt-1 border-t border-slate-200/70 space-y-0.5 text-[11px] text-slate-600">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-slate-400">IP:</span>
                                            <span class="font-mono font-semibold text-slate-800" x-text="s.ip_address || '-'"></span>
                                        </div>
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="text-slate-400 shrink-0">ISP:</span>
                                            <span class="font-semibold text-sky-700 text-right break-words" x-text="s.isp_name || s.network_type || '-'"></span>
                                        </div>
                                        <div class="text-[10px] text-slate-400 truncate" x-text="s.device"></div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- User Profile Dropdown -->
                <div class="relative">
                    <button
                        type="button"
                        @click="userMenuOpen = !userMenuOpen"
                        class="inline-flex items-center gap-1.5 sm:gap-2.5 pl-1.5 pr-2 sm:pl-2.5 sm:pr-3 py-1 sm:py-1.5 rounded-full bg-white border border-slate-200 shadow-2xs hover:bg-slate-50 transition cursor-pointer"
                    >
                        <div class="w-7 h-7 rounded-full bg-[#134E5E] text-white text-xs font-bold flex items-center justify-center overflow-hidden shrink-0">
                            @if($user?->avatar_url)
                                <img src="{{ $user->avatar_url }}" alt="{{ $user->name }}" class="w-full h-full object-cover">
                            @else
                                {{ $user?->initials ?? 'U' }}
                            @endif
                        </div>
                        <div class="text-left hidden md:block leading-tight">
                            <div class="text-xs font-bold text-slate-800 max-w-[140px] truncate">{{ $user->name ?? '' }}</div>
                            <div class="text-[10px] text-slate-500">{{ $user->role_jabatan ?? '' }}</div>
                        </div>
                        <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>

                    <div
                        x-show="userMenuOpen"
                        x-cloak
                        @click.outside="userMenuOpen = false"
                        class="absolute right-0 mt-2 w-60 max-w-[calc(100vw-1.5rem)] bg-white rounded-2xl shadow-xl border border-slate-200 py-2 z-50 text-sm"
                    >
                        <div class="px-4 py-2.5 border-b border-slate-100 flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-full bg-[#134E5E] text-white text-sm font-bold flex items-center justify-center overflow-hidden shrink-0">
                                @if($user?->avatar_url)
                                    <img src="{{ $user->avatar_url }}" alt="{{ $user->name }}" class="w-full h-full object-cover">
                                @else
                                    {{ $user?->initials ?? 'U' }}
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="font-bold text-slate-800 truncate">{{ $user->name }}</div>
                                <div class="text-xs text-slate-500 truncate">{{ $user->email }}</div>
                            </div>
                        </div>
                        <a href="{{ route('profil.index') }}" class="block px-4 py-2 text-xs font-semibold text-[#134E5E] hover:bg-teal-50/70">Profil Saya</a>
                        <a href="{{ route('absensi.index') }}" class="block px-4 py-2 text-xs text-slate-700 hover:bg-slate-50">Absensi Hari Ini</a>
                        @if(kdkmp_can('pengaturan'))
                            <a href="{{ route('pengaturan.index') }}" class="block px-4 py-2 text-xs text-slate-700 hover:bg-slate-50">Pengaturan Sistem</a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-100 mt-1 pt-1">
                            @csrf
                            <button type="submit" class="w-full text-left px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50">
                                Keluar / Logout
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <div :class="sidebarHidden ? 'lg:gap-0 lg:max-w-[1800px]' : 'lg:gap-6'" class="kdkmp-main-wrap max-w-[1600px] mx-auto px-3 sm:px-5 lg:px-6 py-3.5 sm:py-5 flex gap-0 lg:gap-6 items-start transition-all duration-200">
        <!-- Mobile & Tablet Sidebar Backdrop -->
        <div
            x-show="sidebarOpen"
            x-cloak
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-slate-900/45 backdrop-blur-xs lg:hidden"
        ></div>

        <!-- Floating Rounded Sidebar (HP/Tablet Drawer + Desktop Collapsible) -->
        <aside
            :class="{
                'translate-x-0': sidebarOpen,
                '-translate-x-[120%] lg:translate-x-0': !sidebarOpen,
                'lg:hidden': sidebarHidden
            }"
            class="kdkmp-sidebar-shell fixed inset-y-3 left-3 lg:inset-y-auto lg:sticky lg:top-20 lg:left-auto z-50 lg:z-20 w-[min(17.5rem,calc(100vw-1.5rem))] lg:w-64 flex-shrink-0 transition-transform duration-200 ease-out"
        >
            <div id="kdkmp-admin-sidebar-scroll" class="bg-gradient-to-b from-[#134E5E] to-[#0F3D4C] text-white rounded-2xl shadow-xl lg:shadow-lg p-3 max-h-[calc(100dvh-1.5rem)] lg:max-h-[calc(100vh-6rem)] overflow-y-auto">
                <div class="px-2.5 pb-2.5 mb-2 border-b border-white/15 flex items-center justify-between gap-2">
                    <span class="font-bold text-xs sm:text-sm tracking-wide">Menu Navigasi</span>
                    <button type="button" @click="sidebarOpen = false" class="lg:hidden text-white/80 hover:text-white px-1.5 py-0.5 rounded-lg hover:bg-white/10 cursor-pointer" aria-label="Tutup Menu">✕</button>
                    <button type="button" @click="toggleSidebar()" class="hidden lg:inline-flex items-center gap-1 text-[11px] font-semibold text-white/75 hover:text-white px-2 py-1 rounded-lg hover:bg-white/10 transition cursor-pointer" title="Sembunyikan Sidebar agar tampilan lebih luas">
                        <span>Sembunyikan</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                    </button>
                </div>

                <nav class="space-y-1">
                    @foreach($navItems as $item)
                        @php
                            $canSeeNav = !empty($item['always_visible'])
                                ? true
                                : (!empty($item['manager_only'])
                                    ? ($user?->isManager() ?? false)
                                    : (!empty($item['any_can_keys'])
                                        ? ($user?->isManager() || collect($item['any_can_keys'])->contains(fn ($mk) => kdkmp_can($mk, 'can_view')))
                                        : kdkmp_can($item['key'], 'can_view')));
                        @endphp
                        @if($canSeeNav)
                            @php $active = request()->is($item['pattern']); @endphp
                            <a
                                href="{{ route($item['route']) }}"
                                @if($active) aria-current="page" data-sidebar-active="1" @endif
                                @click="if (window.innerWidth < 1024) sidebarOpen = false"
                                class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-[13px] font-medium transition {{ $active ? 'bg-white text-[#134E5E] font-bold shadow-sm' : 'text-white/90 hover:bg-white/10 hover:text-white' }}"
                            >
                                <svg class="w-4 h-4 flex-shrink-0 {{ $active ? 'text-[#16A34A]' : 'text-white/80' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
                                </svg>
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        @endif
                    @endforeach

                    @if($user?->isManager() || kdkmp_can('portal', 'can_view'))
                        <div x-data="{ open: {{ $portalMenuOpen ? 'true' : 'false' }} }" class="pt-0.5">
                            <button
                                type="button"
                                @click="open = !open"
                                class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl text-[13px] font-medium transition cursor-pointer {{ $portalMenuOpen ? 'bg-white/15 text-white font-bold' : 'text-white/90 hover:bg-white/10 hover:text-white' }}"
                            >
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <svg class="w-4 h-4 flex-shrink-0 {{ $portalMenuOpen ? 'text-emerald-300' : 'text-white/80' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>
                                    </svg>
                                    <span class="truncate">🌐 Portal &amp; Beranda</span>
                                </span>
                                <span class="flex items-center gap-1.5 shrink-0">
                                    @if(!$portalEnabled)
                                        <span class="px-1.5 py-0.5 rounded bg-rose-500/80 text-white text-[9px] font-extrabold tracking-wide">NONAKTIF</span>
                                    @endif
                                    @if($portalUnreadFeedback > 0)
                                        <span class="px-1.5 py-0.5 rounded-full bg-amber-400 text-slate-900 text-[9px] font-extrabold">{{ $portalUnreadFeedback }}</span>
                                    @endif
                                    <svg class="w-3.5 h-3.5 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </span>
                            </button>

                            <div x-show="open" @unless($portalMenuOpen) x-cloak @endunless class="mt-1 ml-3 pl-2.5 border-l border-white/20 space-y-0.5">
                                @foreach($portalSubMenus as $sub)
                                    @php $subActive = request()->is($sub['pattern']); @endphp
                                    <a
                                        href="{{ route($sub['route']) }}"
                                        @if($subActive) aria-current="page" data-sidebar-active="1" @endif
                                        @click="if (window.innerWidth < 1024) sidebarOpen = false"
                                        class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $subActive ? 'bg-white text-[#134E5E] font-bold shadow-xs' : 'text-white/85 hover:bg-white/10 hover:text-white' }}"
                                    >
                                        <span class="truncate">{{ $sub['label'] }}</span>
                                        @if(!empty($sub['badge']) && $sub['badge'] > 0)
                                            <span class="px-1.5 py-0.2 rounded-full bg-amber-400 text-slate-900 text-[9px] font-extrabold shrink-0">{{ $sub['badge'] }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($user?->isManager())
                        <div x-data="{ open: {{ $panduanMenuOpen ? 'true' : 'false' }} }" class="pt-0.5">
                            <button
                                type="button"
                                @click="open = !open"
                                class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl text-[13px] font-medium transition cursor-pointer {{ $panduanMenuOpen ? 'bg-white/15 text-white font-bold' : 'text-white/90 hover:bg-white/10 hover:text-white' }}"
                            >
                                <span class="flex items-center gap-3 min-w-0">
                                    <svg class="w-4 h-4 flex-shrink-0 {{ $panduanMenuOpen ? 'text-emerald-300' : 'text-white/80' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                                    </svg>
                                    <span class="truncate">Panduan Penggunaan</span>
                                </span>
                                <svg class="w-3.5 h-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>

                            <div x-show="open" @unless($panduanMenuOpen) x-cloak @endunless class="mt-1 ml-3 pl-2.5 border-l border-white/20 space-y-0.5">
                                @php
                                    $sopActive = request()->routeIs('panduan.index', 'panduan.pdf');
                                    $geminiGuideActive = request()->routeIs('panduan.gemini');
                                @endphp
                                <a
                                    href="{{ route('panduan.index') }}"
                                    @if($sopActive) aria-current="page" data-sidebar-active="1" @endif
                                    @click="if (window.innerWidth < 1024) sidebarOpen = false"
                                    class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $sopActive ? 'bg-white text-[#134E5E] font-bold shadow-xs' : 'text-white/85 hover:bg-white/10 hover:text-white' }}"
                                >
                                    <span class="truncate">SOP &amp; Buku Panduan</span>
                                </a>
                                <a
                                    href="{{ route('panduan.gemini') }}"
                                    @if($geminiGuideActive) aria-current="page" data-sidebar-active="1" @endif
                                    @click="if (window.innerWidth < 1024) sidebarOpen = false"
                                    class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $geminiGuideActive ? 'bg-white text-[#134E5E] font-bold shadow-xs' : 'text-white/85 hover:bg-white/10 hover:text-white' }}"
                                >
                                    <span class="truncate">Panduan API Gemini AI (Gratis)</span>
                                </a>
                            </div>
                        </div>
                    @else
                        @php $active = request()->is('panduan*'); @endphp
                        <a
                            href="{{ route('panduan.index') }}"
                            @if($active) aria-current="page" data-sidebar-active="1" @endif
                            @click="if (window.innerWidth < 1024) sidebarOpen = false"
                            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-[13px] font-medium transition {{ $active ? 'bg-white text-[#134E5E] font-bold shadow-sm' : 'text-white/90 hover:bg-white/10 hover:text-white' }}"
                        >
                            <svg class="w-4 h-4 flex-shrink-0 {{ $active ? 'text-[#16A34A]' : 'text-white/80' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                            </svg>
                            <span class="truncate">Panduan Penggunaan</span>
                        </a>
                    @endif
                </nav>

                <div class="mt-4 pt-3 border-t border-white/15 px-2 text-[11px] text-white/65">
                    <div>Zona Waktu: <strong class="text-white/90">{{ kdkmp_tz_label() }}</strong></div>
                    <div class="mt-0.5 truncate">{{ $geraiName }}</div>
                </div>
            </div>
        </aside>
        <script>
            (function () {
                var sidebarEl = document.getElementById('kdkmp-admin-sidebar-scroll');
                if (!sidebarEl) return;
                var storageKey = 'kdkmp_admin_sidebar_scroll_top';

                function saveSidebarScroll() {
                    try {
                        sessionStorage.setItem(storageKey, String(Math.max(0, Math.round(sidebarEl.scrollTop))));
                    } catch (e) {}
                }

                function ensureActiveVisible() {
                    var activeEl = sidebarEl.querySelector('[data-sidebar-active="1"], [aria-current="page"]');
                    if (!activeEl) return;
                    var cRect = sidebarEl.getBoundingClientRect();
                    var aRect = activeEl.getBoundingClientRect();
                    if (cRect.height <= 0 || aRect.height <= 0) return;

                    var pad = 12;
                    if (aRect.top < cRect.top + pad) {
                        sidebarEl.scrollTop = Math.max(0, sidebarEl.scrollTop - (cRect.top + pad - aRect.top));
                    } else if (aRect.bottom > cRect.bottom - pad) {
                        sidebarEl.scrollTop += (aRect.bottom - (cRect.bottom - pad));
                    }
                }

                sidebarEl.style.scrollBehavior = 'auto';

                var hasSaved = false;
                try {
                    var savedRaw = sessionStorage.getItem(storageKey);
                    if (savedRaw !== null && !isNaN(Number(savedRaw))) {
                        sidebarEl.scrollTop = Math.max(0, Number(savedRaw));
                        hasSaved = true;
                    }
                } catch (e) {}

                // Pastikan menu aktif tetap nyaman terlihat bila di luar area pandang (mis. tautan langsung / halaman baru)
                ensureActiveVisible();
                if (!hasSaved) {
                    saveSidebarScroll();
                }

                requestAnimationFrame(function () {
                    sidebarEl.style.scrollBehavior = '';
                });

                sidebarEl.addEventListener('click', function (ev) {
                    var link = ev.target && ev.target.closest ? ev.target.closest('a') : null;
                    if (link) {
                        saveSidebarScroll();
                    }
                });
                sidebarEl.addEventListener('scroll', saveSidebarScroll, { passive: true });
                window.addEventListener('beforeunload', saveSidebarScroll);
                window.addEventListener('pagehide', saveSidebarScroll);
            })();
        </script>

        <!-- Page Content -->
        <main class="flex-1 min-w-0 space-y-5 pb-10">
            @hasSection('subtabs')
                @php
                    $subtabScope = request()->segment(1) ?: 'default';
                @endphp
                <div
                    x-data="{
                        canLeft: false,
                        canRight: false,
                        updateArrows() {
                            const el = this.$refs.scroller;
                            if (!el) return;
                            this.canLeft = el.scrollLeft > 4;
                            this.canRight = (el.scrollLeft + el.clientWidth) < (el.scrollWidth - 4);
                        },
                        nudge(dir) {
                            const el = this.$refs.scroller;
                            if (!el) return;
                            el.scrollBy({ left: dir * 220, behavior: 'smooth' });
                        }
                    }"
                    x-init="
                        $nextTick(() => updateArrows());
                        window.addEventListener('resize', () => updateArrows());
                    "
                    class="relative bg-white rounded-2xl border border-slate-200/70 shadow-2xs"
                >
                    <button
                        type="button"
                        x-show="canLeft"
                        x-cloak
                        @click="nudge(-1)"
                        aria-label="Geser tab ke kiri"
                        class="flex items-center justify-center absolute left-1 sm:left-1.5 top-1/2 -translate-y-1/2 z-10 w-6 h-6 sm:w-7 sm:h-7 rounded-full bg-white/95 border border-slate-200 shadow-sm text-slate-600 hover:text-[#134E5E] hover:border-[#134E5E] cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                    </button>

                    <div
                        id="kdkmp-subtabs-scroll"
                        x-ref="scroller"
                        data-subtabs-scroll
                        data-subtabs-scope="{{ $subtabScope }}"
                        @scroll.passive="updateArrows()"
                        @wheel="if ($event.deltaY !== 0 && $el.scrollWidth > $el.clientWidth) { $event.preventDefault(); $el.scrollLeft += $event.deltaY; }"
                        class="px-3 sm:px-4 pt-1.5 sm:pt-2 overflow-x-auto scroll-smooth [scrollbar-width:none] [-ms-overflow-style:none] [&::-webkit-scrollbar]:hidden"
                    >
                        <div class="flex items-center gap-4 sm:gap-6 whitespace-nowrap">
                            @yield('subtabs')
                        </div>
                    </div>

                    <button
                        type="button"
                        x-show="canRight"
                        x-cloak
                        @click="nudge(1)"
                        aria-label="Geser tab ke kanan"
                        class="flex items-center justify-center absolute right-1 sm:right-1.5 top-1/2 -translate-y-1/2 z-10 w-6 h-6 sm:w-7 sm:h-7 rounded-full bg-white/95 border border-slate-200 shadow-sm text-slate-600 hover:text-[#134E5E] hover:border-[#134E5E] cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>
                <script>
                    (function () {
                        var scroller = document.getElementById('kdkmp-subtabs-scroll');
                        if (!scroller) return;
                        var scope = scroller.getAttribute('data-subtabs-scope') || 'default';
                        var storageKey = 'kdkmp_subtab_scroll_' + scope;

                        scroller.style.scrollBehavior = 'auto';

                        try {
                            var savedLeft = sessionStorage.getItem(storageKey);
                            if (savedLeft !== null && !isNaN(Number(savedLeft))) {
                                scroller.scrollLeft = Number(savedLeft);
                            }
                        } catch (e) {}

                        var activeTab = scroller.querySelector('[aria-current="page"], [data-active-tab="true"], .border-\\[\\#16A34A\\]');
                        if (activeTab) {
                            var cRect = scroller.getBoundingClientRect();
                            var tRect = activeTab.getBoundingClientRect();
                            var pad = 44;
                            if (tRect.left < cRect.left + pad || tRect.right > cRect.right - pad) {
                                var delta = (tRect.left - cRect.left) - ((cRect.width - tRect.width) / 2);
                                scroller.scrollLeft = Math.max(0, scroller.scrollLeft + delta);
                            }
                        }

                        requestAnimationFrame(function () {
                            scroller.style.scrollBehavior = '';
                        });

                        scroller.addEventListener('click', function (ev) {
                            var link = ev.target && ev.target.closest ? ev.target.closest('a') : null;
                            if (!link) return;
                            try {
                                sessionStorage.setItem(storageKey, String(scroller.scrollLeft));
                            } catch (e) {}
                        });
                    })();
                </script>
            @endif

            @yield('content')
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @stack('scripts')
</body>
</html>

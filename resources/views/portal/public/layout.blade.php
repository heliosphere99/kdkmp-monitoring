@php
    $appName = kdkmp_setting('app_name', 'KDKMP Monitoring');
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $logoUrl = kdkmp_logo('logo_utama');
    $appVersion = kdkmp_app_version();
    $fontConfig = \App\Services\DynamicConfigService::resolveFontConfig(kdkmp_setting('google_font', 'Plus Jakarta Sans'));
    $waNumber = kdkmp_setting('telepon_wa', kdkmp_setting('social_whatsapp', ''));
    $emailOfficial = kdkmp_setting('smtp_from_email', '');
    $alamatGerai = kdkmp_alamat_lengkap();
    $showPublicStockMenu = kdkmp_setting('portal_show_public_stock', '1') === '1';

    $pubLinks = [
        ['label' => 'Beranda', 'route' => 'home', 'active' => request()->routeIs('home')],
        ['label' => 'Tentang', 'route' => 'portal.public.about', 'active' => request()->routeIs('portal.public.about')],
        ...($showPublicStockMenu ? [['label' => 'Stok Barang', 'route' => 'portal.public.stock', 'active' => request()->routeIs('portal.public.stock')]] : []),
        ['label' => 'Artikel', 'route' => 'portal.public.articles', 'active' => request()->routeIs('portal.public.article*')],
        ['label' => 'Infografis', 'route' => 'portal.public.infographics', 'active' => request()->routeIs('portal.public.infographics')],
        ['label' => 'Unduhan', 'route' => 'portal.public.downloads', 'active' => request()->routeIs('portal.public.downloads')],
    ];
    if (auth()->check()) {
        $pubLinks[] = ['label' => 'Buku Tamu', 'route' => 'buku-tamu.index', 'active' => request()->routeIs('buku-tamu.index')];
    }
@endphp
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-base" content="{{ url('/') }}">
    <title>@yield('title', 'Beranda') &mdash; {{ $geraiName }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @if($fontConfig['is_google'] && $fontConfig['google_url'])
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="{{ $fontConfig['google_url'] }}" rel="stylesheet">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>:root { --kdkmp-font: {!! $fontConfig['stack'] !!}; }</style>
    @stack('styles')
</head>
<body class="bg-[#F7F9F8] text-slate-800 font-sans antialiased min-h-screen flex flex-col justify-between"
      @hasSection('body_attrs') @yield('body_attrs') @else x-data="{}" @endif>
    <x-toast />
    <x-confirm-modal />
    <x-image-lightbox />

    {{-- Navbar Publik Seragam --}}
    <header x-data="{ mobileNav: false }" class="sticky top-0 z-40 bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}"
               class="flex items-center gap-3 min-w-0 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo {{ $geraiName }}" class="h-9 w-9 rounded-lg object-contain bg-white p-0.5 border border-slate-200 shrink-0">
                @else
                    <div class="h-9 w-9 rounded-lg bg-[#134E5E] text-white font-bold text-sm flex items-center justify-center shrink-0" aria-hidden="true">
                        KD
                    </div>
                @endif
                <div class="leading-tight min-w-0">
                    <div class="font-bold text-slate-900 text-sm sm:text-[15px] truncate">{{ $geraiName }}</div>
                    <div class="text-[11px] text-slate-600 truncate">Portal Informasi Koperasi</div>
                </div>
            </a>

            {{-- Navigasi Desktop --}}
            <nav aria-label="Navigasi utama" class="hidden lg:flex items-center gap-1">
                @foreach($pubLinks as $lnk)
                    <a href="{{ route($lnk['route']) }}"
                       @if($lnk['active']) aria-current="page" @endif
                       class="px-3 py-2 rounded-lg text-[13px] font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2 {{ $lnk['active'] ? 'bg-[#134E5E] text-white' : 'text-slate-700 hover:bg-slate-100 hover:text-[#134E5E]' }}">
                        {{ $lnk['label'] }}
                    </a>
                @endforeach
            </nav>

            {{-- Tombol Aksi & Toggle Mobile --}}
            <div class="flex items-center gap-2 shrink-0">
                @auth
                    <a href="{{ route('dashboard') }}"
                       class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-[13px] font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                        Ke Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}"
                       class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-[13px] font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                        Masuk Sistem
                    </a>
                @endauth

                <button
                    type="button"
                    @click="mobileNav = !mobileNav"
                    :aria-expanded="mobileNav.toString()"
                    aria-controls="portal-mobile-nav"
                    aria-label="Buka atau tutup menu navigasi"
                    class="lg:hidden inline-flex items-center justify-center min-h-[44px] min-w-[44px] rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2"
                >
                    <svg x-show="!mobileNav" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                    <svg x-show="mobileNav" x-cloak class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Menu Mobile (area sentuh minimal 44px) --}}
        <nav id="portal-mobile-nav" aria-label="Navigasi mobile" x-show="mobileNav" x-cloak class="lg:hidden border-t border-slate-200 bg-white">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 py-3 space-y-1">
                @foreach($pubLinks as $lnk)
                    <a href="{{ route($lnk['route']) }}"
                       @if($lnk['active']) aria-current="page" @endif
                       @click="mobileNav = false"
                       class="flex items-center min-h-[44px] px-3.5 rounded-lg text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] {{ $lnk['active'] ? 'bg-[#134E5E] text-white' : 'text-slate-700 hover:bg-slate-100 hover:text-[#134E5E]' }}">
                        {{ $lnk['label'] }}
                    </a>
                @endforeach
            </div>
        </nav>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    {{-- Footer Resmi Seragam --}}
    <footer class="bg-[#0F3D4C] text-slate-200 mt-14 border-t border-slate-900/10">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 grid md:grid-cols-3 gap-8 text-sm">
            <div class="space-y-2.5">
                <div class="text-base font-bold text-white">{{ $geraiName }}</div>
                @if(kdkmp_setting('badan_hukum'))
                    <div class="text-xs text-slate-200">Badan Hukum: {{ kdkmp_setting('badan_hukum') }}</div>
                @endif
                <p class="text-xs text-slate-300 leading-relaxed">{{ $alamatGerai ?: 'Alamat gerai koperasi belum dilengkapi.' }}</p>
            </div>

            <div class="space-y-2.5">
                <div class="text-xs font-bold text-white uppercase tracking-wider">Menu Portal</div>
                <ul class="grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                    <li><a href="{{ route('home') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded">Beranda</a></li>
                    <li><a href="{{ route('portal.public.about') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded">Tentang &amp; Lokasi</a></li>
                    @if($showPublicStockMenu)
                        <li><a href="{{ route('portal.public.stock') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded">Stok Barang</a></li>
                    @endif
                    <li><a href="{{ route('portal.public.articles') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded">Artikel &amp; Berita</a></li>
                    <li><a href="{{ route('portal.public.infographics') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded">Infografis</a></li>
                    <li><a href="{{ route('portal.public.downloads') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded">Pusat Unduhan</a></li>
                    @auth
                        <li><a href="{{ route('buku-tamu.index') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded">Buku Tamu</a></li>
                    @endauth
                </ul>
            </div>

            <div class="space-y-2.5 text-xs">
                <div class="font-bold text-white uppercase tracking-wider">Layanan &amp; Kontak</div>
                <div class="space-y-1.5 text-slate-200">
                    @if($waNumber)
                        <div>WhatsApp: <strong class="text-white font-semibold">{{ $waNumber }}</strong></div>
                    @endif
                    @if($emailOfficial)
                        <div>Email: <strong class="text-white font-semibold">{{ $emailOfficial }}</strong></div>
                    @endif
                    <div>Jam Operasional: <strong class="text-white font-semibold">{{ kdkmp_setting('jam_masuk_standar', '08:00') }} &ndash; {{ kdkmp_setting('jam_pulang_standar', '17:00') }} {{ kdkmp_tz_label() }}</strong></div>
                </div>
            </div>
        </div>
        <div class="border-t border-white/15 py-4 px-4 sm:px-6 text-center text-xs text-slate-300">
            &copy; {{ date('Y') }} {{ $geraiName }} &middot; {{ $appName }} v{{ $appVersion }}
        </div>
    </footer>

    @stack('modals')
    @stack('scripts')
</body>
</html>

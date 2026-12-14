@php
    $appName = kdkmp_setting('app_name', 'KDKMP Monitoring');
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $logoUrl = kdkmp_logo('logo_utama');
    $appVersion = kdkmp_setting('app_version', config('app.version', '1.6.0'));
    $fontConfig = \App\Services\DynamicConfigService::resolveFontConfig(kdkmp_setting('google_font', 'Plus Jakarta Sans'));
    $waNumber = kdkmp_setting('telepon_wa', kdkmp_setting('social_whatsapp', ''));
    $emailOfficial = kdkmp_setting('smtp_from_email', '');
    $alamatGerai = kdkmp_alamat_lengkap();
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
<body class="bg-[#F8FAFC] text-slate-800 font-sans antialiased min-h-screen flex flex-col justify-between"
      @hasSection('body_attrs') @yield('body_attrs') @else x-data="{}" @endif>
    <x-toast />
    <x-confirm-modal />
    <x-image-lightbox />

    <!-- Navbar Publik -->
    <header x-data="{ mobileNav: false }" class="sticky top-0 z-40 bg-white/95 backdrop-blur-md border-b border-slate-200/80 shadow-2xs">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 min-w-0">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo {{ $geraiName }}" class="h-9 w-9 rounded-xl object-contain bg-white p-1 border border-slate-200 shrink-0">
                @else
                    <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-[#134E5E] to-[#16A34A] text-white font-extrabold text-sm flex items-center justify-center shrink-0">
                        KD
                    </div>
                @endif
                <div class="leading-tight min-w-0">
                    <div class="font-extrabold text-[#134E5E] text-sm sm:text-base truncate">{{ $geraiName }}</div>
                    <div class="text-[10px] sm:text-[11px] text-slate-500 truncate">Portal Informasi &amp; Layanan Publik</div>
                </div>
            </a>

            <!-- Desktop Menu -->
            <nav class="hidden lg:flex items-center gap-1 text-xs font-bold">
                @php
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
                @foreach($pubLinks as $lnk)
                    <a href="{{ route($lnk['route']) }}"
                       class="px-3 py-2 rounded-xl transition {{ $lnk['active'] ? 'bg-[#134E5E] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-[#134E5E]' }}">
                        {{ $lnk['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                @auth
                    <a href="{{ route('dashboard') }}" class="px-3.5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs transition">
                        Ke Dashboard &rarr;
                    </a>
                @else
                    <a href="{{ route('login') }}" class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-extrabold shadow-xs transition">
                        Masuk Sistem
                    </a>
                @endauth
                <button type="button" @click="mobileNav = !mobileNav" class="lg:hidden p-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 cursor-pointer" aria-label="Menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div x-show="mobileNav" x-cloak class="lg:hidden border-t border-slate-200 bg-white px-4 py-3 space-y-1 text-xs font-bold">
            @foreach($pubLinks as $lnk)
                <a href="{{ route($lnk['route']) }}" class="block px-3 py-2 rounded-xl {{ $lnk['active'] ? 'bg-[#134E5E] text-white' : 'text-slate-700 hover:bg-slate-100' }}">
                    {{ $lnk['label'] }}
                </a>
            @endforeach
        </div>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    {{-- Footer Resmi (Privat Legalitas) --}}
    <footer class="bg-[#0F3D4C] text-white/90 mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 grid md:grid-cols-3 gap-6 text-xs">
            <div class="space-y-2">
                <div class="text-sm font-extrabold text-white">{{ $geraiName }}</div>
                @if(kdkmp_setting('badan_hukum'))
                    <div class="text-[11px] text-teal-200">Badan Hukum: {{ kdkmp_setting('badan_hukum') }}</div>
                @endif
                <p class="text-[11px] text-white/75 leading-relaxed">{{ $alamatGerai ?: 'Alamat gerai koperasi belum diisi.' }}</p>
            </div>
            <div class="space-y-1.5">
                <div class="font-bold text-white uppercase tracking-wider text-[11px]">Navigasi Cepat</div>
                <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                    <a href="{{ route('portal.public.about') }}" class="hover:text-emerald-300">Tentang &amp; Peta</a>
                    @if(kdkmp_setting('portal_show_public_stock', '1') === '1')
                        <a href="{{ route('portal.public.stock') }}" class="hover:text-emerald-300">Ketersediaan Stok</a>
                    @endif
                    <a href="{{ route('portal.public.articles') }}" class="hover:text-emerald-300">Artikel &amp; Berita</a>
                    <a href="{{ route('portal.public.infographics') }}" class="hover:text-emerald-300">Infografis &amp; Promo</a>
                    <a href="{{ route('portal.public.downloads') }}" class="hover:text-emerald-300">Pusat Unduhan</a>
                    @auth
                        <a href="{{ route('buku-tamu.index') }}" class="hover:text-emerald-300">Buku Tamu</a>
                    @endauth
                </div>
            </div>
            <div class="space-y-1.5">
                <div class="font-bold text-white uppercase tracking-wider text-[11px]">Layanan &amp; Kontak Resmi</div>
                @if($waNumber)<div>WhatsApp: <strong class="text-emerald-300">{{ $waNumber }}</strong></div>@endif
                @if($emailOfficial)<div>Email: <strong class="text-white">{{ $emailOfficial }}</strong></div>@endif
                <div>Jam Operasional Reguler: <strong>{{ kdkmp_setting('jam_masuk_standar', '08:00') }} &ndash; {{ kdkmp_setting('jam_pulang_standar', '17:00') }} {{ kdkmp_tz_label() }}</strong></div>
            </div>
        </div>
        <div class="border-t border-white/15 py-3 px-4 text-center text-[11px] text-white/65">
            &copy; {{ date('Y') }} {{ $geraiName }} &bull; Portal Publik {{ $appName }} v{{ $appVersion }}
        </div>
    </footer>

    @stack('modals')
    @stack('scripts')
</body>
</html>

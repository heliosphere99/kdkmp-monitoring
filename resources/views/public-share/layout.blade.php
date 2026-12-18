@php
    $appName = kdkmp_setting('app_name', 'KDKMP Monitoring');
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $faviconUrl = kdkmp_logo('logo_utama');
    $appBranding = $appBranding ?? kdkmp_app_branding();
    $fontConfig = \App\Services\DynamicConfigService::resolveFontConfig(kdkmp_setting('google_font', 'Plus Jakarta Sans'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-base" content="{{ url('/') }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Dokumen Publik') &mdash; {{ $geraiName }}</title>
    @if($faviconUrl)
        <link rel="icon" href="{{ $faviconUrl }}">
    @endif
    @if($fontConfig['is_google'] && $fontConfig['google_url'])
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="{{ $fontConfig['google_url'] }}" rel="stylesheet">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>:root { --kdkmp-font: {!! $fontConfig['stack'] !!}; }</style>
</head>
<body class="bg-[#F4F7F6] text-slate-800 font-sans antialiased min-h-screen flex flex-col justify-between" x-data="{}">
    <x-image-lightbox />

    <!-- Sticky Action Topbar -->
    <header class="sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-slate-200/90 shadow-2xs">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Dokumen Resmi Terverifikasi</div>
                <div class="text-sm sm:text-base font-extrabold text-[#134E5E] truncate">@yield('topbar_title')</div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="@yield('pdf_url')" target="_blank"
                   class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs sm:text-sm font-bold shadow-xs transition">
                    📄 Unduh PDF A4
                </a>
            </div>
        </div>
    </header>

    <main class="flex-1 py-6 px-4 sm:px-6">
        <div class="max-w-5xl mx-auto space-y-5">
            @yield('content')
        </div>
    </main>

    <footer class="bg-white border-t border-slate-200/80 py-4 px-4 text-center text-xs text-slate-500">
        <div>{{ $geraiName }} &bull; {{ $identitas['alamat_lengkap'] ?? '' }}</div>
        <div class="mt-1 text-[11px] text-slate-400">
            Diterbitkan melalui <strong class="text-[#134E5E]">{{ $appBranding }}</strong>
        </div>
    </footer>
</body>
</html>

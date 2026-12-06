<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') - @yield('title') | {{ kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan') }}</title>
    @if(kdkmp_logo('logo_utama'))
        <link rel="icon" href="{{ kdkmp_logo('logo_utama') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#F4F7F6] flex items-center justify-center p-4 font-sans">
    <div class="max-w-lg w-full bg-white rounded-3xl shadow-xl border border-slate-100 overflow-hidden text-center">
        <div class="bg-gradient-to-br from-[#134E5E] to-[#0F3D4C] px-6 py-8 text-white">
            @if(kdkmp_logo('logo_utama'))
                <img src="{{ kdkmp_logo('logo_utama') }}" alt="Logo" class="h-14 w-14 mx-auto mb-3 rounded-xl bg-white/10 p-1.5 object-contain">
            @endif
            <div class="text-5xl font-extrabold tracking-tight">@yield('code')</div>
            <p class="mt-1 text-emerald-200 text-sm font-medium">{{ kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan') }}</p>
        </div>
        <div class="p-8">
            <h1 class="text-xl font-bold text-slate-800">@yield('title')</h1>
            <p class="mt-2 text-sm text-slate-600 leading-relaxed">@yield('message')</p>
            <div class="mt-6 flex items-center justify-center gap-3">
                @yield('actions')
            </div>
        </div>
    </div>
</body>
</html>

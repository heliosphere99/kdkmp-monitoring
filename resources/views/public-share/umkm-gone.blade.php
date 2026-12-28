<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }} - {{ $geraiName }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 font-sans antialiased flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 text-center space-y-4">
        @if($logoUrl)
            <img src="{{ $logoUrl }}" alt="Logo {{ $geraiName }}" class="w-12 h-12 mx-auto rounded-xl object-contain border border-slate-100">
        @endif
        <div class="inline-flex items-center px-3 py-1 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold font-mono">
            HTTP 410 &bull; Link Tidak Aktif
        </div>
        <h1 class="text-lg font-extrabold text-slate-900">{{ $heading }}</h1>
        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $reason }}</p>
        <div class="pt-3 border-t border-slate-100 text-[11px] text-slate-400">
            {{ $geraiName }} &bull; {{ kdkmp_app_branding() }}
        </div>
    </div>
</body>
</html>

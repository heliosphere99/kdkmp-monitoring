@php
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $appName = kdkmp_setting('app_name', 'KDKMP Monitoring');
    $logoUrl = kdkmp_logo('logo_utama');
    $socials = array_filter([
        'Instagram' => kdkmp_setting('social_instagram'),
        'TikTok' => kdkmp_setting('social_tiktok'),
        'Facebook' => kdkmp_setting('social_facebook'),
        'YouTube' => kdkmp_setting('social_youtube'),
        'WhatsApp' => kdkmp_setting('social_whatsapp'),
        'Website' => kdkmp_setting('social_website'),
    ]);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk - {{ $appName }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if(!empty($turnstileActive))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
</head>
<body class="min-h-screen bg-white text-slate-800 font-sans">
    <x-toast />

    <div class="min-h-screen grid lg:grid-cols-2">
        <!-- Left Split Panel (Simkopdes Deep Teal Brand) -->
        <div class="relative overflow-hidden bg-gradient-to-br from-[#134E5E] to-[#0F3D4C] text-white flex flex-col items-center justify-center p-10 min-h-[260px]">
            <div class="absolute -bottom-24 -left-24 w-96 h-96 rounded-full bg-white/5"></div>
            <div class="absolute -top-16 -right-16 w-72 h-72 rounded-full bg-emerald-400/10"></div>

            <div class="relative z-10 text-center max-w-md">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo" class="h-20 w-20 mx-auto mb-5 rounded-2xl bg-white/10 p-2 object-contain shadow-lg">
                @endif
                <div class="text-4xl sm:text-5xl font-extrabold tracking-tight">Simkopdes</div>
                <div class="text-base sm:text-lg font-semibold text-emerald-200 mt-1">{{ $appName }}</div>
                <p class="mt-3 text-xs sm:text-sm text-white/80 leading-relaxed">
                    Sistem Informasi Monitoring Operasional & Pendamping Gerai<br>
                    <strong class="text-white">{{ $geraiName }}</strong>
                </p>

                @if(!empty($socials))
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-2">
                        @foreach($socials as $label => $url)
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="px-3 py-1 rounded-full bg-white/10 hover:bg-white/20 text-xs font-medium text-white transition">
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- Right Split Panel (Login Form) -->
        <div class="flex items-center justify-center p-6 sm:p-12 bg-white">
            <div class="w-full max-w-md">
                <h1 class="text-2xl font-extrabold text-[#134E5E] leading-snug">
                    Masuk Ke Akun<br>{{ $geraiName }}
                </h1>
                <p class="text-xs text-slate-500 mt-1.5">
                    Akses internal karyawan & pengelola gerai. Akun didaftarkan oleh Manajer di menu SDM.
                </p>

                <form action="{{ route('login.post') }}" method="POST" class="mt-6 space-y-4" x-data="{ showPass: false }">
                    @csrf
                    <!-- Honeypot anti-bot tersembunyi -->
                    <div aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;">
                        <label for="website_url_hp">Jangan isi kolom ini</label>
                        <input id="website_url_hp" type="text" name="website_url_hp" tabindex="-1" autocomplete="off" value="">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            <span class="text-rose-500">*</span> Email atau Username
                        </label>
                        <input
                            type="text"
                            name="login"
                            value="{{ old('login') }}"
                            required
                            autofocus
                            placeholder="nama@email.com atau username"
                            class="w-full rounded-xl border border-slate-300 bg-slate-50/60 px-4 py-3 text-sm focus:bg-white focus:border-[#134E5E] focus:outline-none transition"
                        >
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            <span class="text-rose-500">*</span> Kata Sandi
                        </label>
                        <div class="relative">
                            <input
                                :type="showPass ? 'text' : 'password'"
                                name="password"
                                required
                                placeholder="••••••••••••"
                                class="w-full rounded-xl border border-slate-300 bg-slate-50/60 px-4 py-3 pr-11 text-sm focus:bg-white focus:border-[#134E5E] focus:outline-none transition"
                            >
                            <button
                                type="button"
                                @click="showPass = !showPass"
                                class="absolute inset-y-0 right-0 px-3.5 text-slate-400 hover:text-slate-600 text-xs font-semibold"
                            >
                                <span x-text="showPass ? 'Tutup' : 'Lihat'"></span>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-xs">
                        <label class="inline-flex items-center gap-2 text-slate-600 cursor-pointer">
                            <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="rounded border-slate-300 text-[#134E5E] focus:ring-[#134E5E]">
                            <span>Ingat saya di perangkat ini</span>
                        </label>
                        <a href="{{ route('password.request') }}" class="font-semibold text-[#134E5E] hover:underline">
                            Lupa Kata Sandi?
                        </a>
                    </div>

                    @if(!empty($turnstileActive) && !empty($turnstileSiteKey))
                        <div class="pt-1 flex justify-center">
                            <div
                                class="cf-turnstile"
                                data-sitekey="{{ $turnstileSiteKey }}"
                                data-theme="{{ $turnstileTheme ?? 'auto' }}"
                                data-action="login"
                            ></div>
                        </div>
                    @endif

                    <button
                        type="submit"
                        class="w-full py-3 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-bold shadow-sm transition cursor-pointer"
                    >
                        Masuk
                    </button>
                </form>

                <div class="mt-8 pt-4 border-t border-slate-100 text-[11px] text-slate-400 text-center">
                    {{ kdkmp_setting('badan_hukum') }} &bull; {{ kdkmp_alamat_lengkap() }}
                </div>
            </div>
        </div>
    </div>

    @if(!empty($turnstileActive) && (session('error') || $errors->any()))
        <script>
            window.addEventListener('load', function () {
                try {
                    if (window.turnstile && typeof window.turnstile.reset === 'function') {
                        window.turnstile.reset();
                    }
                } catch (e) {}
            });
        </script>
    @endif
</body>
</html>

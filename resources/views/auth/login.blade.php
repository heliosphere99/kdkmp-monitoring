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
                <!-- Status Koneksi + Jam Real-Time (Zona Waktu Setting Aplikasi) -->
                <div
                    x-data="loginStatusWidget({
                        pingUrl: @js(route('ping')),
                        serverEpochMs: {{ (int) ($serverEpochMs ?? now()->getTimestampMs()) }},
                        timezone: @js($serverTimezone ?? kdkmp_setting('timezone', 'Asia/Jakarta')),
                        tzLabel: @js($serverTzLabel ?? kdkmp_tz_label()),
                    })"
                    class="mb-5 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/80 px-3 py-2 text-[11px]"
                >
                    <div class="font-semibold text-slate-700 font-mono tabular-nums" x-text="clockText">—</div>
                    <div
                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 font-bold whitespace-nowrap"
                        :class="badgeClass"
                        :title="connDetail"
                    >
                        <span class="w-2 h-2 rounded-full" :class="dotClass"></span>
                        <span x-text="connLabel">Mengecek...</span>
                        <span class="font-mono font-semibold opacity-90" x-text="latencyText"></span>
                    </div>
                </div>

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

    <script>
        function loginStatusWidget(cfg) {
            return {
                pingUrl: cfg.pingUrl,
                tz: cfg.timezone || 'Asia/Jakarta',
                tzLabel: cfg.tzLabel || 'WIB',
                offsetMs: Number(cfg.serverEpochMs || Date.now()) - Date.now(),

                clockText: '—',
                connState: 'checking', // checking | fast | slow | very_slow | offline
                latencyMs: null,
                _clockTimer: null,
                _pingTimer: null,
                _onlineHandler: null,
                _offlineHandler: null,
                _visHandler: null,

                get connLabel() {
                    switch (this.connState) {
                        case 'fast': return 'Cepat';
                        case 'slow': return 'Lambat';
                        case 'very_slow': return 'Sangat Lambat';
                        case 'offline': return 'Terputus';
                        default: return 'Mengecek';
                    }
                },
                get latencyText() {
                    if (this.connState === 'offline') return '(—)';
                    if (this.latencyMs === null) return '';
                    return `(${this.latencyMs} ms)`;
                },
                get connDetail() {
                    return this.connState === 'offline'
                        ? 'Koneksi ke server gagal, timeout (>3000 ms), atau perangkat sedang offline.'
                        : `Latensi ke server: ${this.latencyMs ?? 0} ms`;
                },
                get badgeClass() {
                    switch (this.connState) {
                        case 'fast': return 'bg-emerald-50 border-emerald-200 text-emerald-800';
                        case 'slow': return 'bg-amber-50 border-amber-200 text-amber-800';
                        case 'very_slow': return 'bg-orange-50 border-orange-300 text-orange-800';
                        case 'offline': return 'bg-rose-50 border-rose-200 text-rose-700';
                        default: return 'bg-slate-100 border-slate-200 text-slate-600';
                    }
                },
                get dotClass() {
                    switch (this.connState) {
                        case 'fast': return 'bg-emerald-500';
                        case 'slow': return 'bg-amber-500';
                        case 'very_slow': return 'bg-orange-500';
                        case 'offline': return 'bg-rose-500';
                        default: return 'bg-slate-400 animate-pulse';
                    }
                },

                init() {
                    this.updateClock();
                    this._clockTimer = setInterval(() => this.updateClock(), 1000);

                    this._onlineHandler = () => this.checkPing();
                    this._offlineHandler = () => {
                        this.connState = 'offline';
                        this.latencyMs = null;
                    };
                    this._visHandler = () => {
                        if (document.visibilityState === 'visible') {
                            this.checkPing();
                            this.startPingLoop();
                        } else {
                            this.stopPingLoop();
                        }
                    };

                    window.addEventListener('online', this._onlineHandler);
                    window.addEventListener('offline', this._offlineHandler);
                    document.addEventListener('visibilitychange', this._visHandler);

                    if (document.visibilityState === 'visible') {
                        this.checkPing();
                        this.startPingLoop();
                    }
                },

                startPingLoop() {
                    this.stopPingLoop();
                    this._pingTimer = setInterval(() => {
                        if (document.visibilityState === 'visible') {
                            this.checkPing();
                        }
                    }, 7000);
                },

                stopPingLoop() {
                    if (this._pingTimer) {
                        clearInterval(this._pingTimer);
                        this._pingTimer = null;
                    }
                },

                updateClock() {
                    const nowServer = new Date(Date.now() + this.offsetMs);
                    try {
                        const dateStr = new Intl.DateTimeFormat('id-ID', {
                            timeZone: this.tz,
                            weekday: 'long',
                            day: 'numeric',
                            month: 'long',
                            year: 'numeric',
                        }).format(nowServer);
                        const timeParts = new Intl.DateTimeFormat('en-GB', {
                            timeZone: this.tz,
                            hour: '2-digit',
                            minute: '2-digit',
                            second: '2-digit',
                            hour12: false,
                        }).format(nowServer);
                        this.clockText = `${dateStr} • ${timeParts} ${this.tzLabel}`;
                    } catch (e) {
                        this.clockText = `${nowServer.toLocaleString('id-ID')} ${this.tzLabel}`;
                    }
                },

                async checkPing() {
                    if (!navigator.onLine) {
                        this.connState = 'offline';
                        this.latencyMs = null;
                        return;
                    }
                    const controller = new AbortController();
                    const timeoutId = setTimeout(() => controller.abort(), 3000);
                    const start = performance.now();
                    try {
                        const res = await fetch(this.pingUrl, {
                            method: 'GET',
                            cache: 'no-store',
                            signal: controller.signal,
                        });
                        if (!res.ok) {
                            throw new Error('Ping failed');
                        }
                        const ms = Math.max(1, Math.round(performance.now() - start));
                        this.latencyMs = ms;
                        if (ms < 300) {
                            this.connState = 'fast';
                        } else if (ms <= 1000) {
                            this.connState = 'slow';
                        } else {
                            this.connState = 'very_slow';
                        }
                    } catch (e) {
                        this.connState = 'offline';
                        this.latencyMs = null;
                    } finally {
                        clearTimeout(timeoutId);
                    }
                },

                destroy() {
                    if (this._clockTimer) clearInterval(this._clockTimer);
                    this.stopPingLoop();
                    if (this._onlineHandler) window.removeEventListener('online', this._onlineHandler);
                    if (this._offlineHandler) window.removeEventListener('offline', this._offlineHandler);
                    if (this._visHandler) document.removeEventListener('visibilitychange', this._visHandler);
                },
            };
        }
    </script>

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

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa Kata Sandi - {{ kdkmp_setting('app_name', 'KDKMP Monitoring') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if(!empty($turnstileActive) && !empty($turnstileSiteKey))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
</head>
<body class="min-h-screen bg-[#F4F7F6] flex items-center justify-center p-4 font-sans">
    <x-toast />
    <div class="max-w-md w-full bg-white rounded-3xl shadow-xl border border-slate-200/80 p-8">
        <h1 class="text-xl font-extrabold text-[#134E5E]">Lupa Kata Sandi</h1>
        <p class="text-xs text-slate-500 mt-1.5">Masukkan email akun Anda. Tautan reset akan dikirim melalui server SMTP aktif.</p>

        <form action="{{ route('password.email') }}" method="POST" class="mt-6 space-y-4">
            @csrf
            {{-- Honeypot anti-bot tersembunyi --}}
            <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
                <label for="website_url_hp">Jangan isi kolom ini</label>
                <input type="text" id="website_url_hp" name="website_url_hp" value="" tabindex="-1" autocomplete="off">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Email Terdaftar</label>
                <input type="email" name="email" value="{{ old('email') }}" required class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm focus:border-[#134E5E] focus:outline-none">
                @error('email')
                    <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            @if(!empty($turnstileActive) && !empty($turnstileSiteKey))
                <div class="pt-1 flex justify-center">
                    <div
                        class="cf-turnstile"
                        data-sitekey="{{ $turnstileSiteKey }}"
                        data-theme="{{ $turnstileTheme ?? 'auto' }}"
                        data-action="forgot_password"
                    ></div>
                </div>
            @endif

            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-bold transition cursor-pointer">
                Kirim Tautan Reset Password
            </button>
        </form>

        <div class="mt-5 text-center">
            <a href="{{ route('login') }}" class="text-xs font-semibold text-[#134E5E] hover:underline">← Kembali ke Halaman Masuk</a>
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

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Atur Ulang Kata Sandi - {{ kdkmp_setting('app_name', 'KDKMP Monitoring') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#F4F7F6] flex items-center justify-center p-4 font-sans">
    <x-toast />
    <div class="max-w-md w-full bg-white rounded-3xl shadow-xl border border-slate-200/80 p-8">
        <h1 class="text-xl font-extrabold text-[#134E5E]">Atur Ulang Kata Sandi</h1>
        <p class="text-xs text-slate-500 mt-1.5">Buat kata sandi baru minimal 8 karakter.</p>

        <form action="{{ route('password.update') }}" method="POST" class="mt-6 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Email</label>
                <input type="email" name="email" value="{{ old('email', $email) }}" required class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Kata Sandi Baru</label>
                <input type="password" name="password" required minlength="8" class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Konfirmasi Kata Sandi Baru</label>
                <input type="password" name="password_confirmation" required minlength="8" class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-sm font-bold transition">
                Simpan Kata Sandi Baru
            </button>
        </form>
    </div>
</body>
</html>
